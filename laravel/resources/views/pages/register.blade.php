@extends('app')
@section('width', 'content-narrow')

@section('content')
    <h1>Register an Account</h1>
    <hr>

    <?php $loginLinks = \App\Models\Setting::loginLinksEnabled(); ?>

    {!! Form::open() !!}
        @include('partials/form/text', ['name' => 'invite', 'label' => 'Invite code', 'placeholder' => 'Secret activation code', 'help' => 'Check your email invite for this code.', 'autocapitalize' => 'off'])
        @include('partials/form/text', ['name' => 'name', 'label' => 'Username', 'placeholder' => 'Your login name', 'help' => "Just for logging in. You'll choose the name other volunteers see on the next page."])
        @include('partials/form/text', ['name' => 'email', 'label' => 'Email address', 'placeholder' => 'Your email', 'help' => "Required. Use the same email you applied with. We'll send your shift info and login links here."])
        @include('partials/form/password', ['name' => 'password', 'label' => $loginLinks ? 'Password (optional)' : 'Password', 'placeholder' => 'A strong password', 'help' => $loginLinks ? 'Leave both password boxes blank and we will email you a link whenever you want to log in.' : null])
        @include('partials/form/password', ['name' => 'password_confirmation', 'label' => 'Confirm Password', 'placeholder' => 'Type your password again'])

        <button type="submit" class="btn btn-primary">Submit</button>
    {!! Form::close() !!}

    <hr>
    <p>
        Already registered? <a href="/login/">Login Here!</a><br>
        Forgot your password? <a href="/forgot/">Reset it!</a>
    <p>
@endsection
