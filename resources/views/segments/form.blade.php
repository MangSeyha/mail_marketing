@extends('layouts.app')
@section('title', $segment->exists ? 'Edit segment' : 'New segment')
@section('content')
<div class="crumbs"><a href="{{ route('audiences.index') }}">Audiences</a> / <a href="{{ route('audiences.segments.index', $audience) }}">{{ $audience->name }} segments</a> / {{ $segment->exists ? $segment->name : 'New' }}</div>
<div class="page-header"><div><h1>{{ $segment->exists ? 'Edit segment' : 'Build a segment' }}</h1><p class="sub">Combine conditions to target exactly the right people.</p></div></div>

<form method="POST" action="{{ $segment->exists ? route('segments.update', $segment) : route('audiences.segments.store', $audience) }}" id="segForm">
    @csrf
    @if ($segment->exists) @method('PUT') @endif
    <div class="card">
        <div class="card-body">
            <div class="form-group" style="max-width:420px">
                <label>Segment name</label>
                <input type="text" name="name" value="{{ old('name', $segment->name) }}" required placeholder="e.g. Engaged subscribers">
            </div>
            <div class="flex mb">
                <span>Contacts match</span>
                <select name="match" id="match" style="width:auto">
                    <option value="all" @selected(old('match', $segment->match) === 'all')>all</option>
                    <option value="any" @selected(old('match', $segment->match) === 'any')>any</option>
                </select>
                <span>of the following conditions:</span>
            </div>
            <div id="conditions"></div>
            <button type="button" class="btn btn-ghost btn-sm" id="addCond">＋ Add condition</button>
        </div>
        <div class="card-header" style="border-top:1px solid var(--line);border-bottom:0">
            <div id="count" class="muted">Calculating…</div>
            <div class="flex">
                <a href="{{ $segment->exists ? route('segments.show', $segment) : route('audiences.segments.index', $audience) }}" class="btn btn-ghost">Cancel</a>
                <button class="btn btn-primary">Save segment</button>
            </div>
        </div>
    </div>
</form>

@if ($segment->exists)
    <form method="POST" action="{{ route('segments.destroy', $segment) }}" class="mt" data-confirm="Delete this segment? Contacts are not deleted.">
        @csrf @method('DELETE')
        <button class="link-btn danger">Delete segment</button>
    </form>
@endif
@endsection

