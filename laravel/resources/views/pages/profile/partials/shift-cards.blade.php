{{-- Expects: $events (lists of slots, one list per event) --}}
@foreach($events as $slots)
    <h3><a href="/event/{{ $slots->first()->event->id }}">{{ $slots->first()->event->name }}</a></h3>

    <ul class="shift-cards">
        @foreach($slots as $slot)
            <?php $date = \Carbon\Carbon::parse($slot->start_date); ?>

            <li>
                <a class="shift-card" href="/slot/{{ $slot->id }}/view">
                    <span class="shift-card-date">
                        <span>{{ $date->format('D') }}</span>
                        <b>{{ $date->format('j') }}</b>
                        <span>{{ $date->format('M') }}</span>
                    </span>

                    <span class="shift-card-text">
                        <b>{{ \App\Helpers::shortTimeRange($slot->start_time, $slot->end_time) }}</b>
                        <span>{{ $slot->schedule->shift->name }}</span>
                        <small>{{ $slot->department->name }}</small>
                    </span>
                </a>
            </li>
        @endforeach
    </ul>
@endforeach
