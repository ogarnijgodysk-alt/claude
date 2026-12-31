/* Send us your footage: zdjęcia i nagrania klienta na Dysk Google (w kawałkach, z wznawianiem), notka i głosówka. */
(function () {
  'use strict';
  var CFG = window.AMPCP || {};
  var app = document.getElementById('app');
  var MB = 1024 * 1024;
  var CHUNK_MIN = 1 * MB, CHUNK_START = 2 * MB, CHUNK_MAX = 8 * MB; // wielokrotności 256 KB (wymóg Dysku)
  var VOICE_MAX_SEC = 180;
  var EXT_OK = /\.(jpe?g|png|webp|gif|hei[cf]|mp4|m4v|mov|webm|3gp|m4a|mp3|aac|wav|ogg|weba)$/i;

  var ICON = {
    check: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12.5l4.5 4.5L19 7"/></svg>',
    x: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg>',
    plus: '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>',
    mic: '<svg viewBox="0 0 24 24" aria-hidden="true"><rect x="9" y="3" width="6" height="11" rx="3"/><path d="M5 11a7 7 0 0 0 14 0M12 18v3"/></svg>',
    film: '<svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="4" width="18" height="16" rx="3"/><path d="M10 9l5 3-5 3z"/></svg>',
    photo: '<svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="4" width="18" height="16" rx="3"/><circle cx="9" cy="10" r="2"/><path d="M21 16l-5-5-8 8"/></svg>'
  };

  var S = { items: [], voice: null, rec: null, sending: false, batch: null, wake: null, uid: 0 };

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
  function sleep(ms) { return new Promise(function (r) { setTimeout(r, ms); }); }
  function sizeText(b) {
    if (b >= 1024 * MB) return (b / 1024 / MB).toFixed(1) + ' GB';
    if (b >= MB) return (b / MB).toFixed(b >= 10 * MB ? 0 : 1) + ' MB';
    return Math.max(1, Math.round(b / 1024)) + ' KB';
  }
  function clock(sec) {
    sec = Math.max(0, Math.round(sec));
    return Math.floor(sec / 60) + ':' + ('0' + (sec % 60)).slice(-2);
  }

  /* ---------- połączenia ---------- */

  var GENERIC = 'We couldn’t save that. Please try again in a minute.';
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
  // Ponawiamy raz po 2 sekundach. Przy zwykłym braku sieci nie wiadomo, czy serwer dostał pierwszą próbę, więc wywołania,
  // których nie wolno powtórzyć w ciemno (onlyIfNotRun: założenie paczki), ponawiamy tylko wtedy, gdy na pewno nie doszły.
  // Nigdy nie odrzuca obietnicy i nigdy nie oddaje surowego komunikatu serwera.
  function wp(path, body, onlyIfNotRun) {
    body.token = CFG.token;
    var failed = { ok: false, code: 'unreachable', message: GENERIC };
    return attempt(path, body).then(function (res) {
      if (typeof res === 'object') return res;
      if (onlyIfNotRun && res === 'network') return failed;
      return sleep(2000).then(function () { return attempt(path, body); }).then(function (res2) {
        return typeof res2 === 'object' ? res2 : failed;
      });
    });
  }
  // Skrypt Google: zwykły POST bez nagłówków (bez zapytania wstępnego CORS), jak w aplikacji nagrywania.
  function drive(payload, timeoutMs) {
    var ctl = window.AbortController ? new AbortController() : null;
    var timer = ctl ? setTimeout(function () { ctl.abort(); }, timeoutMs || 120000) : null;
    return fetch(CFG.scriptUrl, { method: 'POST', body: JSON.stringify(payload), signal: ctl ? ctl.signal : undefined, redirect: 'follow', credentials: 'omit', referrerPolicy: 'no-referrer' })
      .then(function (r) { if (!r.ok) throw new Error('HTTP ' + r.status); return r.json(); })
      .finally(function () { if (timer) clearTimeout(timer); });
  }
  function blobToBase64(blob) {
    return new Promise(function (resolve, reject) {
      var fr = new FileReader();
      fr.onload = function () { var s = String(fr.result); resolve(s.slice(s.indexOf(',') + 1)); };
      fr.onerror = function () { reject(fr.error); };
      fr.readAsDataURL(blob);
    });
  }

  // Wysyła jeden plik na Dysk w kawałkach, z wznawianiem po zerwaniu połączenia.
  // Rozmiar kawałka dopasowuje się do łącza: zaczyna od 2 MB, rośnie do 8 MB na szybkim, maleje na wolnym.
  async function sendFile(item, onProgress) {
    var size = item.blob.size;
    if (item.fileId) { onProgress(size); return; } // plik już jest na Dysku, brakowało tylko potwierdzenia
    if (!item.session) {
      var st = await drive({ action: 'start', ticket: item.ticket }, 90000);
      if (!st.ok) throw new Error(st.error || 'start failed');
      item.session = st.session; item.offset = 0; item.folderUrl = st.folderUrl;
    }
    var chunk = item.chunk || CHUNK_START;
    var attempts = 0;
    while (true) {
      var end = Math.min(size, item.offset + chunk);
      var res;
      try {
        var data = await blobToBase64(item.blob.slice(item.offset, end));
        var t0 = Date.now();
        // Limit czasu liczony od rozmiaru: zakładamy łącze nie wolniejsze niż ~40 kB/s.
        res = await drive({ action: 'chunk', ticket: item.ticket, session: item.session, offset: item.offset, data: data }, 60000 + data.length / 40);
        if (!res.ok) throw new Error(res.error || ('code ' + res.code));
        attempts = 0;
        var dt = (Date.now() - t0) / 1000;
        if (dt < 10 && chunk < CHUNK_MAX) chunk *= 2;
        else if (dt > 45 && chunk > CHUNK_MIN) chunk /= 2;
        item.chunk = chunk;
      } catch (e) {
        attempts++;
        if (chunk > CHUNK_MIN) { chunk /= 2; item.chunk = chunk; }
        if (attempts > 6) throw e;
        item.setSub('Connection is slow, retrying…');
        await sleep(1500 * attempts);
        var s2 = await drive({ action: 'status', ticket: item.ticket, session: item.session }, 90000).catch(function () { return null; });
        if (s2 && s2.ok && s2.done) { res = s2; } else { if (s2 && s2.ok) item.offset = s2.next; continue; }
      }
      if (res.done) { item.offset = size; item.fileId = res.fileId; item.receipt = res.receipt; onProgress(size); return; }
      item.offset = res.next;
      onProgress(item.offset);
    }
  }

  /* ---------- ekran wyboru ---------- */

  var input = el('input', { type: 'file', multiple: true, accept: 'image/*,video/*', hidden: true, 'aria-hidden': 'true', tabindex: '-1', onchange: function () { addFiles(input.files); input.value = ''; } });
  var list = el('ul', { class: 'files', 'aria-label': 'Selected files' });
  var pick = el('button', { type: 'button', class: 'drop', onclick: function () { input.click(); } });
  var note = el('textarea', { class: 'field', id: 'note', rows: 3, maxlength: 5000, placeholder: 'e.g. New listing at 12 Oak St, just listed. The kitchen remodel was finished on Friday.' });
  var voiceBox = el('div', { class: 'voice' });
  var error = el('p', { class: 'error', role: 'alert', hidden: true });
  var sendBtn = el('button', { type: 'button', class: 'btn primary', onclick: startSend });
  var total = el('div', { class: 'total', hidden: true, role: 'status' });
  var totalBar = el('i');
  var totalPct = el('span', { text: '0%' });
  var totalText = el('span', { text: 'Sending…' });
  total.appendChild(el('div', { class: 'total-row' }, [totalText, totalPct]));
  total.appendChild(el('div', { class: 'total-bar' }, [totalBar]));
  total.appendChild(el('p', { class: 'muted', text: 'Keep this page open until it finishes. Wi-Fi is faster for videos.' }));

  function showError(msg) { error.textContent = msg; error.hidden = !msg; }

  function renderPick() {
    var n = S.items.length;
    pick.innerHTML = ICON.plus;
    pick.appendChild(el('span', { text: n ? 'Add more' : 'Choose photos and videos' }));
    pick.appendChild(el('small', { text: n ? n + (n === 1 ? ' file selected' : ' files selected') : 'From your camera roll. You can pick many at once.' }));
    var ready = S.items.filter(function (i) { return !i.bad; }).length;
    var hasNote = note.value.trim() || S.voice;
    sendBtn.textContent = ready ? 'Send ' + ready + (ready === 1 ? ' file' : ' files') : (hasNote ? 'Send my note' : 'Send');
    sendBtn.disabled = S.sending || (!ready && !hasNote);
  }

  function addFiles(fileList) {
    showError('');
    var files = Array.prototype.slice.call(fileList || []);
    files.forEach(function (f) {
      var same = S.items.some(function (i) { return i.blob.name === f.name && i.blob.size === f.size && i.blob.lastModified === f.lastModified; });
      if (same) return;
      if (S.items.length >= CFG.maxFiles) { showError('Please send up to ' + CFG.maxFiles + ' files at a time. You can send more right after.'); return; }
      var item = { id: ++S.uid, blob: f, name: f.name, size: f.size, done: false, bad: '' };
      if (!EXT_OK.test(f.name)) item.bad = 'This file type is not supported';
      else if (f.size > CFG.maxBytes) item.bad = 'Too large (max ' + sizeText(CFG.maxBytes) + ')';
      else if (!f.size) item.bad = 'This file is empty';
      S.items.push(item);
      list.appendChild(renderItem(item));
    });
    renderPick();
  }

  function renderItem(item) {
    var isImg = /^image\//.test(item.blob.type) && !/hei[cf]/i.test(item.blob.type + item.name) && item.size < 40 * MB;
    var thumb;
    if (isImg) {
      thumb = el('img', { class: 'thumb', alt: '', src: URL.createObjectURL(item.blob) });
      thumb.onload = function () { URL.revokeObjectURL(thumb.src); };
    } else {
      thumb = el('span', { class: 'thumb', html: item.voice ? ICON.mic : (/^video\//.test(item.blob.type) || /\.(mp4|mov|m4v|webm|3gp)$/i.test(item.name) ? ICON.film : ICON.photo) });
    }
    var sub = el('span', { class: 'f-sub' + (item.bad ? ' bad' : ''), text: item.bad ? item.bad : sizeText(item.size) });
    var bar = el('i');
    var barWrap = el('div', { class: 'f-bar', hidden: true }, [bar]);
    var remove = el('button', { type: 'button', class: 'icon-btn', 'aria-label': 'Remove ' + item.name, html: ICON.x, onclick: function () {
      if (S.sending) return;
      S.items.splice(S.items.indexOf(item), 1);
      item.li.remove();
      showError('');
      renderPick();
    } });
    item.setSub = function (text, cls) { sub.textContent = text; sub.className = 'f-sub' + (cls ? ' ' + cls : ''); };
    item.setBar = function (p) { barWrap.hidden = false; bar.style.width = Math.round(p * 100) + '%'; };
    item.lock = function () { remove.hidden = true; };
    item.li = el('li', {}, [thumb, el('div', { class: 'f-main' }, [el('span', { class: 'f-name', text: item.name }), sub, barWrap]), remove]);
    return item.li;
  }

  /* ---------- głosówka ---------- */

  function voiceSupported() {
    return !!(window.MediaRecorder && navigator.mediaDevices && navigator.mediaDevices.getUserMedia);
  }
  function renderVoice() {
    voiceBox.textContent = '';
    if (S.rec) {
      var t = el('span', { text: '0:00', style: 'font-weight:600;font-variant-numeric:tabular-nums' });
      S.rec.label = t;
      voiceBox.appendChild(el('span', { class: 'rec-dot', 'aria-hidden': 'true' }));
      voiceBox.appendChild(t);
      voiceBox.appendChild(el('button', { type: 'button', class: 'btn primary small', text: 'Stop recording', onclick: stopVoice }));
      return;
    }
    if (S.voice) {
      var audio = el('audio', { controls: true, src: S.voice.url, 'aria-label': 'Your voice note' });
      voiceBox.appendChild(audio);
      voiceBox.appendChild(el('button', { type: 'button', class: 'icon-btn', 'aria-label': 'Delete voice note', html: ICON.x, onclick: function () {
        if (S.sending) return;
        URL.revokeObjectURL(S.voice.url); S.voice = null; renderVoice(); renderPick();
      } }));
      return;
    }
    if (!voiceSupported()) {
      voiceBox.appendChild(el('p', { class: 'muted', text: 'Voice notes aren’t available in this browser. You can type your note above.' }));
      return;
    }
    voiceBox.appendChild(el('button', { type: 'button', class: 'btn secondary small', html: ICON.mic + '<span>Record a voice note</span>', onclick: startVoice }));
    voiceBox.appendChild(el('span', { class: 'muted', text: 'Up to 3 minutes' }));
  }
  function voiceMime() {
    var types = ['audio/mp4', 'audio/webm;codecs=opus', 'audio/webm', 'audio/ogg'];
    for (var i = 0; i < types.length; i++) {
      if (MediaRecorder.isTypeSupported && MediaRecorder.isTypeSupported(types[i])) return types[i];
    }
    return '';
  }
  async function startVoice() {
    showError('');
    var stream;
    try {
      stream = await navigator.mediaDevices.getUserMedia({ audio: true });
    } catch (e) {
      showError('We couldn’t use your microphone. Please allow microphone access, or type your note instead.');
      return;
    }
    var mime = voiceMime();
    var mr;
    try { mr = mime ? new MediaRecorder(stream, { mimeType: mime }) : new MediaRecorder(stream); }
    catch (e2) { stream.getTracks().forEach(function (t) { t.stop(); }); showError('Voice notes aren’t available on this phone. Please type your note instead.'); return; }
    var parts = [];
    var rec = { mr: mr, t0: Date.now(), timer: null };
    mr.ondataavailable = function (ev) { if (ev.data && ev.data.size) parts.push(ev.data); };
    mr.onstop = function () {
      clearInterval(rec.timer);
      stream.getTracks().forEach(function (t) { t.stop(); });
      S.rec = null;
      var type = (mr.mimeType || mime || 'audio/webm').split(';')[0];
      var blob = new Blob(parts, { type: type });
      if (blob.size > 0) {
        var ext = type.indexOf('mp4') >= 0 ? 'm4a' : (type.indexOf('ogg') >= 0 ? 'ogg' : 'weba');
        S.voice = { blob: blob, url: URL.createObjectURL(blob), name: 'voice-note.' + ext, seconds: (Date.now() - rec.t0) / 1000 };
      }
      renderVoice();
      renderPick();
    };
    S.rec = rec;
    renderVoice();
    rec.timer = setInterval(function () {
      var sec = (Date.now() - rec.t0) / 1000;
      if (rec.label) rec.label.textContent = clock(sec);
      if (sec >= VOICE_MAX_SEC) stopVoice();
    }, 250);
    mr.start(1000);
  }
  function stopVoice() {
    if (S.rec && S.rec.mr.state !== 'inactive') S.rec.mr.stop();
  }

  /* ---------- wysyłka ---------- */

  function setTotal(done, all, text) {
    var p = all ? done / all : 1;
    totalBar.style.width = Math.round(p * 100) + '%';
    totalPct.textContent = Math.round(p * 100) + '%';
    if (text) totalText.textContent = text;
  }
  async function keepAwake() {
    try { if (navigator.wakeLock) S.wake = await navigator.wakeLock.request('screen'); } catch (e) { /* bez blokady ekranu też działa */ }
  }
  document.addEventListener('visibilitychange', function () { if (S.sending && document.visibilityState === 'visible') keepAwake(); });
  window.addEventListener('beforeunload', function (e) { if (S.sending) { e.preventDefault(); e.returnValue = ''; } });

  async function startSend() {
    if (S.sending) return;
    if (S.rec) { showError('Please stop the recording first.'); return; }
    showError('');
    // Przy ponowieniu wysyłamy tylko to, co jeszcze nie doszło.
    var queue = S.items.filter(function (i) { return !i.bad && !i.done; });
    if (S.voice && !S.voice.done) {
      var v = S.voice.item || { id: ++S.uid, blob: S.voice.blob, name: S.voice.name, size: S.voice.blob.size, voice: true, done: false, bad: '' };
      if (!S.voice.item) { S.voice.item = v; list.appendChild(renderItem(v)); v.lock(); v.setSub('Voice note · ' + clock(S.voice.seconds)); }
      queue.push(v);
    }
    var noteText = S.noteSent ? '' : note.value.trim();
    if (!queue.length && !noteText) { renderPick(); return; }

    S.sending = true;
    sendBtn.disabled = true;
    sendBtn.hidden = true;
    pick.hidden = true;
    note.readOnly = true;
    total.hidden = false;
    total.scrollIntoView({ block: 'center' });
    S.items.forEach(function (i) { i.lock(); });
    renderVoiceLocked();
    keepAwake();
    setTotal(0, 1, 'Getting ready…');

    try {
      // Nowe pliki (bez biletu) dostają bilety; przy ponowieniu stare bilety zostają, a paczka jest ta sama.
      var fresh = queue.filter(function (i) { return !i.ticket; });
      if (fresh.length || noteText || !S.batch) {
        var res = await wp('upload/tickets', {
          batch: S.batch || '',
          note: noteText,
          files: fresh.map(function (i) { return { name: i.name, size: i.size, voice: !!i.voice }; })
        }, true);
        if (!res.ok) throw new Error(res.message || GENERIC);
        S.batch = res.batch;
        fresh.forEach(function (item, idx) {
          var t = res.tickets[idx] || { error: 'x', message: 'Could not prepare this file.' };
          if (t.error) { item.bad = t.message; item.setSub(t.message, 'bad'); } else { item.ticket = t.ticket; }
        });
        if (res.note) S.noteTicket = res.note;
      }
      queue = queue.filter(function (i) { return !i.bad; });

      var all = queue.reduce(function (a, i) { return a + i.size; }, 0) || 1;
      var before = 0;
      var failed = 0;
      for (var n = 0; n < queue.length; n++) {
        var item = queue[n];
        setTotal(before, all, 'Sending ' + (n + 1) + ' of ' + queue.length + '…');
        item.setSub('Sending…');
        item.setBar(item.offset ? item.offset / item.size : 0);
        try {
          await sendFile(item, function (sent) {
            item.setBar(sent / item.size);
            item.setSub('Sending… ' + Math.round(sent / item.size * 100) + '%');
            setTotal(before + sent, all);
          });
          var ack = await confirmFile(item);
          if (!ack.ok) throw new Error(ack.message || 'confirm failed');
          item.done = true;
          if (item.voice) S.voice.done = true;
          item.setSub('Sent', 'good');
        } catch (e) {
          failed++;
          item.setSub('Not sent. Tap “Try again” below.', 'bad');
        }
        before += item.size;
        setTotal(before, all);
      }

      if (S.noteTicket && !S.noteSent) {
        try {
          var nr = await drive({ action: 'note', ticket: S.noteTicket.ticket, text: S.noteTicket.text }, 60000);
          if (nr.ok) await wp('upload/file', { batch: S.batch, ticket: S.noteTicket.ticket, file_id: nr.fileId, receipt: nr.receipt, folder_url: nr.folderUrl || '' });
        } catch (e3) { /* notka jest już zapisana w WordPressie; kopia na Dysku jest dodatkiem */ }
        S.noteSent = true;
      }

      if (failed) {
        S.sending = false;
        releaseWake();
        total.hidden = true;
        showError('Some files didn’t go through. Check your connection and try again. Files already sent are safe.');
        sendBtn.textContent = 'Try again';
        sendBtn.disabled = false;
        sendBtn.hidden = false;
        return;
      }
      await wp('upload/finish', { batch: S.batch });
      S.sending = false;
      releaseWake();
      renderDone(queue.length, !!noteText || !!S.noteSent);
    } catch (e4) {
      S.sending = false;
      releaseWake();
      total.hidden = true;
      pick.hidden = false;
      sendBtn.hidden = false;
      note.readOnly = false;
      showError(e4 && e4.message && e4.message !== 'Failed to fetch' ? e4.message : GENERIC);
      sendBtn.textContent = 'Try again';
      sendBtn.disabled = false;
    }
  }
  function confirmFile(item) {
    var body = { batch: S.batch, ticket: item.ticket, file_id: item.fileId, receipt: item.receipt, folder_url: item.folderUrl || '' };
    // Plik jest już na Dysku; potwierdzenie do WordPressa ponawiamy kilka razy.
    return wp('upload/file', body).then(function (res) {
      return res.code === 'unreachable' ? sleep(5000).then(function () { return wp('upload/file', body); }) : res;
    });
  }
  function releaseWake() { try { if (S.wake) S.wake.release(); } catch (e) { /* nic */ } S.wake = null; }
  function renderVoiceLocked() {
    voiceBox.textContent = '';
    if (S.voice) voiceBox.appendChild(el('p', { class: 'muted', text: 'Your voice note is included.' }));
  }

  function renderDone(count, hadNote) {
    app.textContent = '';
    var what = count ? (count === 1 ? '1 file' : count + ' files') + (hadNote ? ' and your note' : '') : 'Your note';
    app.appendChild(el('div', { class: 'card empty', role: 'status', tabindex: '-1' }, [
      el('div', { class: 'done-ico', html: ICON.check }),
      el('h2', { text: 'Got it, thank you!' }),
      el('p', { class: 'muted', text: what + (count > 1 || (count && hadNote) ? ' are' : ' is') + ' with our team now. We’ll use ' + (count > 1 ? 'them' : 'it') + ' in your content.' }),
      el('button', { type: 'button', class: 'btn secondary', text: 'Send more', onclick: function () { location.reload(); } })
    ]));
    app.firstChild.focus();
    window.scrollTo(0, 0);
  }

  /* ---------- start ---------- */

  app.textContent = '';
  if (!CFG.scriptUrl) {
    app.appendChild(el('p', { class: 'notice warn', text: 'Uploads aren’t available right now. Please reply to Marek’s text and we’ll sort it out.' }));
    return;
  }
  function rule(text, no) { return el('li', { class: no ? 'no' : '' }, [el('span', { html: no ? ICON.x : ICON.check }), el('span', { text: text })]); }
  app.appendChild(el('div', { class: 'card' }, [
    el('h3', { text: 'What to send' }),
    el('ul', { class: 'rules' }, [
      rule('Your work: listings, finished jobs, before and after, your team, your tools.'),
      rule('Your day: a coffee with a client, the drive, a quick selfie on site.'),
      rule('Originals from your camera roll, without filters or text on them.'),
      rule('No children’s faces, please. We never use them.', true)
    ])
  ]));
  app.appendChild(input);
  app.appendChild(pick);
  app.appendChild(list);
  app.appendChild(el('div', { class: 'card' }, [
    el('label', { class: 'field-label', for: 'note', text: 'Tell us about it (optional)' }),
    note,
    voiceBox
  ]));
  app.appendChild(error);
  app.appendChild(total);
  app.appendChild(sendBtn);
  note.addEventListener('input', renderPick);
  renderVoice();
  renderPick();
})();
