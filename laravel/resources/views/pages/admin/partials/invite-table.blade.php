<div class="table-responsive">
    <table class="table table-hover">
        <thead>
            <tr>
                <th>Name</th>
                <th>Email</th>
                <th>Invited</th>
                <th>{{ $expired ? 'Expired' : 'Expires' }}</th>
                <th></th>
            </tr>
        </thead>
        <tbody>
            @foreach($invites as $invite)
                <tr>
                    <td>{{ $invite->full_name }}</td>
                    <td>{{ $invite->email }}</td>
                    <td>{{ $invite->created_at->format('M j, Y') }}</td>
                    <td>{{ $invite->expires_at->format('M j, Y') }}</td>
                    <td>
                        <form method="POST" action="/invites/{{ $invite->id }}/cancel">
                            {{ csrf_field() }}
                            <button type="submit" class="btn btn-danger btn-sm" onclick="return confirm('Cancel this link? It stops working right away. To invite them again, you\'ll need to send a new one.');">Cancel link</button>
                        </form>
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
