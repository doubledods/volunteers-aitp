<?php

namespace App\Events;

use App\Events\Event;
use Illuminate\Queue\SerializesModels;

use App\Models\Slot;
use App\Models\User;

class SlotChanged extends Event
{
    use SerializesModels;

    public $slot;
    public $change;

    // The volunteer this change is about, read through volunteer()
    protected $volunteer;

    /**
     * Create a new event instance.
     *
     * @return void
     */
    public function __construct(Slot $slot, $change, ?User $volunteer = null)
    {
        $this->slot = $slot;
        $this->change = $change;
        $this->volunteer = $volunteer;
    }

    /**
     * The volunteer who took or released the slot.
     *
     * @return User|null
     */
    public function volunteer()
    {
        return $this->volunteer;
    }
}
