/* Cookie Choices — the banner, the settings dialog and the release of what
   was held back (CKC_Block). Printed inline in the footer (no extra file,
   no third-party call); the head script (CKC_Front::head) already read the
   ckc_consent cookie into window.ckcConsent and set Consent Mode defaults.
   ES5, no dependencies. */
(function (w, d) {
	var cfgEl = d.getElementById('ckc-cfg');
	if (!cfgEl || w.ckcMain) { return; }
	w.ckcMain = 1;
	var cfg = {};
	try { cfg = JSON.parse(cfgEl.textContent); } catch (e) { return; }
	var CATS = ['preferences', 'statistics', 'marketing'];
	var LET = { preferences: 'p', statistics: 's', marketing: 'm' };
	/* Theme Patcher's gate (CookieYes categories) → our categories. */
	var TP = { necessary: 'n', functional: 'preferences', analytics: 'statistics', performance: 'statistics', advertisement: 'marketing', other: 'marketing', others: 'marketing' };
	var banner = d.getElementById('ckc-banner'), dlg = d.getElementById('ckc-dialog'), icon = d.getElementById('ckc-icon');
	var last = null;

	function $$(sel, root) { return Array.prototype.slice.call((root || d).querySelectorAll(sel)); }
	function state() { return w.ckcConsent || null; }
	function rid() {
		var a = new Uint8Array(8), s = '', i;
		(w.crypto || w.msCrypto).getRandomValues(a);
		for (i = 0; i < 8; i++) { s += ('0' + a[i].toString(16)).slice(-2); }
		return s;
	}
	function show(el, on) { if (el) { if (on) { el.removeAttribute('hidden'); } else { el.setAttribute('hidden', ''); } } }

	/* ----- releasing what was held back, in document order ----- */
	function allowed(cat, st) { return 'n' === cat || !!(st && st[cat]); }
	function catOf(el) {
		var c = el.getAttribute('data-ckc');
		if (c) { return c; }
		var t = (el.getAttribute('data-tp-consent') || '').split(' '), i;
		for (i = 0; i < t.length; i++) { if (TP[t[i]]) { return TP[t[i]]; } }
		return 'marketing';
	}
	function anyAllowed(el, st) {
		if (el.hasAttribute('data-ckc')) { return allowed(el.getAttribute('data-ckc'), st); }
		var t = (el.getAttribute('data-tp-consent') || '').split(' '), i;
		for (i = 0; i < t.length; i++) { if (TP[t[i]] && allowed(TP[t[i]], st)) { return true; } }
		return false;
	}
	function run(list, i) {
		if (i >= list.length) { return; }
		var el = list[i], s = d.createElement('script'), k, a;
		var src = el.getAttribute('data-ckc-src') || el.getAttribute('data-tp-src');
		for (k = 0; k < el.attributes.length; k++) {
			a = el.attributes[k].name;
			if ('type' !== a && 0 !== a.indexOf('data-ckc') && 0 !== a.indexOf('data-tp-')) { s.setAttribute(a, el.attributes[k].value); }
		}
		if (src) {
			s.src = src;
			s.async = false;
			s.onload = s.onerror = function () { run(list, i + 1); };
			el.parentNode.replaceChild(s, el);
		} else {
			s.text = el.text;
			el.parentNode.replaceChild(s, el);
			run(list, i + 1);
		}
	}
	function frame(box, click) {
		var f = box.querySelector('iframe[data-ckc-src]');
		if (!f) { return; }
		var src = f.getAttribute('data-ckc-src').replace('://www.youtube.com/embed', '://www.youtube-nocookie.com/embed').replace('://youtube.com/embed', '://www.youtube-nocookie.com/embed');
		if (click && /youtube-nocookie\.com\/embed|player\.vimeo\.com/.test(src)) { src += (src.indexOf('?') < 0 ? '?' : '&') + 'autoplay=1'; }
		f.removeAttribute('data-ckc-src');
		f.src = src;
		box.className += ' ckc-on';
	}
	function release(st) {
		run($$('script[type="text/plain"][data-ckc],script[type="text/plain"][data-tp-consent][data-tp-src]').filter(function (el) { return anyAllowed(el, st); }), 0);
		$$('.ckc-embed').forEach(function (b) { if (allowed(b.getAttribute('data-ckc'), st)) { frame(b, false); } });
	}

	/* ----- telling the others ----- */
	function tell(st) {
		var g = {}, k;
		if ('off' !== cfg.gcm && w.gtag) {
			g.functionality_storage = g.personalization_storage = st.preferences ? 'granted' : 'denied';
			g.analytics_storage = st.statistics ? 'granted' : 'denied';
			g.ad_storage = g.ad_user_data = g.ad_personalization = st.marketing ? 'granted' : 'denied';
			w.gtag('consent', 'update', g);
		}
		if (w.dataLayer) { w.dataLayer.push({ event: 'ckc_consent_update', ckc: st }); }
		if ('function' === typeof w.wp_set_consent) {
			w.wp_set_consent('functional', 'allow');
			for (k = 0; k < CATS.length; k++) { w.wp_set_consent(CATS[k], st[CATS[k]] ? 'allow' : 'deny'); }
			w.wp_set_consent('statistics-anonymous', st.statistics ? 'allow' : 'deny');
		}
		var ev;
		['ckc_consent_change', 'fpg_consent_change'].forEach(function (n) {
			try { ev = new CustomEvent(n, { detail: st }); } catch (e) { ev = d.createEvent('CustomEvent'); ev.initCustomEvent(n, true, true, st); }
			d.dispatchEvent(ev);
		});
	}

	/* ----- forgetting what was revoked ----- */
	function forget(cat) {
		(cfg.del[cat] || []).forEach(function (c) {
			var n = c[0], pre = 'p' === c[1], st = c[2];
			if ('c' === st) {
				d.cookie.split(';').forEach(function (kv) {
					var k = kv.split('=')[0].replace(/^\s+|\s+$/g, '');
					if (k === n || (pre && 0 === k.indexOf(n))) {
						var h = location.hostname.split('.'), i;
						for (i = 0; i < h.length - 1; i++) {
							d.cookie = k + '=; Max-Age=0; path=/; domain=.' + h.slice(i).join('.');
						}
						d.cookie = k + '=; Max-Age=0; path=/';
					}
				});
			} else {
				try {
					var store = 'l' === st ? w.localStorage : w.sessionStorage, keys = [], j;
					for (j = 0; j < store.length; j++) { keys.push(store.key(j)); }
					keys.forEach(function (k) { if (k === n || (pre && 0 === k.indexOf(n))) { store.removeItem(k); } });
				} catch (e) { /* storage blocked */ }
			}
		});
	}

	/* ----- the choice ----- */
	function choose(st) {
		var old = state(), id = old && old.id ? old.id : rid(), t = Math.floor(Date.now() / 1000), bits = '', k, revoked = false;
		for (k = 0; k < CATS.length; k++) {
			if (st[CATS[k]]) { bits += LET[CATS[k]]; }
			if (old && old[CATS[k]] && !st[CATS[k]]) { revoked = true; forget(CATS[k]); }
		}
		st.id = id;
		d.cookie = 'ckc_consent=' + cfg.v + '.' + (bits || '-') + '.' + t + '.' + id + '; Max-Age=' + cfg.age + '; path=/; SameSite=Lax' + ('https:' === location.protocol ? '; Secure' : '');
		w.ckcConsent = st;
		if (cfg.rest) {
			try {
				w.fetch(cfg.rest, { method: 'POST', credentials: 'omit', keepalive: true, headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ id: id, v: cfg.v, c: bits, h: cfg.hash, l: cfg.lang }) });
			} catch (e) { /* the choice still counts */ }
		}
		show(banner, false);
		close();
		show(icon, true);
		var live = d.getElementById('ckc-live');
		if (live) { live.textContent = cfg.saved; }
		if (revoked) { location.reload(); return; }
		tell(st);
		release(st);
	}
	function all(on) { var s = {}, k; for (k = 0; k < CATS.length; k++) { s[CATS[k]] = on; } return s; }

	/* ----- the dialog ----- */
	function open() {
		var st = state() || {};
		$$('input[data-ckc-cat]', dlg).forEach(function (i) { i.checked = !!st[i.getAttribute('data-ckc-cat')]; });
		var cid = d.getElementById('ckc-cid');
		if (cid) { cid.textContent = st.id || cfg.none; }
		last = d.activeElement;
		show(banner, false);
		show(dlg, true);
		var f = dlg.querySelector('input:not([disabled]),button');
		if (f) { f.focus(); }
	}
	function close() {
		if (!dlg || dlg.hasAttribute('hidden')) { return; }
		show(dlg, false);
		if (!state()) { show(banner, true); }
		if (last && last.focus) { last.focus(); }
	}
	d.addEventListener('click', function (e) {
		var t = e.target && e.target.closest ? e.target.closest('[data-ckc-act],[data-ckc-open],.ckc-ph-load') : null;
		if (!t) { return; }
		e.preventDefault();
		if (t.hasAttribute('data-ckc-open')) { open(); return; }
		if (t.className.indexOf('ckc-ph-load') >= 0) { frame(t.closest('.ckc-embed'), true); return; }
		var a = t.getAttribute('data-ckc-act'), s = {};
		if ('all' === a) { choose(all(true)); } else if ('none' === a) { choose(all(false)); } else if ('set' === a) { open(); } else if ('close' === a) { close(); } else if ('save' === a) {
			$$('input[data-ckc-cat]', dlg).forEach(function (i) { s[i.getAttribute('data-ckc-cat')] = i.checked; });
			choose(s);
		}
	});
	d.addEventListener('keydown', function (e) { if ('Escape' === e.key) { close(); } });

	/* ----- start ----- */
	if (state()) {
		show(icon, true);
		tell(state());
		release(state());
	} else if (banner) {
		show(banner, true);
		var b = banner.querySelector('button');
		if (b) { try { b.focus({ preventScroll: true }); } catch (e) { /* old browser */ } }
	}
	w.ckcOpen = open;
}(window, document));
