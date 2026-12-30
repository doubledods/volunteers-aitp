<?php

namespace App\Http\Controllers;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

// Routes are limited to admins in routes.php
class SettingsController extends Controller
{
    public function index()
    {
        $loginLinks = Setting::loginLinksEnabled();
        $simpleMobile = Setting::simpleMobileSignup();
        $passwordless = User::where('has_password', false)->count();

        $oneTap = Setting::oneTapSetup();
        $inviteKey = Setting::inviteKeyIsSet();

        return view('pages/admin/settings', compact('loginLinks', 'simpleMobile', 'passwordless', 'oneTap', 'inviteKey'));
    }

    public function update(Request $request)
    {
        $enabled = $request->input('login_links') === '1';

        // Don't let an admin switch off the only way they can log in
        if(!$enabled && !Auth::user()->has_password)
        {
            $request->session()->flash('error', 'Your account has no password. Add one from your profile before turning login links off.');
            return redirect('/settings');
        }

        Setting::setLoginLinks($enabled);

        if(!$enabled)
        {
            // Links already sent must not come back to life if this is turned on again
            User::whereNotNull('login_token')->update(['login_token' => null, 'login_token_expires_at' => null, 'login_code' => null]);
        }

        $request->session()->flash('success', 'Email login links are now ' . ($enabled ? 'on.' : 'off.'));
        return redirect('/settings');
    }

    public function updateMobileSignup(Request $request)
    {
        $enabled = $request->input('simple_mobile_signup') === '1';
        Setting::setSimpleMobileSignup($enabled);

        $request->session()->flash('success', 'Simplified mobile signup links are now ' . ($enabled ? 'on.' : 'off.'));
        return redirect('/settings');
    }

    public function updateOneTapSetup(Request $request)
    {
        $enabled = $request->input('one_tap_setup') === '1';
        Setting::setOneTapSetup($enabled);

        $request->session()->flash('success', 'One-tap account setup is now ' . ($enabled ? 'on.' : 'off.'));
        return redirect('/settings');
    }
}
