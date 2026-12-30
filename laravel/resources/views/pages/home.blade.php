@extends('app')

@section('content')
    <div class="home">
        <div class="home-text">
            {{-- The title and first paragraph are SITE_NAME and SITE_DESCRIPTION in .env --}}
            <h1>{{ config('app.site_name') }}</h1>

            {!! config('app.site_description') !!}

            <p>
                New here? Apply on our <a href="https://animeinthepark.com/register/volunteer/">volunteer registration page</a>.
                If you're accepted, check your email for your invite code, then register an account.
            </p>

            <div class="home-buttons">
                <a class="btn btn-primary btn-lg" href="/login">Login</a>
                <a class="btn btn-success btn-lg" href="/register">Register an Account</a>
            </div>
        </div>

        {{-- Placeholder. Put the real picture in public/img, then change src and alt here.
             Any tall picture works; about 1200 x 1800 looks sharp on all screens. --}}
        <img class="home-picture" src="/img/home-placeholder.svg" alt="" width="600" height="900">
    </div>
@endsection
