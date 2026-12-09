/*!
 * Kuvelo v1.2.0 — front-end script.
 * Works on WordPress pages (config via window.KUVELO_CONFIG) and on static pages:
 *   <script src=".../kuvelo-popup.js" data-kuvelo-api="https://site/wp-json/kuvelo/v1/" defer></script>
 */
(function () {
	'use strict';

	if (window.__kuveloPopupLoaded) {
		return;
	}
	window.__kuveloPopupLoaded = true;

	var KEY = 'kuvelo_popup_v1';
	var COOKIE = 'kuvelo_popup';
	var HOUR = 3600000;
	var DAY = 86400000;

	/* ---------- configuration ---------- */

	var script = document.currentScript || document.querySelector('script[data-kuvelo-api]');
	var cfg = {};
	if (window.KUVELO_CONFIG && typeof window.KUVELO_CONFIG === 'object') {
		cfg = window.KUVELO_CONFIG;
	}
	if (script && script.getAttribute('data-kuvelo-api')) {
		cfg = { api: script.getAttribute('data-kuvelo-api') };
		if (script.hasAttribute('data-kuvelo-quiet')) { cfg.quiet = parseInt(script.getAttribute('data-kuvelo-quiet'), 10); }
		if (script.hasAttribute('data-kuvelo-lazy')) {
			// Injected by the static-page snippet, which already waited after "load".
			cfg.lazy = 1;
			cfg.loadAt = parseInt(script.getAttribute('data-kuvelo-lazy'), 10) || Date.now();
		}
	}
	// Quiet period after page load before any network work, so the popup never competes with the page's own loading.
	var QUIET = typeof cfg.quiet === 'number' && isFinite(cfg.quiet) ? Math.max(0, Math.min(10000, cfg.quiet)) : 3000;

	function apiUrl(path, params) {
		var base = String(cfg.api || '');
		var qs = [];
		var k;
		for (k in params) {
			if (Object.prototype.hasOwnProperty.call(params, k)) {
				qs.push(encodeURIComponent(k) + '=' + encodeURIComponent(params[k]));
			}
		}
		var url;
		if (base.indexOf('?') !== -1) {
			url = base + path + (qs.length ? '&' + qs.join('&') : '');
		} else {
			url = base.replace(/\/?$/, '/') + path + (qs.length ? '?' + qs.join('&') : '');
		}
		return url;
	}

	function getJSON(url, withAuth) {
		var opts = { method: 'GET', credentials: withAuth ? 'same-origin' : 'omit', cache: 'no-store', headers: { Accept: 'application/json' } };
		if (withAuth && cfg.nonce) {
			opts.headers['X-WP-Nonce'] = cfg.nonce;
		}
		var timer = null;
		if (typeof AbortController === 'function') {
			var ctrl = new AbortController();
			opts.signal = ctrl.signal;
			timer = setTimeout(function () { ctrl.abort(); }, 12000);
		}
		return fetch(url, opts).then(function (r) {
			if (timer) { clearTimeout(timer); }
			return r.json().catch(function () { return {}; }).then(function (j) {
				j = j && typeof j === 'object' ? j : {};
				j.__status = r.status;
				return j;
			});
		});
	}

	/* ---------- "already seen" storage ---------- */

	function readRec() {
		var raw = null;
		try { raw = window.localStorage.getItem(KEY); } catch (e) { raw = null; }
		if (!raw) {
			var m = document.cookie.match(new RegExp('(?:^|;\\s*)' + COOKIE + '=([^;]+)'));
			if (m) {
				try { raw = decodeURIComponent(m[1]); } catch (e2) { raw = null; }
			}
		}
		if (!raw) { return null; }
		try {
			var r = JSON.parse(raw);
			if (r && typeof r.v === 'number' && typeof r.u === 'number') { return r; }
		} catch (e3) { /* ignore corrupt value */ }
		return null;
	}

	/**
	 * @param {number} version Campaign version.
	 * @param {number} until   0 = forever, otherwise a timestamp (ms).
	 */
	function writeRec(version, until) {
		var raw = JSON.stringify({ v: version, u: until });
		var stored = false;
		try {
			window.localStorage.setItem(KEY, raw);
			stored = window.localStorage.getItem(KEY) === raw;
		} catch (e) { stored = false; }
		if (!stored) {
			var maxAge = until ? Math.max(60, Math.ceil((until - Date.now()) / 1000)) : 63072000;
			document.cookie = COOKIE + '=' + encodeURIComponent(raw) + '; max-age=' + maxAge + '; path=/; SameSite=Lax' + (location.protocol === 'https:' ? '; Secure' : '');
		}
	}

	function clearRec() {
		try { window.localStorage.removeItem(KEY); } catch (e) { /* ignore */ }
		document.cookie = COOKIE + '=; max-age=0; path=/; SameSite=Lax';
	}

	function alreadyHandled(version) {
		var r = readRec();
		return !!(r && r.v >= version && (r.u === 0 || Date.now() < r.u));
	}

	/* ---------- styles (inside Shadow DOM, so theme CSS cannot break it) ---------- */

	var CSS = [
		':host{all:initial}',
		'*,*::before,*::after{box-sizing:border-box}',
		'.ov{position:fixed;top:0;right:0;bottom:0;left:0;display:flex;align-items:center;justify-content:center;',
		'padding:calc(16px + env(safe-area-inset-top,0px)) calc(16px + env(safe-area-inset-right,0px)) calc(16px + env(safe-area-inset-bottom,0px)) calc(16px + env(safe-area-inset-left,0px));',
		'background:rgba(0,0,0,var(--kuvelo-op,.75));opacity:0;transition:opacity .25s ease;overscroll-behavior:contain;-webkit-tap-highlight-color:transparent;',
		'font:400 15px/1.4 -apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Helvetica,Arial,sans-serif;color:#111;direction:ltr;text-align:left}',
		'.ov.open{opacity:1}',
		'.dlg{position:relative;display:flex;flex-direction:column;align-items:center;gap:10px;max-width:100%;max-height:100%;outline:none;transform:translateY(8px) scale(.97);transition:transform .25s ease}',
		'.ov.open .dlg{transform:none}',
		'.frame{position:relative;display:block;line-height:0;max-width:100%}',
		'.media{display:block;line-height:0;border-radius:12px;overflow:hidden;background:#222;box-shadow:0 20px 60px rgba(0,0,0,.45);text-decoration:none;outline:none}',
		'.media:focus-visible{box-shadow:0 0 0 3px #fff,0 0 0 6px #2563eb}',
		'.img{display:block;max-width:100%;height:auto;margin:0;padding:0;border:0;-webkit-user-drag:none;user-select:none}',
		'.x{position:absolute;top:8px;right:8px;z-index:2;display:flex;align-items:center;justify-content:center;width:40px;height:40px;min-width:0;min-height:0;margin:0;padding:0;',
		'border:2px solid rgba(255,255,255,.9);border-radius:50%;background:rgba(0,0,0,.65);color:#fff;cursor:pointer;box-shadow:0 2px 8px rgba(0,0,0,.4);',
		'font:inherit;line-height:1;appearance:none;-webkit-appearance:none;touch-action:manipulation;transition:background .15s ease,transform .15s ease}',
		'.x:hover{background:rgba(0,0,0,.9);transform:scale(1.06)}',
		'.x:focus{outline:none}',
		'.x:focus-visible{outline:3px solid #fff;outline-offset:2px}',
		'.x svg{width:18px;height:18px;display:block;pointer-events:none}',
		'@media (pointer:coarse){.x{width:44px;height:44px}.x svg{width:20px;height:20px}}',
		'.cp{display:flex;flex-wrap:wrap;align-items:center;justify-content:center;gap:8px 10px;padding:12px 14px;border-radius:12px;background:#fff;box-shadow:0 10px 30px rgba(0,0,0,.35)}',
		'.lbl{font-size:14px;color:#333}',
		'.code{font:700 17px/1.2 ui-monospace,SFMono-Regular,Menlo,Consolas,monospace;letter-spacing:.06em;padding:6px 10px;border:2px dashed #999;border-radius:8px;background:#f7f7f7;color:#111;word-break:break-all;user-select:all;-webkit-user-select:all}',
		'.cb{margin:0;padding:8px 14px;min-height:36px;border:0;border-radius:8px;background:#111;color:#fff;font-family:inherit;font-size:14px;font-weight:600;line-height:1;cursor:pointer;appearance:none;-webkit-appearance:none;touch-action:manipulation}',
		'.cb:hover{background:#333}',
		'.cb:focus{outline:none}',
		'.cb:focus-visible{outline:3px solid #2563eb;outline-offset:2px}',
		'@media (max-width:360px){.code{font-size:15px}.lbl{width:100%;text-align:center}}',
		'@media (prefers-reduced-motion:reduce){.ov,.dlg,.x{transition:none}.dlg{transform:none}}',
		'@media print{.ov{display:none}}'
	].join('');

	function applyStyles(root) {
		try {
			if ('adoptedStyleSheets' in root && typeof CSSStyleSheet === 'function') {
				var sheet = new CSSStyleSheet();
				sheet.replaceSync(CSS);
				root.adoptedStyleSheets = [sheet];
				return;
			}
		} catch (e) { /* fall back to <style> */ }
		var st = document.createElement('style');
		st.textContent = CSS;
		root.appendChild(st);
	}

	function safeHttpUrl(u) {
		try {
			var p = new URL(String(u), location.href);
			return (p.protocol === 'https:' || p.protocol === 'http:') ? p.href : '';
		} catch (e) { return ''; }
	}

	function num(v, min, max, def) {
		v = Number(v);
		if (!isFinite(v)) { return def; }
		return Math.min(max, Math.max(min, v));
	}

	/* ---------- popup ---------- */

	var current = null;

	function open(data, onShown) {
		if (current || !data || !data.image || !(data.__img || safeHttpUrl(data.image.url))) { return false; }
		var st = data.settings || {};
		var natW = num(data.image.width, 1, 10000, 600);
		var natH = num(data.image.height, 1, 10000, 600);
		var maxW = num(st.maxWidth, 200, 1600, 600);

		var host = document.createElement('div');
		host.setAttribute('data-kuvelo-popup', '');
		var hs = host.style;
		hs.setProperty('all', 'initial', 'important');
		hs.setProperty('position', 'fixed', 'important');
		hs.setProperty('top', '0', 'important');
		hs.setProperty('left', '0', 'important');
		hs.setProperty('width', '100%', 'important');
		hs.setProperty('height', '100%', 'important');
		hs.setProperty('z-index', '2147483647', 'important');
		hs.setProperty('display', 'block', 'important');

		var root = host.attachShadow ? host.attachShadow({ mode: 'open' }) : host;
		applyStyles(root);

		var ov = document.createElement('div');
		ov.className = 'ov';
		ov.style.setProperty('--kuvelo-op', String(num(st.opacity, 30, 95, 75) / 100));

		var dlg = document.createElement('div');
		dlg.className = 'dlg';
		dlg.setAttribute('role', 'dialog');
		dlg.setAttribute('aria-modal', 'true');
		dlg.setAttribute('aria-label', String(data.image.alt || 'Coupon'));
		dlg.tabIndex = -1;

		var closeBtn = document.createElement('button');
		closeBtn.type = 'button';
		closeBtn.className = 'x';
		closeBtn.setAttribute('aria-label', String(st.closeLabel || 'Close'));
		closeBtn.title = String(st.closeLabel || 'Close');
		var svgNS = 'http://www.w3.org/2000/svg';
		var svg = document.createElementNS(svgNS, 'svg');
		svg.setAttribute('viewBox', '0 0 24 24');
		svg.setAttribute('aria-hidden', 'true');
		svg.setAttribute('focusable', 'false');
		var path = document.createElementNS(svgNS, 'path');
		path.setAttribute('d', 'M5 5L19 19M19 5L5 19');
		path.setAttribute('stroke', 'currentColor');
		path.setAttribute('stroke-width', '3');
		path.setAttribute('stroke-linecap', 'round');
		path.setAttribute('fill', 'none');
		svg.appendChild(path);
		closeBtn.appendChild(svg);

		// The picture is painted on a <canvas>: canvases are not LCP candidates, so a
		// popup appearing after load can never become the page's "largest paint".
		var srcImg = data.__img || null;
		var canvas = document.createElement('canvas');
		var ctx2d = null;
		try { ctx2d = srcImg ? canvas.getContext('2d') : null; } catch (e0) { ctx2d = null; }
		var img;
		if (ctx2d) {
			img = canvas;
			img.setAttribute('role', 'img');
			img.setAttribute('aria-label', String(data.image.alt || ''));
		} else {
			img = document.createElement('img');
			img.alt = String(data.image.alt || '');
			img.width = natW;
			img.height = natH;
			img.decoding = 'async';
			img.draggable = false;
			img.src = srcImg ? srcImg.src : safeHttpUrl(data.image.url);
		}
		img.className = 'img';

		var linkUrl = data.link ? safeHttpUrl(data.link.url) : '';
		var media;
		if (linkUrl) {
			media = document.createElement('a');
			media.href = linkUrl;
			if (data.link.newTab) {
				media.target = '_blank';
			}
			media.rel = 'noopener noreferrer';
		} else {
			media = document.createElement('div');
		}
		media.className = 'media';
		media.appendChild(img);

		var frame = document.createElement('div');
		frame.className = 'frame';
		frame.appendChild(media);
		frame.appendChild(closeBtn);
		dlg.appendChild(frame);

		var copyBtn = null;
		var cpBox = null;
		if (data.coupon && data.coupon.code) {
			cpBox = document.createElement('div');
			cpBox.className = 'cp';
			if (data.coupon.label) {
				var lbl = document.createElement('span');
				lbl.className = 'lbl';
				lbl.textContent = String(data.coupon.label);
				cpBox.appendChild(lbl);
			}
			var code = document.createElement('span');
			code.className = 'code';
			code.textContent = String(data.coupon.code);
			cpBox.appendChild(code);
			copyBtn = document.createElement('button');
			copyBtn.type = 'button';
			copyBtn.className = 'cb';
			copyBtn.textContent = String(data.coupon.copy || 'Copy');
			cpBox.appendChild(copyBtn);
			dlg.appendChild(cpBox);
		}

		ov.appendChild(dlg);
		root.appendChild(ov);

		/* Exact sizing: fit inside the visible screen on any device, keep aspect ratio, never upscale. */
		function layout() {
			var cs = window.getComputedStyle(ov);
			var availW = ov.clientWidth - parseFloat(cs.paddingLeft) - parseFloat(cs.paddingRight);
			var availH = ov.clientHeight - parseFloat(cs.paddingTop) - parseFloat(cs.paddingBottom);
			var w = Math.min(natW, maxW, Math.max(availW, 50));
			var cpW = Math.floor(w);
			var fw = 1;
			var fh = 1;
			// Two passes: the coupon box height depends on its width (text wrapping).
			for (var pass = 0; pass < 2; pass++) {
				var h = availH;
				if (cpBox) {
					cpBox.style.width = cpW + 'px';
					h -= cpBox.offsetHeight + 10;
				}
				var scale = Math.min(w / natW, Math.max(h, 80) / natH);
				fw = Math.max(1, Math.floor(natW * scale));
				fh = Math.max(1, Math.floor(natH * scale));
				cpW = Math.floor(Math.min(w, Math.max(fw, 260)));
			}
			img.style.width = fw + 'px';
			img.style.height = fh + 'px';
			if (img === canvas) {
				// Sharp on retina screens, but never more pixels than the file has.
				var dpr = Math.min(window.devicePixelRatio || 1, 3);
				var bw = Math.max(1, Math.round(Math.min(fw * dpr, srcImg.naturalWidth || natW)));
				var bh = Math.max(1, Math.round(bw * natH / natW));
				if (canvas.width !== bw || canvas.height !== bh) {
					canvas.width = bw;
					canvas.height = bh;
					ctx2d.imageSmoothingEnabled = true;
					ctx2d.imageSmoothingQuality = 'high';
					ctx2d.drawImage(srcImg, 0, 0, bw, bh);
				}
			}
			if (cpBox) {
				cpBox.style.width = cpW + 'px';
			}
		}

		var prevFocus = document.activeElement;
		var html = document.documentElement;
		var body = document.body;
		var closed = false;
		// Scroll lock WITHOUT touching page styles: changing overflow on <html>/<body>
		// re-flows many themes (scrollbar, body{overflow-x:hidden}) = layout shift (CLS).
		// The overlay covers the whole screen, so blocking wheel/touch on it is enough.
		var SCROLL_KEYS = { ' ': 1, Spacebar: 1, PageUp: 1, PageDown: 1, End: 1, Home: 1, ArrowUp: 1, ArrowDown: 1, Up: 1, Down: 1 };
		function blockScroll(e) { if (e.cancelable) { e.preventDefault(); } }

		function focusables() {
			var list = [closeBtn];
			if (linkUrl) { list.push(media); }
			if (copyBtn) { list.push(copyBtn); }
			return list;
		}

		function onKey(e) {
			var target = e.composedPath ? e.composedPath()[0] : e.target;
			var onControl = !!(target && /^(BUTTON|A)$/.test(target.tagName));
			// Block page scrolling keys, but let Space activate a focused button.
			if (SCROLL_KEYS[e.key] && !(onControl && (e.key === ' ' || e.key === 'Spacebar'))) {
				e.preventDefault();
				return;
			}
			if (e.key === 'Escape' || e.key === 'Esc') {
				e.preventDefault();
				e.stopPropagation();
				close();
				return;
			}
			if (e.key === 'Tab') {
				var f = focusables();
				var active = root.activeElement || document.activeElement;
				var i = f.indexOf(active);
				e.preventDefault();
				var next = e.shiftKey ? (i <= 0 ? f.length - 1 : i - 1) : (i === -1 || i === f.length - 1 ? 0 : i + 1);
				f[next].focus();
			}
		}

		var raf = 0;
		function onResize() {
			if (raf) { return; }
			raf = window.requestAnimationFrame(function () { raf = 0; layout(); });
		}

		function close() {
			if (closed) { return; }
			closed = true;
			document.removeEventListener('keydown', onKey, true);
			window.removeEventListener('resize', onResize);
			window.removeEventListener('orientationchange', onResize);
			if (window.visualViewport) { window.visualViewport.removeEventListener('resize', onResize); }
			ov.classList.remove('open');
			var done = function () {
				if (host.parentNode) { host.parentNode.removeChild(host); }
				current = null;
				if (prevFocus && typeof prevFocus.focus === 'function' && document.contains(prevFocus)) {
					try { prevFocus.focus({ preventScroll: true }); } catch (e) { /* ignore */ }
				}
			};
			var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
			setTimeout(done, reduce ? 0 : 260);
		}

		closeBtn.addEventListener('click', function (e) { e.preventDefault(); e.stopPropagation(); close(); });
		ov.addEventListener('click', function (e) {
			if (e.target === ov && st.closeOnOverlay !== false) { close(); }
		});
		if (linkUrl) {
			media.addEventListener('click', function () { setTimeout(close, 0); });
		}
		if (copyBtn) {
			var resetTimer = 0;
			copyBtn.addEventListener('click', function (e) {
				e.preventDefault();
				var text = String(data.coupon.code);
				var ok = function () {
					copyBtn.textContent = String(data.coupon.copied || 'Copied!');
					clearTimeout(resetTimer);
					resetTimer = setTimeout(function () { copyBtn.textContent = String(data.coupon.copy || 'Copy'); }, 2000);
				};
				var fallback = function () {
					var ta = document.createElement('textarea');
					ta.value = text;
					ta.setAttribute('readonly', '');
					ta.style.cssText = 'position:fixed;top:0;left:0;width:1px;height:1px;opacity:0;';
					document.body.appendChild(ta);
					ta.select();
					try { ta.setSelectionRange(0, text.length); } catch (e2) { /* ignore */ }
					var res = false;
					try { res = document.execCommand('copy'); } catch (e3) { res = false; }
					document.body.removeChild(ta);
					copyBtn.focus();
					if (res) { ok(); }
				};
				if (navigator.clipboard && window.isSecureContext) {
					navigator.clipboard.writeText(text).then(ok, fallback);
				} else {
					fallback();
				}
			});
		}

		ov.addEventListener('wheel', blockScroll, { passive: false });
		ov.addEventListener('touchmove', blockScroll, { passive: false });
		(body || html).appendChild(host);
		layout();
		document.addEventListener('keydown', onKey, true);
		window.addEventListener('resize', onResize);
		window.addEventListener('orientationchange', onResize);
		if (window.visualViewport) { window.visualViewport.addEventListener('resize', onResize); }

		// Force a reflow so the fade-in transition runs.
		void ov.offsetWidth;
		ov.classList.add('open');
		try { closeBtn.focus({ preventScroll: true }); } catch (e4) { closeBtn.focus(); }

		current = { close: close };
		if (typeof onShown === 'function') { onShown(); }
		return true;
	}

	/** Picks the smallest file from srcset that is still sharp at the size it will be shown. */
	function pickSrc(data) {
		var image = data.image;
		var maxW = num(data.settings && data.settings.maxWidth, 200, 1600, 600);
		var cssW = Math.min(num(image.width, 1, 10000, 600), maxW, Math.max(200, (window.innerWidth || 600) - 32));
		var need = cssW * Math.min(window.devicePixelRatio || 1, 3);
		var best = '';
		var bestW = 0;
		String(image.srcset || '').split(',').forEach(function (part) {
			var m = /^\s*(\S+)\s+(\d+)w\s*$/.exec(part);
			if (!m) { return; }
			var u = safeHttpUrl(m[1]);
			var w = Number(m[2]);
			if (u && w >= need && (!best || w < bestW)) { best = u; bestW = w; }
		});
		return best || safeHttpUrl(image.url);
	}

	/** Downloads + decodes the image off-DOM (invisible to LCP), resolves with it. */
	function preload(url) {
		return new Promise(function (resolve, reject) {
			var im = new Image();
			var t = setTimeout(function () { reject(new Error('timeout')); }, 15000);
			im.decoding = 'async';
			im.onload = function () {
				clearTimeout(t);
				if (typeof im.decode === 'function') {
					im.decode().then(function () { resolve(im); }, function () { resolve(im); });
				} else {
					resolve(im);
				}
			};
			im.onerror = function () { clearTimeout(t); reject(new Error('image')); };
			im.src = url;
		});
	}

	function prepareAndOpen(data, onShown) {
		return preload(pickSrc(data)).then(function (im) {
			data.__img = im;
			open(data, onShown);
		});
	}

	function whenVisible(fn) {
		if (!document.hidden) { fn(); return; }
		var h = function () {
			if (!document.hidden) {
				document.removeEventListener('visibilitychange', h);
				fn();
			}
		};
		document.addEventListener('visibilitychange', h);
	}

	/* "Delay" counts from the moment the page finished loading. */
	function showWithDelay(data, loadAt, onShown) {
		var delay = num(data.settings && data.settings.delay, 0, 60, 1) * 1000;
		var wait = Math.max(0, delay - (Date.now() - loadAt));
		return preload(pickSrc(data)).then(function (im) {
			data.__img = im;
			setTimeout(function () {
				whenVisible(function () { open(data, onShown); });
			}, wait);
		});
	}

	/* ---------- main flow ---------- */

	function getParam(name) {
		var m = new RegExp('[?&]' + name + '=([^&#]*)').exec(location.search);
		return m ? decodeURIComponent(m[1].replace(/\+/g, ' ')) : '';
	}

	function runPreview(country) {
		var params = { preview: 1 };
		if (country) { params.country = String(country).toUpperCase().replace(/[^A-Z]/g, '').slice(0, 2); }
		return getJSON(apiUrl('popup', params), true).then(function (res) {
			if (res.show) {
				var wasOpen = !!current;
				if (current) { current.close(); }
				return new Promise(function (r) { setTimeout(r, wasOpen ? 300 : 0); })
					.then(function () { return prepareAndOpen(res); })
					.then(function () { return res; }, function () { return res; });
			}
			return res;
		});
	}

	/** Tells the server this IP has now seen the popup (for "once per IP"). */
	function sendSeen() {
		try {
			fetch(apiUrl('seen', {}), { method: 'POST', credentials: 'omit', keepalive: true, cache: 'no-store' }).catch(function () {});
		} catch (e) { /* ignore */ }
	}

	function run() {
		if (!cfg.api || typeof fetch !== 'function' || !window.JSON || typeof Promise !== 'function') { return; }
		if (window.top !== window.self && !cfg.allowInFrame) { return; }
		if (cfg.manual) { return; }
		var ua = navigator.userAgent || '';
		var preview = getParam('kuvelo_preview') === '1' && cfg.nonce;
		if (!preview && /bot|crawl|spider|slurp/i.test(ua) && !/cubot/i.test(ua)) { return; }

		if (preview) {
			runPreview(getParam('kuvelo_country'));
			return;
		}

		var startedAt = typeof cfg.loadAt === 'number' ? cfg.loadAt : Date.now();
		var versionPromise = typeof cfg.version === 'number'
			? Promise.resolve({ enabled: true, version: cfg.version })
			: getJSON(apiUrl('status', {}), false);

		versionPromise.then(function (st) {
			var version = Number(st && st.version) || 1;
			if (!st || !st.enabled || alreadyHandled(version)) { return null; }
			return getJSON(apiUrl('popup', {}), false).then(function (res) {
				if (res.show) {
					var v = Math.max(version, Number(res.version) || 1);
					var days = num(res.settings && res.settings.frequencyDays, 0, 365, 0);
					return showWithDelay(res, startedAt, function () {
						writeRec(v, days > 0 ? Date.now() + days * DAY : 0);
						sendSeen();
					});
				}
				switch (res.reason) {
					case 'country': writeRec(version, Date.now() + DAY); break;
					case 'seen': writeRec(version, Date.now() + DAY); break;
					case 'unknown': writeRec(version, Date.now() + HOUR); break;
					case 'rate': writeRec(version, Date.now() + 10 * 60000); break;
					default: break; // disabled/origin/errors: ask again next time.
				}
				return null;
			});
		}).catch(function () { /* network problems: stay silent, retry on next page view */ });
	}

	window.KuveloPopup = {
		/** Shows the popup for admins (preview), ignoring "already seen". */
		preview: runPreview,
		/** Forget that this browser has seen the popup (for testing). */
		reset: clearRec,
		close: function () { if (current) { current.close(); } }
	};

	// Never compete with the page itself: start only after "load" + a quiet period,
	// when the browser is idle. (On WordPress the inline loader already waited.)
	function afterLoad(fn) {
		var idle = function () {
			if (typeof window.requestIdleCallback === 'function') {
				window.requestIdleCallback(fn, { timeout: 3000 });
			} else {
				fn();
			}
		};
		if (cfg.lazy) { idle(); return; }
		var go = function () {
			if (typeof cfg.loadAt !== 'number') { cfg.loadAt = Date.now(); }
			setTimeout(idle, QUIET);
		};
		if (document.readyState === 'complete') { go(); } else { window.addEventListener('load', go); }
	}
	afterLoad(run);
})();
