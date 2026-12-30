<?php

// Expects: $event. Optional: $isPast, for a smaller card without the picture or button.
$isPast = $isPast ?? false;

$start = \Carbon\Carbon::parse($event->start_date);
$end = \Carbon\Carbon::parse($event->end_date);

// "Sat, Mar 20, 2027" or "Fri, Mar 19 – Sun, Mar 21, 2027"
if($start->isSameDay($end))
{
    $dates = $start->format('D, M j, Y');
}
else
{
    $dates = $start->format($start->year === $end->year ? 'D, M j' : 'D, M j, Y') . ' – ' . $end->format('D, M j, Y');
}

?>

<li class="event-card {{ $isPast ? 'event-card-past' : '' }}">
    @if($event->image && !$isPast)
        <img src="/files/event/{{ $event->image }}" alt="">
    @endif

    <div class="event-card-text">
        <h3>
            {{-- This link covers the whole card --}}
            <a href="/event/{{ $event->id }}">{{ $event->name }}</a>

            @if($event->featured && !$isPast)
                <span class="burn glyphicon glyphicon-fire" title="Featured event"></span>
            @endif
        </h3>

        <p>{{ $dates }}</p>

        @if(!$isPast)
            <span class="btn btn-primary" aria-hidden="true">View Shifts</span>
        @endif
    </div>
</li>
