/*
 * Lejek: ankieta krok po kroku i wybór terminu rozmowy.
 * Treść wstawiamy wyłącznie przez textContent (bez innerHTML), więc tekst z ankiety nie może stać się kodem.
 */
(function () {
	'use strict';

	function h(tag, attrs, kids) {
		var e = document.createElement(tag);
		if (attrs) {
			Object.keys(attrs).forEach(function (k) {
				var v = attrs[k];
				if (v === null || v === undefined || v === false) { return; }
				if (k === 'text') { e.textContent = v; }
				else if (k === 'on') { Object.keys(v).forEach(function (ev) { e.addEventListener(ev, v[ev]); }); }
				else { e.setAttribute(k, v === true ? '' : v); }
			});
		}
		(kids || []).forEach(function (c) { if (c) { e.appendChild(typeof c === 'string' ? document.createTextNode(c) : c); } });
		return e;
	}

	/** Tekst z akapitami: pusta linia = nowy akapit, pojedyncza = nowa linia. */
	function paras(text, cls) {
		var box = h('div', { 'class': cls });
		String(text || '').split(/\n\s*\n/).forEach(function (p) {
			if (!p.trim()) { return; }
			var el = h('p');
			p.split('\n').forEach(function (line, i) {
				if (i) { el.appendChild(h('br')); }
				el.appendChild(document.createTextNode(line));
			});
			box.appendChild(el);
		});
		return box;
	}

	function url(base, path, query) {
		var u = base + path;
		if (query) { u += (u.indexOf('?') === -1 ? '?' : '&') + query; }
		return u;
	}

	function call(cfg, method, path, body, query) {
		var headers = { 'Content-Type': 'application/json' };
		if (cfg.nonce) { headers['X-WP-Nonce'] = cfg.nonce; }
		return fetch(url(cfg.api, path, query), {
			method: method,
			headers: headers,
			body: body ? JSON.stringify(body) : undefined,
			credentials: 'same-origin',
			cache: 'no-store'
		}).then(function (r) {
			return r.json().catch(function () { return {}; }).then(function (d) { return { status: r.status, data: d || {} }; });
		}).catch(function () {
			return { status: 0, data: { message: 'Connection problem. Please check your internet and try again.' } };
		});
	}

	function cookie(n) {
		var m = document.cookie.match('(?:^|; )' + n + '=([^;]*)');
		return m ? decodeURIComponent(m[1]) : '';
	}

	function store(k, v) {
		try { if (v === null) { sessionStorage.removeItem(k); } else { sessionStorage.setItem(k, JSON.stringify(v)); } } catch (e) {}
	}

	function load(k) {
		try { return JSON.parse(sessionStorage.getItem(k) || 'null'); } catch (e) { return null; }
	}

	/** Lead tej przeglądarki: w karcie i dodatkowo przez 14 dni, żeby po powrocie na stronę klient widział swoje potwierdzenie. */
	var KEEP_DAYS = 14;
	function rememberLead(token) {
		store('lejek_lead', token);
		try { localStorage.setItem('lejek_lead_keep', JSON.stringify({ t: token, x: Date.now() + KEEP_DAYS * 864e5 })); } catch (e) {}
	}
	function forgetLead() {
		store('lejek_lead', null);
		try { localStorage.removeItem('lejek_lead_keep'); } catch (e) {}
	}
	function recallLead() {
		var t = load('lejek_lead');
		if (/^[a-f0-9]{32}$/.test(t || '')) { return t; }
		try {
			var k = JSON.parse(localStorage.getItem('lejek_lead_keep') || 'null');
			if (k && /^[a-f0-9]{32}$/.test(k.t || '') && k.x > Date.now()) { store('lejek_lead', k.t); return k.t; }
			localStorage.removeItem('lejek_lead_keep');
		} catch (e) {}
		return '';
	}

	/** Zdarzenie piksela Meta i Clarity: raz na leada w tej przeglądarce. */
	// events.pixel === false: lead z odpowiedzią z listy „bez piksela” (np. brak budżetu) – Clarity tak, Meta nie.
	function withoutPixel(events) {
		if (!events) { return events; }
		var out = {};
		for (var k in events) { if (Object.prototype.hasOwnProperty.call(events, k)) { out[k] = events[k]; } }
		out.pixel = false;
		return out;
	}

	function track(key, events, token) {
		if (!events || !token) { return; }
		var v = parseFloat(events[key]) || 0;
		try {
			var k = 'lejek_ev_' + key + '_' + token;
			if (localStorage.getItem(k)) { return; }
			localStorage.setItem(k, '1');
		} catch (e) {}
		try { if (window.clarity) { window.clarity('event', 'lejek_' + key); window.clarity('set', 'lejek_' + key, 'yes'); } } catch (e) {}
		if (v <= 0 || events.pixel === false) { return; }
		try {
			if (window.fbq) {
				window.fbq('track', events.name || 'Purchase', { value: v, currency: events.currency || 'USD', content_name: 'lejek_' + key }, { eventID: 'lejek-' + key + '-' + token });
			}
		} catch (e) {}
	}

	function utm() {
		var q = new URLSearchParams(location.search), t = {};
		try { t = JSON.parse(cookie('lejek_utm') || '{}') || {}; } catch (e) { t = {}; }
		return {
			utm_source: q.get('utm_source') || t.source || '',
			utm_medium: q.get('utm_medium') || t.medium || '',
			utm_campaign: q.get('utm_campaign') || t.campaign || ''
		};
	}

	/* ---------- Ankieta ---------- */

	function Form(root, cfg) {
		var def = cfg.def, qs = def.questions, key = 'lejek_form_' + cfg.form;
		if (cfg.draft) { def.events = null; } // Podgląd szkicu: bez zdarzeń piksela.
		var saved = load(key) || {};
		var st = {
			step: typeof saved.step === 'number' ? saved.step : (def.cover ? -1 : 0),
			answers: saved.answers || {},
			token: saved.token || null,
			starting: null,
			busy: false
		};
		var bar = h('i', { style: 'width:0' });
		var progress = h('div', { 'class': 'lf-progress', 'aria-hidden': 'true' }, [bar]);
		var stage = h('div', { 'class': 'lf-stage', 'aria-live': 'polite' });
		var hp = h('input', { type: 'text', name: 'website', tabindex: '-1', autocomplete: 'off', 'class': 'lf-hp', 'aria-hidden': 'true' });
		root.appendChild(progress);
		root.appendChild(stage);
		root.appendChild(hp);
		if (cfg.draft) {
			root.insertBefore(h('div', { 'class': 'lf-draft', text: 'Draft preview: submissions are saved but not sent to automations.' }), stage);
		}

		function persist() { store(key, { step: st.step, answers: st.answers, token: st.token }); }

		/* Rozgałęzienie (show_if): pytanie widać tylko przy wybranej odpowiedzi na wcześniejsze pytanie. */
		function visible(i) {
			var c = qs[i] && qs[i].show_if;
			if (!c) { return true; }
			var a = st.answers[c.question];
			return !!a && c.options.indexOf(a) !== -1;
		}
		function nextIndex(i) {
			for (var j = i + 1; j < qs.length; j++) { if (visible(j)) { return j; } }
			return -1;
		}
		function prevIndex(i) {
			for (var j = i - 1; j >= 0; j--) { if (visible(j)) { return j; } }
			return -1;
		}
		function position(i) {
			var n = 0;
			for (var j = 0; j <= i && j < qs.length; j++) { if (visible(j)) { n++; } }
			return n;
		}
		function total() {
			var n = 0;
			for (var j = 0; j < qs.length; j++) { if (visible(j)) { n++; } }
			return n || qs.length;
		}
		/** Odpowiedzi tylko z widocznej ścieżki (po zmianie odpowiedzi stare z drugiej ścieżki nie idą dalej). */
		function pathAnswers() {
			var out = {};
			for (var j = 0; j < qs.length; j++) {
				if (visible(j) && st.answers[qs[j].id] !== undefined) { out[qs[j].id] = st.answers[qs[j].id]; }
			}
			return out;
		}

		function ensureStarted() {
			if (st.token) { return Promise.resolve(st.token); }
			if (st.starting) { return st.starting; }
			var body = utm();
			body.vid = cookie('lejek_vid');
			body.page = location.href.split('#')[0];
			st.starting = call(cfg, 'POST', 'form/' + cfg.form + '/start', body).then(function (r) {
				st.starting = null;
				if (r.status === 200 && r.data.token) {
					st.token = r.data.token;
					persist();
					track('start', def.events, st.token);
					return st.token;
				}
				throw new Error(r.data.message || 'Something went wrong. Please try again.');
			});
			return st.starting;
		}

		var saveTimer = null;
		function saveProgress() {
			clearTimeout(saveTimer);
			saveTimer = setTimeout(function () {
				if (!st.token) { return; }
				call(cfg, 'POST', 'form/save', { token: st.token, step: Math.max(0, st.step), answers: pathAnswers() });
			}, 400);
		}

		function setProgress() {
			var p = st.step < 0 ? 0 : Math.min(100, Math.round((position(st.step) - 1) / total() * 100));
			bar.style.width = p + '%';
		}

		function show(nodes) {
			stage.textContent = '';
			var wrap = h('div', { 'class': 'lf-fade' }, nodes);
			stage.appendChild(wrap);
			setProgress();
			var f = wrap.querySelector('input,button.lf-opt[aria-pressed="true"],button.lf-btn,button.lf-opt');
			if (f && st.step >= 0) { try { f.focus({ preventScroll: true }); } catch (e) { f.focus(); } }
		}

		function cover() {
			var c = def.cover, err = h('p', { 'class': 'lf-err', role: 'alert' });
			var btn = h('button', { type: 'button', 'class': 'lf-btn', text: c.button, on: { click: function () {
				btn.disabled = true;
				ensureStarted().then(function () { go(0); }, function (e) { btn.disabled = false; err.textContent = e.message; });
			} } });
			show([h('h1', { 'class': 'lf-h1', text: c.title }), paras(c.subtitle, 'lf-sub'), btn, err]);
		}

		function valid(q, v) {
			if (!v) { return q.required ? 'Please fill this in.' : ''; }
			if (q.type === 'email' && !/^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(v)) { return 'Please enter a valid email address.'; }
			if (q.type === 'phone') {
				var d = v.replace(/\D/g, '');
				if (d.length < 10 || d.length > 15) { return 'Please enter a valid phone number with area code.'; }
			}
			return '';
		}

		function question(i, message) {
			var q = qs[i], err = h('p', { 'class': 'lf-err', role: 'alert', text: message || '' });
			var nodes = [];
			var prev = prevIndex(i);
			if (prev >= 0 || def.cover) {
				nodes.push(h('button', { type: 'button', 'class': 'lf-back', text: '← Back', on: { click: function () { go(prev); } } }));
			}
			var li = q.label_if, text = q.label;
			if (li && st.answers[li.question] && li.options.indexOf(st.answers[li.question]) !== -1) { text = li.label; }
			var label = h('h2', { 'class': 'lf-q', id: 'lf-q-' + i }, [h('span', { 'class': 'lf-num', text: position(i) + ' →' }), text + (q.required ? ' *' : '')]);
			nodes.push(label);
			if (q.caption) { nodes.push(paras(q.caption, 'lf-caption')); }

			function next(v) {
				var e = valid(q, v);
				if (e) { err.textContent = e; return; }
				if (v) { st.answers[q.id] = v; } else { delete st.answers[q.id]; }
				persist();
				ensureStarted().then(function () { saveProgress(); }, function () {});
				var nx = nextIndex(i);
				if (nx !== -1) { go(nx); } else { submit(); }
			}

			if (q.type === 'choice') {
				var list = h('div', { 'class': 'lf-options', role: 'group', 'aria-labelledby': 'lf-q-' + i });
				q.options.forEach(function (o, n) {
					var b = h('button', { type: 'button', 'class': 'lf-opt', 'aria-pressed': st.answers[q.id] === o ? 'true' : 'false' }, [
						h('span', { 'class': 'lf-key', 'aria-hidden': 'true', text: String.fromCharCode(65 + n) }), h('span', { text: o })
					]);
					b.addEventListener('click', function () {
						Array.prototype.forEach.call(list.children, function (c) { c.setAttribute('aria-pressed', 'false'); });
						b.setAttribute('aria-pressed', 'true');
						setTimeout(function () { next(o); }, 220);
					});
					list.appendChild(b);
				});
				nodes.push(list);
				if (!q.required) {
					nodes.push(h('button', { type: 'button', 'class': 'lf-skip', text: 'Skip', on: { click: function () { next(''); } } }));
				}
			} else {
				var multi = q.type === 'textarea';
				var input = h(multi ? 'textarea' : 'input', {
					'class': 'lf-input',
					type: multi ? null : (q.type === 'email' ? 'email' : (q.type === 'phone' ? 'tel' : 'text')),
					inputmode: q.type === 'phone' ? 'tel' : (q.type === 'email' ? 'email' : null),
					autocomplete: q.type === 'email' ? 'email' : (q.type === 'phone' ? 'tel' : null),
					placeholder: q.placeholder || (q.type === 'phone' ? '(555) 123-4567' : 'Type your answer here…'),
					'aria-labelledby': 'lf-q-' + i,
					'data-clarity-mask': 'true',
					maxlength: multi ? '3000' : '300',
					rows: multi ? '4' : null
				});
				input.value = st.answers[q.id] || '';
				input.addEventListener('keydown', function (e) {
					if (e.key === 'Enter' && (!multi || e.ctrlKey || e.metaKey)) { e.preventDefault(); next(input.value.trim()); }
				});
				input.addEventListener('input', function () { err.textContent = ''; });
				nodes.push(input);
				var last = nextIndex(i) === -1;
				nodes.push(h('div', { 'class': 'lf-row' }, [
					h('button', { type: 'button', 'class': 'lf-btn', text: last ? def.submit_label : 'OK ✓', on: { click: function () { next(input.value.trim()); } } }),
					multi ? null : h('span', { 'class': 'lf-hint', text: 'press Enter ↵' })
				]));
			}
			if (nextIndex(i) === -1 && def.consent) { nodes.push(paras(def.consent, 'lf-consent')); }
			nodes.push(err);
			show(nodes);
		}

		function go(i) {
			if (i >= 0 && !visible(i)) { var nx = nextIndex(i); i = nx !== -1 ? nx : prevIndex(i); }
			st.step = i;
			persist();
			if (i < 0) { cover(); } else { question(i); }
		}

		function submit() {
			if (st.busy) { return; }
			st.busy = true;
			show([h('div', { 'class': 'lf-wait' }, [h('span', { 'class': 'lf-spin', 'aria-hidden': 'true' }), h('span', { text: 'Sending…' })])]);
			bar.style.width = '100%';
			ensureStarted().then(function (token) {
				return call(cfg, 'POST', 'form/submit', { token: token, answers: pathAnswers(), website: hp.value });
			}).then(function (r) {
				st.busy = false;
				if (r.status !== 200 || !r.data.ok) {
					if (r.status === 409) { st.token = null; persist(); }
					var step = typeof r.data.step === 'number' ? r.data.step : qs.length - 1;
					st.step = step;
					question(step, r.data.message || 'Something went wrong. Please try again.');
					return;
				}
				var token = st.token;
				if (r.data.pixel === false) { st.events = withoutPixel(def.events); }
				track('complete', st.events || def.events, token);
				if (r.data.qualified) { track('qualified', st.events || def.events, token); }
				store(key, null);
				rememberLead(token);
				if (r.data.redirect) { location.href = r.data.redirect; return; }
				ending(token);
			}, function (e) {
				st.busy = false;
				question(qs.length - 1, e.message);
			});
		}

		function ending(token) {
			progress.remove();
			var nodes = [h('h1', { 'class': 'lf-h1', text: def.ending.title }), paras(def.ending.subtitle, 'lf-sub')];
			show(nodes);
			if (def.booking && cfg.booking) {
				var box = h('div', { 'class': 'lf-booking' });
				stage.firstChild.appendChild(box);
				Booking(box, { api: cfg.api, labels: cfg.booking }, token, st.events || def.events);
			}
		}

		go(st.step >= qs.length ? qs.length - 1 : st.step);
	}

	/* ---------- Wybór terminu ---------- */

	function phoneIcon() {
		var ns = 'http://www.w3.org/2000/svg', svg = document.createElementNS(ns, 'svg'), path = document.createElementNS(ns, 'path');
		svg.setAttribute('viewBox', '0 0 24 24'); svg.setAttribute('width', '20'); svg.setAttribute('height', '20'); svg.setAttribute('aria-hidden', 'true');
		svg.setAttribute('fill', 'none'); svg.setAttribute('stroke', 'currentColor'); svg.setAttribute('stroke-width', '2'); svg.setAttribute('stroke-linecap', 'round'); svg.setAttribute('stroke-linejoin', 'round');
		path.setAttribute('d', 'M22 16.92v3a2 2 0 0 1-2.18 2 19.8 19.8 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6A19.8 19.8 0 0 1 2.12 4.18 2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72c.13.96.36 1.9.7 2.81a2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45c.91.34 1.85.57 2.81.7A2 2 0 0 1 22 16.92z');
		svg.appendChild(path);
		return svg;
	}

	function Booking(root, cfg, token, events, onMissing) {
		var L = cfg.labels, data = null, day = null, picked = null, changing = false, pageTitle = document.title;
		var localTz = '';
		try { localTz = Intl.DateTimeFormat().resolvedOptions().timeZone || ''; } catch (e) {}
		root.setAttribute('data-clarity-mask', 'true');

		function fmt(ts, opts, tz) {
			var o = {};
			Object.keys(opts).forEach(function (k) { o[k] = opts[k]; });
			if (tz) { o.timeZone = tz; }
			try { return new Intl.DateTimeFormat(undefined, o).format(new Date(ts * 1000)); } catch (e) { return new Date(ts * 1000).toString(); }
		}
		function dayKey(ts) { return fmt(ts, { year: 'numeric', month: '2-digit', day: '2-digit' }); }
		function timeLabel(ts) { return fmt(ts, { hour: 'numeric', minute: '2-digit' }); }
		function etLabel(ts) { return fmt(ts, { hour: 'numeric', minute: '2-digit', timeZoneName: 'short' }, L.timezone); }
		function longLabel(ts) { return fmt(ts, { weekday: 'long', month: 'long', day: 'numeric', hour: 'numeric', minute: '2-digit' }); }

		function show(nodes) {
			root.textContent = '';
			nodes.forEach(function (n) { if (n) { root.appendChild(n); } });
		}

		/**
		 * Strona może ukryć elementy z klasą lejek-hide-when-booked, gdy termin jest już wybrany.
		 * Tytuł karty przeglądarki też mówi wtedy „You’re booked!”, a nie „Book your call”.
		 */
		function bookedState(on, detail, title) {
			document.documentElement.classList.toggle('lejek-is-booked', !!on);
			if (on && title) {
				var cut = pageTitle.lastIndexOf(' – ');
				document.title = title + (cut > 0 ? pageTitle.slice(cut) : '');
			} else if (!on) {
				document.title = pageTitle;
			}
			if (on) { try { root.dispatchEvent(new CustomEvent('lejek:booked', { bubbles: true, detail: detail || {} })); } catch (e) {} }
		}

		function done(title, lines, when, detail) {
			bookedState(true, detail, title);
			var card = [h('div', { 'class': 'lf-check', 'aria-hidden': 'true', text: '✓' }), h('h2', { 'class': 'lf-q', text: title })];
			if (when) { card.push(h('p', { 'class': 'lf-when', text: when })); }
			var nodes = [h('div', { 'class': 'lf-card lf-done' }, card.concat(lines.map(function (l) { return h('p', { 'class': 'lf-note', text: l }); })))];
			if (data && data.lead && data.lead.booked && !changing) {
				nodes.push(h('button', { type: 'button', 'class': 'lf-skip', text: 'Change time', on: { click: function () { changing = true; render(); } } }));
			}
			show(nodes);
		}

		function booked() {
			var b = data.lead.booked, ts = Math.floor(Date.parse(b.start_utc) / 1000);
			var when = fmt(ts, { weekday: 'long', month: 'long', day: 'numeric' }) + ' · ' + timeLabel(ts);
			var zone = 'Your time' + (localTz ? ' (' + localTz.replace(/_/g, ' ') + ')' : '');
			if (fmt(ts, { hour: 'numeric', minute: '2-digit' }) !== fmt(ts, { hour: 'numeric', minute: '2-digit' }, L.timezone)) { zone += ' · ' + etLabel(ts); }
			var lines = [zone + '.'];
			lines.push(L.host + ' will call you' + (data.lead.phone_hint ? ' at ' + data.lead.phone_hint : '') + ' – please keep your phone nearby.');
			lines.push('A confirmation is on its way to your email.');
			done('You’re booked!', lines, when, { start: b.start_utc });
		}

		function render(message) {
			if (!data) { return; }
			if (data.lead.booked && !changing && !message) { booked(); return; }
			bookedState(false);
			var slots = data.slots || [];
			var groups = {}, order = [];
			slots.forEach(function (s) {
				var k = dayKey(s.t);
				if (!groups[k]) { groups[k] = []; order.push(k); }
				groups[k].push(s);
			});
			if (!day || !groups[day]) { day = order[0] || null; }
			var nodes = [h('h2', { 'class': 'lf-q', text: L.title }), h('p', { 'class': 'lf-caption', text: L.subtitle + (localTz ? ' (' + localTz.replace(/_/g, ' ') + ')' : '') })];
			if (message) { nodes.push(h('p', { 'class': 'lf-err', role: 'alert', text: message })); }
			if (L.asap) {
				var asap = h('button', { type: 'button', 'class': 'lf-asap', on: { click: function () {
					asap.disabled = true;
					call(cfg, 'POST', 'booking/asap', { token: token }).then(function (r) {
						if (r.status === 200 && r.data.ok) {
							data.lead = r.data.lead;
							track('booking', events, token);
							done('Got it!', [L.host + ' will call you as soon as possible' + (data.lead.phone_hint ? ' at ' + data.lead.phone_hint : '') + '. Please keep your phone nearby.'], '', { asap: true });
						} else { asap.disabled = false; render(r.data.message); }
					});
				} } }, [phoneIcon(), h('span', { text: L.asap_label })]);
				nodes.push(asap);
				if (order.length) { nodes.push(h('p', { 'class': 'lf-or', text: 'or pick a time:' })); }
			}
			if (!order.length) {
				nodes.push(h('p', { 'class': 'lf-note', text: 'There are no open times right now. ' + (L.asap ? 'Use the button above and we will call you.' : 'Please check back later.') }));
				show(nodes);
				return;
			}
			var days = h('div', { 'class': 'lf-days', role: 'group', 'aria-label': 'Day' });
			order.forEach(function (k) {
				var first = groups[k][0].t;
				days.appendChild(h('button', { type: 'button', 'class': 'lf-day', 'aria-pressed': k === day ? 'true' : 'false', on: { click: function () { day = k; picked = null; render(); } } }, [
					h('strong', { text: fmt(first, { weekday: 'short' }) }), h('span', { text: fmt(first, { month: 'short', day: 'numeric' }) })
				]));
			});
			nodes.push(days);
			var times = h('div', { 'class': 'lf-times', role: 'group', 'aria-label': 'Time' });
			groups[day].forEach(function (s) {
				times.appendChild(h('button', { type: 'button', 'class': 'lf-time', 'aria-pressed': picked === s.t ? 'true' : 'false', title: etLabel(s.t), on: { click: function () { picked = s.t; render(); } } }, [timeLabel(s.t)]));
			});
			nodes.push(times);
			if (picked) {
				var confirm = h('button', { type: 'button', 'class': 'lf-btn', text: 'Confirm ' + fmt(picked, { weekday: 'short', month: 'short', day: 'numeric' }) + ', ' + timeLabel(picked), on: { click: function () {
					confirm.disabled = true;
					call(cfg, 'POST', 'booking/book', { token: token, start: picked }).then(function (r) {
						if (r.status === 200 && r.data.ok) {
							data.lead = r.data.lead;
							changing = false;
							track('booking', events, token);
							booked();
						} else {
							if (r.data.slots) { data.slots = r.data.slots; }
							picked = null;
							render(r.data.message || 'Something went wrong. Please try again.');
						}
					});
				} } });
				nodes.push(h('p', { 'class': 'lf-note', text: etLabel(picked) }));
				nodes.push(confirm);
			}
			show(nodes);
		}

		show([h('div', { 'class': 'lf-wait' }, [h('span', { 'class': 'lf-spin', 'aria-hidden': 'true' }), h('span', { text: 'Loading available times…' })])]);
		call(cfg, 'GET', 'booking/slots', null, 'token=' + encodeURIComponent(token)).then(function (r) {
			if (r.status === 404 && onMissing) { root.textContent = ''; onMissing(); return; }
			if (r.status !== 200 || !r.data.ok) {
				show([h('p', { 'class': 'lf-note', text: r.data.message || 'Something went wrong. Please refresh the page.' })]);
				return;
			}
			data = r.data;
			if (!events && data.lead) { events = data.lead.events; }
			render();
		});
	}

	/** Strona podziękowania z [lejek_booking]: numer leada z adresu (potem usuwany z paska) albo z tej karty przeglądarki. */
	function BookingPage(root, cfg) {
		var q = new URLSearchParams(location.search), token = (q.get('lejek_lead') || '').toLowerCase();
		if (/^[a-f0-9]{32}$/.test(token)) {
			rememberLead(token);
			try { q.delete('lejek_lead'); history.replaceState(null, '', location.pathname + (q.toString() ? '?' + q.toString() : '') + location.hash); } catch (e) {}
		} else {
			token = recallLead();
		}
		if (!/^[a-f0-9]{32}$/.test(token)) { noLead(root, cfg); return; }
		Booking(root, cfg, token, null, function () { forgetLead(); noLead(root, cfg); });
	}

	/** Ktoś wszedł na stronę z kalendarzem bez ankiety (sam link, inne urządzenie): bez „wybierz termin”, za to droga do ankiety. */
	function noLead(root, cfg) {
		document.documentElement.classList.add('lejek-no-lead');
		var nodes = [
			h('h2', { 'class': 'lf-q', text: 'Apply first, then pick a time' }),
			h('p', { 'class': 'lf-caption', text: 'This page is where applicants book their call. It only takes a minute to apply.' })
		];
		if (cfg.apply_url) { nodes.push(h('a', { 'class': 'lf-btn', href: cfg.apply_url, text: 'Start your application →' })); }
		nodes.push(h('p', { 'class': 'lf-note lf-already', text: 'Already booked? Your confirmation email has a link back to your booking.' }));
		nodes.forEach(function (n) { root.appendChild(n); });
	}

	function init() {
		Array.prototype.forEach.call(document.querySelectorAll('script[data-lejek-for]'), function (s) {
			var root = document.getElementById(s.getAttribute('data-lejek-for'));
			if (!root || root.getAttribute('data-ready')) { return; }
			var cfg;
			try { cfg = JSON.parse(s.textContent); } catch (e) { return; }
			root.setAttribute('data-ready', '1');
			if (!window.fetch || !window.URLSearchParams) {
				root.appendChild(h('p', { text: 'Please use an up-to-date browser to fill out this form.' }));
				return;
			}
			if (cfg.kind === 'form') { Form(root, cfg); } else if (cfg.kind === 'booking') { BookingPage(root, cfg); }
		});
	}

	if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', init); } else { init(); }
}());
