@extends('layouts.app')
@section('title', 'Contacts · '.$audience->name)
@section('content')
@include('audiences._tabs', ['active' => 'contacts', 'title' => 'All contacts', 'subtitle' => number_format($contacts->total()).' contact(s) match your filters'])

<div class="card">
    <div class="card-header">
        <form method="GET" class="filters">
            <input type="search" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Search email or name…">
            <select name="status">
                <option value="">Any status</option>
                @foreach (\App\Models\Contact::STATUSES as $s)
                    <option value="{{ $s }}" @selected(($filters['status'] ?? '') === $s)>{{ ucfirst($s) }}</option>
                @endforeach
            </select>
            <select name="tag">
                <option value="">Any tag</option>
                @foreach ($tags as $t)
                    <option value="{{ $t->id }}" @selected(($filters['tag'] ?? '') == $t->id)>{{ $t->name }}</option>
                @endforeach
            </select>
            @if ($segments->isNotEmpty())
                <select name="segment">
                    <option value="">Any segment</option>
                    @foreach ($segments as $s)
                        <option value="{{ $s->id }}" @selected(($filters['segment'] ?? '') == $s->id)>{{ $s->name }}</option>
                    @endforeach
                </select>
            @endif
            <select name="sort">
                <option value="">Newest first</option>
                <option value="oldest" @selected(($filters['sort'] ?? '') === 'oldest')>Oldest first</option>
                <option value="email" @selected(($filters['sort'] ?? '') === 'email')>Email A–Z</option>
                <option value="name" @selected(($filters['sort'] ?? '') === 'name')>First name A–Z</option>
            </select>
            <button class="btn btn-secondary">Filter</button>
            @if (array_filter($filters))<a href="{{ route('audiences.contacts.index', $audience) }}" class="btn btn-ghost">Clear</a>@endif
        </form>
        <a href="{{ route('audiences.contacts.export', [$audience] + $filters) }}" class="btn btn-secondary btn-sm">⬇ Export CSV</a>
    </div>

    <form method="POST" action="{{ route('audiences.contacts.bulk', $audience) }}" id="bulkForm" data-confirm="Apply this action to the selected contacts?">
        @csrf
        @foreach ($filters as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach
        <div class="bulkbar">
            <strong><span data-selected-count>0</span> selected</strong>
            <select name="action" id="bulkAction">
                <option value="add_tag">Add tag</option>
                <option value="remove_tag">Remove tag</option>
                <option value="enroll">Add to automation</option>
                <option value="subscribe">Mark subscribed</option>
                <option value="unsubscribe">Unsubscribe</option>
                <option value="delete">Delete permanently</option>
            </select>
            <span data-show-when="#bulkAction" data-value="add_tag,remove_tag">
                <select name="tag_id"><option value="">Choose tag…</option>@foreach ($tags as $t)<option value="{{ $t->id }}">{{ $t->name }}</option>@endforeach</select>
                <input type="text" name="new_tag" placeholder="or new tag name" data-show-when="#bulkAction" data-value="add_tag">
            </span>
            <span data-show-when="#bulkAction" data-value="enroll">
                <select name="automation_id">@foreach ($audience->automations()->where('status', 'active')->get() as $a)<option value="{{ $a->id }}">{{ $a->name }}</option>@endforeach</select>
            </span>
            <label class="checkbox small"><input type="checkbox" name="all_matching" value="1"> Apply to all {{ number_format($contacts->total()) }} matching contacts</label>
            <button class="btn btn-primary btn-sm">Apply</button>
        </div>

        <div class="table-wrap">
            <table class="table">
                <thead><tr><th class="check"><input type="checkbox" id="check-all"></th><th>Email</th><th>Name</th><th>Status</th><th>Tags</th><th>Added</th></tr></thead>
                <tbody>
                @forelse ($contacts as $c)
                    <tr>
                        <td class="check"><input type="checkbox" class="row-check" name="ids[]" value="{{ $c->id }}"></td>
                        <td><a class="title" href="{{ route('contacts.show', $c) }}">{{ $c->email }}</a></td>
                        <td>{{ $c->full_name ?: '—' }}</td>
                        <td>@include('contacts._status', ['status' => $c->status])</td>
                        <td>@foreach ($c->tags->take(4) as $t)<span class="chip">{{ $t->name }}</span>@endforeach @if($c->tags->count() > 4)<span class="muted small">+{{ $c->tags->count() - 4 }}</span>@endif</td>
                        <td class="muted small nowrap">{{ $c->created_at->format('M j, Y') }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6"><div class="empty"><div class="big">🔍</div>No contacts found.</div></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </form>
    {{ $contacts->links() }}
</div>
@endsection
