<?php

// The phone version of a shift's slots, when "Simplify mobile signup links" is on.
// Instead of one button per spot, each time shows once with the number of spots left.
// Expects: $slots (one schedule's slots for one day)

use App\Helpers;

$user = Auth::user();
$canManage = $user->hasRole('admin') || $user->hasRole('department-lead');

$times = $slots->groupBy(function($slot)
{
    return $slot->start_time . '-' . $slot->end_time;
});

?>

<div class="simple-slots">
    @foreach($times as $group)
        <?php

        $first = $group->first();
        $yours = $group->first(function($slot) use ($user) { return $slot->user && $slot->user->id === $user->id; });
        $taken = $group->filter(function($slot) use ($user) { return $slot->user && $slot->user->id !== $user->id; });
        $open = $group->filter(function($slot) { return is_null($slot->user); });

        // Same rule as slot.blade.php: once the day arrives, only admins and leads can open a shift
        $closed = !$canManage && $first->start_date && \Carbon\Carbon::parse($first->start_date)->isPast();

        if($open->isEmpty())
            $status = 'Full';
        elseif($closed)
            $status = 'Sign-ups closed';
        else
            $status = $open->count() . ($open->count() === 1 ? ' spot left' : ' spots left');

        ?>

        <div class="simple-slot">
            <div class="simple-slot-time">
                <b>{{ $first->start_date ? Helpers::shortTimeRange($first->start_time, $first->end_time) : 'Open for Volunteers' }}</b>
                {{-- Admins and leads can always open a free spot, to add someone else --}}
                <span>@if($canManage && $open->count())<a href="/slot/{{ $open->first()->id }}/view">{{ $status }}</a>@else{{ $status }}@endif</span>
            </div>

            @if($yours)
                <a class="btn btn-default simple-slot-yours" @if(!$closed) href="/slot/{{ $yours->id }}/view" @endif>Your shift</a>
            @elseif($open->count() && !$closed)
                {{-- A random open spot, so people signing up at the same moment rarely get the same one --}}
                <a class="btn btn-primary" href="/slot/{{ $open->random()->id }}/view" aria-label="Sign up for {{ $first->schedule->shift->name }}, {{ Helpers::shortTimeRange($first->start_time, $first->end_time) }}">Sign up</a>
            @endif

            @if($taken->count())
                <p>
                    Taken by:
                    @foreach($taken as $slot)
                        @if($canManage)<a href="/slot/{{ $slot->id }}/view">{{ Helpers::displayName($slot->user) }}</a>@else{{ Helpers::displayName($slot->user) }}@endif{{ $loop->last ? '' : ',' }}
                    @endforeach
                </p>
            @endif
        </div>
    @endforeach
</div>
