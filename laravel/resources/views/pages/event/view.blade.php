@extends('app')
@section('width', 'content-wide')

@section('content')
    {{-- One Sign up button per shift on phones. Admins turn this on from the Settings page --}}
    <?php $simpleMobile = \App\Models\Setting::simpleMobileSignup(); ?>

    <section class="event {{ $simpleMobile ? 'simple-mobile' : '' }}" data-id="{{ $event->id }}">
        <div class="pull-right relative" style="z-index: 1">
            @can('create-event')
                <a href="/event/{{ $event->id }}/clone" class="btn btn-default">Clone Event</a>
            @endcan

            @can('edit-event')
                <a href="/event/{{ $event->id }}/edit" class="btn btn-default">Edit Event</a>
            @endcan

            @can('delete-event')
                <a href="/event/{{ $event->id }}/delete" class="btn btn-danger">Delete Event</a>
            @endcan
        </div>

        <h1 class="relative">
            Viewing Event: {{ $event->name }}

            @if($event->featured)
                <span class="burn glyphicon glyphicon-fire"></span>
            @endif
        </h1>
        <hr>

        @if($event->image)
            <img class="pull-right" src="/files/event/{{ $event->image }}">
        @endif

        <p><b>{{ \App\Helpers::niceDateRange($event->start_date, $event->end_date) }}</b></p>

        @if($event->description)
            <label>Description</label>
            <p>{!! nl2br(e($event->description)) !!}</p>
        @endif

        @can('read-department')
            <a href="/event/{{ $event->id }}/departments" class="btn btn-default">View All Departments</a>
        @endcan

        @can('read-shift')
            <a href="/event/{{ $event->id }}/shifts" class="btn btn-default">View All Shifts</a>
        @endcan

        @can('create-schedule')
            <a href="/event/{{ $event->id }}/schedule/create" class="btn btn-primary">Add a Shift to the Schedule</a>
            <a href="/event/{{$event->id}}/review" class="btn btn-default">Review Shifts</a>
        @endcan

        <div class="clearfix"></div>
        <hr>

        @if($event->departments->count())
            <h2>Available Shifts</h2>

            @if(\Carbon\Carbon::parse($event->end_date)->endOfDay()->isFuture())
                <p class="signup-hint"><b>Tap a time to sign up.</b> If you see a name, that spot is taken.</p>
            @endif

            <form class="form-inline event-filter">
                Filter:

                <div class="form-group">
                    <select class="form-control filter-days">
                        <option value="all">Show All Days</option>

                        @foreach($event->days(true) as $day)
                            <option value="{{ $day->date->format('Y-m-d') }}">{{ $day->date->format('l, M j') }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="form-group">
                    <select class="form-control filter-departments">
                        <option value="all">Show All Departments</option>

                        @foreach($event->departments->sortBy('name') as $department)
                            <option value="{{ $department->id }}">{{ $department->name }}</option>
                        @endforeach
                    </select>
                </div>
            </form>

            <hr>

            <div class="shift-wrap">
                <div class="department-wrap">
                    @foreach($event->departments->sortBy('name') as $department)
                        <?php

                        if($department->slots->whereStrict('start_date', null)->isEmpty())
                            continue;

                        ?>

                        <div class="department" data-id="{{ $department->id }}">
                            <div class="title">
                                <b>{{ $department->name }}</b>

                                @if($department->description)
                                    <span class="description">
                                        <span class="glyphicon glyphicon-question-sign"></span>

                                        <div class="tip hidden">
                                            {!! nl2br(e($department->description)) !!}

                                            <hr>
                                            <a class="btn btn-default">Close</a>
                                        </div>
                                    </span>
                                @endif

                                @can('edit-department')
                                    <span class="edit">
                                        <a href="/department/{{ $department->id }}/edit">
                                            <span class="glyphicon glyphicon-pencil"></span>
                                        </a>
                                    </span>
                                @endcan
                            </div>

                            <ul class="shifts">
                                @foreach($department->schedule as $schedule)
                                    <?php

                                    if($schedule->slots->whereStrict('start_date', null)->isEmpty())
                                        continue;

                                    ?>

                                    <li class="shift row" data-rows="{{ $schedule->volunteers }}">
                                        <div class="title col-sm-2">
                                            <b>{{ $schedule->shift->name }}</b>

                                            @if($schedule->shift->description)
                                                <span class="description">
                                                    <span class="glyphicon glyphicon-question-sign"></span>

                                                    <div class="tip hidden">
                                                        {!! nl2br(e($schedule->shift->description)) !!}

                                                        <hr>
                                                        <a class="btn btn-default">Close</a>
                                                    </div>
                                                </span>
                                            @endif

                                            @can('edit-schedule')
                                                <span class="edit">
                                                    <a href="/schedule/{{ $schedule->id }}/edit">
                                                        <span class="glyphicon glyphicon-pencil"></span>
                                                    </a>
                                                </span>
                                            @endcan
                                        </div>

                                        <div class="slots col-sm-10">
                                            @foreach($schedule->slots->whereStrict('start_date', null) as $slot)
                                                @include('partials/event/slot')
                                            @endforeach
                                        </div>

                                        @if($simpleMobile)
                                            @include('partials/event/simple-slots', ['slots' => $schedule->slots->whereStrict('start_date', null)])
                                        @endif
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    @endforeach
                </div>
            </div>

            <div class="days">
                @foreach($event->days(true) as $day)
                    <div class="day" data-date="{{ $day->date->format('Y-m-d') }}">
                        <div class="heading">
                            <h3>{{ $day->date->format('l, M j') }}</h3>
                            
                        </div>

                        <div class="shift-wrap">
                            @include('partials/event/timegrid')

                            <div class="department-wrap">
                                @foreach($event->departments->sortBy('name') as $department)
                                    <?php

                                    if($department->slots->where('start_date', $day->date->format('Y-m-d'))->isEmpty())
                                        continue;

                                    ?>

                                    <div class="department" data-id="{{ $department->id }}">
                                        <div class="title">
                                            <b>{{ $department->name }}</b>

                                            @if($department->description)
                                                <span class="description">
                                                    <span class="glyphicon glyphicon-question-sign"></span>

                                                    <div class="tip hidden">
                                                        {!! nl2br(e($department->description)) !!}

                                                        <hr>
                                                        <a class="btn btn-default">Close</a>
                                                    </div>
                                                </span>
                                            @endif

                                            @can('edit-department')
                                                <span class="edit">
                                                    <a href="/department/{{ $department->id }}/edit">
                                                        <span class="glyphicon glyphicon-pencil"></span>
                                                    </a>
                                                </span>
                                            @endcan
                                        </div>

                                        <ul class="shifts">
                                            @foreach($department->schedule as $schedule)
                                                <?php

                                                if($schedule->slots->where('start_date', $day->date->format('Y-m-d'))->isEmpty())
                                                    continue;

                                                ?>

                                                <li class="shift row" data-rows="{{ $schedule->volunteers }}">
                                                    <div class="title col-sm-2">
                                                        <b>{{ $schedule->shift->name }}</b>

                                                        @if($schedule->shift->description)
                                                            <span class="description">
                                                                <span class="glyphicon glyphicon-question-sign"></span>

                                                                <div class="tip hidden">
                                                                    {!! nl2br(e($schedule->shift->description)) !!}

                                                                    <hr>
                                                                    <a class="btn btn-default">Close</a>
                                                                </div>
                                                            </span>
                                                        @endif

                                                        @can('edit-schedule')
                                                            <span class="edit">
                                                                <a href="/schedule/{{ $schedule->id }}/edit">
                                                                    <span class="glyphicon glyphicon-pencil"></span>
                                                                </a>
                                                            </span>
                                                        @endcan
                                                    </div>

                                                    <div class="slots col-sm-10">
                                                        @foreach($schedule->slots->where('start_date', $day->date->format('Y-m-d')) as $slot)
                                                            @include('partials/event/slot')
                                                        @endforeach
                                                    </div>

                                                    @if($simpleMobile)
                                                        @include('partials/event/simple-slots', ['slots' => $schedule->slots->where('start_date', $day->date->format('Y-m-d'))])
                                                    @endif
                                                </li>
                                            @endforeach
                                        </ul>
                                    </div>
                                @endforeach
                            </div> <!-- / .department-wrap -->
                        </div> <!-- / .shift-wrap -->
                    </div>
                @endforeach
            </div>

            <hr>

            @can('create-department')
                <a href="/event/{{ $event->id }}/department/create" class="btn btn-default">Create Department</a>
            @endcan

            @can('create-shift')
                <a href="/event/{{ $event->id }}/shift/create" class="btn btn-default">Create Shift</a>
            @endcan
        @endif
    </section>
@endsection
