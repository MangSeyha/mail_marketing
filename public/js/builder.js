/* teamitcambodia_Marketing — drag-and-drop email builder */
(function () {
  'use strict';

  var B = window.BUILDER;
  var token = document.querySelector('meta[name=csrf-token]').content;
  var design = B.design;
  var selectedId = null;
  var dirty = false;
  var saving = false;
  var history = [];
  var lastEditable = null;
  var saveTimer = null;

  var canvas = document.getElementById('canvas');
  var props = document.getElementById('props');
  var saveState = document.getElementById('saveState');

  var DEFAULTS = {
    heading: { text: 'Your heading', level: 2, align: 'left', color: '' },
    text: { html: '<p>Write something great. Select text to make it <strong>bold</strong> or add a link.</p>', align: 'left' },
    button: { text: 'Click here', url: 'https://', background: '#2447d6', color: '#ffffff', align: 'left', radius: 6 },
    image: { src: '', alt: '', url: '', width: 100, align: 'center', radius: 0 },
    divider: { color: '#e5e7eb', thickness: 1 },
    spacer: { height: 24 },
    columns: { left_html: '<p>Left column text.</p>', right_html: '<p>Right column text.</p>' },
    social: { align: 'center', links: { website: 'https://', facebook: '', instagram: '', x: '', linkedin: '', youtube: '', tiktok: '', telegram: '' } },
    html: { html: '<p style="text-align:center">Custom HTML</p>' }
  };
  var LABELS = { heading: 'Heading', text: 'Text', button: 'Button', image: 'Image', divider: 'Divider', spacer: 'Spacer', columns: '2 columns', social: 'Social links', html: 'Code' };
  var SOCIAL = { website: 'Website', facebook: 'Facebook', instagram: 'Instagram', x: 'X', linkedin: 'LinkedIn', youtube: 'YouTube', tiktok: 'TikTok', telegram: 'Telegram' };
  var SOCIAL_COLORS = { website: '#032ea1', facebook: '#1877f2', instagram: '#e4405f', x: '#000000', linkedin: '#0a66c2', youtube: '#ff0000', tiktok: '#000000', telegram: '#229ed9' };
  // Images on localhost / private addresses can't be loaded by email recipients.
  function isPrivateUrl(u) { return /^https?:\/\/(localhost|127\.|0\.0\.0\.0|\[?::1\]?|10\.|192\.168\.|172\.(1[6-9]|2\d|3[01])\.|[^\/]*\.local\b|[^\/]*\.test\b)/i.test(String(u || '').trim()); }
  var PRIVATE_IMG_MSG = 'This image is on your own computer (localhost), so recipients will NOT see it. Upload it again after setting up public image hosting, or paste a public https:// image URL.';
  var FONTS = {
    'Khmer UI, Noto Sans Khmer, Khmer Sangam MN, Arial, sans-serif': 'Khmer (Khmer UI / Noto Sans Khmer)',
    'Kantumruy Pro, Khmer UI, Noto Sans Khmer, Arial, sans-serif': 'Khmer (Kantumruy Pro)',
    // Khmer OS fonts: shown if installed on the reader's device, otherwise the next font in the list.
    'Khmer OS Siemreap, Siemreap, Khmer UI, Noto Sans Khmer, Arial, sans-serif': 'Khmer OS Siemreap',
    'Khmer OS Siemreap-Kh Auto, Khmer OS Siemreap, Siemreap, Khmer UI, Noto Sans Khmer, Arial, sans-serif': 'Khmer OS Siemreap-Kh Auto',
    'Khmer OS Battambang, Battambang, Khmer UI, Noto Sans Khmer, Arial, sans-serif': 'Khmer OS Battambang',
    'Khmer OS Battambang-Kh Auto, Khmer OS Battambang, Battambang, Khmer UI, Noto Sans Khmer, Arial, sans-serif': 'Khmer OS Battambang-Kh Auto',
    'Khmer OS Muol Light, Moul, Khmer UI, Noto Sans Khmer, Arial, sans-serif': 'Khmer OS Muol Light (titles)',
    'Arial, Helvetica, sans-serif': 'Arial',
    'Helvetica, Arial, sans-serif': 'Helvetica',
    'Georgia, Times New Roman, serif': 'Georgia',
    'Verdana, Geneva, sans-serif': 'Verdana',
    'Trebuchet MS, Helvetica, sans-serif': 'Trebuchet',
    'Tahoma, Verdana, sans-serif': 'Tahoma',
    'Courier New, Courier, monospace': 'Courier'
  };

  // ---------- helpers ----------
  function uid() { return 'b' + Math.random().toString(36).slice(2, 9); }
  function clone(o) { return JSON.parse(JSON.stringify(o)); }
  function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function h(tag, attrs, html) {
    var e = document.createElement(tag);
    for (var k in (attrs || {})) {
      if (k === 'class') e.className = attrs[k];
      else if (k.indexOf('on') === 0 && typeof attrs[k] === 'function') e.addEventListener(k.slice(2), attrs[k]);
      else if (attrs[k] !== null && attrs[k] !== undefined && attrs[k] !== false) e.setAttribute(k, attrs[k]);
    }
    if (html !== undefined) e.innerHTML = html;
    return e;
  }
  function find(id) { for (var i = 0; i < design.blocks.length; i++) if (design.blocks[i].id === id) return design.blocks[i]; return null; }
  function indexOf(id) { for (var i = 0; i < design.blocks.length; i++) if (design.blocks[i].id === id) return i; return -1; }
  function toast(msg) {
    var t = document.getElementById('toast');
    t.textContent = msg; t.classList.add('show');
    clearTimeout(t._h); t._h = setTimeout(function () { t.classList.remove('show'); }, 2600);
  }
  // Parses HTML in an inert document (nothing runs), then removes active content before it
  // is put on the canvas. The server sanitizes again on save; this protects the editor itself.
  var BANNED_TAGS = /^(script|iframe|frame|frameset|object|embed|applet|form|input|button|textarea|select|base|meta|link|svg|math|template|noscript|portal|style)$/i;
  function stripUnsafe(html) {
    var doc = new DOMParser().parseFromString('<body>' + String(html || '') + '</body>', 'text/html');
    Array.prototype.slice.call(doc.body.querySelectorAll('*')).forEach(function (el) {
      if (BANNED_TAGS.test(el.tagName)) { el.remove(); return; }
      Array.prototype.slice.call(el.attributes).forEach(function (a) {
        var n = a.name.toLowerCase(), v = a.value.replace(/[\x00-\x20]+/g, '');
        if (n.indexOf('on') === 0 || n === 'srcdoc' || n === 'formaction' || n === 'srcset') el.removeAttribute(a.name);
        else if (/^(href|src|background|action|poster|xlink:href)$/.test(n) && /^(javascript|vbscript|data|file):/i.test(v) && !/^data:image\/(png|gif|jpe?g|webp);/i.test(v)) el.setAttribute(a.name, '#');
        else if (n === 'style' && /expression\s*\(|javascript:|behavior\s*:|-moz-binding/i.test(a.value)) el.removeAttribute(a.name);
      });
    });
    return doc.body.innerHTML;
  }
  function num(v, def, min, max) { v = parseInt(v, 10); if (isNaN(v)) v = def; return Math.max(min, Math.min(max, v)); }
  function color(v, def) { return /^#[0-9a-f]{3,8}$/i.test(String(v || '')) ? v : def; }
  function alignOf(v) { return ['left', 'center', 'right'].indexOf(v) >= 0 ? v : 'left'; }
  function snapshot() {
    history.push(JSON.stringify(design));
    if (history.length > 40) history.shift();
  }
  function markDirty() {
    dirty = true;
    saveState.textContent = 'Unsaved changes';
    clearTimeout(saveTimer);
    saveTimer = setTimeout(function () { save(false); }, 4000);
  }

  // ---------- canvas ----------
  function applyCanvasStyle() {
    var s = design.settings;
    canvas.style.maxWidth = (s.width || 600) + 'px';
    canvas.style.background = s.content_background;
    canvas.style.color = s.text_color;
    canvas.style.fontFamily = s.font;
    canvas.style.fontSize = '16px';
    canvas.style.lineHeight = '1.6';
    document.getElementById('canvasWrap').style.background = s.background;
    var st = document.getElementById('canvasLinkStyle') || document.head.appendChild(h('style', { id: 'canvasLinkStyle' }));
    st.textContent = '#canvas a{color:' + color(s.link_color, '#4f46e5') + '}';
  }

  function blockInner(b) {
    var align = 'text-align:' + alignOf(b.align) + ';';
    switch (b.type) {
      case 'heading':
        var size = { 1: 30, 2: 24, 3: 19 }[b.level] || 24;
        return '<div contenteditable="true" data-field="text" data-plain="1" style="' + align + 'font-size:' + size + 'px;font-weight:700;line-height:1.5;color:' + color(b.color, color(design.settings.text_color, '#111827')) + '">' + esc(b.text).replace(/\n/g, '<br>') + '</div>';
      case 'text':
        return '<div contenteditable="true" data-field="html" style="' + align + '">' + stripUnsafe(b.html) + '</div>';
      case 'button':
        return '<div style="' + align + '"><span style="display:inline-block;padding:13px 26px;font-weight:700;background:' + color(b.background, '#4f46e5') + ';color:' + color(b.color, '#ffffff') + ';border-radius:' + num(b.radius, 0, 0, 60) + 'px">' + esc(b.text) + '</span></div>';
      case 'image':
        if (!b.src) return '<div class="img-placeholder">🖼 Click to add an image</div>';
        return '<div style="' + align + '"><img src="' + esc(b.src) + '" alt="' + esc(b.alt) + '" style="width:' + num(b.width, 100, 10, 100) + '%;border-radius:' + num(b.radius, 0, 0, 60) + 'px"></div>'
          + (isPrivateUrl(b.src) ? '<div class="alert alert-warn small" style="margin-top:6px">⚠ Recipients can\'t see this image (localhost URL). Click it for details.</div>' : '');
      case 'divider':
        return '<div style="border-top:' + num(b.thickness, 1, 1, 10) + 'px solid ' + color(b.color, '#e5e7eb') + ';margin:6px 0"></div>';
      case 'spacer':
        return '<div style="height:' + num(b.height, 24, 4, 200) + 'px;background:repeating-linear-gradient(45deg,transparent,transparent 6px,rgba(148,163,184,.12) 6px,rgba(148,163,184,.12) 12px)"></div>';
      case 'columns':
        return '<div class="cols"><div contenteditable="true" data-field="left_html">' + stripUnsafe(b.left_html) + '</div><div contenteditable="true" data-field="right_html">' + stripUnsafe(b.right_html) + '</div></div>';
      case 'social':
        var links = Object.keys(SOCIAL).filter(function (k) { return b.links && b.links[k]; }).map(function (k) {
          if (/^https?:\/\/$/i.test(String(b.links[k]).trim())) return '';
          return '<span style="display:inline-block;margin:0 4px;padding:7px 14px;border-radius:999px;background:' + SOCIAL_COLORS[k] + ';color:#fff;font-weight:700;font-size:13px">' + SOCIAL[k] + '</span>';
        }).join('');
        return '<div style="' + align + '">' + (links || '<span class="muted">Add social links in the panel →</span>') + '</div>';
      case 'html':
        return stripUnsafe(b.html);
    }
    return '';
  }

  function render() {
    applyCanvasStyle();
    canvas.innerHTML = '';
    if (!design.blocks.length) {
      canvas.appendChild(h('div', { class: 'canvas-empty' }, 'Drag blocks here from the left panel to build your email.'));
    }
    design.blocks.forEach(function (b) {
      var el = h('div', { class: 'cblock' + (b.id === selectedId ? ' selected' : ''), 'data-id': b.id });
      var tools = h('div', { class: 'tools' });
      tools.appendChild(h('button', { type: 'button', class: 'handle', title: 'Drag to move' }, '⠿'));
      tools.appendChild(h('button', { type: 'button', title: 'Move up', onclick: function (e) { e.stopPropagation(); move(b.id, -1); } }, '↑'));
      tools.appendChild(h('button', { type: 'button', title: 'Move down', onclick: function (e) { e.stopPropagation(); move(b.id, 1); } }, '↓'));
      tools.appendChild(h('button', { type: 'button', title: 'Duplicate', onclick: function (e) { e.stopPropagation(); duplicate(b.id); } }, '⧉'));
      tools.appendChild(h('button', { type: 'button', title: 'Delete', onclick: function (e) { e.stopPropagation(); remove(b.id); } }, '🗑'));
      el.appendChild(tools);
      el.appendChild(h('div', { class: 'cbody' }, blockInner(b)));
      el.addEventListener('click', function () { if (selectedId !== b.id) select(b.id); });
      canvas.appendChild(el);
    });

    canvas.querySelectorAll('[contenteditable]').forEach(function (ed) {
      ed.addEventListener('focus', function () { lastEditable = ed; });
      ed.addEventListener('focusin', function () { var id = ed.closest('.cblock').dataset.id; if (selectedId !== id) { selectedId = id; highlight(); renderProps(); } });
      ed.addEventListener('input', function () {
        var b = find(ed.closest('.cblock').dataset.id);
        if (!b) return;
        b[ed.dataset.field] = ed.dataset.plain ? ed.innerText.replace(/\n$/, '') : ed.innerHTML;
        if (b.type === 'heading') { var ta = props.querySelector('[data-prop=text]'); if (ta) ta.value = b.text; }
        markDirty();
      });
      ed.addEventListener('paste', function (e) {
        // Paste as plain text to avoid bringing in messy styles from Word/Docs.
        e.preventDefault();
        var text = (e.clipboardData || window.clipboardData).getData('text/plain');
        document.execCommand('insertText', false, text);
      });
    });
  }

  function highlight() {
    canvas.querySelectorAll('.cblock').forEach(function (el) { el.classList.toggle('selected', el.dataset.id === selectedId); });
  }

  function rerenderBlock(id) {
    var b = find(id);
    var el = canvas.querySelector('.cblock[data-id="' + id + '"] .cbody');
    if (!b || !el) return render();
    // Don't rebuild an editable area the user is typing in.
    if (el.contains(document.activeElement) && document.activeElement.isContentEditable) {
      if (b.type === 'heading') {
        var d = el.firstChild;
        d.style.textAlign = b.align; d.style.color = b.color || design.settings.text_color;
        d.style.fontSize = ({ 1: 30, 2: 24, 3: 19 }[b.level || 2]) + 'px';
      }
      return;
    }
    render();
  }

  // ---------- block operations ----------
  function add(type, index) {
    snapshot();
    var b = Object.assign({ id: uid(), type: type }, clone(DEFAULTS[type]));
    if (index === undefined || index < 0 || index > design.blocks.length) index = design.blocks.length;
    design.blocks.splice(index, 0, b);
    selectedId = b.id;
    render(); renderProps(); markDirty();
    var el = canvas.querySelector('.cblock[data-id="' + b.id + '"]');
    if (el) el.scrollIntoView({ behavior: 'smooth', block: 'center' });
  }
  function move(id, dir) {
    var i = indexOf(id), j = i + dir;
    if (i < 0 || j < 0 || j >= design.blocks.length) return;
    snapshot();
    var t = design.blocks[i]; design.blocks[i] = design.blocks[j]; design.blocks[j] = t;
    render(); markDirty();
  }
  function duplicate(id) {
    var i = indexOf(id); if (i < 0) return;
    snapshot();
    var copy = clone(design.blocks[i]); copy.id = uid();
    design.blocks.splice(i + 1, 0, copy);
    selectedId = copy.id; render(); renderProps(); markDirty();
  }
  function remove(id) {
    var i = indexOf(id); if (i < 0) return;
    snapshot();
    design.blocks.splice(i, 1);
    if (selectedId === id) selectedId = null;
    render(); renderProps(); markDirty();
  }
  function select(id) { selectedId = id; highlight(); renderProps(); }
  function undo() {
    if (!history.length) return toast('Nothing to undo');
    design = JSON.parse(history.pop());
    if (selectedId && !find(selectedId)) selectedId = null;
    render(); renderProps(); markDirty();
  }

  // ---------- properties panel ----------
  function field(label, input, help) {
    var g = h('div', { class: 'form-group' });
    g.appendChild(h('label', {}, esc(label)));
    g.appendChild(input);
    if (help) g.appendChild(h('div', { class: 'help' }, help));
    return g;
  }
  function textInput(b, key, opts) {
    opts = opts || {};
    var i = h(opts.multiline ? 'textarea' : 'input', { type: opts.type || 'text', 'data-prop': key, placeholder: opts.placeholder || '', rows: opts.rows || null });
    i.value = b[key] == null ? '' : b[key];
    i.addEventListener('focus', function () { snapshot(); });
    i.addEventListener('input', function () { b[key] = opts.type === 'number' ? parseInt(i.value || '0', 10) : i.value; rerenderBlock(b.id); markDirty(); });
    return i;
  }
  function colorInput(obj, key, onChange) {
    var wrap = h('div', { class: 'color-row' });
    var c = h('input', { type: 'color' }); c.value = /^#[0-9a-f]{6}$/i.test(obj[key] || '') ? obj[key] : '#000000';
    var t = h('input', { type: 'text', placeholder: '#000000' }); t.value = obj[key] || '';
    c.addEventListener('focus', snapshot);
    c.addEventListener('input', function () { obj[key] = c.value; t.value = c.value; onChange(); markDirty(); });
    t.addEventListener('input', function () { obj[key] = t.value; if (/^#[0-9a-f]{6}$/i.test(t.value)) c.value = t.value; onChange(); markDirty(); });
    wrap.appendChild(c); wrap.appendChild(t);
    return wrap;
  }
  function segInput(b, key, options) {
    var s = h('div', { class: 'seg' });
    Object.keys(options).forEach(function (v) {
      var btn = h('button', { type: 'button', class: String(b[key]) === String(v) ? 'on' : '' }, options[v]);
      btn.addEventListener('click', function () {
        snapshot();
        b[key] = isNaN(v) ? v : parseInt(v, 10);
        s.querySelectorAll('button').forEach(function (x) { x.classList.remove('on'); }); btn.classList.add('on');
        rerenderBlock(b.id); markDirty();
      });
      s.appendChild(btn);
    });
    return s;
  }
  function rangeInput(b, key, min, max, suffix) {
    var wrap = h('div', { class: 'flex' });
    var r = h('input', { type: 'range', min: min, max: max, style: 'flex:1' }); r.value = b[key];
    var out = h('span', { class: 'small muted', style: 'width:48px;text-align:right' }, esc(b[key]) + suffix);
    r.addEventListener('focus', snapshot);
    r.addEventListener('input', function () { b[key] = parseInt(r.value, 10); out.textContent = r.value + suffix; rerenderBlock(b.id); markDirty(); });
    wrap.appendChild(r); wrap.appendChild(out);
    return wrap;
  }
  function rteBar() {
    var bar = h('div', { class: 'rte-bar' });
    [['bold', '<b>B</b>'], ['italic', '<i>I</i>'], ['underline', '<u>U</u>'], ['insertUnorderedList', '• List'], ['insertOrderedList', '1. List'], ['link', '🔗 Link'], ['unlink', 'Unlink'], ['removeFormat', 'Clear']].forEach(function (c) {
      var btn = h('button', { type: 'button' }, c[1]);
      btn.addEventListener('mousedown', function (e) { e.preventDefault(); });
      btn.addEventListener('click', function () {
        if (!lastEditable) return toast('Click into the text on the canvas first');
        lastEditable.focus();
        if (c[0] === 'link') {
          var url = window.prompt('Link URL (https://…)', 'https://');
          if (url) document.execCommand('createLink', false, url);
        } else {
          document.execCommand(c[0], false, null);
        }
        lastEditable.dispatchEvent(new Event('input'));
      });
      bar.appendChild(btn);
    });
    return bar;
  }

  function renderProps() {
    props.innerHTML = '';
    var b = selectedId ? find(selectedId) : null;
    if (!b) return renderGlobal();

    var head = h('div', { class: 'flex between mb' });
    head.appendChild(h('h3', { style: 'margin:0' }, esc(LABELS[b.type])));
    head.appendChild(h('button', { type: 'button', class: 'btn btn-ghost btn-sm', onclick: function () { selectedId = null; highlight(); renderProps(); } }, '✕'));
    props.appendChild(head);
    var sec = h('div', { class: 'props-section' });
    props.appendChild(sec);
    var aligns = { left: '⟸ Left', center: 'Center', right: 'Right ⟹' };

    switch (b.type) {
      case 'heading':
        sec.appendChild(field('Text', textInput(b, 'text', { multiline: true, rows: 2 })));
        sec.appendChild(field('Size', segInput(b, 'level', { 1: 'H1', 2: 'H2', 3: 'H3' })));
        sec.appendChild(field('Alignment', segInput(b, 'align', aligns)));
        sec.appendChild(field('Color', colorInput(b, 'color', function () { rerenderBlock(b.id); }), 'Leave empty to use the global text color.'));
        break;
      case 'text':
        sec.appendChild(h('p', { class: 'small muted' }, 'Type directly on the canvas. Select words, then use these tools:'));
        sec.appendChild(rteBar());
        sec.appendChild(field('Alignment', segInput(b, 'align', aligns)));
        break;
      case 'columns':
        sec.appendChild(h('p', { class: 'small muted' }, 'Type into each column on the canvas. Columns stack on mobile.'));
        sec.appendChild(rteBar());
        break;
      case 'button':
        sec.appendChild(field('Button text', textInput(b, 'text')));
        sec.appendChild(field('Link URL', textInput(b, 'url', { type: 'url', placeholder: 'https://' })));
        sec.appendChild(field('Button color', colorInput(b, 'background', function () { rerenderBlock(b.id); })));
        sec.appendChild(field('Text color', colorInput(b, 'color', function () { rerenderBlock(b.id); })));
        sec.appendChild(field('Corner radius', rangeInput(b, 'radius', 0, 40, 'px')));
        sec.appendChild(field('Alignment', segInput(b, 'align', aligns)));
        break;
      case 'image':
        var up = h('button', { type: 'button', class: 'btn btn-secondary', style: 'width:100%' }, '⬆ Upload image');
        up.addEventListener('click', function () { uploadImage(b); });
        sec.appendChild(up);
        sec.appendChild(h('div', { class: 'help mb' }, 'JPG, PNG, GIF or WebP up to 5 MB.'));
        if (isPrivateUrl(b.src)) sec.appendChild(h('div', { class: 'alert alert-warn small mb' }, PRIVATE_IMG_MSG));
        sec.appendChild(field('…or image URL', textInput(b, 'src', { type: 'url', placeholder: 'https://' })));
        sec.appendChild(field('Alt text', textInput(b, 'alt'), 'Describes the image for screen readers and when images are blocked.'));
        sec.appendChild(field('Link (optional)', textInput(b, 'url', { type: 'url', placeholder: 'https://' })));
        sec.appendChild(field('Width', rangeInput(b, 'width', 10, 100, '%')));
        sec.appendChild(field('Corner radius', rangeInput(b, 'radius', 0, 40, 'px')));
        sec.appendChild(field('Alignment', segInput(b, 'align', aligns)));
        break;
      case 'divider':
        sec.appendChild(field('Color', colorInput(b, 'color', function () { rerenderBlock(b.id); })));
        sec.appendChild(field('Thickness', rangeInput(b, 'thickness', 1, 10, 'px')));
        break;
      case 'spacer':
        sec.appendChild(field('Height', rangeInput(b, 'height', 4, 200, 'px')));
        break;
      case 'social':
        b.links = b.links || {};
        Object.keys(SOCIAL).forEach(function (k) {
          var i = h('input', { type: 'url', placeholder: 'https://' }); i.value = b.links[k] || '';
          i.addEventListener('focus', snapshot);
          i.addEventListener('input', function () { b.links[k] = i.value; rerenderBlock(b.id); markDirty(); });
          sec.appendChild(field(SOCIAL[k], i));
        });
        sec.appendChild(field('Alignment', segInput(b, 'align', aligns)));
        break;
      case 'html':
        var ta = textInput(b, 'html', { multiline: true, rows: 14 });
        ta.style.fontFamily = 'ui-monospace, monospace'; ta.style.fontSize = '12px';
        sec.appendChild(field('HTML', ta, 'Use table-based, inline-styled HTML for best email client support. Scripts are removed.'));
        break;
    }

    var actions = h('div', { class: 'flex' });
    actions.appendChild(h('button', { type: 'button', class: 'btn btn-secondary btn-sm', onclick: function () { duplicate(b.id); } }, 'Duplicate'));
    actions.appendChild(h('button', { type: 'button', class: 'btn btn-danger btn-sm', onclick: function () { remove(b.id); } }, 'Delete block'));
    props.appendChild(actions);
  }

  function renderGlobal() {
    var s = design.settings;
    props.appendChild(h('h3', {}, 'Global styles'));
    props.appendChild(h('p', { class: 'small muted' }, 'Select a block on the canvas to edit it. These settings apply to the whole email.'));
    var sec = h('div', { class: 'props-section' });
    var redraw = function () { applyCanvasStyle(); };
    sec.appendChild(field('Page background', colorInput(s, 'background', redraw)));
    sec.appendChild(field('Email background', colorInput(s, 'content_background', redraw)));
    sec.appendChild(field('Text color', colorInput(s, 'text_color', function () { render(); })));
    sec.appendChild(field('Link color', colorInput(s, 'link_color', redraw)));
    var font = h('select', {});
    Object.keys(FONTS).forEach(function (f) { var o = h('option', { value: f }, FONTS[f]); if (f === s.font) o.selected = true; font.appendChild(o); });
    font.addEventListener('change', function () { snapshot(); s.font = font.value; redraw(); markDirty(); });
    sec.appendChild(field('Font', font));
    var w = h('select', {});
    [480, 560, 600, 640, 700].forEach(function (px) { var o = h('option', { value: px }, px + 'px'); if (px === parseInt(s.width, 10)) o.selected = true; w.appendChild(o); });
    w.addEventListener('change', function () { snapshot(); s.width = parseInt(w.value, 10); redraw(); markDirty(); });
    sec.appendChild(field('Email width', w, '600px is the most compatible.'));
    props.appendChild(sec);

    var outline = h('div', { class: 'props-section' });
    outline.appendChild(h('div', { class: 'palette-title' }, 'Layers'));
    if (!design.blocks.length) outline.appendChild(h('p', { class: 'small muted' }, 'No blocks yet.'));
    design.blocks.forEach(function (b, i) {
      var a = h('a', { href: '#', class: 'small', style: 'display:block;padding:3px 0' }, (i + 1) + '. ' + LABELS[b.type] + (b.text ? ' — ' + esc(String(b.text).slice(0, 28)) : ''));
      a.addEventListener('click', function (e) { e.preventDefault(); select(b.id); });
      outline.appendChild(a);
    });
    props.appendChild(outline);
  }

  function uploadImage(b) {
    var input = document.getElementById('imgUpload');
    input.value = '';
    input.onchange = function () {
      if (!input.files[0]) return;
      var fd = new FormData(); fd.append('image', input.files[0]);
      toast('Uploading…');
      fetch(B.urls.upload, { method: 'POST', headers: { 'X-CSRF-TOKEN': token, Accept: 'application/json' }, body: fd })
        .then(function (r) { return r.json().then(function (d) { if (!r.ok) throw new Error(d.message || 'Upload failed'); return d; }); })
        .then(function (d) {
          snapshot();
          b.src = d.url;
          if (!b.alt) b.alt = input.files[0].name.replace(/\.[^.]+$/, '');
          render(); renderProps(); markDirty();
          toast(isPrivateUrl(d.url) ? '⚠ Uploaded, but only to this computer: recipients won\'t see it' : 'Image uploaded ✓');
        })
        .catch(function (e) { toast(e.message); });
    };
    input.click();
  }

  // ---------- server ----------
  function payload() {
    var p = { design: design };
    var subj = document.getElementById('subject');
    var pv = document.getElementById('previewText');
    var nm = document.getElementById('tplName');
    if (subj) p.subject = subj.value;
    if (pv) p.preview_text = pv.value;
    if (nm) p.name = nm.value;
    return p;
  }

  function save(showToast) {
    if (saving) return Promise.resolve();
    clearTimeout(saveTimer);
    saving = true;
    saveState.textContent = 'Saving…';
    return fetch(B.urls.save, {
      method: 'PUT',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token, Accept: 'application/json' },
      body: JSON.stringify(payload())
    }).then(function (r) {
      return r.json().then(function (d) { if (!r.ok) throw new Error(d.message || 'Save failed'); return d; });
    }).then(function (d) {
      dirty = false;
      saveState.textContent = 'Saved at ' + d.saved_at;
      if (showToast) toast('Saved ✓');
    }).catch(function (e) {
      saveState.textContent = 'Not saved';
      toast(e.message);
      throw e;
    }).finally(function () { saving = false; });
  }

  function openModal(id) { document.getElementById(id).classList.add('open'); }
  document.querySelectorAll('.modal-backdrop').forEach(function (m) {
    m.addEventListener('click', function (e) { if (e.target === m || e.target.hasAttribute('data-close')) m.classList.remove('open'); });
  });

  function preview() {
    var p = payload(); p.audience_id = B.audienceId;
    var frame = document.getElementById('previewFrame');
    frame.srcdoc = '<p style="font-family:sans-serif;padding:20px;color:#888">Loading preview…</p>';
    openModal('previewModal');
    fetch(B.urls.preview, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token, Accept: 'text/html' },
      body: JSON.stringify(p)
    }).then(function (r) { return r.text(); }).then(function (html) { frame.srcdoc = html; });
  }

  function sendTest() {
    var emails = document.getElementById('testEmails').value;
    var btn = document.getElementById('sendTestBtn');
    btn.disabled = true; btn.textContent = 'Sending…';
    save(false).then(function () {
      return fetch(B.urls.test, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token, Accept: 'application/json' },
        body: JSON.stringify({ emails: emails })
      });
    }).then(function (r) { return r.json().then(function (d) { if (!r.ok || d.ok === false) throw new Error(d.message || 'Sending failed'); return d; }); })
      .then(function (d) { toast(d.message); document.getElementById('testModal').classList.remove('open'); })
      .catch(function (e) { toast(e.message); })
      .finally(function () { btn.disabled = false; btn.textContent = 'Send test'; });
  }

  function loadTemplate(id, name) {
    if (!window.confirm('Replace the current design with “' + name + '”? You can undo this.')) return;
    fetch(B.urls.loadTemplate, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token, Accept: 'application/json' },
      body: JSON.stringify({ template_id: id })
    }).then(function (r) { return r.json(); }).then(function (d) {
      snapshot();
      design = d.design; selectedId = null;
      render(); renderProps(); markDirty(); toast('Template loaded');
    });
  }

  // ---------- wiring ----------
  // Palette: click to append, drag to insert.
  document.querySelectorAll('#palette .palette-item').forEach(function (item) {
    item.addEventListener('click', function () { add(item.dataset.type); });
  });
  if (window.Sortable) {
    Sortable.create(document.getElementById('palette'), {
      group: { name: 'blocks', pull: 'clone', put: false }, sort: false, animation: 150
    });
    Sortable.create(canvas, {
      group: { name: 'blocks', pull: false, put: true },
      handle: '.handle, .palette-item',
      draggable: '.cblock, .palette-item',
      animation: 150,
      ghostClass: 'sortable-ghost',
      onAdd: function (evt) {
        var type = evt.item.dataset.type;
        // Index among real blocks only (ignore the empty placeholder).
        var idx = Array.prototype.indexOf.call(canvas.querySelectorAll('.cblock, .palette-item'), evt.item);
        evt.item.remove();
        add(type, idx);
      },
      onUpdate: function (evt) {
        snapshot();
        var moved = design.blocks.splice(evt.oldDraggableIndex, 1)[0];
        design.blocks.splice(evt.newDraggableIndex, 0, moved);
        render(); markDirty();
      }
    });
  }

  document.getElementById('globalBtn').addEventListener('click', function () { selectedId = null; highlight(); renderProps(); });
  document.getElementById('saveBtn').addEventListener('click', function () { save(true); });
  document.getElementById('undoBtn').addEventListener('click', undo);
  document.getElementById('previewBtn').addEventListener('click', preview);
  document.getElementById('testBtn').addEventListener('click', function () {
    var t = document.getElementById('testEmails'); if (!t.value) t.value = B.testEmail || '';
    openModal('testModal');
  });
  document.getElementById('sendTestBtn').addEventListener('click', sendTest);

  var cont = document.getElementById('continueBtn');
  if (cont) cont.addEventListener('click', function (e) {
    e.preventDefault();
    save(false).then(function () { dirty = false; window.location = cont.href; });
  });
  document.getElementById('backBtn').addEventListener('click', function (e) {
    if (!dirty) return;
    e.preventDefault();
    var href = this.href;
    save(false).then(function () { window.location = href; });
  });

  document.querySelectorAll('#deviceSeg button').forEach(function (btn) {
    btn.addEventListener('click', function () {
      document.querySelectorAll('#deviceSeg button').forEach(function (x) { x.classList.remove('on'); });
      btn.classList.add('on');
      canvas.classList.toggle('mobile', btn.dataset.device === 'mobile');
    });
  });
  document.querySelectorAll('#pvSeg button').forEach(function (btn) {
    btn.addEventListener('click', function () {
      document.querySelectorAll('#pvSeg button').forEach(function (x) { x.classList.remove('on'); });
      btn.classList.add('on');
      document.getElementById('previewFrame').style.width = btn.dataset.w;
    });
  });

  // Templates menu
  var menu = document.getElementById('tplMenu');
  if (!B.templates.length) menu.appendChild(h('div', { class: 'small muted', style: 'padding:8px' }, 'No saved templates yet.'));
  B.templates.forEach(function (t) {
    var a = h('button', { type: 'button' }, esc(t.name));
    a.addEventListener('click', function () { loadTemplate(t.id, t.name); });
    menu.appendChild(a);
  });

  // Merge tags
  var mt = document.getElementById('mergeTags');
  Object.keys(B.mergeTags).forEach(function (tag) {
    var c = h('button', { type: 'button', class: 'chip', title: B.mergeTags[tag], style: 'border:0;cursor:pointer' }, esc(tag));
    c.addEventListener('mousedown', function (e) { e.preventDefault(); });
    c.addEventListener('click', function () {
      if (lastEditable && document.body.contains(lastEditable)) {
        lastEditable.focus();
        document.execCommand('insertText', false, tag);
        lastEditable.dispatchEvent(new Event('input'));
      } else {
        navigator.clipboard && navigator.clipboard.writeText(tag);
        toast('Copied ' + tag + ' — paste it into your text');
      }
    });
    mt.appendChild(c);
  });

  // Subject / preview / name inputs
  ['subject', 'previewText', 'tplName'].forEach(function (id) {
    var el = document.getElementById(id);
    if (!el) return;
    if (id === 'subject') el.value = B.subject || '';
    if (id === 'previewText') el.value = B.previewText || '';
    el.addEventListener('input', markDirty);
    el.addEventListener('focus', function () { lastEditable = null; });
  });

  document.addEventListener('keydown', function (e) {
    if ((e.ctrlKey || e.metaKey) && e.key === 's') { e.preventDefault(); save(true); }
    if ((e.ctrlKey || e.metaKey) && e.key === 'z' && !(document.activeElement && (document.activeElement.isContentEditable || /INPUT|TEXTAREA/.test(document.activeElement.tagName)))) { e.preventDefault(); undo(); }
    if (e.key === 'Escape') document.querySelectorAll('.modal-backdrop.open').forEach(function (m) { m.classList.remove('open'); });
  });
  window.addEventListener('beforeunload', function (e) { if (dirty) { e.preventDefault(); e.returnValue = ''; } });

  render();
  renderProps();
})();
