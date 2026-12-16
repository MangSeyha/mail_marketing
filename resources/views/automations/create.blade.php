@extends('layouts.app')
@section('title', 'Create automation')
@section('content')
<div class="crumbs"><a href="{{ route('automations.index') }}">Automations</a> / New</div>
<div class="page-header"><div><h1>Create an automation</h1><p class="sub">Choose who enters the journey and how it starts.</p></div></div>

<form method="POST" action="{{ route('automations.store') }}">
    @csrf
    <div class="card">
        <div class="card-body">
            <div class="form-row">
                <div class="form-group">
                    <label>Name</label>
                    <input type="text" name="name" value="{{ old('name', 'Welcome new subscribers') }}" required>
                </div>
                <div class="form-group">
                    <label>Audience</label>
                    <select name="audience_id" id="audience_id">
                        @foreach ($audiences as $a)
                            <option value="{{ $a->id }}" @selected(old('audience_id') == $a->id)>{{ $a->name }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
            <div class="form-row">
                <div class="form-group">
                    <label>Starts when…</label>
                    <select name="trigger" id="trigger">
                        @foreach ($triggers as $k => $label)
                            <option value="{{ $k }}" @selected(old('trigger', 'subscribed') === $k)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="form-group" data-show-when="#trigger" data-value="tag_added">
                    <label>Tag</label>
                    <select name="trigger_tag_id" id="trigger_tag_id">
                        <option value="">Choose a tag…</option>
                        @foreach ($audiences as $a)
                            @foreach ($a->tags as $t)
                                <option value="{{ $t->id }}" data-audience="{{ $a->id }}" @selected(old('trigger_tag_id') == $t->id)>{{ $t->name }}</option>
                            @endforeach
                        @endforeach
                    </select>
                    <div class="help">Create tags under Audiences → Tags.</div>
                </div>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-header"><h2>Start from a recipe</h2></div>
        <div class="card-body">
            <div class="grid grid-2">
                @foreach ($recipes as $key => $label)
                    <label class="starter"><input type="radio" name="recipe" value="{{ $key }}" @checked(old('recipe', 'welcome') === $key)> {{ $label }}</label>
                @endforeach
            </div>
        </div>
    </div>

    <div class="flex mt">
        <button class="btn btn-primary btn-lg">Create automation →</button>
        <a href="{{ route('automations.index') }}" class="btn btn-ghost">Cancel</a>
    </div>
</form>
@endsection

@push('scripts')
<script>
(function () {
  var aud = document.getElementById('audience_id'), tag = document.getElementById('trigger_tag_id');
  function filter() {
    Array.prototype.forEach.call(tag.options, function (o) {
      if (!o.dataset.audience) return;
      o.hidden = o.dataset.audience !== aud.value;
      if (o.hidden && o.selected) tag.value = '';
    });
  }
  aud.addEventListener('change', filter); filter();
})();
</script>
@endpush
