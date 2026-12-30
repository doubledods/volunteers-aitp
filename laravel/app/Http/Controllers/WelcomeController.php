<?php

namespace App\Http\Controllers;

use App\Events\UserRegistered;
use App\Helpers;
use App\Models\Invite;
use App\Models\Setting;
use App\Models\User;
use App\Models\UserData;
use App\Models\UserRole;
use Carbon\Carbon;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

// One-tap account setup: the page behind an accepted volunteer's personal link
class WelcomeController extends Controller
{
    // New links one address can be sent per window
    const RENEWALS = 3;

    const WINDOW_SECONDS = 900;

    // Behind the reverse proxy every visitor can share one IP address, so this
    // is effectively site-wide. Only links that don't exist count.
    const WRONG_LINKS = 100;

    // Every page here disappears while an admin has the feature off
    public function callAction($method, $parameters)
    {
        abort_unless(Setting::oneTapSetup(), 404);

        $response = parent::callAction($method, $parameters);

        // The address is a secret, and the page shows personal details
        if(!($response instanceof \Symfony\Component\HttpFoundation\Response))
        {
            $response = response($response);
        }

        $response->headers->set('Referrer-Policy', 'no-referrer');
        $response->headers->set('Cache-Control', 'no-store');
        $response->headers->set('X-Robots-Tag', 'noindex');

        return $response;
    }

    // Opening the link never uses it up. Only finish() does, so email scanners
    // that follow links can't get there before the volunteer.
    public function show(Request $request, $token)
    {
        $invite = Invite::findByToken($token);
        $problem = $this->problem($request, $invite);

        if($problem)
        {
            return $problem;
        }

        return view('pages/welcome', ['state' => 'ready', 'invite' => $invite, 'needsPassword' => !Setting::loginLinksEnabled()]);
    }

    public function finish(Request $request, $token)
    {
        $invite = Invite::findByToken($token);

        // Tapped twice: the first tap made the account and logged them in
        if($invite && $invite->user_id && Auth::id() === $invite->user_id)
        {
            return $this->redirectAfterLogin($request);
        }

        $problem = $this->problem($request, $invite);

        if($problem)
        {
            return $problem;
        }

        $input = [];

        foreach(['display_name', 'full_name', 'phone', 'emergency_name', 'emergency_phone', 'birthday'] as $name)
        {
            $value = $request->input($name);
            $input[$name] = is_string($value) ? trim(Helpers::withoutEmoji($value)) : '';
        }

        $request->merge($input);

        $rules =
        [
            'display_name' => 'required|max:255',
            'full_name' => 'required|max:255',
            'phone' => 'nullable|max:255',
            'emergency_name' => 'nullable|max:255',
            'emergency_phone' => 'nullable|max:255',
            'birthday' => 'nullable|date_format:Y-m-d|after:1900-01-01|before:today',
        ];

        // With login links off, a password is the only way back in
        $needsPassword = !Setting::loginLinksEnabled();

        if($needsPassword)
        {
            $rules['password'] = 'required|string|min:8|confirmed';
        }

        $validator = validator($request->all(), $rules,
        [
            'display_name.required' => 'Please enter a name. Emoji can\'t be used here.',
            'birthday.*' => 'Please check this date, or leave it empty.',
        ]);

        if($validator->fails())
        {
            // Not back(): the page tells browsers not to say where they came from
            return redirect('/welcome/' . $token)->withErrors($validator)->withInput($request->only(array_keys($input)));
        }

        $user = $this->createAccount($invite, $input, $needsPassword ? $request->input('password') : null);

        if(!$user)
        {
            return $this->problem($request, $invite->fresh()) ?: redirect('/welcome/' . $token);
        }

        Auth::login($user);
        $request->session()->regenerate();
        $request->session()->put('link_login', ['user' => $user->id, 'at' => time()]);

        // Welcome email to the volunteer, and the usual alert to the coordinator
        event(new UserRegistered($user));

        $request->session()->flash('success', ['title' => "You're all set!", 'message' => 'Now pick a shift below. Your username is ' . $user->name . '. We emailed it to you too.']);

        return $this->redirectAfterLogin($request);
    }

