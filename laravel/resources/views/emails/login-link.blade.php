<h1>Log in to {{ config('app.site_name') }}</h1>

<p>
    <a href="{{ $url }}">{{ $url }}</a>
</p>

<p>
    Or type this code on the page where you asked for it:
</p>

<p style="font-size: 28px; letter-spacing: 4px;"><b>{{ $code }}</b></p>

<p>
    The link and code work once (using one cancels the other) and expire in {{ $minutes }} minutes. Your username is <b>{{ $user->name }}</b>.
</p>

<p>
    If you didn't ask for this, you can ignore it. Please don't forward this email or tell anyone the code. Nobody from {{ config('app.site_name') }} will ask you for it.
</p>
