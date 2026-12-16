@extends('layouts.app')
@section('title', 'Create campaign')
@section('content')
<div class="crumbs"><a href="{{ route('campaigns.index') }}">Campaigns</a> / New</div>
<div class="page-header"><div><h1>Create an email campaign</h1><p class="sub">Name it, pick who receives it and choose a starting design.</p></div></div>

<form method="POST" action="{{ route('campaigns.store') }}">
    @csrf
    <div class="card">
        <div class="card-body">
            <div class="form-row">
                <div class="form-group">
                    <label>Campaign name <span class="muted">(internal)</span></label>
                    <input type="text" name="name" value="{{ old('name', 'Newsletter – '.now()->format('F Y')) }}" required>
                </div>
                <div class="form-group">
                    <label>Audience</label>
                    <select name="audience_id" required>
                        @foreach ($audiences as $a)
                            <option value="{{ $a->id }}" @selected(old('audience_id', request('audience')) == $a->id)>{{ $a->name }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-header"><h2>Start from</h2></div>
        <div class="card-body">
            <div class="grid grid-4">
                <label class="starter"><input type="radio" name="template_id" value="" checked> <strong>Simple layout</strong><div class="small muted">Heading, text and a button.</div></label>
                @foreach ($templates as $t)
                    <label class="starter"><input type="radio" name="template_id" value="{{ $t->id }}" @checked(old('template_id') == $t->id)> <strong>{{ $t->name }}</strong><div class="small muted">Saved template</div></label>
                @endforeach
            </div>
            @if ($templates->isEmpty())
                <p class="help mt-sm">Tip: run <code>php artisan db:seed</code> to add starter templates (Newsletter, Promotion, Welcome, Announcement).</p>
            @endif
        </div>
    </div>

    <div class="flex mt">
        <button class="btn btn-primary btn-lg">Create campaign →</button>
        <a href="{{ route('campaigns.index') }}" class="btn btn-ghost">Cancel</a>
    </div>
</form>
@endsection
