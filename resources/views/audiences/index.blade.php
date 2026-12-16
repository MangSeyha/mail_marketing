@extends('layouts.app')
@section('title', 'Audiences')
@section('content')
<div class="page-header">
    <div>
        <h1>Audiences</h1>
        <p class="sub">An audience is a list of contacts with its own sender details, tags, segments and signup form.</p>
    </div>
    <a href="{{ route('audiences.create') }}" class="btn btn-primary">＋ Create audience</a>
</div>

<div class="card">
    @if ($audiences->isEmpty())
        <div class="empty">
            <div class="big">👥</div>
            <h3>No audiences yet</h3>
            <p>Create your first audience to start collecting contacts.</p>
            <a href="{{ route('audiences.create') }}" class="btn btn-primary">Create audience</a>
        </div>
    @else
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Name</th><th class="num">Subscribed</th><th class="num">Unsubscribed</th><th class="num">Total contacts</th><th class="num">Campaigns</th><th>Created</th><th></th></tr></thead>
                <tbody>
                @foreach ($audiences as $a)
                    <tr>
                        <td><a class="title" href="{{ route('audiences.show', $a) }}">{{ $a->name }}</a><div class="meta">From {{ $a->from_name }} &lt;{{ $a->from_email }}&gt;</div></td>
                        <td class="num"><strong>{{ number_format($a->subscribed_count) }}</strong></td>
                        <td class="num">{{ number_format($a->unsubscribed_count) }}</td>
                        <td class="num">{{ number_format($a->contacts_count) }}</td>
                        <td class="num">{{ $a->campaigns_count }}</td>
                        <td class="nowrap muted">{{ $a->created_at->format('M j, Y') }}</td>
                        <td class="text-right"><a href="{{ route('audiences.contacts.index', $a) }}" class="btn btn-secondary btn-sm">View contacts</a></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
@endsection
