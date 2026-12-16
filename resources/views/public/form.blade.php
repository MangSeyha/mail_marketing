@extends('layouts.guest')
@section('title', $audience->form_title ?? 'Subscribe')
@section('width', 'public-card')
@section('content')
<div class="card">
    <div class="card-body" style="padding:28px">
        <h1 style="font-size:22px">{{ $audience->form_title ?? 'Join our newsletter' }}</h1>
        <p class="muted">{{ $audience->form_description ?? 'Get the latest news from '.$audience->name.' in your inbox.' }}</p>

        @if ($errors->any())
            <div class="alert alert-error">{{ $errors->first() }}</div>
        @endif

        <form method="POST" action="{{ route('public.subscribe', $audience->uuid) }}">
            <div class="form-group">
                <label for="email">Email address</label>
                <input id="email" type="email" name="email" value="{{ old('email') }}" required autofocus>
            </div>
            @if ($audience->form_ask_name)
                <div class="form-row">
                    <div class="form-group"><label for="first_name">First name</label><input id="first_name" type="text" name="first_name" value="{{ old('first_name') }}"></div>
                    <div class="form-group"><label for="last_name">Last name</label><input id="last_name" type="text" name="last_name" value="{{ old('last_name') }}"></div>
                </div>
            @endif
            <div style="position:absolute;left:-5000px" aria-hidden="true"><input type="text" name="website_url" tabindex="-1" autocomplete="off"></div>
            <button class="btn btn-primary btn-lg" style="width:100%">{{ $audience->form_button }}</button>
        </form>
        <p class="small muted mt center">You can unsubscribe at any time using the link in every email.</p>
    </div>
</div>
@if ($audience->company)
    <p class="center small muted mt">{{ $audience->footerLine() }}</p>
@endif
@endsection
