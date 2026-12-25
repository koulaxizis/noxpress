/* Cookie Choices — «Έλεγχος σελίδων» (admin only). Opens each page of the
   site in a hidden same-origin iframe in this browser, without consent,
   and reports cookies and storage keys that are not in the list, and
   third-party hosts that loaded before consent. The admin's own
   ckc_consent cookie is set aside for the run and put back at the end.
   Nothing is sent anywhere. */
(function (w, d) {
	var cfgEl = d.getElementById('ckc-check-cfg'), btn = d.getElementById('ckc-check-run');
	if (!cfgEl || !btn) { return; }
	var cfg = JSON.parse(cfgEl.textContent), t = cfg.t;
	var seen = {};
	var out = d.getElementById('ckc-check-out'), stateEl = d.getElementById('ckc-check-state'), box = d.getElementById('ckc-check-frames');

	function known(name, storage) {
		for (var i = 0; i < cfg.known.length; i++) {
			var k = cfg.known[i];
			if (k[2] !== storage) { continue; }
			if ('p' === k[1] ? 0 === name.indexOf(k[0]) : name === k[0]) { return true; }
		}
		return false;
	}
	function cookies() {
		return d.cookie.split(';').map(function (kv) { return kv.split('=')[0].replace(/^\s+|\s+$/g, ''); }).filter(Boolean);
	}
	function keys(store) {
		var o = [];
		try { for (var i = 0; i < store.length; i++) { o.push(store.key(i)); } } catch (e) { /* blocked */ }
		return o;
	}
	function esc(s) { var p = d.createElement('span'); p.textContent = s; return p.innerHTML; }
	function getCookie() { var m = d.cookie.match(/(?:^|;\s*)ckc_consent=([^;]+)/); return m ? m[1] : null; }
	function setCookie(v) {
		d.cookie = 'ckc_consent=' + (null === v ? '; Max-Age=0' : v + '; Max-Age=15811200') + '; path=/; SameSite=Lax' + ('https:' === location.protocol ? '; Secure' : '');
	}

	function one(url) {
		return new Promise(function (resolve) {
			var f = d.createElement('iframe'), done = false;
			f.setAttribute('aria-hidden', 'true');
			f.width = 1280; f.height = 800;
			f.style.cssText = 'position:absolute;left:-10000px;top:0;width:1280px;height:800px';
			function finish() {
				if (done) { return; }
				done = true;
				var r = { url: url, unknown: [], third: [], blocked: false };
				try {
					var win = f.contentWindow, doc = f.contentDocument;
					if (!doc || !win) { throw new Error('no doc'); }
					/* Only what is new since the start of the run (the jar is shared). */
					function add(kind, n) {
						var k = kind + ': ' + n;
						if (!seen[k] && !known(n, kind)) { seen[k] = 1; r.unknown.push(k); }
					}
					cookies().forEach(function (n) { if ('ckc_consent' !== n) { add('cookie', n); } });
					keys(win.localStorage).forEach(function (n) { add('localStorage', n); });
					keys(win.sessionStorage).forEach(function (n) { add('sessionStorage', n); });
					var hosts = {};
					(win.performance && win.performance.getEntriesByType ? win.performance.getEntriesByType('resource') : []).forEach(function (e) {
						try {
							var h = new URL(e.name).hostname;
							if (h && h !== cfg.host && h.slice(-cfg.host.length - 1) !== '.' + cfg.host) { hosts[h] = 1; }
						} catch (x) { /* data: or blob: */ }
					});
					r.third = Object.keys(hosts);
				} catch (e) { r.blocked = true; }
				f.parentNode.removeChild(f);
				resolve(r);
			}
			f.onload = function () { setTimeout(finish, cfg.wait); };
			setTimeout(finish, cfg.wait + 15000);
			box.appendChild(f);
			f.src = url;
		});
	}

	btn.addEventListener('click', function () {
		var pages = d.getElementById('ckc-check-pages').value.split(/\s+/).filter(function (u) {
			try { return new URL(u, location.href).hostname === location.hostname; } catch (e) { return false; }
		}).slice(0, 15);
		if (!pages.length) { return; }
		btn.disabled = true;
		var mine = getCookie();
		setCookie(null);
		seen = {};
		cookies().forEach(function (n) { seen['cookie: ' + n] = 1; });
		keys(w.localStorage).forEach(function (n) { seen['localStorage: ' + n] = 1; });
		var rows = [], i = 0;
		function next() {
			if (i >= pages.length) {
				setCookie(mine);
				btn.disabled = false;
				stateEl.textContent = t.done + (mine ? ' ' + t.restored : '');
				return;
			}
			stateEl.textContent = t.running + ' ' + (i + 1) + '/' + pages.length;
			one(pages[i]).then(function (r) {
				rows.push(r);
				var h = '<table class="widefat striped ckc-table"><thead><tr><th>' + esc(t.page) + '</th><th>' + esc(t.unknown) + '</th><th>' + esc(t.third) + '</th></tr></thead><tbody>';
				rows.forEach(function (x) {
					h += '<tr><td><a href="' + esc(x.url) + '" target="_blank" rel="noopener">' + esc(x.url) + '</a></td>';
					if (x.blocked) {
						h += '<td colspan="2">' + esc(t.blocked) + '</td></tr>';
						return;
					}
					h += '<td>' + (x.unknown.length ? esc(x.unknown.join(', ')) : esc(t.ok)) + '</td><td>' + (x.third.length ? esc(x.third.join(', ')) : esc(t.ok)) + '</td></tr>';
				});
				out.innerHTML = h + '</tbody></table>';
				i++;
				next();
			});
		}
		next();
	});
}(window, document));
