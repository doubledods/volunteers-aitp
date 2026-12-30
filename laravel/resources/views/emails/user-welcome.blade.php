<h1>Welcome to the Volunteer Database!</h1>

<p>
    This email is a confirmation of your newly registered account on <a href="{{ config('app.site_url') }} ">{{ config('app.site_name') }}</a>.
</p>

<p>
    In case you forget, your username is: <b>{{ $user->name }}</b>
</p>

@if(\App\Models\Setting::loginLinksEnabled())
    <p>
        To log in without a password, <a href="{{ config('app.site_url') }}/login/link">have a login link and code emailed to you</a>.
    </p>
@endif
