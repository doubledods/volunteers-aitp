<?php

use App\Helpers;

?>

@extends('app')
@section('width', 'content-narrow')

@section('content')
    <h1>Additional Profile Information</h1>
    <hr>

    {!! Form::open(['url' => 'profile/edit']) !!}
        <input type="hidden" name="type" value="data">

        @include('partials/form/text',
        [
            'name' => 'full_name',
            'label' => 'Full Name',
            'placeholder' => 'Your real name',
            'help' => "Required. Your full name is used for reporting and ticketing purposes",
            'value' => (is_null($user->data)) ? '' : $user->data->full_name
        ])

        @include('partials/form/text',
        [
            'name' => 'burner_name',
            'label' => config('app.display_name_label'),
            'placeholder' => 'Name you want to go by',
            'help' => "This name will be shown to other users when you sign up for a shift",
            'value' => Helpers::displayName($user)
        ])

        @include('partials/form/text',
        [
            'name' => 'camp',
            'label' => 'Your Camp',
            'placeholder' => 'Camp Creative Name',
            'help' => "Enter your camp name, or the name of your group (optional)",
            'value' => (is_null($user->data)) ? '' : $user->data->camp
        ])

        @include('partials/form/text',
        [
            'name' => 'phone',
            'label' => 'Phone Number',
            'value' => (is_null($user->data)) ? '' : $user->data->phone
        ])

        @include('partials/form/text',
        [
            'name' => 'emergency_name',
            'label' => 'Emergency Contact',
            'value' => (is_null($user->data)) ? '' : $user->data->emergency_name
        ])

        @include('partials/form/text',
        [
            'name' => 'emergency_phone',
            'label' => 'Emergency Phone Number',
            'value' => (is_null($user->data)) ? '' : $user->data->emergency_phone
        ])

        @include('partials/form/date',
        [
            'name' => 'birthday',
            'label' => 'Birthday',
            'placeholder' => 'YYYY-MM-DD',
            'help' => 'This will only be used as a part of the event census',
            'value' => (is_null($user->data)) ? '' : $user->data->birthday
        ])

        <button type="submit" class="btn btn-primary">Save Changes</button>
        <a href="/profile" class="btn btn-default">Cancel</a>
    {!! Form::close() !!}
@endsection
