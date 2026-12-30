<?php

namespace App\Http\Controllers;

use App\Models\Invite;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Http\Request;

// Who has been sent a personal setup link. Routes are limited to admins in routes.php
class InviteController extends Controller
{
    const SET_UP_SHOWN = 200;

    public function index()
    {
        $unused = Invite::whereNull('used_at')->whereNull('replaced_at')->orderBy('expires_at')->get();

        // Someone can also register with the invite code, which retires their link
        $registered = User::with('data')->whereIn('email', $unused->pluck('email'))->get()->keyBy(function($user)
        {
            return Invite::normalizeEmail($user->email);
        });

        $open = $unused->reject(function($invite) use ($registered)
        {
            return $registered->has($invite->email);
        });

        $setUp = Invite::with('user.data')->whereNotNull('used_at')->latest('used_at')->limit(self::SET_UP_SHOWN)->get();
        $setUpCount = Invite::whereNotNull('used_at')->count();

        return view('pages/admin/invites',
        [
            'waiting' => $open->reject->isExpired(),
            'expired' => $open->filter->isExpired(),
            'registered' => $registered,
            'setUp' => $setUp,
            'setUpCount' => $setUpCount,
            'oneTap' => Setting::oneTapSetup(),
        ]);
    }

    public function cancel(Request $request, $id)
    {
        $invite = Invite::find($id);

        // Older links count too: any of them could ask for a new one by email
        $cancelled = $invite ? Invite::where('email', $invite->email)->whereNull('used_at')->delete() : 0;

        if($cancelled)
        {
            $request->session()->flash('success', 'Link cancelled for ' . $invite->email . '. It no longer works.');
        }
        else
        {
            $request->session()->flash('error', 'That link was already used, replaced or cancelled. Nothing was changed.');
        }

        return redirect('/invites');
    }
}
