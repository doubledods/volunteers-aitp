<?php

// Expects: $upcoming and $past (collections of the user's slots, already in date order)

// Skip shifts whose event, department or schedule was deleted, then group the rest by event
$byEvent = function($slots)
{
    return $slots->filter(function($slot)
    {
        return $slot->schedule && $slot->department && $slot->event;
    })
    ->groupBy(function($slot)
    {
        return $slot->event->id;
    });
};

$upcomingEvents = $byEvent($upcoming);
$pastEvents = $byEvent($past);

?>

@if($upcomingEvents->count())
    <p>Choose a shift to see details or cancel.</p>
    @include('pages.profile.partials.shift-cards', ['events' => $upcomingEvents])
@else
    <p>You don't have any upcoming shifts.</p>
@endif

<p>
    <a href="/" class="btn {{ $upcomingEvents->count() ? 'btn-default' : 'btn-primary' }}">{{ $upcomingEvents->count() ? 'Find more shifts' : 'Find a shift' }}</a>
</p>

@if($pastEvents->count())
    <details class="past-shifts">
        <summary>Past shifts ({{ $pastEvents->flatten(1)->count() }})</summary>
        @include('pages.profile.partials.shift-cards', ['events' => $pastEvents])
    </details>
@endif
