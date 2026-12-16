@extends('layouts.app')
@section('title', 'Email templates')
@section('content')
<div class="page-header">
    <div><h1>Email templates</h1><p class="sub">Reusable designs you can start any campaign or automation email from.</p></div>
    <a href="{{ route('templates.create') }}" class="btn btn-primary">＋ Create template</a>
</div>

@if ($templates->isEmpty())
    <div class="card"><div class="empty">
        <div class="big">▦</div>
        <h3>No templates yet</h3>
        <p>Design one with the drag-and-drop builder, or run <code>php artisan db:seed</code> to add starter templates.</p>
        <a href="{{ route('templates.create') }}" class="btn btn-primary">Create template</a>
    </div></div>
@else
    @php($composer = app(\App\Services\MessageComposer::class))
    <div class="tpl-grid">
        @foreach ($templates as $t)
            <div class="tpl-card">
                <a class="tpl-thumb" href="{{ route('builder.edit', ['template', $t->id]) }}">
                    @if ($t->html)<iframe srcdoc="{{ $composer->preview($t->name, $t->html, null)['html'] }}" loading="lazy" sandbox tabindex="-1"></iframe>@endif
                </a>
                <div class="tpl-meta">
                    <div>
                        <strong>{{ $t->name }}</strong>
                        <div class="small muted">Edited {{ $t->updated_at->diffForHumans() }}</div>
                    </div>
                    <div class="dropdown">
                        <button class="btn btn-ghost btn-sm" data-dropdown>•••</button>
                        <div class="dropdown-menu">
                            <a href="{{ route('builder.edit', ['template', $t->id]) }}">Edit design</a>
                            <form method="POST" action="{{ route('templates.duplicate', $t) }}">@csrf<button>Duplicate</button></form>
                            <form method="POST" action="{{ route('templates.destroy', $t) }}" data-confirm="Delete template “{{ $t->name }}”? Campaigns already using it are not affected.">@csrf @method('DELETE')<button class="danger">Delete</button></form>
                        </div>
                    </div>
                </div>
            </div>
        @endforeach
    </div>
@endif
@endsection
