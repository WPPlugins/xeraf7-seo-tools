/* XeraF7 SEO Tools admin helpers. Vanilla JS, no dependencies, no network calls. */
(function () {
	'use strict';
	var root = document.querySelector('.ttw');
	if (!root) { return; }

	// Select-all checkboxes.
	root.querySelectorAll('input[data-all]').forEach(function (master) {
		master.addEventListener('change', function () {
			var form = master.closest('form');
			if (!form) { return; }
			form.querySelectorAll('input[name="ids[]"]').forEach(function (cb) { cb.checked = master.checked; });
		});
	});

	// Confirm dialogs for destructive buttons.
	root.addEventListener('click', function (e) {
		var el = e.target.closest('[data-confirm]');
		if (el && !window.confirm(el.getAttribute('data-confirm'))) {
			e.preventDefault();
		}
	});

	// Limit featured pages.
	root.querySelectorAll('.tt-checklist[data-max]').forEach(function (box) {
		var max = parseInt(box.getAttribute('data-max'), 10) || 8;
		box.addEventListener('change', function (e) {
			if (box.querySelectorAll('input:checked').length > max) {
				e.target.checked = false;
			}
		});
	});

	// Exact / regex switch.
	root.querySelectorAll('.tt-seg--mode').forEach(function (seg) {
		var form = seg.closest('form');
		function sync() {
			var mode = form.querySelector('input[name="type"]:checked').value;
			form.querySelectorAll('[data-mode]').forEach(function (p) { p.hidden = p.getAttribute('data-mode') !== mode; });
		}
		seg.addEventListener('change', sync);
		sync();
	});

	// File picker label.
	root.querySelectorAll('.tt-drop input[type=file]').forEach(function (input) {
		input.addEventListener('change', function () {
			var b = input.parentNode.querySelector('b');
			if (b && input.files && input.files[0]) { b.textContent = input.files[0].name; }
		});
	});

	// Live preview: posts the (unsaved) form values to the preview endpoint, into the iframe or a new tab.
	var aside = root.querySelector('.tt-preview');
	var liveForm = root.querySelector('form.tt-live');
	if (aside && liveForm) {
		var code = '404';
		var timer = null;
		var send = function (target, openTab) {
			var pf = document.createElement('form');
			pf.method = 'post';
			pf.action = aside.getAttribute('data-url');
			pf.target = target;
			pf.style.display = 'none';
			var add = function (n, v) {
				var i = document.createElement('input');
				i.type = 'hidden'; i.name = n; i.value = v;
				pf.appendChild(i);
			};
			add('action', 'ttseo_preview');
			add('_wpnonce', aside.getAttribute('data-nonce'));
			add('code', code);
			if (openTab) { add('open', '1'); }
			new FormData(liveForm).forEach(function (v, k) {
				if (k.indexOf('ttseo[') === 0 && typeof v === 'string') { add(k, v); }
			});
			document.body.appendChild(pf);
			pf.submit();
			document.body.removeChild(pf);
		};
		var refresh = function () { clearTimeout(timer); timer = setTimeout(function () { send('ttseo-frame'); }, 250); };
		liveForm.addEventListener('input', refresh);
		liveForm.addEventListener('change', refresh);

		var open = aside.querySelector('[data-open]');
		if (open) { open.addEventListener('click', function () { send('_blank', true); }); }

		// Custom colour only matters when "use my theme colour" is off.
		var auto = liveForm.querySelector('input[name="ttseo[accent_auto]"]');
		var custom = liveForm.querySelector('[data-accent-custom]');
		var syncAccent = function () {
			if (!auto || !custom) { return; }
			custom.style.opacity = auto.checked ? '.45' : '1';
		};
		if (auto) { auto.addEventListener('change', syncAccent); syncAccent(); }
	}
})();

// Live "x/8 active" counter on the Security Headers tab.
(function () {
	'use strict';
	var out = document.querySelector('.ttw [data-count]');
	if (!out) { return; }
	var boxes = document.querySelectorAll('.ttw input[data-sec]');
	function update() {
		var n = 0;
		boxes.forEach(function (b) { if (b.checked) { n++; } });
		out.textContent = String(n);
	}
	boxes.forEach(function (b) { b.addEventListener('change', update); });
})();

// Light / dark toggle. The choice is saved per user on the server, so the next page is
// rendered in the right theme straight away (no flash of the other theme).
(function () {
	'use strict';
	var root = document.querySelector('.ttw');
	var btn = document.querySelector('.ttw [data-theme-toggle]');
	if (!root || !btn) { return; }
	btn.addEventListener('click', function () {
		var cur = root.getAttribute('data-tt-theme');
		if (cur !== 'light' && cur !== 'dark') {
			cur = (window.matchMedia && window.matchMedia('(prefers-color-scheme: light)').matches) ? 'light' : 'dark';
		}
		var next = cur === 'dark' ? 'light' : 'dark';
		root.setAttribute('data-tt-theme', next);
		var fd = new FormData();
		fd.append('action', 'ttseo_save_theme');
		fd.append('_wpnonce', root.getAttribute('data-theme-nonce') || '');
		fd.append('theme', next);
		fetch(root.getAttribute('data-theme-url'), { method: 'POST', body: fd, credentials: 'same-origin' });
	});
})();
