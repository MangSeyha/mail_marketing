@extends('layouts.app')
@section('title', $segment->name)
@section('content')
<div class="crumbs"><a href="{{ route('audiences.index') }}">Audiences</a> / <a href="{{ route('audiences.segments.index', $audience) }}">{{ $audience->name }} segments</a> / {{ $segment->name }}</div>
<div class="page-header">
    <div><h1>{{ $segment->name }}</h1><p class="sub">{{ number_format($contacts->total()) }} contact(s) currently match · match {{ $segment->match }} of {{ count($segment->conditions ?? []) }} condition(s)</p></div>
    <div class="actions">
        <a href="{{ route('segments.edit', $segment) }}" class="btn btn-secondary">Edit rules</a>
        <a href="{{ route('audiences.contacts.export', [$audience, 'segment' => $segment->id]) }}" class="btn btn-secondary">⬇ Export</a>
        <a href="{{ route('campaigns.create') }}" class="btn btn-primary">Send a campaign</a>
    </div>
</div>
<div class="card">
    <div class="table-wrap">
        <table class="table">
            <thead><tr><th>Email</th><th>Name</th><th>Status</th><th>Tags</th><th>Added</th></tr></thead>
            <tbody>
            @forelse ($contacts as $c)
                <tr>
                    <td><a class="title" href="{{ route('contacts.show', $c) }}">{{ $c->email }}</a></td>
                    <td>{{ $c->full_name ?: '—' }}</td>
                    <td>@include('contacts._status', ['status' => $c->status])</td>
                    <td>@foreach ($c->tags->take(4) as $t)<span class="chip">{{ $t->name }}</span>@endforeach</td>
                    <td class="muted small">{{ $c->created_at->format('M j, Y') }}</td>
                </tr>
            @empty
                <tr><td colspan="5"><div class="empty">No contacts match this segment right now.</div></td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    {{ $contacts->links() }}
</div>
@endsection
