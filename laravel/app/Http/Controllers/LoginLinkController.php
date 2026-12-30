<?php

namespace App\Http\Controllers;

use App\Helpers;
use App\Models\Setting;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

// Passwordless login: email a short-lived, single-use link and 6-digit code
class LoginLinkController extends Controller
{
    const LIFETIME_MINUTES = 30;

    // Links one account can be sent per window
    const PER_ACCOUNT = 3;

    // Behind the reverse proxy every visitor can share one IP address, so this
    // is effectively a site-wide cap. Keep it generous.
    const PER_IP = 60;

    const WINDOW_SECONDS = 900;

    // Wrong guesses allowed at one code
    const CODE_ATTEMPTS = 5;

    // Wrong guesses allowed per account per day, across all its codes, so that
    // asking for new codes doesn't buy unlimited guesses
    const CODE_FAILURES_PER_DAY = 10;

    // Every page and link here disappears while an admin has the feature off
    public function callAction($method, $parameters)
    {
        abort_unless(Setting::loginLinksEnabled(), 404);

        return parent::callAction($method, $parameters);
    }

    public function requestForm()
    {
        return view('pages/login-link');
    }

    public function send(Request $request)
    {
        $identifier = $request->input('user');

        if(!is_string($identifier) || trim($identifier) === '')
        {
            $request->session()->flash('error', 'Enter your username or email address.');
            return redirect('/login/link');
        }

        $ipKey = 'login-link-ip:' . $request->ip();

        if(RateLimiter::tooManyAttempts($ipKey, self::PER_IP))
        {
            $request->session()->flash('error', 'Too many login links have been requested. Please try again in a few minutes.');
            return redirect('/login/link');
        }

        RateLimiter::hit($ipKey, self::WINDOW_SECONDS);

        $identifier = trim($identifier);
        // Email first, in case someone's username is another person's address
        $user = User::where('email', $identifier)->first() ?: User::where('name', $identifier)->first();

        // The code can only be entered in the browser that asked for it. Set for
        // unknown accounts too, so the next page looks the same either way.
        $request->session()->put('login_code', ['user' => $user ? $user->id : null, 'event' => $request->input('event')]);

        if($user && !RateLimiter::tooManyAttempts('login-link:' . $user->id, self::PER_ACCOUNT))
        {
            RateLimiter::hit('login-link:' . $user->id, self::WINDOW_SECONDS);
            $this->mailLink($user, $request->input('event'));
        }

        // Same answer whether or not the account exists
        $request->session()->flash('success', [
            'title' => 'Check your email.',
            'message' => 'If that matches an account, we emailed it a login link and code. They work once, for ' . self::LIFETIME_MINUTES . ' minutes. Only the newest email works, so check your spam folder before asking again.',
        ]);

        return redirect('/login/code');
    }

    public function codeForm(Request $request)
    {
        if(!$request->session()->has('login_code'))
        {
            return redirect('/login/link');
        }

        return view('pages/login-code');
    }

    public function code(Request $request)
    {
        $pending = $request->session()->get('login_code');

        if(!$pending)
        {
            return redirect('/login/link');
        }

        $code = $request->input('code');
        $code = is_string($code) ? preg_replace('/\D/', '', $code) : '';
        $user = $pending['user'] ? User::find($pending['user']) : null;

        if(!$user || !$this->claimCode($user, $code))
        {
            $request->session()->flash('error', "That code didn't work. It may be mistyped, expired or used up. Check your newest email, or request another.");
            return redirect('/login/code');
        }

        $request->merge(['event' => $pending['event']]);

        return $this->completeLogin($request, $user);
    }

    // Opening the link only shows a button. Email scanners that follow links
    // would otherwise use up the token before the volunteer gets to it.
    public function confirm(Request $request, $token)
    {
        if(!$this->findByToken($token))
        {
            return $this->invalidLink($request);
        }

        return response()
            ->view('pages/login-link', ['token' => $token, 'event' => $request->query('event')])
            ->header('Referrer-Policy', 'no-referrer')
            ->header('Cache-Control', 'no-store');
    }

    public function login(Request $request, $token)
    {
        $user = $this->findByToken($token);

        // Clear the token in the same query that checks it, so two requests
        // arriving together can't both use it
        $claimed = $user && User::where('id', $user->id)
            ->where('login_token', hash('sha256', $token))
            ->update(['login_token' => null, 'login_token_expires_at' => null, 'login_code' => null]) === 1;

        if(!$claimed)
        {
            return $this->invalidLink($request);
        }

        return $this->completeLogin($request, $user);
    }

    private function completeLogin(Request $request, User $user)
    {
        RateLimiter::clear('login-code-fail:' . $user->id);

        Auth::login($user->fresh());
        $request->session()->regenerate();
        $request->session()->forget('login_code');
        $request->session()->put('link_login', ['user' => $user->id, 'at' => time()]);
        $request->session()->flash('success', 'You are now logged in!');

        $user = Auth::user();
        $user->login_at = Carbon::now();
        $user->save();

        return $this->redirectAfterLogin($request);
    }

    private function claimCode(User $user, $code)
    {
        $failures = 'login-code-fail:' . $user->id;

        if(strlen($code) != 6 || RateLimiter::tooManyAttempts($failures, self::CODE_FAILURES_PER_DAY))
        {
            return false;
        }

        // Take one of this code's attempts before comparing, in a single query,
        // so that simultaneous guesses can't get past the limit
        $allowed = User::where('id', $user->id)
            ->whereNotNull('login_code')
            ->where('login_token_expires_at', '>', Carbon::now())
            ->where('login_code_attempts', '<', self::CODE_ATTEMPTS)
            ->increment('login_code_attempts') === 1;

        if(!$allowed)
        {
            return false;
        }

        // Only one request can match and clear it
        $claimed = User::where('id', $user->id)
            ->where('login_code', $this->hashCode($code))
            ->update(['login_token' => null, 'login_token_expires_at' => null, 'login_code' => null]) === 1;

        if(!$claimed)
        {
            RateLimiter::hit($failures, 86400);
        }

        return $claimed;
    }

    // Keyed, because a plain hash of 6 digits is trivial to reverse
    private function hashCode($code)
    {
        return hash_hmac('sha256', $code, config('app.key'));
    }

    private function mailLink(User $user, $event)
    {
        $token = Str::random(64);

        $user->login_token = hash('sha256', $token);
        $user->login_token_expires_at = Carbon::now()->addMinutes(self::LIFETIME_MINUTES);
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $user->login_code = $this->hashCode($code);
        $user->login_code_attempts = 0;
        $user->save();

        $url = config('app.site_url') . '/login/link/' . $token;

        if(is_numeric($event))
        {
            $url .= '?event=' . (int) $event;
        }

        $minutes = self::LIFETIME_MINUTES;

        Helpers::sendMail('emails/login-link', compact('user', 'url', 'code', 'minutes'), function ($message) use ($user)
        {
            $message->to($user->email, $user->name)->subject('Your login link and code for ' . config('app.site_name'));
        });
    }

    private function findByToken($token)
    {
        return User::where('login_token', hash('sha256', $token))
            ->where('login_token_expires_at', '>', Carbon::now())
            ->first();
    }

    private function invalidLink(Request $request)
    {
        $request->session()->flash('error', 'That login link has expired or was already used. Request a new one below.');
        return redirect('/login/link');
    }
}
