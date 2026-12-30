<?php

// Expects: $event. Optional: $isPast, for a smaller card without the picture or button.
$isPast = $isPast ?? false;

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

        <p>{{ \App\Helpers::niceDateRange($event->start_date, $event->end_date) }}</p>

        @if(!$isPast)
            <span class="btn btn-primary" aria-hidden="true">View Shifts</span>
        @endif
    </div>
</li>
