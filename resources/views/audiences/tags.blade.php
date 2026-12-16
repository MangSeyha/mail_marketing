@extends('layouts.app')
@section('title', 'Tags')
@section('content')
@include('audiences._tabs', ['active' => 'tags', 'title' => 'Tags', 'subtitle' => 'Labels you attach to contacts. Tags can start automations and target campaigns.'])

<div class="grid grid-3">
    <div class="card span-2">
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Tag</th><th class="num">Contacts</th><th>Created</th><th></th></tr></thead>
                <tbody>
                @forelse ($tags as $tag)
                    <tr>
                        <td>
                            <form method="POST" action="{{ route('tags.update', $tag) }}" class="flex">
                                @csrf @method('PUT')
                                <input type="text" name="name" value="{{ $tag->name }}" style="max-width:240px;padding:6px 9px">
                                <button class="btn btn-ghost btn-sm">Rename</button>
                            </form>
                        </td>
                        <td class="num"><a href="{{ route('audiences.contacts.index', [$audience, 'tag' => $tag->id]) }}">{{ number_format($tag->contacts_count) }}</a></td>
                        <td class="muted small nowrap">{{ $tag->created_at?->format('M j, Y') }}</td>
                        <td class="text-right">
                            <form method="POST" action="{{ route('tags.destroy', $tag) }}" data-confirm="Delete tag “{{ $tag->name }}”? Contacts are kept.">
                                @csrf @method('DELETE')
                                <button class="link-btn danger small">Delete</button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="4"><div class="empty">No tags yet.</div></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
    <form method="POST" action="{{ route('audiences.tags.store', $audience) }}" class="card">
        @csrf
        <div class="card-header"><h3>New tag</h3></div>
        <div class="card-body">
            <div class="form-group"><input type="text" name="name" placeholder="e.g. VIP customer" required></div>
            <button class="btn btn-primary">Create tag</button>
        </div>
    </form>
</div>
@endsection
