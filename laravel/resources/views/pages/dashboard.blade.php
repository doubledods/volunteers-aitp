@extends('app')

@section('content')
    <h1>
        Your Dashboard

        <div class="user-permissions">
            Role:

            <b>{{ implode(", ", Auth::user()->getRoleNames(['format' => 'ucwords'])) }}</b>
        </div>
    </h1>
    <hr>

    <a href="/profile" class="btn btn-default">View Your Profile</a>

    @can('create-event')
        <a href="/event" class="btn btn-default">Create an Event</a>
    @endcan

    @if(count($present))
        <h2>Ongoing Events</h2>

        <ul class="event-cards">
            @foreach($present as $event)
                @include('partials/event/card')
            @endforeach
        </ul>
    @endif

    @if(count($future))
        <h2>Upcoming Events</h2>

        <ul class="event-cards">
            @foreach($future as $event)
                @include('partials/event/card')
            @endforeach
        </ul>
    @endif

    @if(!count($present) && !count($future))
        <p>There are no upcoming events right now.</p>
    @endif

    @if(count($past))
        <h2>Past Events</h2>

        <ul class="event-cards">
            @foreach($past as $event)
                @include('partials/event/card', ['isPast' => true])
            @endforeach
        </ul>
    @endif
@endsection
