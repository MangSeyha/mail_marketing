@extends('layouts.guest')
@section('title', 'Create account')
@section('content')
    <div class="brand"><span class="brand-mark">✦</span><span>teamitcambodia<br><small>Marketing</small></span></div>
    <div class="card">
        <div class="card-body">
            <h1 style="font-size:20px">{{ $firstUser ? 'Set up your admin account' : 'Create your account' }}</h1>
            @if ($firstUser)
                <p class="muted">This is the first account, so it will be the administrator. After this, new team members are added from the Team page.</p>
            @endif

            @if ($errors->any())
                <div class="alert alert-error"><ul>@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
            @endif

            <form method="POST" action="{{ route('register') }}">
                @csrf
                <div class="form-group">
                    <label for="name">Your name</label>
                    <input id="name" type="text" name="name" value="{{ old('name') }}" required autofocus>
                </div>
                <div class="form-group">
                    <label for="email">Email</label>
                    <input id="email" type="email" name="email" value="{{ old('email') }}" required autocomplete="username">
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label for="password">Password</label>
                        <input id="password" type="password" name="password" required autocomplete="new-password">
                    </div>
                    <div class="form-group">
                        <label for="password_confirmation">Confirm</label>
                        <input id="password_confirmation" type="password" name="password_confirmation" required autocomplete="new-password">
                    </div>
                </div>
                <button class="btn btn-primary btn-lg" style="width:100%">Create account</button>
            </form>
        </div>
    </div>
    @unless ($firstUser)
        <p class="center mt"><a href="{{ route('login') }}">Already have an account? Log in</a></p>
    @endunless
@endsection
