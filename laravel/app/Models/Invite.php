<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

// A personal account setup link for one accepted volunteer (one-tap setup)
class Invite extends Model
{
    const LIFETIME_DAYS = 30;

    // Unused invites are deleted this long after they expire
    const KEEP_EXPIRED_DAYS = 30;

    protected $fillable = ['email', 'full_name', 'display_name', 'phone', 'token', 'expires_at'];

    protected $hidden = ['token'];

    protected $casts =
    [
        'expires_at' => 'datetime',
        'replaced_at' => 'datetime',
        'used_at' => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo('App\Models\User');
    }

    public static function normalizeEmail($email)
    {
        return mb_strtolower(trim((string) $email));
    }

    // Invite someone, replacing any unused invite they already have.
    // Returns the invite and its link. The link can't be read back later.
    public static function issue($email, $details)
    {
        self::prune();

        $token = Str::random(64);

        $invite = DB::transaction(function() use ($email, $details, $token)
        {
            // Looked up first, and updated by id: updating by email would lock
            // neighbouring rows, and block other invites being made right now
            $old = self::where('email', $email)->whereNull('used_at')->whereNull('replaced_at')->pluck('id');

            $old->isEmpty() || self::whereIn('id', $old)->whereNull('used_at')->update(
            [
                'replaced_at' => Carbon::now(),
                'full_name' => null,
                'display_name' => null,
                'phone' => null,
            ]);

            return self::create(
            [
                'email' => $email,
                'full_name' => $details['full_name'] ?? null,
                'display_name' => $details['display_name'] ?? null,
                'phone' => $details['phone'] ?? null,
                'token' => hash('sha256', $token),
                'expires_at' => Carbon::now()->addDays(self::LIFETIME_DAYS),
            ]);
        }, 5);

        return [$invite, rtrim(config('app.site_url'), '/') . '/welcome/' . $token];
    }

    public static function findByToken($token)
    {
        return self::where('token', hash('sha256', (string) $token))->first();
    }

    // The account that belongs to an email address, if there is one. An earlier
    // invite also counts, in case they changed their email in the portal since.
    public static function accountFor($email)
    {
        $user = User::where('email', $email)->first();

        if($user)
        {
            return $user;
        }

        $used = self::where('email', $email)->whereNotNull('user_id')->latest('id')->first();

        return $used ? $used->user : null;
    }

    public function isExpired()
    {
        return $this->replaced_at !== null || $this->expires_at->isPast();
    }

    // There's no scheduled task on the server, so this runs whenever someone is invited
    public static function prune()
    {
        self::whereNull('used_at')->where('expires_at', '<', Carbon::now()->subDays(self::KEEP_EXPIRED_DAYS))->delete();
    }
}
