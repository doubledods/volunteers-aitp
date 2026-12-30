<?php

$user = Auth::user();
$isAdmin = $user && $user->hasRole('admin');
$isLead = $user && $user->hasRole('department-lead');

// Marks the link for the page you're on. Styled by the aria-current attribute.
$current = function(...$paths)
{
    return request()->is(...$paths) ? 'aria-current="page"' : '';
};

$adminLinks =
[
    'users' => 'Users',
    'uploads' => 'Uploads',
    'roles' => 'Roles',
    'approvals' => 'Approvals',
    'invites' => 'Invites',
    'settings' => 'Settings',
];

?>

<header class="site-header">
    <a class="site-brand" href="/">
        <img src="/img/aitp-logo-square.png" alt="AITP" width="36" height="36">
        <span>Volunteer Portal</span>
    </a>

    <button type="button" class="site-menu-toggle" aria-expanded="false" aria-controls="site-menu">
        <span class="sr-only">Menu</span>
        <span class="site-menu-icon" aria-hidden="true"></span>
    </button>

    <nav class="site-menu" id="site-menu" aria-label="Main">
        <ul class="site-links">
            <li><a href="/about" {!! $current('about') !!}>About</a></li>

            @if($user)
                <li><a href="/profile/shifts" {!! $current('profile/shifts') !!}>Your Shifts</a></li>
            @endif

            @if($isAdmin)
                <li><a href="/event" {!! $current('event') !!}>New Event</a></li>
            @endif

            @if($isAdmin || $isLead)
                <li><a href="/reports" {!! $current('reports') !!}>Reports</a></li>
            @endif

            @if($isAdmin)
                {{-- On small screens the label shows and the links are listed under it. On wide screens the button opens them. --}}
                <li class="site-dropdown">
                    <span class="site-dropdown-label">Admin</span>
                    <button type="button" class="site-dropdown-toggle {{ request()->is('users', 'user/*', 'uploads', 'roles', 'approvals', 'invites', 'settings') ? 'is-current' : '' }}" aria-expanded="false" aria-controls="admin-links">
                        <span>Admin</span>
                    </button>

                    <ul id="admin-links">
                        @foreach($adminLinks as $path => $title)
                            <li><a href="/{{ $path }}" {!! $path == 'users' ? $current('users', 'user/*') : $current($path) !!}>{{ $title }}</a></li>
                        @endforeach
                    </ul>
                </li>
            @endif
        </ul>

        <ul class="site-links site-account">
            @if($user)
                <li class="site-dropdown">
                    <span class="site-dropdown-label">{{ $user->name }}</span>
                    <button type="button" class="site-dropdown-toggle {{ request()->is('profile', 'profile/edit', 'profile/*/edit', 'profile/upload') ? 'is-current' : '' }}" aria-expanded="false" aria-controls="account-links" title="{{ $user->name }}">
                        <span>{{ $user->name }}</span>
                    </button>

                    <ul id="account-links">
                        <li><a href="/profile" {!! $current('profile', 'profile/edit', 'profile/*/edit', 'profile/upload') !!}>Profile</a></li>
                        <li><a href="/logout">Logout</a></li>
                    </ul>
                </li>
            @else
                <li><a href="/login" {!! $current('login', 'login/*') !!}>Login</a></li>
                <li><a href="/register" {!! $current('register') !!}>Register</a></li>
            @endif
        </ul>
    </nav>
</header>
