<?php

namespace App\Http\Controllers;

// Laravel
use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Auth;
use App\Http\Requests;

// Custom
use App\Http\Requests\UserRequest;
use App\Models\User;
use App\Events\UserRegistered;
use App\Events\ForgotPassword;
use Carbon\Carbon;
use App\Models\Event;
use App\Models\UserRole;

class UserController extends Controller
{
    // Create a new user
    public function create(UserRequest $request)
    {
        // adding secret invite logic
        $expected = config('app.register_invite');
        $given = trim((string) $request->get('invite'));

        if ($expected === null || $expected === '' || !hash_equals($expected, $given)) {
            return redirect('/register')
                ->withInput($request->except('password', 'password_confirmation'))
                ->withErrors(['invite' => 'That invite code is not valid.']);
        }

        // Create user based on post input
        $input = $request->all();
        $input['password'] = bcrypt($input['password']);
        $user = User::create($input);

        // Is this the first user?
        if($user->id == 1)
        {
            UserRole::assign($user, 'admin');
        }
        else
        {
            // Otherwise assign to volunteer role by default
            UserRole::assign($user, 'volunteer');
        }

        $this->auth->loginUsingID($user->id);

        // Send notification emails
        event(new UserRegistered($user));

        $request->session()->flash('success', ['title' => 'Thanks for registering!', 'message' => "Your account has been created, you are now logged in. Before you can sign up for volunteer shifts you'll need to enter your full name. All other fields are optional."]);
        return redirect('/profile/data/edit');
    }

    // Handle a user logging in
    public function login(UserRequest $request)
    {
        // Check if the user entered a username or email address
        $user = User::where('name', $request->get('name'))->orWhere('email', $request->get('name'))->first();

        $credentials = array
        (
            'name' => $user->name,
            'password' => $request->get('password')
        );

        // Check if the username / password are valid
        if($this->auth->attempt($credentials))
        {
            // New session ID on login, so a session ID set before login
            // (session fixation) can't be used to ride the logged-in session
            $request->session()->regenerate();
            $request->session()->flash('success', 'You are now logged in!');

            // Update last login date
            $user = Auth::user();
            $user->login_at = Carbon::now();
            $user->save();
        }

        // Check if an event ID was passed into the URL
        $urlEvent = $request->get('event');

        if(is_numeric($urlEvent))
        {
            $event = Event::find($urlEvent);

            if(!empty($event))
            {
                return redirect('/event/' . $event->id);
            }
        }

        // Check if there's an ongoing or upcoming event to redirect the user to
        $event = Event::ongoingOrUpcoming();

        if(!empty($event))
        {
            return redirect('/event/' . $event->id);
        }

        // Fall back to the main page
        return redirect('/');
    }

    // Log a user out
    public function logout(Request $request)
    {
        // Log out properly: clear the auth state (including any remember-me
        // token), throw away the old session and issue a fresh CSRF token
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        $request->session()->flash('success', 'You are now logged out!');
        return redirect('/');
    }

    public function forgotPassword(Request $request)
    {
        $input = $request->all();

        // Does the input match a registered username or email?
        $user = User::where('name', $input['user'])->orWhere('email', $input['user'])->first();

        if(!$user)
        {
            $request->session()->flash('error', 'No user was found with that information.');
            return back();
        }

        // When was the last reset time?
        if(!is_null($user->reset_time))
        {
            // Don't allow resets more than once per day
            if($user->reset_time->diffInDays(Carbon::now()) < 1)
            {
                $request->session()->flash('error', "Your password has already been reset today.");
                return back();
            }
        }

        // Generate a random reset token
        $user->reset_token = bin2hex(openssl_random_pseudo_bytes(8));

        // Update the reset timestamp
        $user->reset_time = Carbon::now();
        $user->save();

        // Trigger user notification
        event(new ForgotPassword($user));

        $request->session()->flash('success', 'A reset code has been sent to your email.');
        return back();
    }

    public function verifyToken(Request $request, $token)
    {
        $yesterday = date('Y-m-d H:i:s', strtotime("24 hours ago"));

        // Only select matching tokens from the past day
        $user = User::where('reset_token', $token)->where('reset_time', '>=', $yesterday)->first();

        if(!$user)
        {
            $request->session()->flash('error', 'Invalid reset code. It may have expired.');
            return redirect('/forgot');
        }

        return view('pages/forgot', compact('token', 'user'));
    }

    public function changePassword(UserRequest $request, $token)
    {
        $input = $request->all();
        $yesterday = date('Y-m-d H:i:s', strtotime("24 hours ago"));

        // Only select matching tokens from the past day
        $user = User::where('reset_token', $token)->where('reset_time', '>=', $yesterday)->first();

        if(!$user)
        {
            $request->session()->flash('error', 'Invalid reset code. It may have expired.');
            return redirect('/forgot');
        }

        $user->password = bcrypt($input['password']);

        // Reset links are single-use: clear the token once it's been used.
        // Empty string, not null: the column is NOT NULL, and an empty token
        // can never match the /forgot/{token} route.
        // reset_time is kept so the once-a-day reset limit still applies.
        $user->reset_token = '';
        $user->save();

        $request->session()->flash('success', 'Your password has been reset, you may now log in.');
        return redirect('/login');
    }
}
