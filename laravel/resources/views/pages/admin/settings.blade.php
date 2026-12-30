@extends('app')

@section('content')
    <h1>Settings</h1>
    <hr>

    <h3>Email login links: <b>{{ $loginLinks ? 'On' : 'Off' }}</b></h3>
    <p>
        When on, volunteers can log in from a link sent to their email, and choosing a password is optional at registration.
        Check that the site can send email before turning this on.
    </p>

    @if($passwordless)
        <p>
            Accounts without a password: <b>{{ $passwordless }}</b>.
            While login links are off, they need to use "Forgot password" to set one before they can log in again.
        </p>
    @endif

    {!! Form::open() !!}
        <input type="hidden" name="login_links" value="{{ $loginLinks ? '0' : '1' }}">
        <button type="submit" class="btn {{ $loginLinks ? 'btn-danger' : 'btn-success' }}">
            {{ $loginLinks ? 'Turn login links off' : 'Turn login links on' }}
        </button>
    {!! Form::close() !!}
@endsection
