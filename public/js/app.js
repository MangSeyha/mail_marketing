// teamitcambodia_Marketing — small UI helpers (no framework).
(function () {
  // Dropdowns: <div class="dropdown"><button data-dropdown>…</button><div class="dropdown-menu">…</div></div>
  document.addEventListener('click', function (e) {
    var toggle = e.target.closest('[data-dropdown]');
    document.querySelectorAll('.dropdown.open').forEach(function (d) {
      if (!toggle || d !== toggle.closest('.dropdown')) d.classList.remove('open');
    });
    if (toggle) {
      e.preventDefault();
      toggle.closest('.dropdown').classList.toggle('open');
    }
  });

  // Confirm before destructive submits: <form data-confirm="Are you sure?">
  document.addEventListener('submit', function (e) {
    var msg = e.target.getAttribute('data-confirm');
    if (msg && !window.confirm(msg)) e.preventDefault();
  });

  // Bulk selection for tables: checkboxes .row-check + #check-all + .bulkbar
  var all = document.getElementById('check-all');
  var bar = document.querySelector('.bulkbar');
  function refresh() {
    if (!bar) return;
    var n = document.querySelectorAll('.row-check:checked').length;
    bar.classList.toggle('show', n > 0);
    var c = bar.querySelector('[data-selected-count]');
    if (c) c.textContent = n;
  }
  if (all) {
    all.addEventListener('change', function () {
      document.querySelectorAll('.row-check').forEach(function (cb) { cb.checked = all.checked; });
      refresh();
    });
  }
  document.querySelectorAll('.row-check').forEach(function (cb) { cb.addEventListener('change', refresh); });

  // Copy to clipboard: <button data-copy="#selector">
  document.querySelectorAll('[data-copy]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var el = document.querySelector(btn.getAttribute('data-copy'));
      if (!el) return;
      var text = el.value !== undefined ? el.value : el.textContent;
      navigator.clipboard.writeText(text).then(function () {
        var old = btn.textContent;
        btn.textContent = 'Copied ✓';
        setTimeout(function () { btn.textContent = old; }, 1500);
      });
    });
  });

  // Show/hide elements based on a select value: <div data-show-when="#trigger" data-value="tag_added">
  function syncConditional() {
    document.querySelectorAll('[data-show-when]').forEach(function (el) {
      var src = document.querySelector(el.getAttribute('data-show-when'));
      if (!src) return;
      var values = el.getAttribute('data-value').split(',');
      var current = src.type === 'radio' ? (document.querySelector('[name="' + src.name + '"]:checked') || {}).value : src.value;
      el.style.display = values.indexOf(current) !== -1 ? '' : 'none';
    });
  }
  document.addEventListener('change', syncConditional);
  syncConditional();
})();
