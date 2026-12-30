@extends('app')
@section('width', 'content-narrow')

@section('content')
    <h1>Login to Your Account</h1>
    <hr>

    @if(\App\Models\Setting::loginLinksEnabled())
        <p>
            <a href="/login/link{{ is_numeric(request()->get('event')) ? '?event=' . request()->get('event') : '' }}" class="btn btn-success">Email me a login link</a>
        </p>
        <p>Or log in with your password:</p>
    @endif

    {!! Form::open() !!}
        <input type="hidden" name="event" value="{{ request()->get('event') }}">

        @include('partials/form/text', ['name' => 'name', 'label' => 'Username or Email', 'placeholder' => 'You can use your username or your email address'])
        @include('partials/form/password', ['name' => 'password', 'label' => 'Password', 'placeholder' => 'Your password'])

        <p>
            <a href="/forgot">Forgot password?</a>
        </p>

        <button type="submit" class="btn btn-primary">Submit</button>
    {!! Form::close() !!}
@endsection
