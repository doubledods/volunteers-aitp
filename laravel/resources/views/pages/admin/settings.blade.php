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

    <hr>

    <h3>Simplify mobile signup links: <b>{{ $simpleMobile ? 'On' : 'Off' }}</b></h3>
    <p>
        When on, phones show each shift once, with the number of spots left and one Sign up button, instead of a button for every spot.
        Computers still show the full schedule.
    </p>

    {!! Form::open(['url' => '/settings/mobile-signup']) !!}
        <input type="hidden" name="simple_mobile_signup" value="{{ $simpleMobile ? '0' : '1' }}">
        <button type="submit" class="btn {{ $simpleMobile ? 'btn-danger' : 'btn-success' }}">
            {{ $simpleMobile ? 'Turn simplified links off' : 'Turn simplified links on' }}
        </button>
    {!! Form::close() !!}

    <hr>

    <h3>One-tap account setup: <b>{{ $oneTap ? 'On' : 'Off' }}</b></h3>
    <p>
        When on, n8n can create a personal setup link for each accepted volunteer. They check their name, tap Finish, and are logged in.
        Links work once, for {{ \App\Models\Invite::LIFETIME_DAYS }} days. While this is off, those links show "not found".
    </p>

    @if(!$inviteKey)
        <p><b>Not ready yet:</b> set INVITE_API_KEY (at least 32 characters) in the site's .env file, so n8n can connect.</p>
    @endif

    @if(!$loginLinks)
        <p>Email login links are off, so the setup page will also ask for a password.</p>
    @endif

    {!! Form::open(['url' => '/settings/one-tap']) !!}
        <input type="hidden" name="one_tap_setup" value="{{ $oneTap ? '0' : '1' }}">
        <button type="submit" class="btn {{ $oneTap ? 'btn-danger' : 'btn-success' }}">
            {{ $oneTap ? 'Turn one-tap setup off' : 'Turn one-tap setup on' }}
        </button>
    {!! Form::close() !!}
@endsection
