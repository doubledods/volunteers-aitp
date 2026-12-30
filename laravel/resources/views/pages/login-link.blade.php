@extends('app')
@section('width', 'content-narrow')

@section('content')
    @if(isset($token))
        <h1>Finish logging in</h1>
        <hr>

        {!! Form::open() !!}
            <input type="hidden" name="event" value="{{ $event }}">
            <button type="submit" class="btn btn-primary btn-lg">Log in</button>
        {!! Form::close() !!}
    @else
        <h1>Email me a login link</h1>
        <hr>
        <p>No password needed. We'll email you a link and a 6-digit code. Use whichever is easier.</p>

        {!! Form::open() !!}
            <input type="hidden" name="event" value="{{ request()->get('event') }}">

            @include('partials/form/text', ['name' => 'user', 'label' => 'Username or Email', 'placeholder' => 'Enter your username or your email address'])

            <button type="submit" class="btn btn-primary">Email me</button>
        {!! Form::close() !!}

        <hr>
        <p><a href="/login">Log in with a password instead</a></p>
    @endif
@endsection
