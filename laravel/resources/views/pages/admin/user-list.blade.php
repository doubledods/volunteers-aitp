
<?php 
    use \App\Helpers;
    $userRoles = \App\Models\Role::get();
?>

@extends('app')
@section('width', 'content-wide')

@section('content')
    <h1>Registered Users </h1>
    <form class="user-list" method="GET" action="/users">
        <div class="col-sm-8 input-group">
            <input type="text" name="search" class=" form-control" placeholder="Search by email or username" value="{{ $_GET['search'] ?? '' }}">

        <div class="input-group-btn">
            <button type="submit" class=" btn btn-primary"><span class="glyphicon glyphicon-search" aria-hidden="true"></span></button>
        </div>
        </div>
        
        <div class="form-group col-sm-3">
            <select name="role" class="form-control filter-user" >
                <option value="">Filter Permissions</option>
                @foreach($userRoles as $role)
                    @if(!empty($_GET['role']) and $_GET['role'] == $role->id)
                        <option selected="true" value="{{ $role->id }}">{{$role->name}}</option>
                    @else
                        <option value="{{ $role->id }}">{{$role->name}}</option>
                    @endif
                @endforeach
            </select>
        </div>

        <div class="col-sm-12 checkbox">
            <label>
                <input type="checkbox" name="no_password" value="1" onchange="this.form.submit()" {{ request('no_password') ? 'checked' : '' }}>
                Only show accounts without a password
            </label>
        </div>
    </form>
    <hr>

    <div class="table-responsive">
        <table class="table table-hover">
            <thead>
                <tr>
                    <th>Username</th>
                    <th>Full Name</th>
                    <th>{{ config('app.display_name_label') }}</th>
                    <th>Email</th>
                    <th>Roles</th>
                    <th>Password</th>
                    <th>Date Registered</th>
                </tr>
            </thead>

            <tbody>
                @foreach($users as $user)
                    <tr>
                        <td><a href="/user/{{ $user->id }}">{{ $user->name }}</a></td>
                        <td>{{ $user->data->full_name ?? '' }}</td>
                        <td>{{ Helpers::displayName($user) }}</td>
                        <td>{{ $user->email }}</td>
                        <td>{{ implode(", ", $user->getRoleNames()) }}</a></td>
                        <td>{{ $user->has_password ? 'Yes' : 'No' }}</td>
                        <td>{{ $user->created_at->format('M j, Y') }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@if($users instanceof \Illuminate\Pagination\LengthAwarePaginator)
{{ $users->appends(request()->input())->links() }}
@endif()
@endsection
