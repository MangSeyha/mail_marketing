<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Dashboard') · {{ config('marketing.name') }}</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}?v={{ filemtime(public_path('css/app.css')) }}">
    @stack('head')
</head>
<body>
<div class="app">
    <aside class="sidebar">
        <a href="{{ route('dashboard') }}" class="brand" style="text-decoration:none">
            <span class="brand-mark">✦</span>
            <span>teamitcambodia<br><small>Marketing</small></span>
        </a>
        <nav class="nav">
            <a href="{{ route('dashboard') }}" class="{{ request()->routeIs('dashboard') ? 'active' : '' }}"><span class="ico">⌂</span> Dashboard</a>

            <div class="nav-label">Audience</div>
            <a href="{{ route('audiences.index') }}" class="{{ request()->routeIs('audiences.*', 'contacts.*', 'segments.*', 'imports.*') ? 'active' : '' }}"><span class="ico">👥</span> Audiences</a>

            <div class="nav-label">Create</div>
            <a href="{{ route('campaigns.index') }}" class="{{ request()->routeIs('campaigns.*') ? 'active' : '' }}"><span class="ico">✉</span> Campaigns</a>
            <a href="{{ route('templates.index') }}" class="{{ request()->routeIs('templates.*') ? 'active' : '' }}"><span class="ico">▦</span> Email templates</a>
            <a href="{{ route('automations.index') }}" class="{{ request()->routeIs('automations.*') ? 'active' : '' }}"><span class="ico">⚡</span> Automations</a>

            <div class="nav-label">Analyze</div>
            <a href="{{ route('reports.index') }}" class="{{ request()->routeIs('reports.*') ? 'active' : '' }}"><span class="ico">📈</span> Reports</a>

            <div class="nav-label">Settings</div>
            <a href="{{ route('team.index') }}" class="{{ request()->routeIs('team.*') ? 'active' : '' }}"><span class="ico">👤</span> Team</a>
            <a href="{{ route('account.edit') }}" class="{{ request()->routeIs('account.*') ? 'active' : '' }}"><span class="ico">⚙</span> Account & sending</a>
        </nav>
        <div class="sidebar-foot">
            <div class="who">{{ auth()->user()->name }}</div>
            <form method="POST" action="{{ route('logout') }}">@csrf <button type="submit">Log out</button></form>
        </div>
    </aside>

    <main class="main">
        <div class="content">
            @if (session('status'))
                <div class="alert alert-success">{{ session('status') }}</div>
            @endif
            @if ($errors->any())
                <div class="alert alert-error">
                    @if ($errors->count() === 1)
                        {{ $errors->first() }}
                    @else
                        Please fix the following:
                        <ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
                    @endif
                </div>
            @endif

            @yield('content')
        </div>
    </main>
</div>
<script src="{{ asset('js/app.js') }}?v=1"></script>
@stack('scripts')
</body>
</html>
