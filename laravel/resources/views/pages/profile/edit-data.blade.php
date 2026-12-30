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

        {{-- Phone, emergency contact and birthday. Their helper text is in that file. --}}
        @include('pages/profile/partials/contact-fields', ['values' => $user->data])

        <button type="submit" class="btn btn-primary">Save Changes</button>
        <a href="/profile" class="btn btn-default">Cancel</a>
    {!! Form::close() !!}
@endsection
