<?php

namespace App\Http\Middleware;

use App\Models\Setting;
use App\Models\User;
use Closure;
use Illuminate\Support\Facades\RateLimiter;

// Limits password guesses per account. This has to be middleware: the password
// is checked during form validation, before the controller runs.
// Not keyed by IP, because behind the reverse proxy everyone can share one.
// While login links are on, someone locked out this way can still use one.
class ThrottleLogins
{
    const MAX_ATTEMPTS = 10;

    const WINDOW_SECONDS = 900;

    public static function key($identifier)
    {
        $identifier = is_string($identifier) ? trim($identifier) : '';
        $user = User::where('name', $identifier)->orWhere('email', $identifier)->first();

        return 'login:' . ($user ? $user->id : sha1(mb_strtolower($identifier)));
    }

    public function handle($request, Closure $next)
    {
        $key = self::key($request->input('name'));

        if(RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS))
        {
            $links = Setting::loginLinksEnabled();
            $request->session()->flash('error', 'Too many login attempts. Wait 15 minutes' . ($links ? ', or have a login link emailed to you instead.' : ' and try again.'));
            return redirect($links ? '/login/link' : '/login');
        }

        RateLimiter::hit($key, self::WINDOW_SECONDS);

        return $next($request);
    }
}
