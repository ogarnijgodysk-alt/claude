/* Your scripts: lista scenariuszy klienta, akceptacja albo „What to change”. */
(function () {
  'use strict';
  var CFG = window.AMPCP || {};
  var app = document.getElementById('app');
  var scripts = (CFG.scripts || []).slice();

  var ICON = {
    check: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12.5l4.5 4.5L19 7"/></svg>',
    doc: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7 3h7l5 5v13H7z"/><path d="M14 3v5h5M10 13h6M10 17h6"/></svg>'
  };
  var STATUS = {
    review: 'Waiting for your review',
    approved: 'Approved',
    changes: 'Changes requested'
  };
  var GENERIC = 'We couldn’t save that. Please try again in a minute.';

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
  // Adres zawsze z jednym ukośnikiem między bazą a ścieżką, niezależnie od tego, jak je zapisano.
  function apiUrl(path) {
    return String(CFG.api || '').replace(/\/+$/, '') + '/' + String(path).replace(/^\/+/, '');
  }
  // Jedna próba. Wynik: odpowiedź naszego API (zawsze ma pole ok: true/false) albo tekst 'network' / 'foreign',
  // gdy nie ma sieci albo odpowiedział ktoś inny niż nasze API (błąd WordPressa, serwera, strona HTML).
  function attempt(path, body) {
    return fetch(apiUrl(path), {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      credentials: 'omit',
      body: JSON.stringify(body)
    }).then(function (r) {
      return r.json().then(function (j) { return j && typeof j.ok === 'boolean' ? j : 'foreign'; }, function () { return 'foreign'; });
    }, function () { return 'network'; });
  }
  // Gdy zapis się nie udał (brak sieci, błąd serwera), ponawiamy raz po 2 sekundach. Nigdy nie odrzuca obietnicy
  // i nigdy nie oddaje surowego komunikatu serwera: klient widzi nasz tekst.
  function post(path, body) {
    body.token = CFG.token;
    return attempt(path, body).then(function (res) {
      if (typeof res === 'object') return res;
      return new Promise(function (done) { setTimeout(done, 2000); }).then(function () { return attempt(path, body); }).then(function (res2) {
        return typeof res2 === 'object' ? res2 : { ok: false, code: 'unreachable', message: GENERIC };
      });
    });
  }
  function waiting() {
    return scripts.filter(function (s) { return s.status === 'review'; });
  }

  /* ---------- karta scenariusza ---------- */

  function renderScript(s) {
    var card = el('article', { class: 'card script', 'data-id': s.id });
    card.appendChild(el('div', { class: 'card-head' }, [
      el('div', { class: 'tags' }, [
        el('span', { class: 'pill ' + s.status, text: STATUS[s.status] || s.status }),
        s.version > 1 && s.status === 'review' ? el('span', { class: 'pill plain', text: 'Updated version' }) : null
      ]),
      el('h2', {}, [el('span', { class: 'num', text: 'Script ' + s.number }), s.title])
    ]));
    if (s.hook) {
      card.appendChild(el('div', { class: 'hook' }, [
        el('span', { class: 'hook-label', text: 'Hook' }),
        el('p', { text: s.hook })
      ]));
    }
    card.appendChild(el('p', { class: 'script-body', text: s.body }));
    card.appendChild(s.status === 'review' ? renderReview(s) : renderDecided(s));
    return card;
  }

  function renderDecided(s) {
    if (s.status === 'approved') {
      return el('div', { class: 'panel ok' }, [
        el('p', {}, [el('b', { text: 'Approved' }), s.decided ? ' on ' + s.decided : '', '. We’ll use this script for your video.'])
      ]);
    }
    return el('div', { class: 'panel warn' }, [
      el('p', {}, [el('b', { text: 'You asked for changes' }), s.decided ? ' on ' + s.decided : '', '. We’ll send you an updated script.']),
      s.comment ? el('p', { class: 'quote', text: s.comment }) : null
    ]);
  }

  function renderReview(s) {
    var wrap = el('div', { class: 'review-box' });
    var error = el('p', { class: 'error', role: 'alert', hidden: true });
    function showError(msg) { error.textContent = msg; error.hidden = !msg; }

    var btnApprove = el('button', { type: 'button', class: 'btn ok', html: ICON.check + '<span>Approve</span>', onclick: function () { send('approved'); } });
    var btnChanges = el('button', { type: 'button', class: 'btn secondary', text: 'Request changes', onclick: function () { setMode(true); } });
    var actions = el('div', { class: 'actions' }, [btnApprove, btnChanges]);

    var fieldId = 'change-' + s.id;
    var input = el('textarea', { class: 'field', id: fieldId, rows: 4, maxlength: 4000, placeholder: 'For example: “I never say ‘dream home’. Mention the free estimate at the end.”', oninput: function () { showError(''); } });
    var btnSend = el('button', { type: 'button', class: 'btn primary', text: 'Send my notes', onclick: function () { send('changes'); } });
    var changes = el('div', { class: 'panel', hidden: true }, [
      el('label', { class: 'field-label', for: fieldId, text: 'What to change' }),
      input,
      btnSend,
      el('button', { type: 'button', class: 'btn link', text: 'Go back', onclick: function () { setMode(false); } })
    ]);

    function setMode(on) {
      showError('');
      actions.hidden = on;
      changes.hidden = !on;
      if (on) input.focus();
    }
    function busy(on) {
      [btnApprove, btnChanges, btnSend].forEach(function (b) { b.disabled = on; });
    }
    function send(decision) {
      var comment = input.value.trim();
      if (decision === 'changes' && !comment) {
        showError('Please tell us what to change.');
        input.focus();
        return;
      }
      busy(true);
      showError('');
      post('script-feedback', { script_id: s.id, version: s.version, decision: decision, comment: decision === 'changes' ? comment : '' })
        .then(function (res) {
          if (res && res.ok && res.script) { replaceScript(res.script); return; }
          // Scenariusz ma już decyzję albo nową wersję (np. pierwsza próba doszła, a odpowiedź zginęła): pokaż stan z serwera.
          if (res && res.code === 'stale') { location.reload(); return; }
          busy(false);
          showError((res && res.message) || GENERIC);
        })
        .catch(function () {
          busy(false);
          showError(GENERIC);
        });
    }

    wrap.appendChild(actions);
    wrap.appendChild(changes);
    wrap.appendChild(error);
    return wrap;
  }

  function replaceScript(s) {
    scripts = scripts.map(function (x) { return x.id === s.id ? s : x; });
    var old = app.querySelector('.card[data-id="' + s.id + '"]');
    if (old) old.parentNode.replaceChild(renderScript(s), old);
    updateSummary();
  }

  /* ---------- podsumowanie i „Approve all” ---------- */

  var summary = el('p', { class: 'notice', id: 'summary', role: 'status' });
  var allError = el('p', { class: 'error', role: 'alert', hidden: true });
  var btnAll = el('button', { type: 'button', class: 'btn ok', onclick: function () { setAllMode(true); } });
  var btnAllYes = el('button', { type: 'button', class: 'btn ok', onclick: approveAll });
  var allText = el('p', {});
  var allConfirm = el('div', { class: 'panel', hidden: true }, [
    allText,
    btnAllYes,
    el('button', { type: 'button', class: 'btn link', text: 'Go back', onclick: function () { setAllMode(false); } })
  ]);
  var allBox = el('div', { class: 'approve-all', id: 'approve-all' }, [btnAll, allConfirm, allError]);

  function setAllMode(on) {
    allError.hidden = true;
    btnAll.hidden = on;
    allConfirm.hidden = !on;
    if (on) btnAllYes.focus();
  }
  function approveAll() {
    var list = waiting().map(function (s) { return { id: s.id, version: s.version }; });
    btnAllYes.disabled = true;
    allError.hidden = true;
    post('scripts-approve-all', { scripts: list })
      .then(function (res) {
        btnAllYes.disabled = false;
        if (res && res.ok && res.scripts) {
          scripts = res.scripts;
          setAllMode(false);
          renderList();
          return;
        }
        allError.textContent = (res && res.message) || GENERIC;
        allError.hidden = false;
      })
      .catch(function () {
        btnAllYes.disabled = false;
        allError.textContent = GENERIC;
        allError.hidden = false;
      });
  }

  function updateSummary() {
    var n = waiting().length;
    var changes = scripts.filter(function (s) { return s.status === 'changes'; }).length;
    if (n) {
      summary.className = 'notice';
      summary.textContent = n === 1 ? '1 script is waiting for your review.' : n + ' scripts are waiting for your review.';
    } else if (changes) {
      summary.className = 'notice warn';
      summary.textContent = 'Thanks! We’re working on your changes and will send you updated scripts.';
    } else {
      summary.className = 'notice ok';
      summary.textContent = 'All scripts are approved. Thank you!';
    }
    // „Approve all” ma sens dopiero przy co najmniej dwóch czekających scenariuszach.
    allBox.hidden = n < 2;
    btnAll.innerHTML = ICON.check + '<span>Approve all ' + n + ' scripts</span>';
    btnAllYes.innerHTML = ICON.check + '<span>Yes, approve all ' + n + '</span>';
    allText.textContent = 'Approve all ' + n + ' scripts that are waiting? Please read them first. If one needs a change, use “Request changes” on that script instead.';
    if (n < 2) setAllMode(false);
  }

  function renderList() {
    Array.prototype.slice.call(app.querySelectorAll('.card.script')).forEach(function (c) { c.remove(); });
    // Najpierw to, co czeka na klienta; w obrębie grupy po numerze.
    var order = { review: 0, changes: 1, approved: 2 };
    scripts.slice().sort(function (a, b) {
      return (order[a.status] - order[b.status]) || (a.number - b.number) || (a.id - b.id);
    }).forEach(function (s) { app.appendChild(renderScript(s)); });
    updateSummary();
  }

  if (!scripts.length) {
    app.appendChild(el('div', { class: 'card empty' }, [
      el('div', { html: ICON.doc }),
      el('h2', { text: 'No scripts yet' }),
      el('p', { class: 'muted', text: 'We’ll text you when your scripts are ready to read.' })
    ]));
    return;
  }
  app.appendChild(summary);
  app.appendChild(allBox);
  renderList();
})();
