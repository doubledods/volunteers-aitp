@extends('app')

@section('content')
    <h1>About the Volunteer Portal</h1>
    <hr>

    <p>
        This is where you sign up for volunteer shifts at <a href="https://animeinthepark.com/">Anime in the Park</a> events.
    </p>

    <h2>How to join</h2>

    <ol>
        <li>Apply on our <a href="https://animeinthepark.com/register/volunteer/">volunteer registration page</a>.</li>
        <li>If you're accepted, we'll email you an invite code.</li>
        <li>Use the code to <a href="/register">register an account</a>, then choose an event and pick your shifts.</li>
    </ol>

    <h2>Credits</h2>

    <p>
        The portal is based on <a href="https://github.com/playasoft/laravel-voldb">laravel-voldb</a>, a free and open-source
        volunteer scheduling system started by <a href="https://github.com/itsrachelfish">Rachel Fish</a> in 2015.
    </p>
@endsection
