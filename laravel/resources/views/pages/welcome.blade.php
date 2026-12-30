@extends('app')
@section('width', 'content-narrow')

@section('content')
    @if($state === 'ready')
        <h1>You're in! Let's finish setting up.</h1>
        <hr>

        {!! Form::open() !!}
            @include('partials/form/text',
            [
                'name' => 'display_name',
                'label' => 'What should we call you?',
                'help' => 'This will be your display name and username. Other volunteers see this name on the schedule.',
                'value' => $invite->display_name ?: strtok((string) $invite->full_name, ' '),
                'limit' => 255,
            ])

            @include('partials/form/text',
            [
                'name' => 'full_name',
                'label' => 'Full name',
                'help' => 'Please enter your real name. Only the organizers see this.',
                'value' => $invite->full_name,
                'limit' => 255,
            ])

            <div class="form-group">
                <label class="control-label">Email</label>
                <p class="form-control-static">{{ $invite->email }}</p>
                <span class="help-block">This is how you'll log in. If it's wrong, reply to the email we sent you.</span>
            </div>

            @if($needsPassword)
                @include('partials/form/password', ['name' => 'password', 'label' => 'Choose a password', 'placeholder' => 'At least 8 characters'])
                @include('partials/form/password', ['name' => 'password_confirmation', 'label' => 'Type it again'])
            @endif

            {{-- Phone, emergency contact and birthday. Their helper text is in that file. --}}
            @include('pages/profile/partials/contact-fields', ['values' => $invite])

            <button type="submit" class="btn btn-primary btn-lg btn-block">Finish</button>
        {!! Form::close() !!}

        <hr>
        <p>Already have an account? <a href="/login">Log in instead</a></p>
    @elseif($state === 'expired')
        <h1>This link has expired</h1>
        <hr>
        <p>No problem. We'll email a new one to the address you applied with.</p>

        {!! Form::open(['url' => request()->path() . '/renew']) !!}
            <button type="submit" class="btn btn-primary btn-lg">Email me a new link</button>
        {!! Form::close() !!}
    @elseif($state === 'done')
        <h1>You're already set up</h1>
        <hr>
        <p>Your account is ready. Log in to see your shifts or pick one.</p>
        <p><a href="/login" class="btn btn-primary btn-lg">Log in</a></p>
    @else
        <h1>This link doesn't work</h1>
        <hr>
        <p>Part of the address may be missing. Try the button in your email again.</p>
        <p>
            Still stuck? Reply to that email{!! config('mail.admin_alert_email') ? ' or write to <a href="mailto:' . e(config('mail.admin_alert_email')) . '">' . e(config('mail.admin_alert_email')) . '</a>' : '' !!}, and we'll help you out.
        </p>
    @endif
@endsection
