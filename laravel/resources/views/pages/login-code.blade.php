@extends('app')
@section('width', 'content-narrow')

@section('content')
    <h1>Enter your code</h1>
    <hr>
    <p>Type the 6-digit code from your email, or click the link in that email instead.</p>

    {!! Form::open() !!}
        <div class="form-group">
            <label class="control-label" for="code-field">6-digit code</label>
            <input type="text" class="form-control" name="code" id="code-field" inputmode="numeric" autocomplete="one-time-code" maxlength="7" required autofocus>
        </div>

        <button type="submit" class="btn btn-primary">Log in</button>
    {!! Form::close() !!}

    <hr>
    <p><a href="/login/link">Send a new code</a></p>
@endsection
