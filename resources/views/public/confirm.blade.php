@extends('layouts.guest')
@section('title', 'Confirm your subscription')
@section('width', 'public-card')
@section('content')
<div class="card">
    <div class="card-body center" style="padding:36px 28px">
        <div style="font-size:44px">✉️</div>
        <h1 style="font-size:22px">Confirm your subscription</h1>
        <p class="muted">Click the button to confirm {{ $contact->email }} for {{ $audience->name }}.</p>
        <form method="POST" action="{{ route('public.confirm.store', $token) }}" style="margin-top:18px">
            @csrf
            <button type="submit" class="btn btn-primary">Yes, subscribe me</button>
        </form>
    </div>
</div>
@endsection
