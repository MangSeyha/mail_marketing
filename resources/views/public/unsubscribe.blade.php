@extends('layouts.guest')
@section('title', 'Unsubscribe')
@section('width', 'public-card')
@section('content')
<div class="card">
    <div class="card-body center" style="padding:36px 28px">
        @if ($done)
            <div style="font-size:44px">👋</div>
            <h1 style="font-size:22px">You've been unsubscribed</h1>
            <p class="muted"><strong>{{ $contact?->email }}</strong> will no longer receive emails from {{ $contact?->audience->name }}.</p>
            <p class="small muted">Unsubscribed by mistake? Sign up again using the audience's signup form.</p>
            @if ($contact)
                <a href="{{ route('public.form', $contact->audience->uuid) }}" class="btn btn-secondary">Resubscribe</a>
            @endif
        @else
            <div style="font-size:44px">✉️</div>
            <h1 style="font-size:22px">Unsubscribe from {{ $contact?->audience->name }}?</h1>
            <p class="muted">You'll stop receiving emails at <strong>{{ $contact?->email }}</strong>.</p>
            <form method="POST" action="{{ route('public.unsubscribe.store', $message->uuid) }}">
                <button class="btn btn-danger btn-lg">Yes, unsubscribe me</button>
            </form>
        @endif
    </div>
</div>
@endsection
