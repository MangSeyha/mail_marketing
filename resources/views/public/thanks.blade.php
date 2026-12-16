@extends('layouts.guest')
@section('title', 'Thank you')
@section('width', 'public-card')
@section('content')
<div class="card">
    <div class="card-body center" style="padding:36px 28px">
        <div style="font-size:44px">{{ $pending ? '📬' : '🎉' }}</div>
        @if ($pending)
            <h1 style="font-size:22px">Almost done — check your inbox</h1>
            <p class="muted">We've sent you an email. Click the link inside to confirm your subscription to {{ $audience->name }}.</p>
        @elseif (! empty($confirmed))
            <h1 style="font-size:22px">Subscription confirmed</h1>
            <p class="muted">Thanks! You're now subscribed to {{ $audience->name }}.</p>
        @else
            <h1 style="font-size:22px">{{ $audience->form_success_message ?: 'Thanks for subscribing!' }}</h1>
            <p class="muted">You're on the list for {{ $audience->name }}.</p>
        @endif
    </div>
</div>
@endsection
