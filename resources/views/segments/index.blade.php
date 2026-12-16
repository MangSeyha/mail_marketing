@extends('layouts.app')
@section('title', 'Segments')
@section('content')
@include('audiences._tabs', ['active' => 'segments', 'title' => 'Segments', 'subtitle' => 'Dynamic groups of contacts that match rules. They update automatically.'])

<div class="flex between mb">
    <span></span>
    <a href="{{ route('audiences.segments.create', $audience) }}" class="btn btn-primary">＋ New segment</a>
</div>

<div class="card">
    <div class="table-wrap">
        <table class="table">
            <thead><tr><th>Segment</th><th>Rules</th><th class="num">Subscribed contacts</th><th>Updated</th><th></th></tr></thead>
            <tbody>
            @forelse ($segments as $s)
                <tr>
                    <td><a class="title" href="{{ route('segments.show', $s) }}">{{ $s->name }}</a></td>
                    <td class="muted small">Match {{ $s->match }} of {{ count($s->conditions ?? []) }} condition(s)</td>
                    <td class="num"><strong>{{ number_format($s->size) }}</strong></td>
                    <td class="muted small nowrap">{{ $s->updated_at->format('M j, Y') }}</td>
                    <td class="text-right nowrap">
                        <a href="{{ route('segments.edit', $s) }}" class="btn btn-ghost btn-sm">Edit</a>
                        <a href="{{ route('campaigns.create') }}" class="btn btn-secondary btn-sm">Send campaign</a>
                    </td>
                </tr>
            @empty
                <tr><td colspan="5"><div class="empty"><div class="big">🧩</div><h3>No segments yet</h3><p>Example: “Contacts who opened the last campaign and joined in the last 90 days”.</p><a href="{{ route('audiences.segments.create', $audience) }}" class="btn btn-primary">Create a segment</a></div></td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
