<div class="crumbs"><a href="{{ route('audiences.index') }}">Audiences</a> / {{ $audience->name }}</div>
<div class="page-header" style="margin-bottom:10px">
    <div>
        <h1>{{ $title ?? $audience->name }}</h1>
        @isset($subtitle)<p class="sub">{{ $subtitle }}</p>@endisset
    </div>
    <div class="actions">
        {{ $actions ?? '' }}
        @if (($active ?? '') !== 'import')
            <a href="{{ route('imports.create', $audience) }}" class="btn btn-secondary">⬆ Import contacts</a>
        @endif
        <a href="{{ route('audiences.contacts.create', $audience) }}" class="btn btn-primary">＋ Add contact</a>
    </div>
</div>
<nav class="tabs">
    <a href="{{ route('audiences.show', $audience) }}" class="{{ ($active ?? '') === 'overview' ? 'active' : '' }}">Overview</a>
    <a href="{{ route('audiences.contacts.index', $audience) }}" class="{{ ($active ?? '') === 'contacts' ? 'active' : '' }}">All contacts</a>
    <a href="{{ route('audiences.segments.index', $audience) }}" class="{{ ($active ?? '') === 'segments' ? 'active' : '' }}">Segments</a>
    <a href="{{ route('audiences.tags.index', $audience) }}" class="{{ ($active ?? '') === 'tags' ? 'active' : '' }}">Tags</a>
    <a href="{{ route('audiences.signup-form', $audience) }}" class="{{ ($active ?? '') === 'form' ? 'active' : '' }}">Signup form</a>
    <a href="{{ route('imports.create', $audience) }}" class="{{ ($active ?? '') === 'import' ? 'active' : '' }}">Import</a>
    <a href="{{ route('audiences.edit', $audience) }}" class="{{ ($active ?? '') === 'settings' ? 'active' : '' }}">Settings</a>
</nav>