    // Only ever sends to the address that was invited
    public function renew(Request $request, $token)
    {
        $invite = Invite::findByToken($token);

        if(!$invite || $invite->used_at || Invite::accountFor($invite->email) || !$invite->isExpired())
        {
            return redirect('/welcome/' . $token);
        }

        $key = 'invite-renew:' . sha1($invite->email);

        if(RateLimiter::tooManyAttempts($key, self::RENEWALS))
        {
            $request->session()->flash('error', 'We already sent you a few links. Check your spam folder, or try again in 15 minutes.');
            return redirect('/welcome/' . $token);
        }

        RateLimiter::hit($key, self::WINDOW_SECONDS);

        // A replaced invite has had its details cleared, so use the newest one's
        $latest = Invite::where('email', $invite->email)->whereNull('used_at')->latest('id')->first();
        list($fresh, $url) = Invite::issue($invite->email, $latest->only(['full_name', 'display_name', 'phone']));
        $days = Invite::LIFETIME_DAYS;

        $request->session()->flash('success', ['title' => 'Check your email.', 'message' => 'We sent a new link to the address you applied with. Only the newest link works.']);

        Helpers::sendMail('emails/setup-link', compact('url', 'days'), function ($message) use ($fresh)
        {
            $message->to($fresh->email)->subject('Your new setup link for ' . config('app.site_name'));
        });

        return redirect('/welcome/' . $token);
    }

    // A page explaining why this link can't be used, or null if it can
    private function problem(Request $request, $invite)
    {
        if(!$invite)
        {
            if(RateLimiter::tooManyAttempts('invite-wrong-link', self::WRONG_LINKS))
            {
                abort(429);
            }

            RateLimiter::hit('invite-wrong-link', self::WINDOW_SECONDS);

            return response()->view('pages/welcome', ['state' => 'invalid'], 404);
        }

        if($invite->used_at || Invite::accountFor($invite->email))
        {
            return response()->view('pages/welcome', ['state' => 'done']);
        }

        if($invite->isExpired())
        {
            return response()->view('pages/welcome', ['state' => 'expired']);
        }

        return null;
    }

    // Returns null if the invite was used, or the email registered, in the meantime
    private function createAccount(Invite $invite, $input, $password)
    {
        for($tries = 1; ; $tries++)
        {
            try
            {
                // The 5 is for database deadlocks, which Laravel retries by itself
                return DB::transaction(function() use ($invite, $input, $password)
                {
                    return $this->claimAndCreate($invite, $input, $password);
                }, 5);
            }
            catch(UniqueConstraintViolationException $exception)
            {
                // Someone else took the same username a moment ago. Everything was
                // undone, so start again and pick the next one.
                if($tries === 20)
                {
                    throw $exception;
                }
            }
        }
    }

    private function claimAndCreate(Invite $invite, $input, $password)
    {
        if(User::where('email', $invite->email)->exists())
        {
            return null;
        }

        // Claim the invite in the same query that checks it, so that two
        // requests arriving together can't both use it
        $claimed = Invite::where('id', $invite->id)
            ->whereNull('used_at')
            ->whereNull('replaced_at')
            ->where('expires_at', '>', Carbon::now())
            ->update(['used_at' => Carbon::now(), 'full_name' => null, 'display_name' => null, 'phone' => null]) === 1;

        if(!$claimed)
        {
            return null;
        }

        // Without a password, store an unguessable one. They log in with emailed links.
        $user = new User(['name' => self::freeUsername($input['display_name']), 'email' => $invite->email, 'password' => bcrypt($password ?: Str::random(40))]);
        $user->has_password = (bool) $password;
        $user->login_at = Carbon::now();
        $user->save();

        $data = new UserData();
        $data->user_id = $user->id;
        $data->fill(['burner_name' => $input['display_name'], 'full_name' => $input['full_name']]);

        foreach(['phone', 'emergency_name', 'emergency_phone', 'birthday'] as $optional)
        {
            $data->$optional = $input[$optional] !== '' ? $input[$optional] : null;
        }

        $data->save();

        UserRole::assign($user, 'volunteer');
        Invite::where('id', $invite->id)->update(['user_id' => $user->id]);

        return $user->fresh();
    }

    // The display name as a username, with a number added if it's taken
    private static function freeUsername($displayName)
    {
        $base = self::usernameBase($displayName);

        // "volunteer" always gets a number, and so do names too short to log in with
        if($base === 'volunteer')
        {
            $number = 1;
        }
        elseif(strlen($base) < 3)
        {
            $number = 10;
        }
        elseif(User::where('name', $base)->exists())
        {
            $number = 2;
        }
        else
        {
            return $base;
        }

        while(User::where('name', $base . $number)->exists())
        {
            $number++;
        }

        return $base . $number;
    }

    // "Sam Lee" becomes "samlee". Names with no Latin letters become "volunteer".
    public static function usernameBase($displayName)
    {
        $latin = preg_replace('/[^\p{Latin}\p{M}0-9]/u', '', $displayName);
        $base = strtolower(preg_replace('/[^A-Za-z0-9]/', '', Str::ascii($latin)));

        return preg_match('/[a-z]/', $base) ? substr($base, 0, 30) : 'volunteer';
    }
}
