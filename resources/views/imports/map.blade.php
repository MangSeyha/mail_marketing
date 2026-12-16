@extends('layouts.app')
@section('title', 'Match columns')
@section('content')
<div class="crumbs"><a href="{{ route('audiences.show', $audience) }}">{{ $audience->name }}</a> / Import</div>
<div class="page-header"><div><h1>2. Match columns</h1><p class="sub">{{ $import->original_name }} — tell us what each column contains.</p></div></div>

<form method="POST" action="{{ route('imports.start', $import) }}">
    @csrf
    <div class="card">
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Column in your file</th><th>Sample values</th><th style="width:280px">Import as</th></tr></thead>
                <tbody>
                @foreach ($headers as $i => $h)
                    @php($guess = old("mapping.$i", $guesses[$i] ?? ''))
                    <tr>
                        <td class="title">{{ $h !== '' ? $h : 'Column '.($i + 1) }}</td>
                        <td class="small muted">{{ collect($sample)->pluck($i)->filter()->take(3)->implode(' · ') ?: '—' }}</td>
                        <td>
                            <select name="mapping[{{ $i }}]">
                                <option value="">— Don't import —</option>
                                <option value="email" @selected($guess === 'email')>Email address</option>
                                <option value="first_name" @selected($guess === 'first_name')>First name</option>
                                <option value="last_name" @selected($guess === 'last_name')>Last name</option>
                                <option value="phone" @selected($guess === 'phone')>Phone</option>
                                <option value="tags" @selected($guess === 'tags')>Tags (comma separated)</option>
                                @php($customKey = \Illuminate\Support\Str::limit(\Illuminate\Support\Str::snake(preg_replace('/[^A-Za-z0-9 ]/', '', (string) $h)), 40, '') ?: 'column_'.($i + 1))
                                <option value="field:{{ $customKey }}" @selected($guess === 'field:'.$customKey)>Custom field: {{ $customKey }}</option>
                            </select>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </div>

    <div class="card">
        <div class="card-header"><h2>3. Options</h2></div>
        <div class="card-body">
            @if ($tags->isNotEmpty())
                <label>Tag every imported contact with</label>
                <div class="flex wrap mb">
                    @foreach ($tags as $t)
                        <label class="checkbox"><input type="checkbox" name="tag_ids[]" value="{{ $t->id }}"> {{ $t->name }}</label>
                    @endforeach
                </div>
            @endif
            <label class="checkbox"><input type="hidden" name="update_existing" value="0"><input type="checkbox" name="update_existing" value="1" checked> Update contacts that already exist in this audience</label>
            <p class="help">Imported contacts are added as <strong>subscribed</strong>. Existing unsubscribed contacts keep their unsubscribed status.</p>
        </div>
    </div>
    <div class="flex mt">
        <button class="btn btn-primary btn-lg">Start import</button>
        <a href="{{ route('imports.create', $audience) }}" class="btn btn-ghost">Cancel</a>
    </div>
</form>
@endsection
