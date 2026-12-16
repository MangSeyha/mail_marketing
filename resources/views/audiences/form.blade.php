@extends('layouts.app')
@section('title', $audience->exists ? 'Audience settings' : 'Create audience')
@section('content')
@if ($audience->exists)
    @include('audiences._tabs', ['active' => 'settings', 'title' => 'Audience settings'])
@else
    <div class="crumbs"><a href="{{ route('audiences.index') }}">Audiences</a> / New</div>
    <div class="page-header"><div><h1>Create audience</h1><p class="sub">These details appear in the From line and footer of every email you send to this audience.</p></div></div>
@endif

<form method="POST" action="{{ $audience->exists ? route('audiences.update', $audience) : route('audiences.store') }}">
    @csrf
    @if ($audience->exists) @method('PUT') @endif

    <div class="card">
        <div class="card-header"><h2>Audience details</h2></div>
        <div class="card-body">
            <div class="form-group">
                <label for="name">Audience name</label>
                <input id="name" type="text" name="name" value="{{ old('name', $audience->name) }}" required placeholder="e.g. Newsletter subscribers">
            </div>
            <div class="form-row">
                <div class="form-group">
                    <label for="from_name">Default from name</label>
                    <input id="from_name" type="text" name="from_name" value="{{ old('from_name', $audience->from_name) }}" required>
                </div>
                <div class="form-group">
                    <label for="from_email">Default from email</label>
                    <input id="from_email" type="email" name="from_email" value="{{ old('from_email', $audience->from_email) }}" required>
                    <div class="help">Use an address on a domain you've verified (SPF/DKIM) with your email provider.</div>
                </div>
            </div>
            <div class="form-group">
                <label for="reply_to">Reply-to email <span class="muted">(optional)</span></label>
                <input id="reply_to" type="email" name="reply_to" value="{{ old('reply_to', $audience->reply_to) }}">
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-header"><h2>Contact information for the footer</h2></div>
        <div class="card-body">
            <p class="muted">Anti-spam laws require a physical address in every marketing email.</p>
            <div class="form-row">
                <div class="form-group">
                    <label for="company">Company / organization</label>
                    <input id="company" type="text" name="company" value="{{ old('company', $audience->company) }}">
                </div>
                <div class="form-group">
                    <label for="address">Address</label>
                    <input id="address" type="text" name="address" value="{{ old('address', $audience->address) }}">
                </div>
            </div>
            <label class="checkbox"><input type="hidden" name="double_opt_in" value="0"><input type="checkbox" name="double_opt_in" value="1" @checked(old('double_opt_in', $audience->double_opt_in))> Require double opt-in for signup-form subscribers (they confirm by email first)</label>
        </div>
    </div>

    <div class="flex mt">
        <button class="btn btn-primary">{{ $audience->exists ? 'Save settings' : 'Create audience' }}</button>
        <a href="{{ $audience->exists ? route('audiences.show', $audience) : route('audiences.index') }}" class="btn btn-ghost">Cancel</a>
    </div>
</form>

@if ($audience->exists)
    <div class="card mt" style="border-color:#fecaca">
        <div class="card-header"><h2 style="color:var(--red)">Delete audience</h2></div>
        <div class="card-body">
            <p>This permanently deletes the audience, all {{ number_format($audience->contacts()->count()) }} contacts, its tags, segments, campaigns and automations. This cannot be undone.</p>
            <form method="POST" action="{{ route('audiences.destroy', $audience) }}" class="flex wrap" data-confirm="Delete this audience and everything in it permanently?">
                @csrf @method('DELETE')
                <input type="text" name="confirm" placeholder="Type “{{ $audience->name }}” to confirm" style="max-width:320px">
                <button class="btn btn-danger">Delete audience</button>
            </form>
        </div>
    </div>
@endif
@endsection
