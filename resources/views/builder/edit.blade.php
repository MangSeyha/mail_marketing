<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Design: {{ $title }} · {{ config('marketing.name') }}</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}?v={{ filemtime(public_path('css/app.css')) }}">
</head>
<body class="builder-body">
<div class="builder">
    <header class="builder-top">
        <a href="{{ $backUrl }}" class="btn btn-ghost btn-sm" id="backBtn">← Back</a>
        @if ($type === 'template')
            <input type="text" id="tplName" value="{{ $model->name }}" style="max-width:260px;padding:6px 9px;font-weight:600">
        @else
            <span class="title">{{ $title }}</span>
        @endif
        <span class="save-state" id="saveState">All changes saved</span>
        <span class="grow"></span>
        <button class="btn btn-ghost btn-sm" id="undoBtn" title="Undo (Ctrl+Z)">↶ Undo</button>
        <div class="seg" id="deviceSeg">
            <button class="on" data-device="desktop" title="Desktop">🖥</button>
            <button data-device="mobile" title="Mobile">📱</button>
        </div>
        <div class="dropdown">
            <button class="btn btn-secondary btn-sm" data-dropdown>Templates ▾</button>
            <div class="dropdown-menu" id="tplMenu" style="max-height:320px;overflow:auto"></div>
        </div>
        <button class="btn btn-secondary btn-sm" id="previewBtn">Preview</button>
        <button class="btn btn-secondary btn-sm" id="testBtn">Send test</button>
        <button class="btn btn-primary btn-sm" id="saveBtn">Save</button>
        @if ($type === 'campaign')
            <a href="{{ $backUrl }}" class="btn btn-success btn-sm" id="continueBtn">Save & continue →</a>
        @endif
    </header>

    <div class="builder-main">
        <aside class="builder-palette">
            <div class="palette-title">Content blocks</div>
            <div class="palette-grid" id="palette">
                <div class="palette-item" data-type="heading"><span class="pi">H</span>Heading</div>
                <div class="palette-item" data-type="text"><span class="pi">¶</span>Text</div>
                <div class="palette-item" data-type="image"><span class="pi">🖼</span>Image</div>
                <div class="palette-item" data-type="button"><span class="pi">▭</span>Button</div>
                <div class="palette-item" data-type="columns"><span class="pi">▥</span>2 columns</div>
                <div class="palette-item" data-type="divider"><span class="pi">―</span>Divider</div>
                <div class="palette-item" data-type="spacer"><span class="pi">↕</span>Spacer</div>
                <div class="palette-item" data-type="social"><span class="pi">☍</span>Social links</div>
                <div class="palette-item" data-type="html"><span class="pi">&lt;/&gt;</span>Code</div>
            </div>
            <p class="help mt">Drag a block onto the email, or click to add it at the end.</p>
            <hr>
            <button class="btn btn-secondary btn-sm" id="globalBtn" style="width:100%">🎨 Global styles</button>
            <hr>
            <div class="palette-title">Merge tags</div>
            <div id="mergeTags" class="small"></div>
            <p class="help">Click a tag to insert it where your cursor is in the text.</p>
        </aside>

        <section class="builder-canvas-wrap" id="canvasWrap">
            @if ($hasSubject)
                <div class="builder-subject">
                    <div class="row"><span>Subject</span><input type="text" id="subject" maxlength="190" placeholder="Write a subject line"></div>
                    <div class="row"><span>Preview text</span><input type="text" id="previewText" maxlength="190" placeholder="Shown after the subject in the inbox"></div>
                </div>
            @endif
            <div class="canvas" id="canvas"></div>
            <p class="center small muted mt">Footer with your address, unsubscribe and view-in-browser links is added automatically.</p>
        </section>

        <aside class="builder-props" id="props"></aside>
    </div>
</div>

<div class="modal-backdrop" id="previewModal">
    <div class="modal">
        <div class="modal-head">
            <strong>Preview <span class="muted small">(sample contact: Jane Doe)</span></strong>
            <div class="flex">
                <div class="seg" id="pvSeg"><button class="on" data-w="100%">Desktop</button><button data-w="380px">Mobile</button></div>
                <button class="btn btn-ghost btn-sm" data-close>✕</button>
            </div>
        </div>
        <div class="modal-body" style="background:#e9ecf3;display:flex;justify-content:center"><iframe id="previewFrame" sandbox="allow-same-origin allow-popups"></iframe></div>
    </div>
</div>

<div class="modal-backdrop" id="testModal">
    <div class="modal" style="max-width:460px">
        <div class="modal-head"><strong>Send a test email</strong><button class="btn btn-ghost btn-sm" data-close>✕</button></div>
        <div class="modal-body">
            <div class="form-group">
                <label>Send to</label>
                <input type="text" id="testEmails" placeholder="you@example.com, colleague@example.com">
                <div class="help">Up to 5 addresses, separated by commas. Your latest changes are saved first.</div>
            </div>
            <button class="btn btn-primary" id="sendTestBtn">Send test</button>
        </div>
    </div>
</div>

<div class="toast" id="toast"></div>
<input type="file" id="imgUpload" accept="image/*" hidden>

<script>window.BUILDER = {{ \Illuminate\Support\Js::from($boot) }};</script>
<script src="https://cdn.jsdelivr.net/npm/sortablejs@1.15.2/Sortable.min.js"></script>
<script src="{{ asset('js/app.js') }}?v=1"></script>
<script src="{{ asset('js/builder.js') }}?v={{ filemtime(public_path('js/builder.js')) }}"></script>
</body>
</html>
