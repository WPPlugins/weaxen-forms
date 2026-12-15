/* Weaxen Forms front end: sends the form without a page reload, shows errors beside each field, and runs
   conditional fields, calculations, steps and the optional human check. Without JavaScript the form still
   posts normally (every step shows, conditions do not hide anything, the server checks it all again). */
(function () {
	'use strict';

	function qsa(el, s) { return Array.prototype.slice.call(el.querySelectorAll(s)); }

	/* ---------- calculation: the same small grammar as the server, never eval ---------- */

	function num(v) {
		if (Array.isArray(v)) { return v.reduce(function (a, x) { return a + num(x); }, 0); }
		v = String(v === undefined || v === null ? '' : v).trim();
		return v !== '' && isFinite(v) ? parseFloat(v) : 0;
	}

	function calc(formula, vals) {
		formula = String(formula || '').toLowerCase().replace(/[^0-9a-z_{}+\-*\/().\s]/g, '').slice(0, 300);
		var re = /\s*(\d+\.?\d*|\.\d+|\{[a-z0-9_]+\}|[-+*\/()])/g;
		var t = [];
		var m;
		while ((m = re.exec(formula)) !== null) { t.push(m[1]); }
		if (!t.length || formula.replace(/\s*(\d+\.?\d*|\.\d+|\{[a-z0-9_]+\}|[-+*\/()])/g, '').trim() !== '') { return null; }
		var pos = 0;
		var fail = false;
		function expr() {
			var v = term();
			while (t[pos] === '+' || t[pos] === '-') { var op = t[pos++]; var r = term(); v = op === '+' ? v + r : v - r; }
			return v;
		}
		function term() {
			var v = factor();
			while (t[pos] === '*' || t[pos] === '/') { var op = t[pos++]; var r = factor(); v = op === '*' ? v * r : (r === 0 ? 0 : v / r); }
			return v;
		}
		function factor() {
			if (pos >= t.length) { fail = true; return 0; }
			var k = t[pos++];
			if (k === '-') { return -factor(); }
			if (k === '+') { return factor(); }
			if (k === '(') { var v = expr(); if (t[pos] !== ')') { fail = true; return 0; } pos++; return v; }
			if (k.charAt(0) === '{') { return num(vals[k.slice(1, -1)]); }
			if (isFinite(k)) { return parseFloat(k); }
			fail = true; return 0;
		}
		var out = expr();
		return fail || pos !== t.length ? null : out;
	}

	function fmt(n, d) {
		if (n === null || !isFinite(n)) { n = 0; }
		var p = Math.pow(10, d);
		return (Math.round((n + (n < 0 ? -1e-9 : 1e-9)) * p) / p).toFixed(d);
	}

	/* ---------- conditions: the same rules as the server ---------- */

	function test(have, op, want) {
		var list = Array.isArray(have) ? have.map(String) : [String(have === undefined ? '' : have)];
		var filled = list.some(function (x) { return x.length > 0; });
		if (op === 'filled') { return filled; }
		if (op === 'empty') { return !filled; }
		if (op === 'is') { return list.indexOf(want) > -1; }
		if (op === 'not') { return list.indexOf(want) < 0; }
		if (op === 'contains') { return want !== '' && list.some(function (x) { return x.toLowerCase().indexOf(want.toLowerCase()) > -1; }); }
		if (op === 'gt' || op === 'lt') {
			var v = list[0];
			if (v === '' || !isFinite(v) || want === '' || !isFinite(want)) { return false; }
			return op === 'gt' ? parseFloat(v) > parseFloat(want) : parseFloat(v) < parseFloat(want);
		}
		return false;
	}

	function visible(logic, vals) {
		if (!logic || !logic.rules || !logic.rules.length) { return true; }
		var any = logic.match === 'any';
		for (var i = 0; i < logic.rules.length; i++) {
			var r = logic.rules[i];
			var hit = test(vals[r.field], r.op, String(r.value || ''));
			if (any && hit) { return true; }
			if (!any && !hit) { return false; }
		}
		return !any;
	}

	var CFG = window.wxfoCfg || {};
	var CTRL = '[name^="wxfo_f["]';

	function read(el) {
		if (el.classList.contains('wxfo-type-name')) {
			return qsa(el, 'input').map(function (n) { return n.value.trim(); }).filter(Boolean).join(' ');
		}
		var cb = qsa(el, 'input[type=checkbox]');
		var radio = el.querySelector('input[type=radio]');
		var file = el.querySelector('input[type=file]');
		if (el.classList.contains('wxfo-type-consent')) { return cb[0] && cb[0].checked ? 'Yes' : ''; }
		if (cb.length) { return cb.filter(function (c) { return c.checked; }).map(function (c) { return c.value; }); }
		if (radio) { var r = el.querySelector('input[type=radio]:checked'); return r ? r.value : ''; }
		if (file) { return file.files && file.files[0] ? file.files[0].name : ''; }
		var i = el.querySelector(CTRL);
		return i ? String(i.value).trim() : '';
	}

	function refresh(form) {
		var vals = {};
		qsa(form, 'input[type=hidden][name^="wxfo_f["]').forEach(function (h) {
			vals[h.name.slice(7, -1)] = h.value;
		});
		qsa(form, '.wxfo-field').forEach(function (el) {
			var logic = null;
			if (el.hasAttribute('data-logic')) { try { logic = JSON.parse(el.getAttribute('data-logic')); } catch (e) { logic = null; } }
			var show = visible(logic, vals);
			if (el.hidden === show) {
				el.hidden = !show;
				qsa(el, 'input,select,textarea').forEach(function (i) { i.disabled = !show; });
			}
			var name = el.getAttribute('data-name');
			if (!name) { return; }
			if (el.classList.contains('wxfo-type-calc')) {
				var d = parseInt(el.getAttribute('data-decimals'), 10) || 0;
				var r = show ? fmt(calc(el.getAttribute('data-formula'), vals), d) : '';
				var out = el.querySelector('.wxfo-calc-out');
				if (out) { out.textContent = (el.getAttribute('data-prefix') || '') + (r === '' ? fmt(0, d) : r) + (el.getAttribute('data-suffix') || ''); }
				vals[name] = r;
				return;
			}
			vals[name] = show ? read(el) : '';
		});
	}

	/* ---------- steps ---------- */

	function steps(form) {
		var list = qsa(form, '.wxfo-step');
		if (!list.length) { return null; }
		var cur = 0;
		var bar = form.querySelector('.wxfo-progress');
		form.classList.add('wxfo-js-steps');
		if (bar) { bar.hidden = false; }

		function active(i) {
			if (i === list.length - 1) { return true; } // The last step holds the submit button.
			return qsa(list[i], '.wxfo-field').some(function (f) { return !f.hidden; });
		}
		function show(i) {
			cur = i;
			list.forEach(function (s, j) { s.classList.toggle('is-current', j === i); });
			if (bar) {
				var shown = list.filter(function (s, j) { return active(j); });
				var n = shown.indexOf(list[i]) + 1;
				var span = bar.querySelector('.wxfo-progress-bar span');
				if (span) { span.style.width = Math.round(n / shown.length * 100) + '%'; }
				var tx = bar.querySelector('.wxfo-progress-text');
				if (tx) { tx.textContent = n + ' / ' + shown.length + ' – ' + (list[i].getAttribute('data-title') || ''); }
			}
		}
		function valid(i) {
			var bad = qsa(list[i], 'input,select,textarea').filter(function (x) { return !x.disabled && !x.checkValidity(); })[0];
			if (bad) { bad.reportValidity(); return false; }
			return true;
		}
		function go(d) {
			var j = cur + d;
			while (j >= 0 && j < list.length && !active(j)) { j += d; }
			if (j < 0 || j >= list.length) { return; }
			if (d > 0 && !valid(cur)) { return; }
			show(j);
			var f = list[j].querySelector(CTRL + ':not([type=hidden])');
			if (f && !f.disabled) { f.focus({ preventScroll: true }); }
			form.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
		}

		form.addEventListener('click', function (e) {
			if (e.target.closest && e.target.closest('.wxfo-next')) { go(1); }
			if (e.target.closest && e.target.closest('.wxfo-prev')) { go(-1); }
		});
		form.addEventListener('keydown', function (e) {
			if (e.key === 'Enter' && cur < list.length - 1 && e.target.tagName !== 'TEXTAREA' && e.target.tagName !== 'BUTTON') { e.preventDefault(); go(1); }
		});
		form.addEventListener('wxfo:step', function (e) { show(e.detail); });
		show(0);
		return { show: show, index: function (el) { for (var k = 0; k < list.length; k++) { if (list[k].contains(el)) { return k; } } return 0; }, current: function () { return cur; }, last: list.length - 1 };
	}

	/* ---------- human check ---------- */

	function captcha(form) {
		var box = form.querySelector('.wxfo-captcha');
		if (!box) { return null; }
		var p = box.getAttribute('data-provider');
		var key = box.getAttribute('data-sitekey');
		var api = { provider: p, id: null };
		var tries = 0;
		if (p === 'turnstile' || p === 'recaptcha_v2') {
			var t = setInterval(function () {
				var g = p === 'turnstile' ? window.turnstile : window.grecaptcha;
				if (g && (p === 'turnstile' || g.render)) {
					clearInterval(t);
					var go = function () { api.id = g.render(box, { sitekey: key }); };
					if (p === 'recaptcha_v2' && g.ready) { g.ready(go); } else { go(); }
				} else if (++tries > 100) { clearInterval(t); }
			}, 100);
		}
		api.reset = function () {
			var g = p === 'turnstile' ? window.turnstile : window.grecaptcha;
			if (g && api.id !== null && g.reset) { g.reset(api.id); }
		};
		api.token = function () {
			var i = form.querySelector('[name="cf-turnstile-response"],[name="g-recaptcha-response"]');
			return i ? i.value : '';
		};
		api.v3 = function () {
			return new Promise(function (resolve, reject) {
				if (!window.grecaptcha || !grecaptcha.ready) { reject(); return; }
				grecaptcha.ready(function () {
					grecaptcha.execute(key, { action: 'wxfo_submit' }).then(function (tok) {
						var h = form.querySelector('input[name="wxfo_captcha"]');
						if (h) { h.value = tok; }
						resolve();
					}, reject);
				});
			});
		};
		return api;
	}

	/* ---------- phone: country list and international format (the helper ships inside the plugin) ---------- */

	function phones(form) {
		var out = [];
		if (!window.intlTelInput) { return out; }
		qsa(form, '.wxfo-type-tel input[type=tel]').forEach(function (input) {
			var iti = window.intlTelInput(input, {
				initialCountry: input.getAttribute('data-country') || 'us',
				separateDialCode: true,
				countrySearch: true,
				i18n: { searchPlaceholder: CFG.search || 'Search' }
			});
			function check() {
				var ok = true;
				if (input.value.trim() !== '' && window.intlTelInput.utils) { ok = !!iti.isValidNumber(); }
				input.setCustomValidity(ok ? '' : (CFG.badPhone || 'Enter a valid phone number.'));
			}
			input.addEventListener('input', check);
			input.addEventListener('countrychange', check);
			if (iti.promise && iti.promise.then) { iti.promise.then(check, function () {}); }
			out.push({ input: input, iti: iti });
		});
		return out;
	}

	// The number in international form (+2348031234567), whatever the visitor typed and whichever flag is chosen.
	function e164(p) {
		var n = '';
		try { n = p.iti.getNumber() || ''; } catch (e) { n = ''; }
		if (!n) {
			var d = (p.input.value || '').replace(/\D/g, '');
			var c = p.iti.getSelectedCountryData ? p.iti.getSelectedCountryData() : null;
			if (d && c && c.dialCode) { n = '+' + c.dialCode + d.replace(/^0+/, ''); }
		}
		return n;
	}

	/* ---------- date: calendar ---------- */

	function dates(form) {
		if (!window.flatpickr) { return; }
		qsa(form, '.wxfo-type-date input').forEach(function (input) {
			var key = String(CFG.locale || '').replace('-', '_');
			var base = (window.flatpickr.l10ns && key && window.flatpickr.l10ns[key]) || (window.flatpickr.l10ns && window.flatpickr.l10ns.default) || {};
			var min = input.getAttribute('min');
			var max = input.getAttribute('max');
			input.removeAttribute('min');
			input.removeAttribute('max');
			window.flatpickr(input, {
				altInput: true,
				altInputClass: 'wxfo-date-alt',
				altFormat: input.getAttribute('data-format') || 'd/m/Y',
				dateFormat: 'Y-m-d',
				allowInput: false,
				disableMobile: true,
				minDate: min || null,
				maxDate: max || null,
				defaultDate: input.value || null,
				locale: Object.assign({}, base, { firstDayOfWeek: typeof CFG.weekStart === 'number' ? CFG.weekStart : 1 })
			});
		});
	}

	/* ---------- the form ---------- */

	function clearErrors(form) {
		qsa(form, '.wxfo-error').forEach(function (e) { e.hidden = true; e.textContent = ''; });
		qsa(form, '.wxfo-field.has-error').forEach(function (f) { f.classList.remove('has-error'); });
	}

	function status(form, text, kind) {
		var s = form.querySelector('.wxfo-status');
		s.textContent = text;
		s.hidden = !text;
		s.className = 'wxfo-status' + (kind ? ' is-' + kind : '');
	}

	function init(form) {
		var st = steps(form);
		var cap = captcha(form);
		var tels = phones(form);
		dates(form);
		refresh(form);
		form.addEventListener('input', function () { refresh(form); });
		form.addEventListener('change', function () { refresh(form); });

		form.addEventListener('submit', function (ev) {
			if (!window.fetch || !window.FormData) { return; }
			ev.preventDefault();

			// A step form submitted early (Enter key) moves on instead.
			if (st && st.current() < st.last) { var nx = form.querySelector('.wxfo-step.is-current .wxfo-next'); if (nx) { nx.click(); } return; }

			clearErrors(form);
			var btn = form.querySelector('.wxfo-submit');
			var label = btn.textContent;
			status(form, '', '');

			// Files: a quick size check so people do not wait for an upload that will be refused.
			var tooBig = qsa(form, 'input[type=file]').filter(function (f) {
				var max = (parseInt(f.getAttribute('data-max'), 10) || 5) * 1048576;
				return !f.disabled && f.files && f.files[0] && f.files[0].size > max;
			})[0];
			if (tooBig) {
				var fe = tooBig.closest('.wxfo-field');
				var em = fe.querySelector('.wxfo-error');
				em.textContent = 'That file is larger than ' + tooBig.getAttribute('data-max') + ' MB.';
				em.hidden = false;
				fe.classList.add('has-error');
				if (st) { st.show(st.index(fe)); }
				return;
			}

			if (cap && cap.provider !== 'recaptcha_v3' && !cap.token()) {
				status(form, form.getAttribute('data-captcha') || 'Please complete the check.', 'error');
				return;
			}

			btn.disabled = true;
			btn.textContent = form.getAttribute('data-sending');
			var ready = cap && cap.provider === 'recaptcha_v3' ? cap.v3() : Promise.resolve();

			ready.then(function () {
				var fd = new FormData(form);
				tels.forEach(function (p) {
					if (!p.input.disabled && p.input.value.trim() !== '') { fd.set(p.input.name, e164(p)); }
				});
				fd.append('wxfo_url', window.location.href);
				var ep = form.getAttribute('data-endpoint');
				var send = function () { return fetch(ep, { method: 'POST', body: fd, credentials: 'same-origin' }); };
				return send().then(function (r) {
					if (r.status !== 403) { return r; }
					// The page was cached longer than a nonce lives: get a new one and send once more.
					return fetch(ep.replace('/submit/', '/nonce/'), { credentials: 'same-origin', cache: 'no-store' })
						.then(function (n) { return n.json(); })
						.then(function (n) { if (n && n.nonce) { fd.set('wxfo_n', n.nonce); } return send(); });
				});
			}).then(function (r) { return r.json().then(function (j) { return { code: r.status, body: j }; }); })
				.then(function (r) {
					var b = r.body || {};
					if (b.ok) {
						if (b.redirect) { window.location.href = b.redirect; return; }
						var done = document.createElement('p');
						done.className = 'wxfo-done';
						done.setAttribute('role', 'status');
						done.textContent = b.message || '';
						form.parentNode.replaceChild(done, form);
						done.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
						return;
					}
					var first = null;
					Object.keys(b.errors || {}).forEach(function (name) {
						var f = form.querySelector('.wxfo-field[data-name="' + name + '"]');
						if (!f) { return; }
						var e = f.querySelector('.wxfo-error');
						e.textContent = b.errors[name];
						e.hidden = false;
						f.classList.add('has-error');
						first = first || f;
					});
					status(form, b.message || form.getAttribute('data-fail'), 'error');
					if (first) {
						if (st) { st.show(st.index(first)); }
						var i = first.querySelector(CTRL + ':not([type=hidden]),.wxfo-date-alt');
						if (i) { i.focus(); }
					}
					if (cap) { cap.reset(); }
					btn.disabled = false;
					btn.textContent = label;
				})
				.catch(function () {
					status(form, form.getAttribute('data-fail'), 'error');
					if (cap) { cap.reset(); }
					btn.disabled = false;
					btn.textContent = label;
				});
		});
	}

	qsa(document, 'form.wxfo-form').forEach(init);
})();
