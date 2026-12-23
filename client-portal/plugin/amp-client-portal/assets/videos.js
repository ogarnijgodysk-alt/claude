/* Your videos: lista filmów klienta, akceptacja (= zgoda na publikację) albo uwagi. */
(function () {
  'use strict';
  var CFG = window.AMPCP || {};
  var app = document.getElementById('app');

  var ICON = {
    check: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12.5l4.5 4.5L19 7"/></svg>',
    x: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg>',
    film: '<svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="4" width="18" height="16" rx="3"/><path d="M10 9l5 3-5 3z"/></svg>'
  };
  var STATUS = {
    review: 'Waiting for your review',
    approved: 'Approved',
    changes: 'Changes requested'
  };
  var PILOT = [
    { key: 'sounds', q: 'Does it look and sound like you?', options: [['yes', 'Yes'], ['mostly', 'Mostly'], ['no', 'Not really']] },
    { key: 'content', q: 'Is this what you would say to your clients?', options: [['yes', 'Yes'], ['mostly', 'Mostly'], ['no', 'Not really']] },
    { key: 'style', q: 'The style: pace, captions, music?', options: [['love', 'Love it'], ['ok', 'It’s OK'], ['change', 'Change it']] }
  ];

  function el(tag, attrs, children) {
    var n = document.createElement(tag);
    Object.keys(attrs || {}).forEach(function (k) {
      if (k === 'class') n.className = attrs[k];
      else if (k === 'text') n.textContent = attrs[k];
      else if (k === 'html') n.innerHTML = attrs[k]; // tylko stałe ikony z tego pliku
      else if (k.indexOf('on') === 0) n.addEventListener(k.slice(2), attrs[k]);
      else if (attrs[k] !== false && attrs[k] != null) n.setAttribute(k, attrs[k] === true ? '' : attrs[k]);
    });
    (children || []).forEach(function (c) { if (c) n.appendChild(typeof c === 'string' ? document.createTextNode(c) : c); });
    return n;
  }
  function clock(sec) {
    sec = Math.max(0, Math.round(sec));
    return Math.floor(sec / 60) + ':' + ('0' + (sec % 60)).slice(-2);
  }
  function post(path, body) {
    body.token = CFG.token;
    return fetch(CFG.api + path, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      credentials: 'omit',
      body: JSON.stringify(body)
    }).then(function (r) {
      return r.json().catch(function () { return { ok: false, message: 'Something went wrong. Please try again.' }; });
    });
  }

  /* ---------- karta filmu ---------- */

  function renderVideo(v) {
    var card = el('article', { class: 'card', 'data-id': v.id });
    var tags = el('div', { class: 'tags' }, [
      el('span', { class: 'pill ' + v.status, text: STATUS[v.status] || v.status }),
      v.pilot ? el('span', { class: 'pill plain', text: 'Your first video' }) : null,
      v.version > 1 && v.status === 'review' ? el('span', { class: 'pill plain', text: 'Updated version' }) : null
    ]);
    card.appendChild(el('div', { class: 'card-head' }, [tags, el('h2', { text: v.title })]));

    var video = null;
    if (v.kind === 'drive') {
      card.appendChild(el('div', { class: 'player drive' }, [
        el('iframe', { src: v.src, title: v.title, allow: 'autoplay; fullscreen', allowfullscreen: true, loading: 'lazy', referrerpolicy: 'no-referrer' })
      ]));
    } else if (v.src) {
      // Końcówka #t=0.001 sprawia, że iPhone pokazuje pierwszą klatkę zamiast pustego prostokąta.
      video = el('video', { src: v.src + (v.poster ? '' : '#t=0.001'), controls: true, playsinline: true, preload: 'metadata', poster: v.poster || false, 'aria-label': v.title });
      card.appendChild(el('div', { class: 'player' }, [video]));
    }
    if (v.open) {
      card.appendChild(el('p', { class: 'open-link' }, [
        'Trouble playing? ',
        el('a', { href: v.open, target: '_blank', rel: 'noopener noreferrer', text: 'Open the video in a new tab' })
      ]));
    }

    if (v.status === 'review') card.appendChild(renderReview(v, video));
    else card.appendChild(renderDecided(v));
    return card;
  }

  function renderDecided(v) {
    var ok = v.status === 'approved';
    var box = el('div', { class: 'panel ' + (ok ? 'ok' : 'warn') });
    box.appendChild(el('h3', { text: ok ? 'Approved' + (v.decided ? ' on ' + v.decided : '') : 'We got your notes' }));
    box.appendChild(el('p', { text: ok
      ? 'Thank you! This video is cleared for publishing. We’ll take it from here.'
      : 'We’re working on your changes. You’ll get a text when the new version is ready.' }));
    var fb = v.feedback;
    if (fb && (fb.comment || (fb.notes && fb.notes.length))) {
      if (fb.comment) box.appendChild(el('p', { class: 'quote', text: '“' + fb.comment + '”' }));
      if (fb.notes && fb.notes.length) {
        box.appendChild(el('ul', { class: 'said' }, fb.notes.map(function (n) {
          return el('li', {}, [el('span', { class: 'time', text: n.time }), el('span', { text: n.text })]);
        })));
      }
    }
    return box;
  }

  function renderReview(v, video) {
    var wrap = el('div', { style: 'display:flex;flex-direction:column;gap:12px' });
    var state = { mode: '', pilot: {}, notes: [], busy: false };
    var error = el('p', { class: 'error', role: 'alert', hidden: true });

    // Film pilotażowy: krótkie pytania o treść i styl.
    var always = null;
    if (v.pilot) {
      var pilotBox = el('div', { class: 'panel' }, [
        el('h3', { text: 'Three quick questions' }),
        el('p', { class: 'muted', text: 'This is your first video. Your answers set the style for all the next ones.' })
      ]);
      PILOT.forEach(function (item) {
        var seg = el('div', { class: 'seg', role: 'group', 'aria-label': item.q });
        item.options.forEach(function (o) {
          seg.appendChild(el('button', {
            type: 'button', 'aria-pressed': 'false', text: o[1],
            onclick: function () {
              state.pilot[item.key] = o[0];
              Array.prototype.forEach.call(seg.children, function (b) { b.setAttribute('aria-pressed', b === this ? 'true' : 'false'); }, this);
              showError('');
            }
          }));
        });
        pilotBox.appendChild(el('div', { class: 'q' }, [el('span', { text: item.q }), seg]));
      });
      always = el('textarea', { class: 'field', rows: 2, maxlength: 2000, id: 'always-' + v.id, placeholder: 'e.g. Always mention my city. Never use slang.' });
      pilotBox.appendChild(el('label', { class: 'field-label', for: 'always-' + v.id, text: 'Anything we should always or never do? (optional)' }));
      pilotBox.appendChild(always);
      wrap.appendChild(pilotBox);
    }

    var btnApprove = el('button', { type: 'button', class: 'btn ok', html: ICON.check + '<span>Approve</span>', onclick: function () { setMode('approve'); } });
    var btnChanges = el('button', { type: 'button', class: 'btn secondary', text: 'Request changes', onclick: function () { setMode('changes'); } });
    var actions = el('div', { class: 'actions' }, [btnApprove, btnChanges]);
    var consent = el('p', { class: 'consent' }, [el('b', { text: 'Approve' }), ' means you agree that this video can be published as it is.']);
    wrap.appendChild(actions);
    wrap.appendChild(consent);

    // Akceptacja: potwierdzenie zgody na publikację.
    var approveNote = el('textarea', { class: 'field', rows: 2, maxlength: 4000, id: 'ok-' + v.id, placeholder: 'Optional' });
    var btnConfirm = el('button', { type: 'button', class: 'btn ok', html: ICON.check + '<span>Yes, approve for publishing</span>', onclick: function () { send('approved'); } });
    var approvePanel = el('div', { class: 'panel ok', hidden: true }, [
      el('h3', { text: 'Approve this video?' }),
      el('p', { text: 'By approving, you confirm that you have watched this video and agree that it can be published on your channels as it is. This is your final OK.' }),
      el('label', { class: 'field-label', for: 'ok-' + v.id, text: 'Anything to add?' }),
      approveNote,
      btnConfirm,
      el('button', { type: 'button', class: 'btn link', text: 'Go back', onclick: function () { setMode(''); } })
    ]);

    // Uwagi: ogólne i do konkretnego momentu.
    var comment = el('textarea', { class: 'field', rows: 3, maxlength: 4000, id: 'ch-' + v.id, placeholder: 'e.g. Please change the opening line and make the captions bigger.' });
    var noteList = el('ul', { class: 'tnotes' });
    var btnAddNote = video ? el('button', { type: 'button', class: 'btn secondary small', onclick: addNote }) : null;
    function labelAddNote() { if (btnAddNote) btnAddNote.textContent = 'Add a note at ' + clock(video.currentTime || 0); }
    if (video) {
      labelAddNote();
      video.addEventListener('timeupdate', labelAddNote);
      video.addEventListener('seeked', labelAddNote);
    }
    function addNote() {
      if (state.notes.length >= 40) return;
      video.pause();
      var note = { seconds: Math.round(video.currentTime || 0), text: '' };
      state.notes.push(note);
      var input = el('textarea', { class: 'field', rows: 2, maxlength: 1000, placeholder: 'What should change here?', 'aria-label': 'Note at ' + clock(note.seconds), oninput: function () { note.text = input.value; showError(''); } });
      var li = el('li', {}, [
        el('button', { type: 'button', class: 'time', text: clock(note.seconds), title: 'Jump to this moment', onclick: function () { video.currentTime = note.seconds; } }),
        input,
        el('button', { type: 'button', class: 'icon-btn', 'aria-label': 'Remove note', html: ICON.x, onclick: function () { state.notes.splice(state.notes.indexOf(note), 1); li.remove(); } })
      ]);
      noteList.appendChild(li);
      input.focus();
    }
    var btnSendNotes = el('button', { type: 'button', class: 'btn primary', text: 'Send my notes', onclick: function () { send('changes'); } });
    var changesPanel = el('div', { class: 'panel', hidden: true }, [
      el('h3', { text: 'What should we change?' }),
      el('label', { class: 'field-label', for: 'ch-' + v.id, text: 'Your notes' }),
      comment,
      video ? el('p', { class: 'muted', text: 'Pause the video where something is off, then tap the button to pin a note to that moment.' }) : el('p', { class: 'muted', text: 'If it’s about a specific moment, tell us the time, e.g. “at 0:12”.' }),
      noteList,
      btnAddNote,
      btnSendNotes,
      el('button', { type: 'button', class: 'btn link', text: 'Go back', onclick: function () { setMode(''); } })
    ]);

    wrap.appendChild(approvePanel);
    wrap.appendChild(changesPanel);
    wrap.appendChild(error);

    function showError(msg) { error.textContent = msg; error.hidden = !msg; }
    function pilotMissing() {
      return v.pilot && PILOT.some(function (i) { return !state.pilot[i.key]; });
    }
    function setMode(mode) {
      if (state.busy) return;
      showError('');
      if (mode && pilotMissing()) {
        showError('Please answer the three quick questions above first.');
        return;
      }
      state.mode = mode;
      actions.hidden = !!mode;
      consent.hidden = !!mode;
      approvePanel.hidden = mode !== 'approve';
      changesPanel.hidden = mode !== 'changes';
      if (mode === 'changes') comment.focus();
      if (mode === 'approve') btnConfirm.focus();
    }
    function send(decision) {
      if (state.busy) return;
      var notes = state.notes.filter(function (n) { return n.text.trim(); });
      var text = (decision === 'approved' ? approveNote.value : comment.value).trim();
      if (decision === 'changes' && !text && !notes.length) {
        showError('Please tell us what to change.');
        comment.focus();
        return;
      }
      if (pilotMissing()) { showError('Please answer the three quick questions above first.'); return; }
      var pilot = null;
      if (v.pilot) {
        pilot = { sounds: state.pilot.sounds, content: state.pilot.content, style: state.pilot.style, always_never: always.value.trim() };
      }
      state.busy = true;
      btnConfirm.disabled = btnSendNotes.disabled = true;
      showError('');
      post('feedback', { video_id: v.id, version: v.version, decision: decision, comment: text, notes: decision === 'changes' ? notes : [], pilot: pilot })
        .then(function (res) {
          if (res.ok && res.video) { replaceCard(res.video); return; }
          if (res.code === 'stale') { location.reload(); return; }
          throw new Error(res.message || 'Something went wrong. Please try again.');
        })
        .catch(function (e) {
          state.busy = false;
          btnConfirm.disabled = btnSendNotes.disabled = false;
          showError(e && e.message && e.message !== 'Failed to fetch' ? e.message : 'No connection. Please try again.');
        });
    }
    return wrap;
  }

  function replaceCard(v) {
    var old = app.querySelector('[data-id="' + v.id + '"]');
    var card = renderVideo(v);
    if (old) old.replaceWith(card); else app.appendChild(card);
    var panel = card.querySelector('.panel');
    if (panel) { panel.setAttribute('tabindex', '-1'); panel.focus({ preventScroll: true }); panel.scrollIntoView({ block: 'nearest', behavior: 'smooth' }); }
    updateSummary();
  }

  function updateSummary() {
    var left = app.querySelectorAll('.pill.review').length;
    var s = document.getElementById('summary');
    if (!s) return;
    s.hidden = !app.querySelector('.card[data-id]');
    s.textContent = left ? (left === 1 ? '1 video is waiting for your review.' : left + ' videos are waiting for your review.') : 'All caught up. Nothing is waiting for you.';
    s.className = 'notice' + (left ? '' : ' ok');
  }

  /* ---------- start ---------- */

  var videos = (CFG.videos || []).slice();
  var order = { review: 0, changes: 1, approved: 2 };
  // Najpierw to, co czeka na klienta. Sortowanie stabilne: kolejność z serwera zostaje w obrębie statusu.
  videos = videos.map(function (v, i) { return [v, i]; }).sort(function (a, b) {
    return (order[a[0].status] - order[b[0].status]) || (a[1] - b[1]);
  }).map(function (x) { return x[0]; });

  app.textContent = '';
  if (!videos.length) {
    app.appendChild(el('div', { class: 'card empty' }, [
      el('span', { html: ICON.film }),
      el('h2', { text: 'No videos yet' }),
      el('p', { class: 'muted', text: 'Your videos will show up here. We’ll text you as soon as the first one is ready.' })
    ]));
    return;
  }
  app.appendChild(el('p', { class: 'notice', id: 'summary', role: 'status' }));
  videos.forEach(function (v) { app.appendChild(renderVideo(v)); });
  updateSummary();
})();
