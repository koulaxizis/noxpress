/* Fast Pages: lazy CSS backgrounds, YouTube on click, and (1.1.0) the HD
   player loaded when its button is on screen. 1.1.8: that early load
   happens only with Marketing consent (CookieYes, the WP Consent API or
   window.fpgConsent); without it the HD button waits for a click. */
(function () {
	if (window.fpgFront) { return; }
	window.fpgFront = 1;
	var d = document, root = d.documentElement;
	function show(el) { el.classList.remove('fpg-lazy-bg'); }
	function bgs() {
		var els = d.querySelectorAll('.fpg-lazy-bg');
		if (!els.length) { return; }
		if (!('IntersectionObserver' in window)) {
			root.className = root.className.replace(/\bfpg-js\b/, '');
			return;
		}
		var io = new IntersectionObserver(function (list) {
			list.forEach(function (e) {
				if (e.isIntersecting) { show(e.target); io.unobserve(e.target); }
			});
		}, { rootMargin: '300px 0px' });
		for (var i = 0; i < els.length; i++) { io.observe(els[i]); }
	}
	var YT = /^https:\/\/www\.youtube-nocookie\.com\/embed\//;
	function player(b, auto) {
		if (!b || !b.parentNode) { return null; }
		var src = (auto ? b.getAttribute('data-src') : b.getAttribute('data-src-plain')) || '';
		if (!YT.test(src)) { return null; }
		var f = d.createElement('iframe');
		f.src = src;
		f.title = b.getAttribute('data-title') || '';
		f.className = 'fpg-yt-frame';
		f.allow = 'accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share';
		f.allowFullscreen = true;
		f.setAttribute('referrerpolicy', 'strict-origin-when-cross-origin');
		if (b.getAttribute('style')) { f.setAttribute('style', b.getAttribute('style')); }
		b.parentNode.replaceChild(f, b);
		return f;
	}
	d.addEventListener('click', function (ev) {
		var b = ev.target && ev.target.closest ? ev.target.closest('button.fpg-yt') : null;
		var f = player(b, true);
		if (f) { f.focus(); }
	});
	/* A missing maxresdefault is a 120 px grey picture: back to hqdefault. */
	function thumb(img) {
		if (img.complete && img.naturalWidth > 0 && img.naturalWidth <= 120 && img.src.indexOf('hqdefault') < 0) {
			img.removeAttribute('srcset');
			img.removeAttribute('sizes');
			img.src = img.src.replace(/\/[a-z]+default\.jpg.*$/, '/hqdefault.jpg');
		}
	}
	d.addEventListener('load', function (ev) {
		var t = ev.target;
		if (t && t.classList && t.classList.contains('fpg-yt-img')) { thumb(t); }
	}, true);
	/* Marketing consent for YouTube, read again on every call. Anything
	   unclear = no consent, so the button waits for a click. */
	function cookie(name) {
		var m = d.cookie.match(new RegExp('(?:^|;\\s*)' + name + '=([^;]*)'));
		if (!m) { return null; }
		try { return decodeURIComponent(m[1]); } catch (e) { return null; }
	}
	function consent() {
		try {
			if (typeof window.fpgConsent === 'function') { return window.fpgConsent('marketing') === true; }
			/* WP Consent API, only with an opt-in banner: without one it says yes to everything. */
			if (typeof window.wp_has_consent === 'function' && window.wp_consent_type === 'optin') {
				return window.wp_has_consent('marketing') === true;
			}
			/* CookieYes 3.x: cookieyes-consent=consent:yes,...,advertisement:yes */
			var v = cookie('cookieyes-consent');
			if (v !== null) { return /(?:^|,)advertisement:yes(?:,|$)/.test(v); }
			/* CookieYes legacy (Cookie Law Info) */
			if (cookie('viewed_cookie_policy') === 'yes') { return cookie('cookielawinfo-checkbox-advertisement') === 'yes'; }
		} catch (e) { /* no consent */ }
		return false;
	}
	var seen = [];
	function early() {
		if (!seen.length || !consent()) { return; }
		var list = seen; seen = [];
		for (var i = 0; i < list.length; i++) { if (list[i].parentNode) { player(list[i], false); } }
	}
	function hd() {
		var els = d.querySelectorAll('button.fpg-yt-hd'), i;
		if (!els.length) { return; }
		for (i = 0; i < els.length; i++) {
			var im = els[i].querySelector('img.fpg-yt-img');
			if (im) { thumb(im); }
		}
		if (!('IntersectionObserver' in window)) { return; }
		var io = new IntersectionObserver(function (list) {
			list.forEach(function (e) {
				if (e.isIntersecting) { io.unobserve(e.target); seen.push(e.target); }
			});
			early();
		}, { rootMargin: '200px 0px' });
		for (i = 0; i < els.length; i++) { io.observe(els[i]); }
		/* A choice made on this page: load the players already seen. */
		var later = function () { setTimeout(early, 0); };
		d.addEventListener('cookieyes_consent_update', later);
		d.addEventListener('wp_listen_for_consent_change', later);
		d.addEventListener('fpg_consent_change', later);
	}
	function ready() { bgs(); hd(); }
	if (d.readyState === 'loading') { d.addEventListener('DOMContentLoaded', ready); } else { ready(); }
})();
