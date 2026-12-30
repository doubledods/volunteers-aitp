<?php

namespace App\Events;

use App\Models\User;
use Illuminate\Queue\SerializesModels;

// Someone's username or email was changed, by them or by an admin
class AccountChanged extends Event
{
    use SerializesModels;

    public $user;

    // The old values of what changed, for example ['email' => 'old@example.org']
    public $old;

    // Who made the change. Null if nobody was logged in.
    public $changedBy;

    public function __construct(User $user, array $old, ?User $changedBy = null)
    {
        $this->user = $user;
        $this->old = $old;
        $this->changedBy = $changedBy;
    }
}
