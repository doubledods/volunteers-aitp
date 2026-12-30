<h1>Account details changed</h1>

<p>
    {{ $changed_by ? 'An admin (' . $changed_by . ') changed this account.' : 'A volunteer changed their account.' }}
    If you keep track of volunteers anywhere else, update it there too.
</p>

<ul>
    @if(array_key_exists('email', $old))
        <li>Email: {{ $old['email'] }} &rarr; <b>{{ $user->email }}</b></li>
    @endif
    @if(array_key_exists('name', $old))
        <li>Username: {{ $old['name'] }} &rarr; <b>{{ $user->name }}</b></li>
    @endif
</ul>

@include('emails.partials.volunteer-details', \App\Helpers::volunteerDetails($user))
