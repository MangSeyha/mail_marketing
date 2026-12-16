@extends('layouts.app')
@section('title', 'Import status')
@section('content')
<div class="crumbs"><a href="{{ route('audiences.show', $audience) }}">{{ $audience->name }}</a> / Import</div>
<div class="page-header">
    <div><h1>Import: {{ $import->original_name }}</h1><p class="sub">Started {{ $import->created_at->diffForHumans() }}</p></div>
    <a href="{{ route('audiences.contacts.index', $audience) }}" class="btn btn-primary">View contacts</a>
</div>

<div class="card">
    <div class="card-body">
        @if (in_array($import->status, ['pending', 'processing']))
            <div class="alert alert-info">Import in progress… This page refreshes automatically. (Make sure a queue worker is running: <code>php artisan queue:work</code>)</div>
            <meta http-equiv="refresh" content="3">
        @elseif ($import->status === 'completed')
            <div class="alert alert-success">Import complete ✅</div>
        @else
            <div class="alert alert-error">Import failed.</div>
        @endif

        <div class="grid grid-4">
            <div class="stat"><div class="label">Rows read</div><div class="value">{{ number_format($import->total) }}</div></div>
            <div class="stat"><div class="label">New contacts</div><div class="value">{{ number_format($import->created_count) }}</div></div>
            <div class="stat"><div class="label">Updated</div><div class="value">{{ number_format($import->updated_count) }}</div></div>
            <div class="stat"><div class="label">Skipped</div><div class="value">{{ number_format($import->skipped_count) }}</div></div>
        </div>

        @if (! empty($import->errors))
            <h3 class="mt">Problems</h3>
            <ul class="small">@foreach ($import->errors as $e)<li>{{ $e }}</li>@endforeach</ul>
        @endif
    </div>
</div>
@endsection
