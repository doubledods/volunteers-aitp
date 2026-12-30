<?php

use App\Helpers;

$url = "/slot/{$slot->id}/take";

$taken = false;
$self = false;
$other = false;

if(!empty($slot->user))
{
    $taken = true;
    if(Auth::check() && Auth::user()->id == $slot->user->id)
    {
        $self = true;
        $url = "/slot/{$slot->id}/release";
    }
    else
    {
        $other = true;
    }

    if(Auth::check() && (Auth::user()->hasRole('admin') || Auth::user()->hasRole('department-lead')))
    {
        $adminUrl = "/slot/{$slot->id}/adminRelease";
    }
}
else
{
    if(Auth::check() && Auth::user()->hasRole('admin') || Auth::user()->hasRole('department-lead'))
    {
        $adminUrl = "/slot/{$slot->id}/adminAssign";
    }
}

?>

@extends('app')
{{-- Admins and leads get more room for the volunteer search results --}}
@section('width', isset($adminUrl) ? '' : 'content-narrow')

@section('content')
    <p class="slot-back"><a href="/event/{{ $slot->event->id }}">&lsaquo; Back to {{ $slot->event->name }}</a></p>

    <h1 class="slot-title">{{ $slot->schedule->shift->name }}</h1>
    <p class="slot-department">Department: {{ $slot->department->name }}</p>

    {!! Form::open(['url' => $url]) !!}
        {{-- Shifts without a set date have neither --}}
        @if($slot->start_date)
            <p class="slot-when">
                <b>{{ Helpers::niceDate($slot->start_date) }}</b><br>
                {{ Helpers::shortTimeRange($slot->start_time, $slot->end_time) }}
            </p>
        @endif

        @if($slot->schedule->shift->description)
            <p>{!! nl2br(e($slot->schedule->shift->description)) !!}</p>
        @endif

        @if($taken)
            @if($self)
                <p class="slot-yours"><b>You're signed up for this shift.</b></p>

                <p>
                    Can't make it? Release this shift so someone else can take it.
                </p>

                <button type="submit" class="btn btn-danger" onclick="return confirm('Release this shift? Someone else will be able to take it.');">Release Shift</button>
            @else
                <p>
                    Taken by <b>{{ Helpers::displayName($slot->user) }}</b>.
                </p>

                @if(Auth::user()->hasRole('admin') || Auth::user()->hasRole('department-lead'))
                    <div class="profile">
                        <div class="row">
                            <div class="col-sm-2 title">Email</div>
                            <div class="col-sm-10 value">{{ $slot->user->email }}</div>
                        </div>

                        <div class="row">
                            <div class="col-sm-2 title">Full Name</div>
                            <div class="col-sm-10 value">{{ $slot->user->data->full_name ?? 'Not Provided' }}</div>
                        </div>

                        <div class="row">
                            <div class="col-sm-2 title">{{ config('app.display_name_label') }}</div>
                            <div class="col-sm-10 value">{{ Helpers::displayName($slot->user, 'Not Provided') }}</div>
                        </div>

                        <div class="row">
                            <div class="col-sm-2 title">Performance</div>
                            <div class="col-sm-10 value volunteer">
                                <input type="hidden" class="csrf-token" value="{{ csrf_token() }}">
                                <input type="hidden" class="slot-number" value="{{ $slot->id }}">

                                <select class="volunteer-status" data-status="{{ $slot->status }}">
                                    <option value="">Select One</option>
                                    <option value="flaked">Flaked</option>
                                    <option value="late">Late</option>
                                    <option value="ontime">On Time</option>
                                    <option value="excellent">Excellent</option>
                                </select>

                                <span class="buttons">&ensp;
                                    <a class="save-status">Save</a>&ensp;
                                    <a class="cancel-status">Cancel</a>
                                </span>
                            </div>
                        </div>
                    </div>
                @endif
            @endif
        @else
            {{-- If nobody has taken this slot, display more information and the take button --}}

            @if($slot->schedule->password)
                <div>
                    @include('partials/form/text', ['name' => 'password', 'label' => 'This shift requires a password', 'help' => "This shift has been reserved. You must receive a password from the department lead in order to take this shift."])
                </div>
            @else
                <?php

                $groups = [];

                foreach($slot->schedule->getRoles() as $scheduleRole)
                {
                    $groups[] = $scheduleRole->role->name;
                }

                ?>

                {{-- "Volunteer" means anyone, so only mention groups when the shift is restricted --}}
                @if($groups && !in_array('volunteer', $groups))
                    <p>Only for: <b>{{ ucwords(implode(', ', $groups)) }}</b></p>
                @endif
            @endif

            <p>
                Please arrive at least 15 minutes early so the team before you can brief you, and plan to stay for the whole shift.
            </p>

            <button type="submit" class="btn btn-primary btn-lg slot-action">Take Shift</button>
        @endif

        @if($slot->department->description)
            <h2 class="slot-about">About {{ $slot->department->name }}</h2>
            <p>{!! nl2br(e($slot->department->description)) !!}</p>
        @endif

        {{-- Everything below is for admins and leads --}}
        @if((Auth::user()->hasRole('admin') || Auth::user()->hasRole('department-lead')) && $taken && $other)
        <hr>
        <p>
            Are you sure you want to remove this user for this shift?
            By releasing {{ Helpers::displayName($slot->user) }}, their slot will be available for other people to take.
        </p>
        <button formaction="{{ $adminUrl }}" type="submit" class="btn btn-danger">Release Shift</button>
        @endif
        @if((Auth::user()->hasRole('admin') || Auth::user()->hasRole('department-lead')) && !$taken)
            <hr>
            <a class="btn btn-warning add-volunteer">Add Volunteer</a>
            <input type="hidden" class="csrf-token" name="_token" value="{{ csrf_token() }}">
            <div class="row user-search hidden">
                <div class="col-md-11">
                    @include('partials/form/text',
                    [
                        'name' => 'user-search',
                        'label' => 'Search for a user',
                        'placeholder' => 'volunteer@example.com',
                        'help' => 'You can search by user ID, username, or email'
                    ])
                </div>

                <div class="col-md-1 search">
                    <button class="user-search btn btn-primary"><i class="glyphicon glyphicon-search"></i></button>
                </div>
            </div>

            <div class="user-wrap">
                <div class="loading hidden">
                    Loading user data...

                    <div class="spinner"></div>
                </div>

                <div class="users hidden">
                    <h3>Search results</h3>

                    <div class="table-responsive">
                        <table class="table table-hover">
                            <thead>
                                <tr>
                                    <th>ID</th>
                                    <th>User</th>
                                    <th>Real Name</th>
                                    <th>{{ config('app.display_name_label') }}</th>
                                    <th>Email</th>
                                    <th>Assign to Shift?</th>
                                </tr>

                                <tr class="template hidden">
                                    <td><b>{user_id}</b></td>
                                    <td><a href="/user/{user_id}">{username}</a></td>
                                    <td>{full_name}</td>
                                    <td>{burner_name}</td>
                                    <td>{email}</td>
                                    <td>
                                        <input type="radio" name="user" value="{user_id}">

                                    </td>
                                </tr>
                            </thead>

                            <tbody>
                                <tr>
                                    <td><b>1</b></td>
                                    <td><a href="/user/1">username</a></td>
                                    <td>Example User</td>
                                    <td>example@user.com</td>
                                    <td>softburnedbeanie<input type="hidden" name="user-name" value="softburnedbeanie"></td>
                                    <td>
                                        <input type="radio" name="user-report[]" value="1">
                                    </td>
                                </tr>

                                <tr>
                                    <td><b>2</b></td>
                                    <td><a href="/user/2">user2</a></td>
                                    <td>Another User</td>
                                        <td>another@user.com</td>
                                    <td>
                                        <input type="radio" name="user-report[]" value="2">
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <button formaction="{{ $adminUrl }}" class="btn btn-primary" type="submit">Assign User</button>
                </div>
            </div>
        @endif

    {!! Form::close() !!}
@endsection
