@extends('app')

@section('content')
    <div class="jumbotron">
        <h1>{{ config('app.site_name') }}</h1>

        {!! config('app.site_description') !!}

        <hr>

        <p>
            <a class="btn btn-primary btn-lg" href="/login" role="button">Login</a>
            <a class="btn btn-success btn-lg" href="/register" role="button">Register an Account</a>
        </p>
    </div>
@endsection
