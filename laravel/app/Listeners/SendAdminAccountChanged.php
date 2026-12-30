<?php

namespace App\Listeners;

use App\Events\AccountChanged;
use App\Helpers;
use App\Models\User;

class SendAdminAccountChanged
{
    /**
     * Email the admin alert address when a username or email changes, because
     * records kept outside the portal are often matched on them.
     *
     * @param  AccountChanged  $event
     * @return void
     */
    public function handle(AccountChanged $event)
    {
        // Same address as the registration alerts, with the same fallback
        $admin_email = config('mail.admin_alert_email') ?: optional(User::find(1))->email;

        if (!$admin_email)
        {
            return;
        }

        $user = $event->user;
        $old = $event->old;
        $changed_by = $event->changedBy && $event->changedBy->id !== $user->id ? $event->changedBy->name : null;

        $what = implode(' and ', array_map(function($field) { return $field === 'name' ? 'Username' : 'email'; }, array_keys($old)));
        $subject = ucfirst($what) . ' changed: ' . ($old['name'] ?? $user->name) . ' <' . ($old['email'] ?? $user->email) . '>';

        Helpers::sendMail('emails/admin-account-changed', compact('user', 'old', 'changed_by'), function ($message) use ($admin_email, $subject)
        {
            $message->to($admin_email)->subject($subject);
        });
    }
}
