@extends('layouts.guest')
@section('title', 'Log in')
@section('content')
    <div class="brand"><span class="brand-mark">✦</span><span>teamitcambodia<br><small>Marketing</small></span></div>
    <div class="card">
        <div class="card-body">
            <h1 style="font-size:20px">Welcome back</h1>
            <p class="muted">Log in to manage your audiences and campaigns.</p>

            @if ($errors->any())
                <div class="alert alert-error">{{ $errors->first() }}</div>
            @endif

            <form method="POST" action="{{ route('login') }}">
                @csrf
                <div class="form-group">
                    <label for="email">Email</label>
                    <input id="email" type="email" name="email" value="{{ old('email') }}" required autofocus autocomplete="username">
                </div>
                <div class="form-group">
                    <label for="password">Password</label>
                    <input id="password" type="password" name="password" required autocomplete="current-password">
                </div>
                <div class="form-group">
                    <label class="checkbox"><input type="checkbox" name="remember" value="1"> Keep me logged in</label>
                </div>
                <button class="btn btn-primary btn-lg" style="width:100%">Log in</button>
            </form>
        </div>
    </div>
@endsection
