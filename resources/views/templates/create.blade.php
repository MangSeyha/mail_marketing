@extends('layouts.app')
@section('title', 'Create template')
@section('content')
<div class="crumbs"><a href="{{ route('templates.index') }}">Email templates</a> / New</div>
<div class="page-header"><div><h1>Create a template</h1><p class="sub">Pick a starting layout. You'll customize everything in the builder next.</p></div></div>

<form method="POST" action="{{ route('templates.store') }}">
    @csrf
    <div class="card">
        <div class="card-body">
            <div class="form-group" style="max-width:420px">
                <label>Template name</label>
                <input type="text" name="name" value="{{ old('name') }}" required placeholder="e.g. Monthly newsletter">
            </div>
            <label>Starting layout</label>
            <div class="grid grid-3">
                @foreach ($starters as $key => $s)
                    <label class="starter">
                        <input type="radio" name="starter" value="{{ $key }}" @checked($loop->first)>
                        <strong>{{ $s['name'] }}</strong>
                        <div class="small muted">{{ $s['description'] }}</div>
                    </label>
                @endforeach
            </div>
        </div>
    </div>
    <div class="flex mt">
        <button class="btn btn-primary btn-lg">Open builder →</button>
        <a href="{{ route('templates.index') }}" class="btn btn-ghost">Cancel</a>
    </div>
</form>
@endsection
