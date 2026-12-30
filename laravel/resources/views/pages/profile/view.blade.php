<?php

use App\Helpers;

?>

@extends('app')

@section('content')
    <h1>Next Steps</h1>
    <p>Thank you for registering! To sign up for a shift, please visit the home page and choose an event.</p>
    <p><a href="/">Browse upcoming events</a></p>
    <hr>

    <h1>
        Your Profile

        <div class="user-permissions">
            Role:

            <b>{{ implode(", ", Auth::user()->getRoleNames(['format' => 'ucwords'])) }}</b>
        </div>
    </h1>
    <hr>

    <div class="profile">
        <div class="row">
            <div class="col-sm-2 title">Username</div>
            <div class="col-sm-10 value">{{ $user->name }}</div>
        </div>

        <div class="row">
            <div class="col-sm-2 title">Email</div>
            <div class="col-sm-10 value">{{ $user->email }}</div>
        </div>

        <br>
        <a href="/profile/edit" class="btn btn-primary">Edit Profile</a>
        <a href="/profile/password/edit" class="btn btn-primary">{{ $user->has_password ? 'Change Password' : 'Add a Password' }}</a>
        <hr>

        <h3>Additional information</h3>

        <div class="row">
            <div class="col-sm-2 title">Full Name</div>
            <div class="col-sm-10 value">{{ $user->data->full_name ?? 'Not Provided' }}</div>
        </div>

        <div class="row">
            <div class="col-sm-2 title">{{ config('app.display_name_label') }}</div>
            <div class="col-sm-10 value">{{ Helpers::displayName($user, 'Not Provided') }}</div>
        </div>

        <div class="row">
            <div class="col-sm-2 title">Camp</div>
            <div class="col-sm-10 value">{{ $user->data->camp ?? 'Not Provided' }}</div>
        </div>

        <div class="row">
            <div class="col-sm-2 title">Phone</div>
            <div class="col-sm-10 value">{{ $user->data->phone ?? 'Not Provided' }}</div>
        </div>

        <div class="row">
            <div class="col-sm-2 title">Emergency Contact</div>
            <div class="col-sm-10 value">{{ $user->data->emergency_name ?? 'Not Provided' }}</div>
        </div>

        <div class="row">
            <div class="col-sm-2 title">Emergency Phone</div>
            <div class="col-sm-10 value">{{ $user->data->emergency_phone ?? 'Not Provided' }}</div>
        </div>

        <div class="row">
            <div class="col-sm-2 title">Birthday</div>
            <div class="col-sm-10 value">{{ $user->data->birthday ?? 'Not Provided' }}</div>
        </div>

        <br>
        <a href="/profile/data/edit" class="btn btn-primary">Edit Additional Information</a>
    </div>

    <hr>
    <p>
        Are you are a certified EMT or have CPR training? You can upload documents to your profile for administrators to verify.
        When approved, you will automatically be able to sign up for shifts that require training.
    </p>

    @if($user->uploads->count())
        <h2>Uploaded Files</h2>

        <div class="table-responsive">
            <table class="table table-hover">
                <thead>
                    <tr>
                        <th>Name</th>
                        <th>Description</th>
                        <th>File</th>
                        <th>Status</th>
                    </tr>
                </thead>

                <tbody>
                    @foreach($user->uploads as $upload)
                        <tr>
                            <td>{{ $upload->name }}</td>
                            <td>{{ $upload->description }}</td>
                            <td><a href='/upload/{{ $upload->id }}/file' target='_blank'>{{ $upload->file }}</a></td>
                            <td>{{ ucwords($upload->status) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    <a href="/profile/upload" class="btn btn-primary">Upload a File</a>

    <hr>
    <h1>Your Shifts</h1>

    @if(isset($upcoming) && $upcoming->count())
        <h3>Upcoming</h3>
        @include('pages.profile.partials.shifts-table', ['slots' => $upcoming])
    @endif

    @if(isset($past) && $past->count())
        <h3>Past</h3>
        @include('pages.profile.partials.shifts-table', ['slots' => $past])
    @endif

    @if(!isset($upcoming) || (!$upcoming->count() && !$past->count()))
        <p>You haven't signed up for any shifts yet. When you do, they will be listed here.</p>
    @endif
@endsection
