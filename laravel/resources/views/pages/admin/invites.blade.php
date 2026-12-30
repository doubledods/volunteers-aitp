@extends('app')

@section('content')
    <h1>Invites</h1>
    <p>
        Volunteers who were sent a personal setup link. People who already had an account when you invited them
        get the login page instead, so they aren't listed here.
    </p>

    @if(!$oneTap)
        <div class="alert alert-warning">
            One-tap account setup is off, so none of these links work right now. Turn it on in <a href="/settings">Settings</a>.
        </div>
    @endif

    <h3>Waiting ({{ $waiting->count() }})</h3>
    @if($waiting->count())
        <p class="help-block">They have a working link, but haven't finished yet. If you change your mind about someone, cancel their link.</p>
        @include('pages.admin.partials.invite-table', ['invites' => $waiting, 'expired' => false])
    @else
        <p class="text-muted">Nobody.</p>
    @endif

    <h3>Expired ({{ $expired->count() }})</h3>
    @if($expired->count())
        <p class="help-block">
            They can still email themselves a new link from the old one, unless you cancel it.
            Expired links are deleted after {{ \App\Models\Invite::KEEP_EXPIRED_DAYS }} days.
        </p>
        @include('pages.admin.partials.invite-table', ['invites' => $expired, 'expired' => true])
    @else
        <p class="text-muted">Nobody.</p>
    @endif

    @if($registered->count())
        <h3>Registered another way ({{ $registered->count() }})</h3>
        <p class="help-block">They made an account without using their link, so the link no longer works.</p>
        <ul>
            @foreach($registered as $user)
                <li><a href="/user/{{ $user->id }}">{{ optional($user->data)->full_name ?: $user->name }}</a>, {{ $user->email }}</li>
            @endforeach
        </ul>
    @endif

    <h3>Set up ({{ $setUpCount }})</h3>
    @if($setUp->count())
        @if($setUpCount > $setUp->count())
            <p class="help-block">Showing the latest {{ $setUp->count() }}.</p>
        @endif

        <div class="table-responsive">
            <table class="table table-hover">
                <thead>
                    <tr>
                        <th>Name</th>
                        <th>Username</th>
                        <th>Email</th>
                        <th>Set up</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($setUp as $invite)
                        <tr>
                            @if($invite->user)
                                <td><a href="/user/{{ $invite->user->id }}">{{ optional($invite->user->data)->full_name ?: $invite->user->name }}</a></td>
                                <td>{{ $invite->user->name }}</td>
                                <td>{{ $invite->user->email }}</td>
                            @else
                                <td class="text-muted" colspan="2">Account deleted since</td>
                                <td>{{ $invite->email }}</td>
                            @endif
                            <td>{{ $invite->used_at->format('M j, Y') }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @else
        <p class="text-muted">Nobody yet.</p>
    @endif
@endsection
