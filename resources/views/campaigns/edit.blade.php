@extends('layouts.app')
@section('title', 'Edit '.$campaign->name)
@section('content')
<div class="crumbs"><a href="{{ route('campaigns.index') }}">Campaigns</a> / <a href="{{ route('campaigns.show', $campaign) }}">{{ $campaign->name }}</a> / Settings</div>
<div class="page-header"><div><h1>Campaign settings</h1><p class="sub">Recipients, subject line and sender details.</p></div></div>

<form method="POST" action="{{ route('campaigns.update', $campaign) }}" id="campaignForm">
    @csrf @method('PUT')

    <div class="card">
        <div class="card-header"><h2>Name</h2></div>
        <div class="card-body">
            <input type="text" name="name" value="{{ old('name', $campaign->name) }}" required>
        </div>
    </div>

    <div class="card">
        <div class="card-header"><h2>To</h2><span id="recipientCount" class="badge badge-blue no-dot">…</span></div>
        <div class="card-body">
            <div class="form-row">
                <div class="form-group">
                    <label>Audience</label>
                    <select name="audience_id" id="audience_id">
                        @foreach ($audiences as $a)
                            <option value="{{ $a->id }}" @selected(old('audience_id', $campaign->audience_id) == $a->id)>{{ $a->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="form-group">
                    <label>Segment <span class="muted">(optional)</span></label>
                    <select name="segment_id" id="segment_id">
                        <option value="">All subscribed contacts</option>
                        @foreach ($segments as $s)
                            <option value="{{ $s->id }}" data-audience="{{ $s->audience_id }}" @selected(old('segment_id', $campaign->segment_id) == $s->id)>{{ $s->name }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
            <div class="form-group" style="max-width:50%">
                <label>Only contacts with tag <span class="muted">(optional)</span></label>
                <select name="tag_id" id="tag_id">
                    <option value="">Any tag</option>
                    @foreach ($tags as $t)
                        <option value="{{ $t->id }}" data-audience="{{ $t->audience_id }}" @selected(old('tag_id', $campaign->tag_id) == $t->id)>{{ $t->name }}</option>
                    @endforeach
                </select>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-header"><h2>From</h2></div>
        <div class="card-body">
            <div class="form-row">
                <div class="form-group"><label>From name</label><input type="text" name="from_name" value="{{ old('from_name', $campaign->from_name) }}" placeholder="{{ $campaign->audience->from_name }}"></div>
                <div class="form-group"><label>From email</label><input type="email" name="from_email" value="{{ old('from_email', $campaign->from_email) }}" placeholder="{{ $campaign->audience->from_email }}"></div>
            </div>
            <div class="form-group" style="max-width:50%"><label>Reply-to <span class="muted">(optional)</span></label><input type="email" name="reply_to" value="{{ old('reply_to', $campaign->reply_to) }}"></div>
        </div>
    </div>

    <div class="card">
        <div class="card-header"><h2>Subject</h2></div>
        <div class="card-body">
            <div class="form-group">
                <label>Subject line</label>
                <input type="text" name="subject" id="subject" value="{{ old('subject', $campaign->subject) }}" maxlength="190" placeholder="e.g. @{{first_name}}, our biggest sale starts today">
                <div class="help"><span id="subjectLen">0</span> characters · Personalize with <code>@{{first_name}}</code>. Aim for under 60 characters.</div>
            </div>
            <div class="form-group">
                <label>Preview text</label>
                <input type="text" name="preview_text" value="{{ old('preview_text', $campaign->preview_text) }}" maxlength="190" placeholder="The short summary shown after the subject in the inbox">
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-header"><h2>Tracking</h2></div>
        <div class="card-body">
            <label class="checkbox mb-sm"><input type="hidden" name="track_opens" value="0"><input type="checkbox" name="track_opens" value="1" @checked(old('track_opens', $campaign->track_opens))> Track opens</label>
            <label class="checkbox"><input type="hidden" name="track_clicks" value="0"><input type="checkbox" name="track_clicks" value="1" @checked(old('track_clicks', $campaign->track_clicks))> Track clicks</label>
        </div>
    </div>

    <div class="flex mt">
        <button class="btn btn-primary" name="next" value="design">Save & design email →</button>
        <button class="btn btn-secondary" name="next" value="review">Save</button>
        <a href="{{ route('campaigns.show', $campaign) }}" class="btn btn-ghost">Cancel</a>
    </div>
</form>
@endsection

@push('scripts')
<script>
(function () {
  var aud = document.getElementById('audience_id'), seg = document.getElementById('segment_id'), tag = document.getElementById('tag_id');
  var url = {{ \Illuminate\Support\Js::from(route('campaigns.recipients-count', $campaign)) }};
  function filter(select) {
    Array.prototype.forEach.call(select.options, function (o) {
      if (!o.dataset.audience) return;
      var show = o.dataset.audience === aud.value;
      o.hidden = !show;
      if (!show && o.selected) select.value = '';
    });
  }
  function count() {
    var q = new URLSearchParams({ audience_id: aud.value, segment_id: seg.value, tag_id: tag.value });
    fetch(url + '?' + q.toString(), { headers: { Accept: 'application/json' } })
      .then(function (r) { return r.json(); })
      .then(function (d) { document.getElementById('recipientCount').textContent = d.count.toLocaleString() + ' recipients'; });
  }
  [aud, seg, tag].forEach(function (s) { s.addEventListener('change', function () { filter(seg); filter(tag); count(); }); });
  filter(seg); filter(tag); count();
  var subj = document.getElementById('subject');
  function len() { document.getElementById('subjectLen').textContent = subj.value.length; }
  subj.addEventListener('input', len); len();
})();
</script>
@endpush
