@extends('layouts.app')
@section('title', $contact->exists ? 'Edit contact' : 'Add contact')
@section('content')
<div class="crumbs"><a href="{{ route('audiences.index') }}">Audiences</a> / <a href="{{ route('audiences.contacts.index', $audience) }}">{{ $audience->name }}</a> / {{ $contact->exists ? $contact->email : 'New contact' }}</div>
<div class="page-header"><div><h1>{{ $contact->exists ? 'Edit contact' : 'Add a contact' }}</h1></div></div>

<form method="POST" action="{{ $contact->exists ? route('contacts.update', $contact) : route('audiences.contacts.store', $audience) }}">
    @csrf
    @if ($contact->exists) @method('PUT') @endif
    <div class="grid grid-3">
        <div class="card span-2">
            <div class="card-body">
                <div class="form-group">
                    <label>Email address</label>
                    <input type="email" name="email" value="{{ old('email', $contact->email) }}" required>
                </div>
                <div class="form-row">
                    <div class="form-group"><label>First name</label><input type="text" name="first_name" value="{{ old('first_name', $contact->first_name) }}"></div>
                    <div class="form-group"><label>Last name</label><input type="text" name="last_name" value="{{ old('last_name', $contact->last_name) }}"></div>
                </div>
                <div class="form-row">
                    <div class="form-group"><label>Phone</label><input type="text" name="phone" value="{{ old('phone', $contact->phone) }}"></div>
                    <div class="form-group">
                        <label>Status</label>
                        <select name="status">
                            @foreach (\App\Models\Contact::STATUSES as $s)
                                <option value="{{ $s }}" @selected(old('status', $contact->status) === $s)>{{ ucfirst($s) }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                @unless ($contact->exists)
                    <div class="alert alert-info small">Only add people who have given you permission to email them.</div>
                @endunless

                <h3 class="mt">Custom fields</h3>
                <p class="help">Use them in emails as <code>@{{field:key}}</code>, e.g. <code>@{{field:company}}</code>.</p>
                <div id="customFields">
                    @foreach (($contact->fields ?? []) + ['' => ''] as $k => $v)
                        <div class="form-row mb-sm">
                            <input type="text" name="custom_fields[key][]" value="{{ $k }}" placeholder="key (e.g. company)">
                            <input type="text" name="custom_fields[value][]" value="{{ $v }}" placeholder="value">
                        </div>
                    @endforeach
                </div>
                <button type="button" class="btn btn-ghost btn-sm" onclick="var r=document.querySelector('#customFields .form-row:last-child').cloneNode(true);r.querySelectorAll('input').forEach(function(i){i.value=''});document.getElementById('customFields').appendChild(r)">＋ Add field</button>
            </div>
        </div>
        <div class="card">
            <div class="card-header"><h3>Tags</h3></div>
            <div class="card-body">
                @php($selected = old('tags', $contact->exists ? $contact->tags->pluck('id')->all() : []))
                @forelse ($tags as $t)
                    <label class="checkbox" style="margin-bottom:6px"><input type="checkbox" name="tags[]" value="{{ $t->id }}" @checked(in_array($t->id, $selected))> {{ $t->name }}</label>
                @empty
                    <p class="muted small">No tags in this audience yet. <a href="{{ route('audiences.tags.index', $audience) }}">Create tags</a></p>
                @endforelse
            </div>
        </div>
    </div>
    <div class="flex mt">
        <button class="btn btn-primary">{{ $contact->exists ? 'Save contact' : 'Add contact' }}</button>
        <a href="{{ $contact->exists ? route('contacts.show', $contact) : route('audiences.contacts.index', $audience) }}" class="btn btn-ghost">Cancel</a>
    </div>
</form>
@endsection