@push('scripts')
<script>
(function () {
  var FIELDS = {{ \Illuminate\Support\Js::from($fields) }};
  var OPS = {{ \Illuminate\Support\Js::from($operators) }};
  var TAGS = {{ \Illuminate\Support\Js::from($tags) }};
  var CAMPAIGNS = {{ \Illuminate\Support\Js::from($campaigns) }};
  var initial = {{ \Illuminate\Support\Js::from(old('conditions', $segment->conditions ?? [])) }};
  var box = document.getElementById('conditions');
  var previewUrl = {{ \Illuminate\Support\Js::from(route('audiences.segments.preview', $audience)) }};
  var token = document.querySelector('meta[name=csrf-token]').content;

  function el(tag, attrs, children) {
    var e = document.createElement(tag);
    Object.keys(attrs || {}).forEach(function (k) { if (k === 'text') e.textContent = attrs[k]; else e.setAttribute(k, attrs[k]); });
    (children || []).forEach(function (c) { e.appendChild(c); });
    return e;
  }
  function options(select, map, selected) {
    select.innerHTML = '';
    Object.keys(map).forEach(function (k) {
      var o = el('option', { value: k, text: typeof map[k] === 'string' ? map[k] : map[k].label });
      if (String(k) === String(selected)) o.selected = true;
      select.appendChild(o);
    });
  }

  function row(cond, idx) {
    cond = cond || { field: 'email', operator: 'contains', value: '' };
    var r = el('div', { class: 'flex wrap mb-sm cond' });
    var field = el('select', { name: 'conditions[' + idx + '][field]', style: 'width:auto' });
    options(field, FIELDS, cond.field);
    var key = el('input', { type: 'text', name: 'conditions[' + idx + '][key]', placeholder: 'field key', style: 'width:130px' });
    key.value = cond.key || '';
    var op = el('select', { name: 'conditions[' + idx + '][operator]', style: 'width:auto' });
    var valWrap = el('span', {});
    var del = el('button', { type: 'button', class: 'btn btn-ghost btn-sm', text: '✕' });

    function renderValue() {
      var type = FIELDS[field.value].type;
      key.style.display = type === 'custom' ? '' : 'none';
      var opType = type === 'custom' ? 'text' : type;
      options(op, OPS[opType], cond.operator);
      valWrap.innerHTML = '';
      var name = 'conditions[' + idx + '][value]';
      var v;
      if (type === 'tag') {
        v = el('select', { name: name, style: 'width:auto' });
        var m = {}; TAGS.forEach(function (t) { m[t.id] = t.name; });
        options(v, m, cond.value);
      } else if (type === 'status') {
        v = el('select', { name: name, style: 'width:auto' });
        options(v, { subscribed: 'Subscribed', unsubscribed: 'Unsubscribed', pending: 'Pending', cleaned: 'Cleaned' }, cond.value);
      } else if (type === 'source') {
        v = el('select', { name: name, style: 'width:auto' });
        options(v, { form: 'Signup form', import: 'Import', manual: 'Added manually' }, cond.value);
      } else if (type === 'campaign') {
        v = el('select', { name: name, style: 'width:auto' });
        var c = { any: 'any campaign' }; CAMPAIGNS.forEach(function (x) { c[x.id] = x.name; });
        options(v, c, cond.value || 'any');
      } else if (type === 'date') {
        v = el('input', { name: name, style: 'width:170px' });
        var setType = function () { v.type = (op.value === 'after' || op.value === 'before') ? 'date' : 'number'; v.placeholder = v.type === 'number' ? 'days' : ''; };
        setType(); op.addEventListener('change', setType);
        v.value = cond.value || '';
      } else {
        v = el('input', { type: 'text', name: name, placeholder: 'value', style: 'width:220px' });
        v.value = cond.value || '';
        var toggle = function () { v.style.display = (op.value === 'blank' || op.value === 'not_blank') ? 'none' : ''; };
        toggle(); op.addEventListener('change', toggle);
      }
      valWrap.appendChild(v);
      cond = { field: field.value, operator: op.value, value: '' };
    }

    field.addEventListener('change', function () { cond = { field: field.value }; renderValue(); refresh(); });
    del.addEventListener('click', function () { r.remove(); refresh(); });
    r.appendChild(field); r.appendChild(key); r.appendChild(op); r.appendChild(valWrap); r.appendChild(del);
    renderValue();
    return r;
  }

  var n = 0;
  (initial.length ? initial : [null]).forEach(function (c) { box.appendChild(row(c, n++)); });
  document.getElementById('addCond').addEventListener('click', function () { box.appendChild(row(null, n++)); refresh(); });

  var timer;
  function refresh() {
    clearTimeout(timer);
    timer = setTimeout(function () {
      var fd = new FormData(document.getElementById('segForm'));
      fd.delete('_method');
      fetch(previewUrl, { method: 'POST', headers: { 'X-CSRF-TOKEN': token, 'Accept': 'application/json' }, body: fd })
        .then(function (r) { return r.json(); })
        .then(function (d) { document.getElementById('count').innerHTML = '<strong>' + d.subscribed.toLocaleString() + '</strong> subscribed contacts match (' + d.total.toLocaleString() + ' in total)'; })
        .catch(function () { document.getElementById('count').textContent = ''; });
    }, 350);
  }
  document.getElementById('segForm').addEventListener('input', refresh);
  document.getElementById('segForm').addEventListener('change', refresh);
  refresh();
})();
</script>
@endpush
