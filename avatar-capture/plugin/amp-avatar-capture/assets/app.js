/*
 * AI Models Partners – Avatar Capture (aplikacja klienta).
 * Kamera → kontrola kadru i podpowiedzi głosowe → start na hasło „Start”
 * → nagrywanie z pytaniami (mikrofon w nagraniu wyciszany na czas pytania)
 * → sprawdzenie nagrania → wysyłka.
 */
(function () {
  'use strict';

  var CFG = window.AMPAC || {};
  var DEBUG = !!CFG.debug;
  // Tryb „same zdjęcia” (/record/photos) i dane klienta z linku: ?c=<identyfikator>&n=<imię i nazwisko>.
  var MODE = CFG.mode === 'photos' ? 'photos' : 'record';
  var LINK = (function () {
    var out = { id: '', name: '' };
    try {
      var q = new URLSearchParams(window.location.search);
      var id = (q.get('c') || '').trim();
      if (/^[A-Za-z0-9_-]{1,32}$/.test(id)) out.id = id;
      out.name = (q.get('n') || '').replace(/[\u0000-\u001f\\\/:*?"<>|]+/g, ' ').replace(/\s+/g, ' ').trim().slice(0, 80);
    } catch (e) { /* stary telefon bez URLSearchParams – działa jak bez identyfikatora */ }
    return out;
  })();

  /* ---------- treści ---------- */

  var TEXT = {
    welcome: ['Let’s get set up', 'Stand the phone upright, back camera facing you.'],
    not_visible: ['Step in front of the camera', 'I can’t see you yet.'],
    step_left: ['Step to your left', 'Just a small step.'],
    step_right: ['Step to your right', 'Just a small step.'],
    step_back: ['Take a step back', 'You’re a little too close.'],
    come_closer: ['Come a little closer', 'You’re a little too far.'],
    head_cut: ['Your head is cut off', 'Take a step back.'],
    waist_cut: ['I can’t see your waist', 'Take a step back.'],
    raise_phone: ['Raise the phone a little', 'Your eyes should be in the upper third.'],
    lower_phone: ['Lower the phone a little', 'You’re too low in the frame.'],
    straighten: ['Straighten the phone', 'It’s tilted.'],
    too_dark: ['It’s too dark', 'Turn toward a window or a lamp.'],
    backlight: ['The light is behind you', 'Face the light.'],
    hold_still: ['Great – hold still', ''],
    ready_say_start: ['Perfect! Say “Start”', 'when you’re ready – or tap the red button.'],
    say_start_again: ['Say “Start”', 'whenever you’re ready.'],
    countdown: ['Get ready', 'Recording in 3, 2, 1…'],
    out_of_frame: ['You’re out of the frame', 'Step back in.'],
    start_over: ['Let’s start this one over', ''],
    min_reached: ['Great job!', 'Keep talking, or raise your hand to finish.'],
    all_done: ['All done. Thank you!', ''],
    next_waist_up: ['Now from the waist up', 'Take a step back.'],
    welcome_landscape: ['Let’s get set up', 'Turn the phone sideways, back camera facing you.'],
    turn_sideways: ['Turn the phone sideways', 'We record this one horizontally.'],
    turn_upright: ['Turn the phone upright', 'We record this one vertically.'],
    interview_intro: ['A few questions for you', 'Take your time and share as much detail as you can.'],
    tell_more: ['Tell me a little more', 'The more detail, the better.'],
    part_done: ['That’s it for this part!', 'Come back to the phone to check the video.'],
    interview_continue: ['A few more questions', ''],
    last_question_done: ['That was the last question', 'Raise your hand when you’re done.']
  };
  // Pytania wywiadu – jedna kolejka na oba ujęcia: 1–7 zbliżenie, 8–15 od pasa w górę.
  // Każda branża ma własną listę; pytania wspólne (q4–q7, q13–q15) używają tych samych nagrań lektora.
  var PROFILE = CFG.profile === 'home-services' ? 'home-services' : 'real-estate';
  var QUESTIONS_RE = [
    { id: 'q1', text: 'Introduce yourself. Your name, your brokerage, and the area you serve.', ref: '1, 4' },
    { id: 'q2', text: 'How long have you been in real estate, and how did you get started?', ref: '2' },
    { id: 'q3', text: 'What makes you different from other agents in your market?', ref: '3' },
    { id: 'q4', text: 'Who is your ideal client?', ref: '6, 8' },
    { id: 'q5', text: 'What worries your clients most before they call you?', ref: '9' },
    { id: 'q6', text: 'Tell me about your favorite client story. The situation, what you did, and how it ended.', ref: '11' },
    { id: 'q7', text: 'What’s the question you hear most often, and what’s your answer?', ref: '10' },
    { id: 'q8', text: 'What are buyers and sellers asking you about the market right now?', ref: '7' },
    { id: 'q9', text: 'Which neighborhoods do you love, and why?', ref: '4, 5' },
    { id: 'q10', text: 'What’s your number one tip for first-time buyers?', ref: 'content' },
    { id: 'q11', text: 'What’s the biggest mistake sellers make, and how do you avoid it?', ref: 'content' },
    { id: 'q12', text: 'What kind of homes and price ranges do you work with most?', ref: '5, 6' },
    { id: 'q13', text: 'If someone watching wants to work with you, what should they do?', ref: '13' },
    { id: 'q14', text: 'What do you love doing in your area outside of work?', ref: 'content' },
    { id: 'q15', text: 'Why do you love what you do?', ref: 'content' }
  ];
  var QUESTIONS_HS = [
    { id: 'hs1', text: 'Introduce yourself. Your name, your company, and the area you serve.', ref: 'intro' },
    { id: 'hs2', text: 'How long have you been doing this work, and how did you get started?', ref: 'story' },
    { id: 'hs3', text: 'What makes your company different from others in your area?', ref: 'usp' },
    QUESTIONS_RE[3], QUESTIONS_RE[4], QUESTIONS_RE[5], QUESTIONS_RE[6],
    { id: 'hs8', text: 'What problems do homeowners call you about most often?', ref: 'content' },
    { id: 'hs9', text: 'What’s the biggest mistake homeowners make before they call a pro?', ref: 'content' },
    { id: 'hs10', text: 'What’s one thing homeowners should never try to fix themselves, and why?', ref: 'content' },
    { id: 'hs11', text: 'What should homeowners do each season to avoid costly repairs?', ref: 'content' },
    { id: 'hs12', text: 'How should someone choose the right company, and what red flags should they watch for?', ref: 'content' },
    QUESTIONS_RE[12], QUESTIONS_RE[13], QUESTIONS_RE[14]
  ];
  var QUESTIONS = PROFILE === 'home-services' ? QUESTIONS_HS : QUESTIONS_RE;
  QUESTIONS.forEach(function (q) { TEXT[q.id] = q.text; });
  var VOICE_IDS = ['welcome', 'not_visible', 'step_left', 'step_right', 'step_back', 'come_closer', 'head_cut',
    'raise_phone', 'lower_phone', 'straighten', 'too_dark', 'backlight', 'hold_still', 'ready_say_start', 'say_start_again',
    'countdown', 'out_of_frame', 'start_over', 'all_done', 'next_waist_up', 'waist_cut',
    'welcome_landscape', 'turn_sideways', 'turn_upright', 'interview_intro', 'interview_continue', 'last_question_done',
    'tell_more', 'part_done']
    .concat(QUESTIONS.map(function (q) { return q.id; }));

  var LANDSCAPE = CFG.orientation === 'landscape';
  var SHOTS = [
    {
      id: 'closeup', label: 'Close-up', title: 'Close-up · chest up', file: '1-close-up',
      sub: 'About 5 minutes answering 7 questions about you and your business. No script needed.',
      distance: '3–4 ft away', height: LANDSCAPE ? 'Phone sideways, lens at your eye level.' : 'Phone upright, lens at your eye level.',
      tips: ['We use the back camera – much better quality.',
        'We’ll ask you questions out loud – take your time, the more detail the better. Look into the lens.',
        'Recording stops by itself after the last question.',
        'Talk with energy and natural gestures – your avatar copies them.',
        'Don’t stop halfway. If something goes wrong, we start over.']
    },
    {
      id: 'waistup', label: 'Waist up', title: 'Waist up', file: '2-waist-up',
      sub: PROFILE === 'home-services' ? 'About 5 minutes answering 8 questions about your work and your best tips.' : 'About 5 minutes answering 8 questions about your market.',
      distance: '5–6 ft away', height: LANDSCAPE ? 'Phone sideways, about chest height.' : 'Phone upright, about chest height.',
      tips: ['Stand so the frame shows you from the top of your head down to your waist.',
        'Natural hand gestures are great – keep them in the frame.',
        'Answer the questions looking into the lens.',
        'Recording stops by itself after the last question.']
    }
  ];

  var T = {
    detectMs: 110, evalMs: 250, issueDebounce: 900, repeatSame: 6000, gapAfterSpeak: 1100,
    okHold: 1200, backToAdjust: 1600, remindStart: 18000, silenceMs: 3000, answerGrace: 3000, shortAnswer: 12,
    preMute: 80, tailMute: 380, outWarn: 1000, outAbort: 3000, handHold: 800, firstQuestion: 700
  };
  var START_RE = /\b(start|started|starts|ready|record|nagrywaj|startuj)\b/i;
  var MIME_CANDIDATES = ['video/mp4;codecs=avc1.640028,mp4a.40.2', 'video/mp4;codecs=avc1,mp4a.40.2', 'video/mp4',
    'video/webm;codecs=vp9,opus', 'video/webm;codecs=vp8,opus', 'video/webm'];
  var AUDIO_MIME_CANDIDATES = ['audio/mp4;codecs=mp4a.40.2', 'audio/mp4', 'audio/webm;codecs=opus', 'audio/webm'];
  var MB = 1024 * 1024;
  var CHUNK_MIN = 1 * MB, CHUNK_START = 2 * MB, CHUNK_MAX = 8 * MB; // wielokrotności 256 KB
  var SCRIPT_PHOTOS = 4; // od tej wersji skrypt Google przyjmuje zdjęcia i identyfikator klienta
  var PHOTO_TYPES = { jpg: 'image/jpeg', jpeg: 'image/jpeg', png: 'image/png', heic: 'image/heic', heif: 'image/heif', webp: 'image/webp' };
  var PHOTO_MAX = 30, PHOTO_MAX_BYTES = 60 * MB;

  /* ---------- stan ---------- */

  var S = {
    name: '', folder: '', stamp: '', shotIndex: 0, phase: 'idle', screen: 'welcome',
    stream: null, micTrack: null, ctx: null, analyser: null, recAnalyser: null, sink: null, recGain: null,
    dest: null, voiceGain: null, micSource: null, buffers: {}, voiceOn: true,
    speaking: false, speakEnd: 0, lastSaid: null, lastSaidAt: 0, currentSrc: null,
    pose: null, poseLoading: false, poseError: null, lm: null, lmAt: 0, lastDetectTs: 0, detectCount: 0, detectErrors: 0,
    fr: null, issue: null, issueSince: 0, awaitPromptAt: 0,
    rms: 0, thr: 0.004, noise: [], noiseFloor: 0, lastVoice: 0, seg: null,
    light: { face: null, bg: null, all: null, issue: null, dark: false },
    tilt: { known: false, roll: 0, pitch: 0, issue: false }, motion: { known: false, mags: [], unsteady: false },
    recog: null, listenMode: 'vad', srFailed: false, srResults: 0, srMiss: 0, lastHeard: '',
    rec: null, current: null, results: [], timers: [], loopsOn: false, qNext: 0, vAR: 0,
    diag: {}, logLines: [], errors: [], wakeLock: null, mime: '',
    clientId: LINK.id ? (DEBUG ? 'TEST-' : '') + LINK.id : '', links: {}, details: '',
    scriptVersion: 0, photos: [], photosSent: [], photoBusy: false, photosEvent: false, photosChoice: ''
  };

  /* ---------- pomocnicze ---------- */

  function $(id) { return document.getElementById(id); }
  function now() { return performance.now(); }
  function sleep(ms) { return new Promise(function (r) { setTimeout(r, ms); }); }
  function shot() { return SHOTS[S.shotIndex]; }
  function minSec() {
    if (DEBUG && $('dbg-min') && $('dbg-min').value !== 'cfg') return Number($('dbg-min').value);
    return CFG.minSec || 120;
  }
  function maxSec() { return Math.max(minSec() + 10, CFG.maxSec || 300); }
  function clock(sec) { sec = Math.max(0, Math.floor(sec)); return Math.floor(sec / 60) + ':' + (sec % 60 < 10 ? '0' : '') + (sec % 60); }
  function fmt(sec) { if (sec == null || !isFinite(sec)) return '?'; var m = Math.floor(sec / 60), s = sec - m * 60; return m + ':' + (s < 10 ? '0' : '') + s.toFixed(1); }
  function db(x) { return 20 * Math.log10(Math.max(x, 1e-6)); }
  function errText(e) { if (!e) return 'nieznany błąd'; return (e.name ? e.name + ': ' : '') + (e.message || String(e)); }
  function recT() { return S.rec ? (now() - S.rec.start) / 1000 : 0; }
  function log(msg, isErr) {
    var line = '[' + new Date().toTimeString().slice(0, 8) + (S.rec && S.phase === 'recording' ? ' rec ' + fmt(recT()) : '') + '] ' + msg;
    S.logLines.push(line);
    if (S.logLines.length > 600) S.logLines.shift();
    if (isErr) S.errors.push(msg);
    if (DEBUG && $('dbg-log')) {
      var li = document.createElement('li');
      li.textContent = line;
      if (isErr) li.className = 'err';
      $('dbg-log').appendChild(li);
    }
  }
  window.addEventListener('error', function (ev) { log('Błąd skryptu: ' + ev.message, true); });
  window.addEventListener('unhandledrejection', function (ev) { log('Błąd: ' + errText(ev.reason), true); });

  function show(name) {
    ['welcome', 'setup', 'camera', 'review', 'upload', 'details', 'photos', 'done', 'error'].forEach(function (n) {
      $('scr-' + n).hidden = n !== name;
    });
    S.screen = name;
    document.querySelector('meta[name=theme-color]').setAttribute('content', name === 'camera' ? '#0D0D0F' : '#F5F5F2');
    window.scrollTo(0, 0);
  }
  function setBanner(kind, title, sub) {
    var b = $('banner');
    b.className = 'banner ' + (kind || '');
    if ($('banner-title').textContent !== title) $('banner-title').textContent = title;
    if ($('banner-sub').textContent !== (sub || '')) $('banner-sub').textContent = sub || '';
  }
  function bannerFor(id, kind) { var t = TEXT[id] || [id, '']; setBanner(kind || 'warn', t[0], t[1]); }
  function caption(text) { if ($('cam-caption').textContent !== text) $('cam-caption').textContent = text; }
  function fail(title, text) {
    $('error-title').textContent = title;
    $('error-text').textContent = text;
    show('error');
  }
  var ICON_OK = '<svg viewBox="0 0 24 24" class="r-ico" aria-hidden="true"><path d="M5 12.5l4.5 4.5L19 7"/></svg>';
  var ICON_BAD = '<svg viewBox="0 0 24 24" class="r-ico" aria-hidden="true"><path d="M12 6v8"/><path d="M12 18.5h.01"/></svg>';

  /* ---------- dźwięk ---------- */

  function ensureAudio() {
    if (!S.ctx) {
      var AC = window.AudioContext || window.webkitAudioContext;
      S.ctx = new AC();
      var ctx = S.ctx;
      S.sink = ctx.createGain(); S.sink.gain.value = 0; S.sink.connect(ctx.destination);
      S.analyser = ctx.createAnalyser(); S.analyser.fftSize = 2048; S.analyser.connect(S.sink);
      S.recGain = ctx.createGain(); S.recGain.gain.value = 1;
      S.dest = ctx.createMediaStreamDestination();
      S.recGain.connect(S.dest);
      S.recAnalyser = ctx.createAnalyser(); S.recAnalyser.fftSize = 2048;
      S.recGain.connect(S.recAnalyser); S.recAnalyser.connect(S.sink);
      S.voiceGain = ctx.createGain();
      var comp = ctx.createDynamicsCompressor();
      comp.threshold.value = -10; comp.knee.value = 6; comp.ratio.value = 8; comp.attack.value = 0.003; comp.release.value = 0.15;
      S.voiceGain.connect(comp); comp.connect(ctx.destination);
      loadVoices();
    }
    S.voiceGain.gain.value = voiceVolume();
    if (S.ctx.state !== 'running') S.ctx.resume();
    if (DEBUG && $('dbg-session').value !== 'auto' && navigator.audioSession) {
      try { navigator.audioSession.type = $('dbg-session').value; } catch (e) { log('audioSession: ' + errText(e), true); }
    }
    S.diag.audioSession = navigator.audioSession ? navigator.audioSession.type : 'brak API';
  }
  function voiceVolume() { return DEBUG && $('dbg-vol') ? Number($('dbg-vol').value) : 2; }

  function decode(ab) {
    return new Promise(function (resolve, reject) {
      try {
        var p = S.ctx.decodeAudioData(ab, resolve, reject);
        if (p && typeof p.then === 'function') p.then(resolve, reject);
      } catch (e) { reject(e); }
    });
  }
  function loadVoices() {
    VOICE_IDS.forEach(function (id) {
      fetch(CFG.audioBase + id + '.mp3')
        .then(function (r) { if (!r.ok) throw new Error('HTTP ' + r.status); return r.arrayBuffer(); })
        .then(decode)
        .then(function (b) { S.buffers[id] = b; })
        .catch(function (e) { log('Głos ' + id + ': ' + errText(e), true); });
    });
  }

  function textOf(id) { var t = TEXT[id]; return Array.isArray(t) ? (t[0] + '. ' + t[1]) : (t || ''); }
  function play(id, force) {
    var buf = S.buffers[id];
    S.speaking = true;
    var p;
    if (!S.voiceOn && !force) {
      p = sleep(10);
    } else if (buf) {
      p = new Promise(function (resolve) {
        var src = S.ctx.createBufferSource();
        src.buffer = buf;
        src.connect(S.voiceGain);
        var done = false;
        function fin() { if (!done) { done = true; resolve(); } }
        src.onended = fin;
        setTimeout(fin, buf.duration * 1000 + 1200);
        src.start();
        S.currentSrc = src;
      });
    } else {
      p = speakFallback(textOf(id));
    }
    return p.then(function () { S.speaking = false; S.speakEnd = now(); S.currentSrc = null; });
  }
  function stopVoice() {
    try { if (S.currentSrc) S.currentSrc.stop(); } catch (e) { /* pomiń */ }
    try { if (window.speechSynthesis) window.speechSynthesis.cancel(); } catch (e) { /* pomiń */ }
  }
  function speakFallback(text) {
    return new Promise(function (resolve) {
      if (!text || !('speechSynthesis' in window)) { resolve(); return; }
      var u = new SpeechSynthesisUtterance(text);
      u.lang = 'en-US';
      var done = false;
      function fin() { if (!done) { done = true; resolve(); } }
      u.onend = fin; u.onerror = fin;
      setTimeout(fin, text.length * 90 + 2500);
      window.speechSynthesis.speak(u);
    });
  }
  function say(id) {
    S.lastSaid = id; S.lastSaidAt = now();
    log('Głos: ' + id);
    return play(id);
  }

  function attachMic(track) {
    try { if (S.micSource) S.micSource.disconnect(); } catch (e) { /* pomiń */ }
    S.micTrack = track;
    S.micSource = S.ctx.createMediaStreamSource(new MediaStream([track]));
    S.micSource.connect(S.analyser);
    S.micSource.connect(S.recGain);
    track.addEventListener('ended', function () { log('Mikrofon: ścieżka się zakończyła', true); });
  }
  async function checkMic() {
    if (S.micTrack && S.micTrack.readyState === 'live') return;
    log('Mikrofon nieaktywny – włączam ponownie', true);
    try {
      var s = await navigator.mediaDevices.getUserMedia({ audio: audioConstraints() });
      attachMic(s.getAudioTracks()[0]);
      S.diag.micReacquired = (S.diag.micReacquired || 0) + 1;
    } catch (e) { log('Nie udało się włączyć mikrofonu: ' + errText(e), true); }
  }

  /* ---------- kamera ---------- */

  function audioConstraints() { return { echoCancellation: false, noiseSuppression: false, autoGainControl: false, channelCount: { ideal: 1 } }; }
  function videoConstraints(deviceId) {
    var v = { width: { ideal: 1920 }, height: { ideal: 1080 }, frameRate: { ideal: 30 } };
    if (deviceId) v.deviceId = { exact: deviceId }; else v.facingMode = { ideal: 'environment' };
    return v;
  }
  function chooseMainBack(cams) {
    var BACK = /back|rear|environment|tyln|tył|tyl/i;
    var BAD = /ultra|dual|triple|tele|szerokok|dwoma|trzema|potr|macro|depth/i;
    var plain = cams.filter(function (c) { return BACK.test(c.label) && !BAD.test(c.label); });
    return plain[0] || null;
  }
  async function startStream() {
    S.stream = await navigator.mediaDevices.getUserMedia({ video: videoConstraints(null), audio: audioConstraints() });
    try {
      var devices = await navigator.mediaDevices.enumerateDevices();
      var cams = devices.filter(function (d) { return d.kind === 'videoinput'; });
      S.diag.cameras = cams.map(function (c) { return c.label || '?'; });
      var cur = S.stream.getVideoTracks()[0];
      var best = chooseMainBack(cams);
      if (best && best.label && best.label !== cur.label) {
        log('Zmieniam obiektyw: ' + cur.label + ' → ' + best.label);
        cur.stop();
        S.stream.removeTrack(cur);
        var vs;
        try { vs = await navigator.mediaDevices.getUserMedia({ video: videoConstraints(best.deviceId), audio: false }); }
        catch (e) { log('Główny obiektyw niedostępny: ' + errText(e), true); vs = await navigator.mediaDevices.getUserMedia({ video: videoConstraints(null), audio: false }); }
        S.stream.addTrack(vs.getVideoTracks()[0]);
      }
    } catch (e) { log('Wybór obiektywu: ' + errText(e), true); }
    var vt = S.stream.getVideoTracks()[0];
    var at = S.stream.getAudioTracks()[0];
    S.diag.video = vt.getSettings ? vt.getSettings() : {};
    S.diag.videoLabel = vt.label;
    try { S.diag.videoCaps = vt.getCapabilities ? vt.getCapabilities() : null; } catch (e) { S.diag.videoCaps = null; }
    S.diag.audio = at && at.getSettings ? at.getSettings() : {};
    S.diag.audioLabel = at ? at.label : '';
    log('Kamera: ' + vt.label + ' ' + S.diag.video.width + '×' + S.diag.video.height + ' @' + Math.round(S.diag.video.frameRate || 0));
    attachMic(at);
  }

  function requestSensors() {
    // iOS wymaga zgody na czujniki w reakcji na kliknięcie.
    try {
      if (window.DeviceMotionEvent && typeof DeviceMotionEvent.requestPermission === 'function') {
        DeviceMotionEvent.requestPermission().then(function (st) { S.diag.motionPermission = st; }).catch(function (e) { S.diag.motionPermission = errText(e); });
      }
    } catch (e) { /* pomiń */ }
    if (!S.motionBound) {
      S.motionBound = true;
      window.addEventListener('devicemotion', onMotion);
    }
  }
  function onMotion(e) {
    var g = e.accelerationIncludingGravity;
    if (g && g.x != null && g.y != null) {
      var gx = g.x, gy = g.y, gz = g.z || 0;
      var mag = Math.sqrt(gx * gx + gy * gy + gz * gz) || 1;
      S.tilt.known = true;
      // Przechył względem najbliższej osi telefonu – działa w pionie i w poziomie.
      S.tilt.roll = (Math.abs(gy) >= Math.abs(gx) ? Math.atan2(gx, Math.abs(gy)) : Math.atan2(gy, Math.abs(gx))) * 180 / Math.PI;
      S.tilt.sideways = Math.abs(gx) > Math.abs(gy);
      S.tilt.pitch = Math.asin(Math.max(-1, Math.min(1, gz / mag))) * 180 / Math.PI;
    }
    var a = e.acceleration;
    if (a && a.x != null) {
      S.motion.known = true;
      S.motion.mags.push(Math.sqrt(a.x * a.x + a.y * a.y + (a.z || 0) * (a.z || 0)));
      if (S.motion.mags.length > 60) S.motion.mags.shift();
    }
  }

  async function keepAwake() {
    try {
      if ('wakeLock' in navigator && !S.wakeLock) {
        S.wakeLock = await navigator.wakeLock.request('screen');
        S.diag.wakeLock = 'tak';
        S.wakeLock.addEventListener('release', function () { S.wakeLock = null; });
      }
    } catch (e) { S.diag.wakeLock = 'nie (' + errText(e) + ')'; }
    try { await $('keepawake').play(); S.diag.keepAwakeVideo = 'tak'; } catch (e) { S.diag.keepAwakeVideo = 'nie (' + errText(e) + ')'; }
  }
  document.addEventListener('visibilitychange', function () {
    if (document.visibilityState === 'visible') {
      if (S.stream) keepAwake();
    } else if (S.phase === 'recording') {
      log('Aplikacja zeszła w tło podczas nagrania', true);
      abortRecording('app in background', true);
    }
  });

  /* ---------- rozpoznawanie sylwetki ---------- */

  async function loadPose() {
    if (S.pose || S.poseLoading) return;
    S.poseLoading = true;
    var t0 = now();
    try {
      var vision = await import(CFG.mp.bundle);
      var fileset = await vision.FilesetResolver.forVisionTasks(CFG.mp.wasm);
      var opts = {
        baseOptions: { modelAssetPath: CFG.mp.model, delegate: 'GPU' },
        runningMode: 'VIDEO', numPoses: 1,
        minPoseDetectionConfidence: 0.5, minPosePresenceConfidence: 0.5, minTrackingConfidence: 0.5
      };
      try {
        S.pose = await vision.PoseLandmarker.createFromOptions(fileset, opts);
        S.diag.delegate = 'GPU';
      } catch (e) {
        log('GPU niedostępne (' + errText(e) + '), używam CPU');
        opts.baseOptions.delegate = 'CPU';
        S.pose = await vision.PoseLandmarker.createFromOptions(fileset, opts);
        S.diag.delegate = 'CPU';
      }
      S.diag.poseLoadMs = Math.round(now() - t0);
      log('Rozpoznawanie sylwetki gotowe (' + S.diag.delegate + ', ' + S.diag.poseLoadMs + ' ms)');
    } catch (e) {
      S.poseError = errText(e);
      log('Rozpoznawanie sylwetki niedostępne: ' + S.poseError, true);
    }
    S.poseLoading = false;
  }
  function detectTick() {
    var v = $('preview');
    if (!S.pose || v.readyState < 2 || document.hidden) return;
    var t = now();
    if (t <= S.lastDetectTs) return;
    S.lastDetectTs = t;
    try {
      var r = S.pose.detectForVideo(v, t);
      S.lm = (r && r.landmarks && r.landmarks[0]) || null;
      S.lmAt = t;
      S.detectCount++;
    } catch (e) {
      S.detectErrors++;
      if (S.detectErrors < 4) log('Błąd rozpoznawania: ' + errText(e), true);
    }
  }

  function vis(p, min) { return p && (p.visibility == null || p.visibility > (min || 0.5)); }
  // ar = szerokość/wysokość obrazu. Rozmiary liczone względem wysokości kadru,
  // więc te same reguły działają w pionie (9:16) i w poziomie (16:9).
  function analyzeFraming(lm, shotId, ar) {
    if (!lm) return { issue: 'not_visible', m: null };
    ar = ar || 0.5625;
    var land = ar > 1;
    var nose = lm[0], le = lm[2], re = lm[5], ls = lm[11], rs = lm[12];
    if (!vis(nose, 0.4) || !(vis(ls, 0.3) || vis(rs, 0.3))) return { issue: 'not_visible', m: null };
    var eyeY = (le.y + re.y) / 2;
    var shY = (ls.y + rs.y) / 2, shX = (ls.x + rs.x) / 2;
    var headH = Math.max(0.02, shY - eyeY);
    var m = {
      eyeY: eyeY, shY: shY, shW: Math.abs(ls.x - rs.x), shWh: Math.abs(ls.x - rs.x) * ar,
      headTop: eyeY - 0.75 * headH, chin: eyeY + 0.6 * headH,
      cx: (nose.x + shX) / 2, noseX: nose.x, noseY: nose.y
    };
    // W poziomie osoba musi stać bliżej środka, żeby dało się potem przyciąć do pionu.
    var tol = land ? 0.07 : 0.10;
    if (shotId === 'closeup') {
      if (m.shWh > 0.52 || (m.headTop < 0 && m.shWh > 0.45)) return { issue: m.headTop < 0 ? 'head_cut' : 'step_back', m: m };
      if (m.shY > 0.97) return { issue: 'step_back', m: m };
      if (m.shWh < 0.24) return { issue: 'come_closer', m: m };
      if (m.cx < 0.5 - tol) return { issue: 'step_left', m: m };
      if (m.cx > 0.5 + tol) return { issue: 'step_right', m: m };
      if (m.headTop < 0.01 || m.eyeY < 0.20) return { issue: 'raise_phone', m: m };
      if (m.eyeY > 0.46) return { issue: 'lower_phone', m: m };
      return { issue: null, m: m };
    }
    // Od pasa w górę: biodra widoczne przy dolnej krawędzi, głowa cała.
    var hips = [lm[23], lm[24]].filter(function (p) { return vis(p, 0.5); });
    var hipY = hips.length ? hips.reduce(function (a, p) { return a + p.y; }, 0) / hips.length : null;
    m.hipY = hipY;
    if (hipY == null || hipY > 0.98) {
      if (m.headTop < -0.01) return { issue: 'step_back', m: m };
      return { issue: m.headTop > 0.15 ? 'lower_phone' : 'waist_cut', m: m };
    }
    if (m.headTop < 0.0) return { issue: (1 - hipY) > 0.12 ? 'raise_phone' : 'head_cut', m: m };
    m.span = hipY - m.headTop;
    if (m.span > 0.97) return { issue: 'step_back', m: m };
    if (m.span < 0.6) return { issue: 'come_closer', m: m };
    if (m.headTop > 0.18) return { issue: 'lower_phone', m: m };
    if (m.cx < 0.5 - tol) return { issue: 'step_left', m: m };
    if (m.cx > 0.5 + tol) return { issue: 'step_right', m: m };
    return { issue: null, m: m };
  }
  // Czy telefon jest ustawiony tak, jak wymaga ustawienie (pion/poziom)?
  function orientationIssue() {
    if (!S.vAR) return null;
    if (LANDSCAPE && S.vAR < 1) return 'turn_sideways';
    if (!LANDSCAPE && S.vAR > 1) return 'turn_upright';
    return null;
  }

  /* ---------- światło, poziom, dźwięk ---------- */

  var lc = document.createElement('canvas');
  var lcx = lc.getContext('2d', { willReadFrequently: true });
  function lightTick() {
    var v = $('preview');
    if (v.readyState < 2 || !v.videoWidth) return;
    var w = 36, h = Math.max(16, Math.round(36 * v.videoHeight / v.videoWidth));
    lc.width = w; lc.height = h;
    try { lcx.drawImage(v, 0, 0, w, h); } catch (e) { return; }
    var d = lcx.getImageData(0, 0, w, h).data;
    var m = S.fr && S.fr.m;
    var fx0 = 0.38, fx1 = 0.62, fy0 = 0.18, fy1 = 0.42;
    if (m) {
      var half = Math.max(0.06, (m.chin - m.headTop) * 0.35 * (v.videoHeight / v.videoWidth));
      fx0 = m.noseX - half; fx1 = m.noseX + half; fy0 = Math.max(0, m.headTop + 0.02); fy1 = Math.min(1, m.chin);
    }
    var all = 0, n = 0, face = 0, nf = 0, bg = 0, nb = 0;
    for (var y = 0; y < h; y++) {
      for (var x = 0; x < w; x++) {
        var i = (y * w + x) * 4;
        var lum = 0.2126 * d[i] + 0.7152 * d[i + 1] + 0.0722 * d[i + 2];
        all += lum; n++;
        var nx = (x + 0.5) / w, ny = (y + 0.5) / h;
        if (nx >= fx0 && nx <= fx1 && ny >= fy0 && ny <= fy1) { face += lum; nf++; }
        else if (ny < 0.2) { bg += lum; nb++; }
      }
    }
    var L = S.light;
    L.all = all / n; L.face = nf ? face / nf : null; L.bg = nb ? bg / nb : null;
    L.dark = (L.face != null ? L.face < 55 : L.all < 45);
    L.issue = null;
    if (L.dark) L.issue = 'too_dark';
    else if (m && L.face != null && L.bg != null && L.bg - L.face > 60 && L.face < 120) L.issue = 'backlight';
  }
  function motionUpdate() {
    var mags = S.motion.mags;
    if (mags.length > 10) {
      var mean = mags.reduce(function (a, b) { return a + b; }, 0) / mags.length;
      S.motion.unsteady = mean > 0.35;
    }
    S.tilt.issue = S.tilt.known && (Math.abs(S.tilt.roll) > 4 || Math.abs(S.tilt.pitch) > 25);
  }
  function noiseUpdate() {
    // próg mowy: 4× poziom tła (10. percentyl ostatnich pomiarów, gdy aplikacja milczy)
    if (S.noise.length < 30) return;
    var sorted = S.noise.slice().sort(function (a, b) { return a - b; });
    S.noiseFloor = sorted[Math.floor(sorted.length * 0.1)];
    S.thr = Math.min(0.03, Math.max(0.0015, S.noiseFloor * 4));
  }

  var abuf = null, rbuf = null;
  function rmsOf(an, buf) { an.getFloatTimeDomainData(buf); var s = 0; for (var i = 0; i < buf.length; i++) s += buf[i] * buf[i]; return Math.sqrt(s / buf.length); }
  function audioTick() {
    if (!S.analyser) return;
    if (!abuf) { abuf = new Float32Array(S.analyser.fftSize); rbuf = new Float32Array(S.recAnalyser.fftSize); }
    var t = now();
    var rms = rmsOf(S.analyser, abuf);
    S.rms = rms;
    var appTalking = S.speaking || t - S.speakEnd < 450;
    if (!appTalking) { S.noise.push(rms); if (S.noise.length > 400) S.noise.shift(); }
    var voice = !appTalking && rms > S.thr;
    if (voice) S.lastVoice = Math.max(S.lastVoice, t);
    if (S.phase === 'await') utterance(voice, t);
    if (S.rec && S.phase === 'recording') {
      var rr = rmsOf(S.recAnalyser, rbuf);
      if (t - S.rec.lastLevelAt >= 250) {
        S.rec.lastLevelAt = t;
        S.rec.levels.push({ t: recT(), db: Math.round(db(rr) * 10) / 10, muted: S.rec.muted, voice: voice });
      }
    }
  }

  /* ---------- pętle ---------- */

  function startLoops() {
    if (S.loopsOn) return;
    S.loopsOn = true;
    S.timers.push(setInterval(detectTick, T.detectMs));
    S.timers.push(setInterval(evalTick, T.evalMs));
    S.timers.push(setInterval(lightTick, 600));
    S.timers.push(setInterval(function () { motionUpdate(); noiseUpdate(); }, 500));
    if (DEBUG) S.timers.push(setInterval(debugLive, 400));
    (function raf() { if (!S.loopsOn) return; audioTick(); requestAnimationFrame(raf); })();
  }
  function stopLoops() {
    S.loopsOn = false;
    S.timers.forEach(clearInterval);
    S.timers = [];
  }

  function evalTick() {
    var t = now();
    var lm = S.lm && t - S.lmAt < 1000 ? S.lm : null;
    var v = $('preview');
    if (v.videoWidth) S.vAR = v.videoWidth / v.videoHeight;
    var fr = S.pose ? analyzeFraming(lm, shot().id, S.vAR) : { issue: S.poseError ? null : 'loading', m: null };
    S.fr = fr;
    var frameIssue = fr.issue;
    var orient = orientationIssue();
    var issue = orient || frameIssue || (S.tilt.issue ? 'straighten' : null) || S.light.issue || null;
    if (orient && S.phase === 'recording') abortRecording('telefon obrócony');
    setChip('frame', S.pose ? (frameIssue ? 'bad' : 'ok') : 'na');
    setChip('light', S.light.all == null ? 'na' : (S.light.issue ? 'bad' : 'ok'));
    setChip('level', S.tilt.known ? (S.tilt.issue ? 'bad' : 'ok') : 'na');
    setChip('sound', S.noiseFloor ? (db(S.noiseFloor) > -38 ? 'bad' : 'ok') : 'na');
    setChip('steady', S.motion.known ? (S.motion.unsteady ? 'bad' : 'ok') : 'na');
    drawGuide(!issue && S.phase !== 'recording' ? 'ok' : '');
    if (S.phase === 'adjust' || S.phase === 'await') guidance(issue, t);
    else if (S.phase === 'recording') recordingWatch(fr, t);
  }
  function setChip(name, state) {
    var el = document.querySelector('.chk[data-check="' + name + '"]');
    var cls = 'chk ' + (state === 'na' ? '' : state);
    if (el && el.className !== cls) el.className = cls;
  }

  /* ---------- ramka na ekranie ---------- */

  var guideKey = '';
  function drawGuide(state) {
    var v = $('preview'), svg = $('guide');
    if (!v.videoWidth) return;
    var box = $('stage').getBoundingClientRect();
    var ar = v.videoWidth / v.videoHeight;
    var w = box.width, h = box.width / ar;
    if (h > box.height) { h = box.height; w = h * ar; }
    var left = (box.width - w) / 2, top = (box.height - h) / 2;
    var W = 1000, H = Math.round(1000 / ar);
    var key = [shot().id, w | 0, h | 0, state, DEBUG && S.lm ? S.lmAt : ''].join('|');
    if (key === guideKey) return;
    guideKey = key;
    svg.style.left = left + 'px'; svg.style.top = top + 'px'; svg.style.width = w + 'px'; svg.style.height = h + 'px';
    svg.setAttribute('viewBox', '0 0 ' + W + ' ' + H);
    svg.setAttribute('class', 'guide ' + (state || ''));
    var parts = [];
    if (shot().id === 'closeup') {
      // Wymiary względem wysokości kadru: w pionie wypełnia szerokość, w poziomie stoi na środku.
      var cx = 0.5 * W, sw = 0.27 * H;
      parts.push('<ellipse class="g-shape" cx="' + cx + '" cy="' + 0.3 * H + '" rx="' + 0.0956 * H + '" ry="' + 0.105 * H + '"/>');
      parts.push('<path class="g-shape" d="M' + (cx - sw) + ' ' + H + 'C' + (cx - sw) + ' ' + 0.62 * H + ' ' + (cx - 0.169 * H) + ' ' + 0.53 * H + ' ' + cx + ' ' + 0.53 * H +
        'C' + (cx + 0.169 * H) + ' ' + 0.53 * H + ' ' + (cx + sw) + ' ' + 0.62 * H + ' ' + (cx + sw) + ' ' + H + '"/>');
      parts.push('<line class="g-eye" x1="0" y1="' + 0.31 * H + '" x2="' + 0.04 * W + '" y2="' + 0.31 * H + '"/><line class="g-eye" x1="' + 0.96 * W + '" y1="' + 0.31 * H + '" x2="' + W + '" y2="' + 0.31 * H + '"/>');
    } else {
      // Od pasa w górę: głowa u góry, tułów do dolnej krawędzi, znaczniki pasa.
      var c2 = 0.5 * W, tw = 0.17 * H;
      parts.push('<ellipse class="g-shape" cx="' + c2 + '" cy="' + 0.15 * H + '" rx="' + 0.055 * H + '" ry="' + 0.065 * H + '"/>');
      parts.push('<path class="g-shape" d="M' + (c2 - tw) + ' ' + H + 'L' + (c2 - tw) + ' ' + 0.36 * H + 'C' + (c2 - tw) + ' ' + 0.27 * H + ' ' + (c2 - 0.1 * H) + ' ' + 0.25 * H + ' ' + c2 + ' ' + 0.25 * H +
        'C' + (c2 + 0.1 * H) + ' ' + 0.25 * H + ' ' + (c2 + tw) + ' ' + 0.27 * H + ' ' + (c2 + tw) + ' ' + 0.36 * H + 'L' + (c2 + tw) + ' ' + H + '"/>');
      parts.push('<line class="g-eye" x1="0" y1="' + 0.88 * H + '" x2="' + 0.04 * W + '" y2="' + 0.88 * H + '"/><line class="g-eye" x1="' + 0.96 * W + '" y1="' + 0.88 * H + '" x2="' + W + '" y2="' + 0.88 * H + '"/>');
    }
    if (DEBUG && S.lm) {
      [0, 11, 12, 15, 16, 23, 24].forEach(function (i) {
        var p = S.lm[i];
        if (p && vis(p, 0.3)) parts.push('<circle class="g-dot" cx="' + p.x * W + '" cy="' + p.y * H + '" r="9"/>');
      });
    }
    svg.innerHTML = parts.join('');
  }
  window.addEventListener('resize', function () { guideKey = ''; });

  /* ---------- ustawianie i start na hasło ---------- */

  function enterAdjust(first) {
    S.phase = 'adjust';
    S.issue = null; S.issueSince = now();
    $('rec-row').hidden = true;
    $('countdown').hidden = true;
    $('btn-main').className = 'round';
    $('btn-main').setAttribute('aria-label', 'Start recording');
    caption('Recording starts when you say “Start”.');
    setBanner('info', 'Looking for you…', 'One moment.');
    if (first) {
      var line = S.shotIndex === 0 ? (LANDSCAPE ? 'welcome_landscape' : 'welcome') : 'next_waist_up';
      bannerFor(line, 'info');
      say(line);
    }
  }

  function guidance(issue, t) {
    if (issue !== S.issue) { S.issue = issue; S.issueSince = t; }
    if (S.phase === 'adjust') {
      if (issue === 'loading') { if (!S.speaking) setBanner('info', 'Looking for you…', 'One moment.'); return; }
      if (!issue) {
        if (!S.speaking) setBanner('ok', 'Looking good', 'Hold still…');
        if (t - S.issueSince > T.okHold && !S.speaking) enterAwait();
        return;
      }
      if (!S.speaking) bannerFor(issue, 'warn');
      if (S.speaking || t - S.issueSince < T.issueDebounce || t - S.speakEnd < T.gapAfterSpeak) return;
      if (S.lastSaid === issue && t - S.lastSaidAt < T.repeatSame) return;
      bannerFor(issue, 'warn');
      say(issue);
    } else if (S.phase === 'await') {
      if (issue && issue !== 'loading' && t - S.issueSince > T.backToAdjust) {
        stopListening();
        log('Kadr się zepsuł (' + issue + ') – wracam do ustawiania');
        S.phase = 'adjust';
        S.issueSince = t;
        caption('Recording starts when you say “Start”.');
        return;
      }
      if (!S.speaking && t - S.awaitPromptAt > T.remindStart) {
        S.awaitPromptAt = t;
        stopListening();
        bannerFor('say_start_again', 'ok');
        say('say_start_again').then(function () { if (S.phase === 'await') startListening(); });
      }
    }
  }

  function enterAwait() {
    S.phase = 'await';
    S.awaitPromptAt = now();
    S.seg = null;
    bannerFor('ready_say_start', 'ok');
    caption('Say “Start” – or tap the red button.');
    log('Kadr OK – czekam na „Start”');
    say('ready_say_start').then(function () { if (S.phase === 'await') startListening(); });
  }

  function startMode() { return DEBUG && $('dbg-start') ? $('dbg-start').value : 'auto'; }
  function startListening() {
    var mode = startMode();
    var SR = window.SpeechRecognition || window.webkitSpeechRecognition;
    S.listenMode = (mode === 'vad' || !SR || (S.srFailed && mode === 'auto')) ? 'vad' : 'speech';
    S.diag.speechApi = SR ? 'jest' : 'brak';
    if (S.listenMode === 'speech') {
      try {
        var r = new SR();
        r.lang = 'en-US';
        r.continuous = true;
        r.interimResults = true;
        r.maxAlternatives = 3;
        r.onresult = function (ev) {
          if (S.speaking || now() - S.speakEnd < 900) return;
          S.srResults++;
          for (var i = ev.resultIndex; i < ev.results.length; i++) {
            for (var k = 0; k < ev.results[i].length; k++) {
              var tx = ev.results[i][k].transcript || '';
              S.lastHeard = tx;
              if (START_RE.test(tx)) { triggerStart('hasło: „' + tx.trim() + '”'); return; }
            }
          }
        };
        r.onerror = function (ev) {
          log('Rozpoznawanie mowy: ' + ev.error, ev.error !== 'no-speech' && ev.error !== 'aborted');
          if (['not-allowed', 'service-not-allowed', 'audio-capture', 'language-not-supported', 'network'].indexOf(ev.error) >= 0) {
            S.srFailed = true;
            if (startMode() === 'auto') { S.listenMode = 'vad'; log('Przełączam na: dowolne krótkie słowo'); }
          }
        };
        r.onend = function () {
          S.recog = null;
          checkMic();
          if (S.phase === 'await' && S.listenMode === 'speech' && !S.srFailed) {
            setTimeout(function () { if (S.phase === 'await' && !S.recog && !S.speaking) startListening(); }, 300);
          }
        };
        r.start();
        S.recog = r;
        log('Nasłuch: rozpoznawanie mowy');
        return;
      } catch (e) {
        S.srFailed = true;
        S.listenMode = 'vad';
        log('Rozpoznawanie mowy niedostępne: ' + errText(e), true);
      }
    }
    log('Nasłuch: dowolne krótkie słowo');
  }
  function stopListening() {
    if (S.recog) {
      var r = S.recog;
      S.recog = null;
      r.onend = function () { checkMic(); };
      try { r.abort(); } catch (e) { /* pomiń */ }
    }
  }
  function utterance(voice, t) {
    var seg = S.seg;
    if (voice) {
      if (!seg) S.seg = { start: t, last: t };
      else seg.last = t;
    } else if (seg && t - seg.last > 500) {
      var dur = seg.last - seg.start;
      S.seg = null;
      if (dur > 150 && dur < 1800) onUtterance(dur);
    }
  }
  function onUtterance(dur) {
    log('Krótka wypowiedź: ' + Math.round(dur) + ' ms');
    if (S.listenMode === 'vad') { triggerStart('krótkie słowo (' + Math.round(dur) + ' ms)'); return; }
    if (startMode() === 'auto') {
      var mark = S.srResults;
      setTimeout(function () {
        if (S.phase !== 'await' || S.srResults !== mark) return;
        S.srMiss++;
        log('Rozpoznawanie mowy nic nie zwróciło (' + S.srMiss + '×)');
        if (S.srMiss >= 2) { stopListening(); S.listenMode = 'vad'; log('Przełączam na: dowolne krótkie słowo'); }
      }, 2500);
    }
  }
  function triggerStart(reason) {
    if (S.phase !== 'await' && S.phase !== 'adjust') return;
    S.startReason = reason;
    log('START: ' + reason);
    stopListening();
    stopVoice();
    countdown();
  }

  async function countdown() {
    S.phase = 'countdown';
    bannerFor('countdown', 'ok');
    caption('');
    await checkMic();
    var cd = $('countdown');
    var marks = [[1050, '3'], [1750, '2'], [2450, '1']];
    var timers = marks.map(function (mk) { return setTimeout(function () { if (S.phase === 'countdown') { cd.textContent = mk[1]; cd.hidden = false; } }, mk[0]); });
    await play('countdown', true);
    timers.forEach(clearTimeout);
    cd.hidden = true;
    if (S.phase !== 'countdown') return;
    startRecording();
  }

  /* ---------- nagrywanie ---------- */

  function pickMime() {
    if (!window.MediaRecorder || !MediaRecorder.isTypeSupported) return '';
    for (var i = 0; i < MIME_CANDIDATES.length; i++) {
      try { if (MediaRecorder.isTypeSupported(MIME_CANDIDATES[i])) return MIME_CANDIDATES[i]; } catch (e) { /* pomiń */ }
    }
    return '';
  }

  function pickAudioMime() {
    if (!window.MediaRecorder || !MediaRecorder.isTypeSupported) return '';
    for (var i = 0; i < AUDIO_MIME_CANDIDATES.length; i++) {
      try { if (MediaRecorder.isTypeSupported(AUDIO_MIME_CANDIDATES[i])) return AUDIO_MIME_CANDIDATES[i]; } catch (e) { /* pomiń */ }
    }
    return '';
  }

  function startRecording() {
    var vt = S.stream.getVideoTracks()[0];
    var at = S.dest.stream.getAudioTracks()[0];
    var recStream = new MediaStream([vt, at]);
    S.mime = pickMime();
    var opts = { audioBitsPerSecond: 128000, videoBitsPerSecond: 8000000 };
    if (S.mime) opts.mimeType = S.mime;
    var recorder;
    try { recorder = new MediaRecorder(recStream, opts); }
    catch (e) { log('MediaRecorder z ustawieniami: ' + errText(e), true); recorder = new MediaRecorder(recStream); }
    // Osobny, lekki plik z samym dźwiękiem – do transkrypcji odpowiedzi.
    var audioRec = null, amime = pickAudioMime();
    if (amime) {
      try { audioRec = new MediaRecorder(new MediaStream([at]), { mimeType: amime, audioBitsPerSecond: 96000 }); }
      catch (e) { log('Osobny dźwięk niedostępny: ' + errText(e), true); audioRec = null; }
    }
    S.rec = {
      recorder: recorder, chunks: [], audioRec: audioRec, audioChunks: [], audioStopped: !audioRec, videoStopped: false,
      start: now(), end: 0, mutes: [], qStart: S.qNext, asked: [], lastSaid: false, muted: false, asking: false,
      minSaid: false, outSince: 0, outWarned: false, outEvents: [], handSince: 0, levels: [], lastLevelAt: 0,
      darkTicks: 0, ticks: 0, aborted: false, stopReason: '', shot: shot().id
    };
    var rec = S.rec;
    recorder.ondataavailable = function (ev) { if (ev.data && ev.data.size) rec.chunks.push(ev.data); };
    recorder.onerror = function (ev) { log('Błąd nagrywania: ' + errText(ev.error || ev), true); };
    recorder.onstop = function () { rec.videoStopped = true; if (rec.audioStopped) finishRecording(rec); };
    if (audioRec) {
      audioRec.ondataavailable = function (ev) { if (ev.data && ev.data.size) rec.audioChunks.push(ev.data); };
      audioRec.onerror = function (ev) { log('Błąd nagrywania dźwięku: ' + errText(ev.error || ev), true); };
      audioRec.onstop = function () { rec.audioStopped = true; if (rec.videoStopped) finishRecording(rec); };
    }
    S.recGain.gain.value = 1;
    try { recorder.start(1000); } catch (e) { log('Nagrywanie nie ruszyło: ' + errText(e), true); fail('Recording didn’t start', 'Please reload the page and try again.'); return; }
    if (audioRec) {
      try { audioRec.start(1000); } catch (e) { log('Osobny dźwięk nie ruszył: ' + errText(e), true); rec.audioRec = null; rec.audioStopped = true; }
    }
    S.phase = 'recording';
    S.lastVoice = now();
    $('rec-row').hidden = false;
    $('rec-q').hidden = true;
    $('rec-mute').hidden = true;
    $('btn-main').className = 'round recording locked';
    $('btn-main').setAttribute('aria-label', 'Stop recording');
    setBanner('info', 'Recording', 'Look into the lens and answer naturally.');
    log('Nagrywanie: ' + (recorder.mimeType || S.mime || 'format domyślny') + (rec.audioRec ? ' + dźwięk ' + rec.audioRec.mimeType : '') + ', start: ' + S.startReason);
    setTimeout(function () {
      if (S.rec !== rec || S.phase !== 'recording') return;
      var intro = rec.qStart === 0 ? 'interview_intro' : 'interview_continue';
      bannerFor(intro, 'info');
      speakMuted(intro, 'question').then(function () {
        if (S.rec === rec && S.phase === 'recording') askQuestion('pierwsze pytanie');
      });
    }, T.firstQuestion);
  }

  function setRecMute(on) {
    var g = S.recGain.gain, t = S.ctx.currentTime;
    g.cancelScheduledValues(t);
    g.setValueAtTime(g.value, t);
    g.linearRampToValueAtTime(on ? 0 : 1, t + 0.02);
    S.rec.muted = on;
    $('rec-mute').hidden = !on;
  }
  async function speakMuted(id, kind) {
    var rec = S.rec;
    if (!rec || rec.asking) return;
    rec.asking = true;
    var from = recT();
    setRecMute(true);
    await sleep(T.preMute);
    await play(id, kind === 'question');
    await sleep(T.tailMute);
    if (S.rec === rec) {
      setRecMute(false);
      rec.mutes.push({ from: from, to: recT(), id: id, kind: kind });
      var cur = rec.asked[rec.asked.length - 1];
      if (cur && cur.id === id) cur.answerStart = recT();
      rec.asking = false;
      S.lastVoice = now() + T.answerGrace;
    }
  }
  // Ostatnie pytanie tego ujęcia: zbliżenie 1–7, cała postać do końca listy.
  function shotEnd() {
    var end = S.shotIndex === 0 ? 7 : QUESTIONS.length;
    if (DEBUG && $('dbg-qs') && $('dbg-qs').value !== 'all' && S.rec) end = Math.min(end, S.rec.qStart + Number($('dbg-qs').value));
    return end;
  }
  // Klient zamilkł: dopytaj o krótką odpowiedź, zadaj kolejne pytanie albo zakończ ujęcie.
  function onSilence(t) {
    var rec = S.rec, el = (t - rec.start) / 1000;
    var cur = rec.asked[rec.asked.length - 1];
    if (cur && !cur.followed && cur.answerStart != null) {
      var ans = (S.lastVoice - rec.start) / 1000 - cur.answerStart;
      if (ans < T.shortAnswer) {
        cur.followed = true;
        log('Krótka odpowiedź (' + Math.max(0, ans).toFixed(1) + ' s) – dopytuję');
        bannerFor('tell_more', 'info');
        speakMuted('tell_more', 'question');
        return;
      }
    }
    if (S.qNext >= shotEnd() && el >= minSec()) { finishShot('koniec pytań'); return; }
    askQuestion('cisza 3 s');
  }
  function finishShot(reason) {
    stopRecording(reason);
    bannerFor('part_done', 'ok');
    play('part_done', true);
  }
  function askQuestion(reason) {
    var rec = S.rec;
    if (!rec || rec.asking) return Promise.resolve();
    if (S.qNext >= QUESTIONS.length) {
      if (rec.lastSaid) return Promise.resolve();
      rec.lastSaid = true;
      bannerFor('last_question_done', 'ok');
      log('Koniec pytań');
      return speakMuted('last_question_done', 'info');
    }
    var q = QUESTIONS[S.qNext];
    S.qNext++;
    var n = S.qNext;
    rec.asked.push({ n: n, id: q.id, text: q.text, from: recT() });
    $('rec-q').textContent = 'Question ' + n + ' of ' + QUESTIONS.length;
    $('rec-q').hidden = false;
    setBanner('info', 'Question ' + n, q.text);
    log('Pytanie ' + n + ' (' + reason + '): ' + q.id);
    return speakMuted(q.id, 'question');
  }

  function recordingWatch(fr, t) {
    var rec = S.rec;
    if (!rec) return;
    var el = (t - rec.start) / 1000;
    var min = minSec();
    var end = shotEnd(), lastAsked = S.qNext >= end;
    $('rec-time').textContent = clock(el);
    // Pasek postępu = pytania tego ujęcia.
    $('rec-bar').style.width = Math.min(100, (S.qNext - rec.qStart) / Math.max(1, end - rec.qStart) * 100) + '%';
    $('rec-bar').parentNode.className = 'rec-progress' + (lastAsked ? ' done' : '');
    caption(lastAsked ? 'Last question – recording stops by itself after your answer.' : 'Answer each question – recording stops by itself after the last one.');
    $('btn-main').className = 'round recording' + (el < min ? ' locked' : '');
    rec.ticks++;
    if (S.light.dark) rec.darkTicks++;
    if (el >= maxSec()) { finishShot('limit czasu'); return; }

    if (S.pose) {
      var m = fr.m;
      var out = fr.issue === 'not_visible' || fr.issue === 'head_cut' || fr.issue === 'waist_cut' || (m && (m.cx < 0.18 || m.cx > 0.82));
      if (out) {
        if (!rec.outSince) rec.outSince = t;
        var dur = t - rec.outSince;
        if (dur > T.outWarn && !rec.outWarned) {
          rec.outWarned = true;
          log('Poza kadrem (' + fr.issue + ')');
          setBanner('warn', TEXT.out_of_frame[0], TEXT.out_of_frame[1]);
          speakMuted('out_of_frame', 'warning');
        }
        if (dur > T.outAbort) { abortRecording('poza kadrem > 3 s'); return; }
      } else if (rec.outSince) {
        rec.outEvents.push({ from: (rec.outSince - rec.start) / 1000, to: el });
        rec.outSince = 0;
        rec.outWarned = false;
      }
      // Podniesiona ręka kończy dopiero po ostatnim pytaniu tego ujęcia.
      if (lastAsked && el >= min && S.lm) {
        var lw = S.lm[15], rw = S.lm[16], eyeY = (S.lm[2].y + S.lm[5].y) / 2;
        var up = (vis(lw, 0.6) && lw.y < eyeY) || (vis(rw, 0.6) && rw.y < eyeY);
        if (up) {
          if (!rec.handSince) rec.handSince = t;
          if (t - rec.handSince > T.handHold) { stopRecording('podniesiona ręka'); return; }
        } else rec.handSince = 0;
      }
    }
    if (!rec.asking && t - S.lastVoice > T.silenceMs && t - rec.start > 4000) onSilence(t);
  }

  function stopRecording(reason) {
    var rec = S.rec;
    if (!rec || S.phase !== 'recording') return;
    rec.stopReason = reason;
    rec.end = now();
    if (rec.outSince) rec.outEvents.push({ from: (rec.outSince - rec.start) / 1000, to: (rec.end - rec.start) / 1000 });
    S.phase = 'stopping';
    stopVoice();
    setRecMute(false);
    log('Stop: ' + reason);
    setBanner('ok', 'Done!', 'Come back to the phone to check the video.');
    caption('');
    $('btn-main').className = 'round';
    try { rec.recorder.stop(); } catch (e) { log('Zatrzymanie: ' + errText(e), true); }
    try { if (rec.audioRec && rec.audioRec.state !== 'inactive') rec.audioRec.stop(); } catch (e) { rec.audioStopped = true; }
  }
  function abortRecording(reason, silent) {
    var rec = S.rec;
    if (!rec || S.phase !== 'recording') return;
    rec.aborted = true;
    rec.stopReason = reason;
    log('Przerwane: ' + reason, true);
    stopVoice();
    try { rec.recorder.stop(); } catch (e) { /* pomiń */ }
    try { if (rec.audioRec && rec.audioRec.state !== 'inactive') rec.audioRec.stop(); } catch (e) { /* pomiń */ }
    S.qNext = rec.qStart; // pytania z przerwanego nagrania padną jeszcze raz
    S.rec = null;
    S.recGain.gain.value = 1;
    enterAdjust(false);
    if (!silent) { bannerFor('start_over', 'warn'); say('start_over'); }
  }

  function finishRecording(rec) {
    if (rec.aborted || rec.finished) return;
    rec.finished = true;
    var type = rec.recorder.mimeType || S.mime || 'video/mp4';
    var blob = new Blob(rec.chunks, { type: type });
    var audio = null;
    if (rec.audioChunks.length) {
      var atype = (rec.audioRec && rec.audioRec.mimeType) || 'audio/mp4';
      audio = { blob: new Blob(rec.audioChunks, { type: atype }), type: atype };
    }
    var stats = recordingStats(rec);
    S.current = { shot: shot(), blob: blob, type: type, audio: audio, stats: stats, rec: rec, url: URL.createObjectURL(blob), answers: answersIndex(rec) };
    log('Plik: ' + (blob.size / 1048576).toFixed(1) + ' MB, ' + rec.chunks.length + ' kawałków');
    S.rec = null;
    S.phase = 'review';
    stopListening();
    renderReview();
  }

  // Spis pytań i odpowiedzi z czasami w nagraniu – podstawa do transkrypcji i treści.
  function answersIndex(rec) {
    var dur = (rec.end - rec.start) / 1000;
    var qids = QUESTIONS.map(function (q) { return q.id; });
    var qm = rec.mutes.filter(function (x) { return qids.indexOf(x.id) >= 0; });
    var items = rec.asked.map(function (a) {
      var w = qm.filter(function (x) { return x.id === a.id; })[0];
      var answerFrom = w ? w.to : a.from;
      var nextQ = rec.asked.filter(function (b) { return b.from > a.from; })[0];
      var answerTo = nextQ ? nextQ.from : dur;
      return {
        n: a.n, id: a.id, question: a.text, ref: (QUESTIONS[a.n - 1] || {}).ref,
        asked_at: Math.round(a.from * 10) / 10,
        answer_from: Math.round(answerFrom * 10) / 10,
        answer_to: Math.round(answerTo * 10) / 10,
        answer_seconds: Math.round((answerTo - answerFrom) * 10) / 10
      };
    });
    return {
      client: S.name, industry: PROFILE, shot: rec.shot, recorded_at: new Date().toISOString(), app_version: CFG.version,
      duration: Math.round(dur * 10) / 10, orientation: LANDSCAPE ? 'landscape' : 'portrait',
      note: 'Times are seconds from the start of the video. The app voice is muted in the recording, so question moments are silent.',
      muted_moments: rec.mutes.map(function (x) { return { id: x.id, from: Math.round(x.from * 10) / 10, to: Math.round(x.to * 10) / 10 }; }),
      answers: items
    };
  }

  function recordingStats(rec) {
    var dur = (rec.end - rec.start) / 1000;
    var outTotal = rec.outEvents.reduce(function (a, e) { return a + (e.to - e.from); }, 0);
    var thrDb = db(S.thr);
    var open = rec.levels.filter(function (l) { return !l.muted; });
    var muted = rec.levels.filter(function (l) { return l.muted; });
    var voiced = open.filter(function (l) { return l.db > thrDb; });
    var coverage = open.length ? voiced.length / open.length : 0;
    var clip = open.filter(function (l) { return l.db > -3; }).length / Math.max(1, open.length);
    var mutedMax = muted.length ? Math.max.apply(null, muted.map(function (l) { return l.db; })) : null;
    var vdb = voiced.map(function (l) { return l.db; }).sort(function (a, b) { return a - b; });
    var voiceMedian = vdb.length ? vdb[Math.floor(vdb.length / 2)] : null;
    var v = S.diag.video || {}, pv = $('preview');
    return {
      duration: dur, outTotal: outTotal, outEvents: rec.outEvents, coverage: coverage, clip: clip,
      mutedMax: mutedMax, voiceMedian: voiceMedian, thrDb: thrDb, questions: rec.asked.length,
      darkShare: rec.ticks ? rec.darkTicks / rec.ticks : 0,
      width: pv.videoWidth || v.width, height: pv.videoHeight || v.height, fps: v.frameRate
    };
  }

  /* ---------- sprawdzenie nagrania ---------- */

  function renderReview() {
    var c = S.current, st = c.stats, min = minSec();
    show('review');
    $('review-step').textContent = 'Video ' + (S.shotIndex + 1) + ' of 2 · ' + c.shot.label;
    $('playback').src = c.url;
    var checks = [];
    checks.push({ ok: st.duration >= min - 0.5, text: 'Length', val: clock(st.duration) + ' (min ' + clock(min) + ')', hard: true });
    checks.push({ ok: !S.pose || st.outTotal < 1, text: S.pose ? 'In frame the whole time' : 'Framing check unavailable', val: st.outTotal >= 1 ? 'out for ' + st.outTotal.toFixed(1) + ' s' : '', hard: true });
    checks.push({ ok: st.coverage >= 0.3 && st.clip < 0.02, text: st.coverage < 0.3 ? 'We barely heard you' : (st.clip >= 0.02 ? 'Sound is distorted – too loud' : 'Clear audio'), val: '', hard: st.coverage < 0.1 });
    checks.push({ ok: st.darkShare < 0.15, text: st.darkShare < 0.15 ? 'Good lighting' : 'Too dark at times', val: '', hard: false });
    var horizontal = st.width > st.height;
    var orientOk = LANDSCAPE ? horizontal : !horizontal;
    checks.push({ ok: Math.min(st.width, st.height) >= 1080 && orientOk, text: 'Quality', val: (Math.min(st.width, st.height) || '?') + 'p · ' + Math.round(st.fps || 0) + ' fps · ' + (horizontal ? 'horizontal' : 'vertical'), hard: false });
    checks.push({ ok: st.questions > 0, text: 'Questions answered', val: String(st.questions), hard: false });
    var hardFail = checks.some(function (x) { return x.hard && !x.ok; });
    var anyFail = checks.some(function (x) { return !x.ok; });
    var list = $('review-checks');
    list.innerHTML = '';
    checks.forEach(function (x) {
      var li = document.createElement('li');
      li.className = x.ok ? 'ok' : 'bad';
      li.innerHTML = (x.ok ? ICON_OK : ICON_BAD) + '<span class="r-text"></span><span class="r-val"></span>';
      li.querySelector('.r-text').textContent = x.text;
      li.querySelector('.r-val').textContent = x.val;
      list.appendChild(li);
    });
    $('verdict').className = 'verdict' + (hardFail ? ' bad' : '');
    $('verdict-ico').innerHTML = hardFail ? ICON_BAD.replace('r-ico', '') : ICON_OK.replace('r-ico', '');
    $('verdict-title').textContent = hardFail ? 'Please record again' : (anyFail ? 'Good enough' : 'Looks great!');
    $('verdict-sub').textContent = hardFail ? 'We need one continuous take that passes these checks.' : 'Your ' + c.shot.label.toLowerCase() + ' is ready to send.';
    $('btn-send').textContent = hardFail ? 'Send anyway' : 'Send video';
    $('btn-send').className = 'btn ' + (hardFail ? 'secondary' : 'primary');
    $('btn-again').className = 'btn ' + (hardFail ? 'primary' : 'secondary');
    c.verdict = hardFail ? 'do powtórki' : (anyFail ? 'ok z uwagami' : 'ok');
    c.checks = checks;
  }

  /* ---------- wysyłka na Dysk ---------- */

  function api(payload, timeoutMs) {
    var ctl = window.AbortController ? new AbortController() : null;
    var timer = ctl ? setTimeout(function () { ctl.abort(); }, timeoutMs || 120000) : null;
    if (S.clientId && (payload.action === 'start' || payload.action === 'note')) payload.clientId = S.clientId;
    return fetch(CFG.scriptUrl, { method: 'POST', body: JSON.stringify(payload), signal: ctl ? ctl.signal : undefined, redirect: 'follow' })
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
  function setProgress(p) {
    var pct = Math.round(p * 100);
    $('upload-pct').textContent = pct + '%';
    $('ring-fg').style.strokeDasharray = (528 * p).toFixed(1) + ' 528';
  }

  function extOf(type) {
    if (type.indexOf('webm') >= 0) return 'webm';
    if (type.indexOf('mp4') >= 0) return type.indexOf('audio') === 0 ? 'm4a' : 'mp4';
    return 'bin';
  }

  // Wysyła jeden plik na Dysk w kawałkach, z wznawianiem po zerwaniu połączenia.
  // Rozmiar kawałka dopasowuje się do łącza: zaczyna od 2 MB, rośnie do 8 MB na szybkim, maleje na wolnym.
  async function sendFile(item, onProgress) {
    var size = item.blob.size;
    if (!item.session) {
      var st = await api({ action: 'start', folder: S.folder, sub: item.sub || 'clips', fileName: item.name, mimeType: item.mime, size: size, description: item.description || '' }, 90000);
      if (!st.ok) throw new Error(st.error || 'start failed');
      item.session = st.session; item.offset = 0;
      if (item.sub === 'photos') S.links.photos_folder = st.folderUrl || '';
      else { S.folderUrl = st.folderUrl; S.links.clone_folder = st.folderUrl || ''; }
      if (st.clientFolderUrl) S.links.client_folder = st.clientFolderUrl;
      if (st.clientFolderName) S.folderActual = st.clientFolderName;
      log('Dysk: sesja wysyłania ' + item.name);
    }
    var chunk = item.chunk || CHUNK_START;
    var attempts = 0;
    while (true) {
      var end = Math.min(size, item.offset + chunk);
      var res;
      try {
        var data = await blobToBase64(item.blob.slice(item.offset, end));
        var t0c = now();
        S.upBusy = { since: t0c, bytes: end - item.offset };
        // Limit czasu liczony od rozmiaru: zakładamy łącze nie wolniejsze niż ~40 kB/s.
        res = await api({
          action: 'chunk', session: item.session, offset: item.offset, total: size, data: data,
          notify: !!item.notify && end === size, folder: S.folder, kind: item.kind || 'video',
          summary: (typeof item.summary === 'function' ? item.summary() : item.summary) || ''
        }, 60000 + data.length / 40);
        S.upBusy = null;
        if (!res.ok) throw new Error(res.error || ('kod ' + res.code));
        attempts = 0;
        var dt = (now() - t0c) / 1000;
        S.upRate = (end - item.offset) / Math.max(0.5, dt);
        if (dt < 10 && chunk < CHUNK_MAX) chunk *= 2;
        else if (dt > 45 && chunk > CHUNK_MIN) chunk /= 2;
        item.chunk = chunk;
      } catch (e) {
        S.upBusy = null;
        attempts++;
        log('Wysyłka ' + item.name + ': błąd (' + attempts + '): ' + errText(e), true);
        if (chunk > CHUNK_MIN) { chunk /= 2; item.chunk = chunk; }
        if (attempts > 6) throw e;
        $('upload-sub').textContent = 'Connection is slow – retrying…';
        if (item.sub === 'photos') $('photos-status').textContent = 'Connection is slow – retrying…';
        await sleep(1500 * attempts);
        var s2 = await api({ action: 'status', session: item.session, total: size }, 90000).catch(function () { return null; });
        if (s2 && s2.ok && s2.done) { res = s2; } else { if (s2 && s2.ok) item.offset = s2.next; continue; }
      }
      if (res.done) { item.offset = size; item.link = res.link; onProgress(size); return; }
      item.offset = res.next;
      onProgress(item.offset);
    }
  }

  async function upload() {
    var c = S.current;
    show('upload');
    $('upload-step').textContent = 'Video ' + (S.shotIndex + 1) + ' of 2 · ' + c.shot.label;
    $('upload-error').hidden = true;
    $('btn-upload-retry').hidden = true;
    $('btn-upload-download').hidden = true;
    $('upload-title').textContent = 'Sending your ' + c.shot.label.toLowerCase();
    setProgress(0);
    var fileName = c.shot.file + ' ' + S.stamp + '.' + extOf(c.type);
    $('btn-upload-download').href = c.url;
    $('btn-upload-download').setAttribute('download', fileName);
    if (!CFG.scriptUrl) {
      $('upload-title').textContent = 'Upload isn’t available right now';
      $('upload-sub').textContent = 'Save the video to this phone and send it to us.';
      $('btn-upload-download').hidden = false;
      $('btn-upload-retry').hidden = false;
      $('btn-upload-retry').textContent = 'Continue';
      c.uploaded = 'brak Dysku';
      return;
    }
    var summary = (PROFILE === 'home-services' ? 'Home services · ' : 'Real estate · ') + c.shot.label + ' · ' + clock(c.stats.duration) + ' · ' + c.stats.questions + ' questions · ' + c.verdict;
    if (!c.items) {
      c.items = [{ blob: c.blob, name: fileName, mime: c.type.split(';')[0], notify: true, summary: summary,
        description: 'AI Models Partners app v' + CFG.version + ' · ' + summary }];
      if (c.audio) c.items.push({ blob: c.audio.blob, name: c.shot.file + '-audio ' + S.stamp + '.' + extOf(c.audio.type), mime: c.audio.type.split(';')[0] });
    }
    var total = c.items.reduce(function (a, it) { return a + it.blob.size; }, 0);
    var mb = function (b) { return (b / 1048576).toFixed(b < 10 * MB ? 1 : 0); };
    var sentSoFar = 0;
    $('upload-sub').textContent = '0 of ' + mb(total) + ' MB · keep this page open';
    var t0 = now();
    // Co sekundę pokazuj, że wysyłka trwa – pasek rośnie dopiero po każdej paczce.
    var live = setInterval(function () {
      if (!S.upBusy) return;
      var secs = Math.round((now() - S.upBusy.since) / 1000);
      $('upload-sub').textContent = 'Sending ' + mb(sentSoFar) + '–' + mb(Math.min(total, sentSoFar + S.upBusy.bytes)) + ' of ' + mb(total) + ' MB · ' + secs + ' s';
    }, 1000);
    try {
      for (var i = 0; i < c.items.length; i++) {
        var item = c.items[i];
        if (item.link) continue;
        var before = c.items.slice(0, i).reduce(function (a, it) { return a + it.blob.size; }, 0);
        await sendFile(item, function (done) {
          var sent = before + done;
          sentSoFar = sent;
          setProgress(sent / total);
          var rate = Math.max(1, sent / Math.max(1, (now() - t0) / 1000));
          $('upload-sub').textContent = mb(sent) + ' of ' + mb(total) + ' MB · about ' + Math.max(1, Math.round((total - sent) / rate)) + ' s left';
        });
      }
      c.link = c.items[0].link;
      if (!c.answersSaved) {
        var a = await api({ action: 'note', folder: S.folder, sub: 'notes', fileName: 'answers-' + c.shot.file + ' ' + S.stamp + '.json', text: JSON.stringify(c.answers, null, 2) }, 60000);
        if (!a.ok) throw new Error(a.error || 'answers not saved');
        if (a.folderUrl) S.links.questionnaire_folder = a.folderUrl;
        if (a.clientFolderUrl) S.links.client_folder = a.clientFolderUrl;
        c.answersSaved = true;
      }
      clearInterval(live);
      setProgress(1);
      c.uploaded = 'tak';
      log('Dysk: wysłano ' + c.items.map(function (it) { return it.name; }).join(', ') + ' + spis odpowiedzi (' + mb(total) + ' MB, ' + Math.round((now() - t0) / 1000) + ' s)');
      if (DEBUG) {
        api({ action: 'note', folder: S.folder, sub: 'clips', fileName: 'report-' + c.shot.file + ' ' + S.stamp + '.txt', text: buildReport() }, 60000)
          .then(function () { log('Dysk: raport zapisany'); })
          .catch(function (e) { log('Dysk: raport nie zapisany: ' + errText(e), true); });
      }
      afterUpload();
    } catch (e) {
      clearInterval(live);
      c.uploaded = 'błąd: ' + errText(e);
      $('upload-title').textContent = 'Upload didn’t finish';
      $('upload-sub').textContent = 'Check your internet connection and try again.';
      $('upload-error').textContent = errText(e);
      $('upload-error').hidden = false;
      $('btn-upload-retry').textContent = 'Try again';
      $('btn-upload-retry').hidden = false;
      $('btn-upload-download').hidden = false;
    }
  }

  function afterUpload() {
    var c = S.current;
    S.results.push({ shot: c.shot.label, duration: c.stats.duration, link: c.link, verdict: c.verdict, uploaded: c.uploaded, file: c.items && c.items[0] ? c.items[0].name : '' });
    if (S.shotIndex === 0) {
      S.shotIndex = 1;
      S.current = null;
      openSetup();
    } else if (CFG.scriptUrl) {
      // Nagranie jest na Dysku – powiadomienie idzie od razu, zanim klient dojdzie do formularza i zdjęć.
      sendEvent('recording_completed');
      scriptVersion();
      openDetails();
    } else {
      finishAll();
    }
  }

  /* ---------- formularz „A few quick details” (można pominąć) ---------- */

  function detailFields() {
    return Array.prototype.slice.call(document.querySelectorAll('#scr-details input.field, #scr-details textarea.field'))
      .map(function (el) {
        var lab = document.querySelector('label[for="' + el.id + '"]');
        return [el.id, lab ? lab.textContent.trim() : el.id];
      });
  }
  function openDetails() {
    stopLoops();
    stopListening();
    $('details-error').hidden = true;
    show('details');
  }
  // Po formularzu: ekran zdjęć (jeśli skrypt Google go obsługuje), inaczej koniec jak dotąd.
  function afterDetails(status) {
    S.details = status;
    scriptVersion().then(function (v) {
      if (v >= SCRIPT_PHOTOS) openPhotos();
      else { log('Zdjęcia pominięte: skrypt Google w wersji ' + v + ' (potrzebna ' + SCRIPT_PHOTOS + ')', true); finishAll(); }
    });
  }
  function checkedValues(name) {
    return Array.prototype.slice.call(document.querySelectorAll('input[name="' + name + '"]:checked')).map(function (x) { return x.value; });
  }
  async function saveDetails() {
    var data = { client: S.name, industry: PROFILE, saved_at: new Date().toISOString() };
    var lines = ['A FEW QUICK DETAILS – ' + S.name, ''];
    detailFields().forEach(function (f) {
      var v = $(f[0]).value.trim();
      data[f[0].slice(2)] = v;
      lines.push(f[1] + ':', v || '–', '');
    });
    data.grow = checkedValues('d-grow');
    data.tone = checkedValues('d-tone');
    lines.push('Profiles to grow:', data.grow.join(', ') || '–', '', 'Tone of videos:', data.tone.join(', ') || '–');
    var btn = $('btn-details-save');
    btn.disabled = true;
    btn.textContent = 'Saving…';
    try {
      var r1 = await api({ action: 'note', folder: S.folder, sub: 'notes', fileName: 'details ' + S.stamp + '.txt', text: lines.join('\n') }, 60000);
      var r2 = await api({ action: 'note', folder: S.folder, sub: 'notes', fileName: 'details ' + S.stamp + '.json', text: JSON.stringify(data, null, 2) }, 60000);
      if (!r1.ok || !r2.ok) throw new Error((r1.error || r2.error) || 'not saved');
      log('Dysk: formularz zapisany');
      afterDetails('saved');
    } catch (e) {
      log('Formularz nie zapisany: ' + errText(e), true);
      $('details-error').textContent = 'We couldn’t save this. Check your connection and try again – or skip it.';
      $('details-error').hidden = false;
    }
    btn.disabled = false;
    btn.textContent = S.scriptVersion >= SCRIPT_PHOTOS ? 'Save and continue' : 'Save and finish';
  }

  /* ---------- powiadomienie (webhook przez WordPressa) ---------- */

  function sendEvent(event) {
    if (!CFG.eventUrl) return Promise.resolve(false);
    var body = JSON.stringify({
      event: event, test: DEBUG, photosChoice: S.photosChoice, clientId: LINK.id, clientName: S.name, folderName: S.folderActual || S.folder, profile: PROFILE,
      uploaded: {
        videos: S.results.filter(function (r) { return r.uploaded === 'tak'; }).map(function (r) {
          return { shot: r.shot, file: r.file, duration_sec: Math.round(r.duration || 0), link: r.link || '', check: r.verdict || '' };
        }),
        photos: { files: S.photosSent.slice() },
        details: S.details
      },
      links: S.links
    });
    var attempt = function (n) {
      return fetch(CFG.eventUrl, { method: 'POST', body: body, keepalive: true, credentials: 'omit' })
        .then(function (r) { if (!r.ok) throw new Error('HTTP ' + r.status); log('Powiadomienie wysłane: ' + event); return true; })
        .catch(function (e) {
          log('Powiadomienie ' + event + ' (' + n + '): ' + errText(e), true);
          return n >= 3 ? false : sleep(2500 * n).then(function () { return attempt(n + 1); });
        });
    };
    return attempt(1);
  }

  /* ---------- zdjęcia klienta (ostatni krok, można pominąć) ---------- */

  // Wersja skryptu Google – ze starszym skryptem ekran zdjęć się nie pokazuje.
  function scriptVersion() {
    if (!CFG.scriptUrl) return Promise.resolve(0);
    if (S.scriptVersion) return Promise.resolve(S.scriptVersion);
    if (!S.versionPromise) {
      S.versionPromise = api({ action: 'ping' }, 20000)
        .then(function (j) { S.scriptVersion = (j && j.ok && Number(j.version)) || 0; return S.scriptVersion; })
        .catch(function (e) { log('Skrypt Google: ' + errText(e), true); S.versionPromise = null; return 0; });
    }
    return S.versionPromise;
  }
  function photoMime(file) {
    var t = String(file.type || '').toLowerCase();
    if (t === 'image/jpg' || t === 'image/pjpeg') t = 'image/jpeg';
    for (var k in PHOTO_TYPES) if (PHOTO_TYPES[k] === t) return t;
    var ext = String(file.name || '').split('.').pop().toLowerCase();
    return PHOTO_TYPES[ext] || '';
  }
  function photosPending() { return S.photos.filter(function (p) { return !p.item.link; }); }
  function openPhotos() {
    stopLoops();
    stopListening();
    $('photos-error').hidden = true;
    $('photos-name-wrap').hidden = !(MODE === 'photos' && !LINK.name);
    $('opt-photos-skip').hidden = MODE === 'photos';
    $('photos-ai-note').textContent = 'We’ll create your looks with AI, based on ' + (MODE === 'photos' ? 'the videos you recorded' : 'your recording') + '. They may look a little less realistic than looks made from real photos.';
    if (MODE === 'photos') $('photos-step').textContent = 'Your photos';
    renderPhotos();
    show('photos');
  }
  function addPhotos(files) {
    var skipped = 0, tooMany = false;
    Array.prototype.slice.call(files || []).forEach(function (f) {
      var mime = photoMime(f);
      if (!mime || !f.size || f.size > PHOTO_MAX_BYTES) { skipped++; return; }
      if (S.photos.some(function (p) { return p.file.name === f.name && p.file.size === f.size && p.file.lastModified === f.lastModified; })) return;
      if (S.photos.length >= PHOTO_MAX) { tooMany = true; return; }
      var name = String(f.name || '').trim() || ('photo-' + (S.photos.length + 1) + '.' + mime.split('/')[1]);
      S.photos.push({ file: f, item: { blob: f, name: name, mime: mime, sub: 'photos', kind: 'photos' }, thumb: null, state: '' });
    });
    var msg = [];
    if (skipped) msg.push(skipped + (skipped === 1 ? ' file was' : ' files were') + ' skipped – photos only (JPG, PNG, HEIC or WebP, up to 60 MB each).');
    if (tooMany) msg.push('You can send up to ' + PHOTO_MAX + ' photos.');
    $('photos-error').textContent = msg.join(' ');
    $('photos-error').hidden = !msg.length;
    renderPhotos();
    makeThumbs();
    // Przyciski są pod listą zdjęć – pokaż je od razu.
    if (photosPending().length && $('btn-photos-send').scrollIntoView) $('btn-photos-send').scrollIntoView({ block: 'end', behavior: 'smooth' });
  }
  function renderPhotos() {
    var list = $('photo-list');
    list.innerHTML = '';
    S.photos.forEach(function (p, i) {
      var li = document.createElement('li');
      if (p.state) li.className = p.state;
      if (p.thumb) li.appendChild(p.thumb);
      else { var nm = document.createElement('span'); nm.className = 'p-name'; nm.textContent = p.item.name; li.appendChild(nm); }
      var st = document.createElement('span');
      st.className = 'p-state';
      st.textContent = p.state === 'sent' ? 'Sent ✓' : p.state === 'sending' ? 'Sending…' : '';
      li.appendChild(st);
      if (!S.photoBusy && !p.item.link) {
        var x = document.createElement('button');
        x.type = 'button'; x.className = 'p-x'; x.textContent = '×';
        x.setAttribute('aria-label', 'Remove ' + p.item.name);
        x.addEventListener('click', function () { S.photos.splice(S.photos.indexOf(p), 1); renderPhotos(); });
        li.appendChild(x);
      }
      list.appendChild(li);
    });
    list.hidden = !S.photos.length;
    var pending = photosPending().length, sent = S.photos.length - pending;
    var send = $('btn-photos-send'), pick = $('btn-photos-pick'), skip = $('btn-photos-skip');
    send.hidden = !pending;
    send.disabled = S.photoBusy;
    send.textContent = S.photoBusy ? 'Sending…' : 'Send ' + pending + (pending === 1 ? ' photo' : ' photos');
    pick.disabled = S.photoBusy;
    pick.className = 'btn ' + (pending ? 'secondary' : 'primary');
    pick.textContent = S.photos.length ? 'Add more photos' : 'Upload photos now';
    skip.disabled = S.photoBusy;
    skip.textContent = sent ? 'I’ll send the rest later' : 'I’ll send them later';
    $('photos-skip-note').textContent = sent ? 'We’ll text you a link to add more photos.' : 'We’ll text you a link to add your photos.';
    // Opcja „AI” jest wyborem zamiast zdjęć – znika, gdy klient wybrał już jakieś zdjęcia.
    $('opt-photos-ai').hidden = S.photos.length > 0;
    $('btn-photos-ai').disabled = S.photoBusy;
    if (!S.photoBusy) $('photos-status').textContent = S.photos.length ? S.photos.length + (S.photos.length === 1 ? ' photo' : ' photos') + ' selected' + (S.photos.length < 5 ? ' – 5 to 10 works best.' : '.') : '';
  }
  // Miniatury po kolei i w małym rozmiarze, żeby telefon nie trzymał w pamięci pełnych zdjęć.
  // Gdy przeglądarka nie umie pokazać pliku (np. HEIC), zostaje nazwa pliku.
  function makeThumbs() {
    if (S.thumbBusy || !window.createImageBitmap) return;
    var p = S.photos.filter(function (x) { return !x.thumb && !x.thumbTried; })[0];
    if (!p) return;
    S.thumbBusy = true;
    p.thumbTried = true;
    var next = function () { S.thumbBusy = false; if (S.screen === 'photos' && !S.photoBusy) renderPhotos(); makeThumbs(); };
    var draw = function (bmp) {
      var sc = Math.min(1, 240 / Math.min(bmp.width, bmp.height));
      var cv = document.createElement('canvas');
      cv.width = Math.max(1, Math.round(bmp.width * sc)); cv.height = Math.max(1, Math.round(bmp.height * sc));
      cv.getContext('2d').drawImage(bmp, 0, 0, cv.width, cv.height);
      if (bmp.close) bmp.close();
      p.thumb = cv;
    };
    var plain = function () { return createImageBitmap(p.file).then(draw); };
    var tried;
    try { tried = createImageBitmap(p.file, { resizeWidth: 240, resizeQuality: 'low' }).then(draw, plain); } catch (e) { tried = plain(); }
    tried.catch(function () {}).then(next);
  }
  // W linku „same zdjęcia” bez imienia klient musi je wpisać, zanim cokolwiek zapiszemy.
  function photosClientReady() {
    if (MODE !== 'photos' || S.folder) return true;
    var v = (LINK.name || $('inp-photos-name').value).replace(/\s+/g, ' ').trim();
    if (!nameValid(v) && !LINK.name) {
      $('photos-error').textContent = 'Please enter your first and last name.';
      $('photos-error').hidden = false;
      $('inp-photos-name').focus();
      return false;
    }
    S.name = v;
    S.folder = v + (DEBUG ? ' (TEST)' : '');
    return true;
  }
  async function sendPhotos() {
    if (S.photoBusy || !photosPending().length) return;
    if (!photosClientReady()) return;
    S.photoBusy = true;
    $('photos-error').hidden = true;
    keepAwake();
    var all = S.photos.length, failed = null;
    for (var i = 0; i < S.photos.length; i++) {
      var p = S.photos[i];
      if (p.item.link) continue;
      p.state = 'sending';
      renderPhotos();
      $('photos-status').textContent = 'Sending photo ' + (i + 1) + ' of ' + all + ' – keep this page open.';
      if (photosPending().length === 1) {
        p.item.notify = true;
        p.item.summary = function () { return all + (all === 1 ? ' photo' : ' photos') + (S.links.photos_folder ? '\n' + S.links.photos_folder : ''); };
      }
      try {
        await sendFile(p.item, function () {});
        p.state = 'sent';
        S.photosSent.push(p.item.name);
      } catch (e) {
        p.state = '';
        failed = e;
        log('Zdjęcie ' + p.item.name + ': ' + errText(e), true);
        break;
      }
    }
    S.photoBusy = false;
    renderPhotos();
    if (failed) {
      $('photos-status').textContent = S.photosSent.length ? S.photosSent.length + ' of ' + all + ' sent.' : '';
      $('photos-error').textContent = 'Some photos didn’t go through. Check your internet connection and tap “Send” again.';
      $('photos-error').hidden = false;
      return;
    }
    log('Dysk: wysłano zdjęcia (' + S.photosSent.length + ')');
    finishPhotos('photos_now');
  }
  // Wybór klienta: photos_now (wgrał zdjęcia), photos_later (przyśle później), ai_looks (stylizacje z AI na podstawie nagrania).
  // Zapisujemy go w 03_Questionnaire i dołączamy do powiadomienia.
  async function finishPhotos(choice) {
    if (S.photosEvent || S.photoBusy) return;
    if (choice === 'photos_later' && S.photosSent.length) choice = 'photos_now';
    if (!photosClientReady()) return;
    S.photosEvent = true;
    S.photoBusy = true;
    S.photosChoice = choice;
    renderPhotos();
    $('photos-error').hidden = true;
    $('photos-status').textContent = 'Saving…';
    var d = new Date(), p2 = function (n) { return (n < 10 ? '0' : '') + n; };
    var stamp = S.stamp || (d.getFullYear() + '-' + p2(d.getMonth() + 1) + '-' + p2(d.getDate()) + ' ' + p2(d.getHours()) + '-' + p2(d.getMinutes()));
    var note = {
      client: S.name, client_id: LINK.id, industry: PROFILE, saved_at: d.toISOString(),
      photos_choice: choice, photos_sent: S.photosSent.slice(),
      option_shown: choice === 'ai_looks' ? $('btn-photos-ai').textContent + ' ' + $('photos-ai-note').textContent : choice === 'photos_later' ? $('btn-photos-skip').textContent + ' ' + $('photos-skip-note').textContent : 'Upload photos now'
    };
    for (var n = 1; n <= 2; n++) {
      try {
        var r = await api({ action: 'note', folder: S.folder, sub: 'notes', fileName: 'photos-choice ' + stamp + '.json', text: JSON.stringify(note, null, 2) }, 30000);
        if (!r.ok) throw new Error(r.error || 'not saved');
        if (r.folderUrl) S.links.questionnaire_folder = r.folderUrl;
        if (r.clientFolderUrl) S.links.client_folder = r.clientFolderUrl;
        if (r.clientFolderName) S.folderActual = r.clientFolderName;
        log('Dysk: wybór zdjęć zapisany (' + choice + ')');
        break;
      } catch (e) {
        // Brak pliku nie zatrzymuje klienta – wybór idzie też w powiadomieniu.
        log('Wybór zdjęć nie zapisany (' + n + '): ' + errText(e), true);
      }
    }
    S.photoBusy = false;
    sendEvent(choice === 'ai_looks' ? 'photos_ai_looks' : choice === 'photos_later' ? 'photos_skipped' : 'photos_uploaded');
    finishAll();
  }

  function finishAll() {
    stopLoops();
    stopListening();
    var list = $('done-list');
    list.innerHTML = '';
    if (MODE === 'photos') $('done-lead').textContent = 'AI Models Partners received your photos.';
    else if (S.photosSent.length) $('done-lead').textContent = 'AI Models Partners received your videos and photos. We’ll let you know when your avatar is ready.';
    if (S.photosChoice === 'ai_looks') $('done-lead').textContent = (MODE === 'photos' ? 'Got it' : 'AI Models Partners received your videos') + ' – we’ll create your looks with AI from your recording.';
    else if (S.photosChoice === 'photos_later' && MODE !== 'photos') $('done-lead').textContent = 'AI Models Partners received your videos. We’ll text you a link to add your photos.';
    S.results.forEach(function (r) {
      var li = document.createElement('li');
      li.className = 'ok';
      li.innerHTML = ICON_OK + '<span class="r-text"></span><span class="r-val"></span>';
      li.querySelector('.r-text').textContent = r.shot;
      li.querySelector('.r-val').textContent = clock(r.duration);
      list.appendChild(li);
    });
    if (S.photosSent.length) {
      var pl = document.createElement('li');
      pl.className = 'ok';
      pl.innerHTML = ICON_OK + '<span class="r-text">Photos</span><span class="r-val"></span>';
      pl.querySelector('.r-val').textContent = String(S.photosSent.length);
      list.appendChild(pl);
    }
    list.hidden = !list.children.length;
    show('done');
    if (S.ctx) play('all_done', true);
    if (S.stream) S.stream.getTracks().forEach(function (t) { t.stop(); });
    if (S.wakeLock) S.wakeLock.release().catch(function () {});
  }

  /* ---------- ekrany ---------- */

  function openSetup() {
    var sh = shot();
    $('setup-step').textContent = 'Video ' + (S.shotIndex + 1) + ' of 2';
    $('bar2').className = S.shotIndex === 1 ? 'on' : '';
    $('setup-title').textContent = sh.title;
    $('setup-sub').textContent = sh.sub;
    // Elementy SVG nie mają właściwości .hidden – przełączamy atrybut.
    [['illu-closeup', 'closeup', false], ['illu-waistup', 'waistup', false], ['illu-closeup-l', 'closeup', true], ['illu-waistup-l', 'waistup', true]]
      .forEach(function (x) { $(x[0]).toggleAttribute('hidden', !(sh.id === x[1] && LANDSCAPE === x[2])); });
    $('illu-distance').textContent = sh.distance;
    $('illu-height').textContent = sh.height;
    var ul = $('setup-tips');
    ul.innerHTML = '';
    sh.tips.forEach(function (tip) { var li = document.createElement('li'); li.textContent = tip; ul.appendChild(li); });
    show('setup');
  }

  async function openCamera() {
    ensureAudio();
    requestSensors();
    keepAwake();
    show('camera');
    guideKey = '';
    setBanner('info', 'Starting camera…', 'Allow camera and microphone access.');
    try {
      if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) throw new Error('no-camera-api');
      if (!window.MediaRecorder) throw new Error('no-recorder');
      if (!S.stream || S.stream.getVideoTracks()[0].readyState !== 'live') await startStream();
      var v = $('preview');
      v.srcObject = S.stream;
      try { await v.play(); } catch (e) { log('Podgląd: ' + errText(e)); }
      loadPose();
      startLoops();
      enterAdjust(true);
    } catch (e) {
      log('Kamera: ' + errText(e), true);
      var msg = 'Please reload the page and try again.';
      if (e && e.name === 'NotAllowedError') msg = 'Camera or microphone access was blocked. Allow both in your browser settings for this site (in Safari: tap “aA” → Website Settings), then reload the page.';
      else if (e && e.message === 'no-camera-api') msg = 'This browser can’t use the camera. Open the link in Safari (iPhone) or Chrome (Android).';
      else if (e && e.message === 'no-recorder') msg = 'This browser can’t record video. Update your phone or open the link in Safari or Chrome.';
      else if (e && e.name === 'NotReadableError') msg = 'The camera is busy. Close other apps that use the camera and try again.';
      fail('Camera didn’t start', msg);
    }
  }

  function leaveCamera() {
    if (S.phase === 'recording') abortRecording('wyjście z kamery', true);
    stopListening();
    stopVoice();
    S.phase = 'idle';
    openSetup();
  }

  /* ---------- raport (tryb testowy) ---------- */

  function buildReport() {
    var d = S.diag, v = d.video || {}, a = d.audio || {}, c = S.current;
    var L = [];
    L.push('RAPORT v' + CFG.version + ' – ' + new Date().toLocaleString('pl-PL'));
    L.push('Klient: ' + S.name + ' | branża: ' + PROFILE + ' | folder: ' + S.folder);
    L.push('Przeglądarka: ' + navigator.userAgent);
    L.push('Kamera: ' + (d.videoLabel || '?') + ' | ' + v.width + '×' + v.height + ' @' + Math.round(v.frameRate || 0) + ' | kamery: ' + (d.cameras || []).join(' / '));
    L.push('Mikrofon: ' + (d.audioLabel || '?') + ' | ' + a.sampleRate + ' Hz | echo=' + a.echoCancellation + ' szumy=' + a.noiseSuppression + ' AGC=' + a.autoGainControl + ' | ponowne włączenia: ' + (d.micReacquired || 0));
    L.push('Rozpoznawanie sylwetki: ' + (S.pose ? 'działa (' + d.delegate + ', ładowanie ' + d.poseLoadMs + ' ms, klatek ' + S.detectCount + ', błędów ' + S.detectErrors + ')' : 'NIE (' + (S.poseError || 'ładuje się') + ')'));
    L.push('Czujniki: zgoda=' + (d.motionPermission || 'n/d') + ' poziom=' + (S.tilt.known ? S.tilt.roll.toFixed(1) + '°' : 'brak') + ' | wygaszanie: wakeLock=' + (d.wakeLock || 'brak') + ', wideo=' + (d.keepAwakeVideo || 'brak'));
    L.push('Dźwięk: tło ' + db(S.noiseFloor).toFixed(1) + ' dB, próg mowy ' + db(S.thr).toFixed(1) + ' dB | audioSession=' + d.audioSession + ' | głośność lektora ×' + voiceVolume());
    L.push('Start: tryb=' + startMode() + ', użyty=' + S.listenMode + ', API mowy=' + (d.speechApi || '?') + ', wyników=' + S.srResults + ', ostatnio słyszane: „' + S.lastHeard + '”, powód startu: ' + (S.startReason || '-'));
    if (c) {
      var st = c.stats;
      L.push('--- Nagranie: ' + c.shot.label + ' ---');
      L.push('Plik: ' + c.type + ' | ' + (c.blob.size / 1048576).toFixed(1) + ' MB | obraz ' + (st.width || '?') + '×' + (st.height || '?') + ' | długość ' + fmt(st.duration) + ' | stop: ' + c.rec.stopReason + ' | werdykt: ' + c.verdict);
      L.push('Głos klienta: słychać przez ' + Math.round(st.coverage * 100) + '% czasu (poza pytaniami) | mediana ' + (st.voiceMedian != null ? st.voiceMedian.toFixed(1) : '?') + ' dB | przester ' + (st.clip * 100).toFixed(1) + '%');
      L.push('Pytania: ' + st.questions + ' | najgłośniej w czasie wyciszenia: ' + (st.mutedMax != null ? st.mutedMax.toFixed(1) + ' dB' : '-') + ' (powinno być poniżej -60)');
      L.push('Poza kadrem: ' + st.outTotal.toFixed(1) + ' s ' + st.outEvents.map(function (e) { return fmt(e.from) + '–' + fmt(e.to); }).join(', ') + ' | za ciemno: ' + Math.round(st.darkShare * 100) + '%');
      L.push('Wyciszenia: ' + c.rec.mutes.map(function (m) { return m.id + ' ' + fmt(m.from) + '–' + fmt(m.to); }).join(', '));
      L.push('Odpowiedzi: ' + c.answers.answers.map(function (x) { return 'P' + x.n + ' ' + fmt(x.answer_from) + '–' + fmt(x.answer_to) + ' (' + Math.round(x.answer_seconds) + ' s)'; }).join(', ') + ' | osobny dźwięk: ' + (c.audio ? c.audio.type + ' ' + (c.audio.blob.size / 1048576).toFixed(1) + ' MB' : 'brak'));
      L.push('Poziom dźwięku co 1 s (dB, * = wyciszone): ' + levelTimeline(c.rec.levels));
      L.push('Wysyłka: ' + (c.uploaded || 'nie') + (c.link ? ' ' + c.link : ''));
    }
    L.push('Błędy: ' + (S.errors.length ? S.errors.slice(-15).join(' || ') : 'brak'));
    L.push('--- Dziennik ---');
    return L.concat(S.logLines.slice(-150)).join('\n');
  }
  function levelTimeline(levels) {
    var out = [], sec = -1, maxDb = -120, mut = false;
    levels.forEach(function (l) {
      var s = Math.floor(l.t);
      if (s !== sec) { if (sec >= 0) out.push(Math.round(maxDb) + (mut ? '*' : '')); sec = s; maxDb = -120; mut = false; }
      maxDb = Math.max(maxDb, l.db);
      mut = mut || l.muted;
    });
    if (sec >= 0) out.push(Math.round(maxDb) + (mut ? '*' : ''));
    return out.join(' ');
  }
  function debugLive() {
    if (!$('ampac-dbg') || $('ampac-dbg').hidden) return;
    var m = S.fr && S.fr.m, f = function (x) { return x == null ? '-' : x.toFixed(2); };
    $('dbg-live').textContent = [
      'faza: ' + S.phase + ' | problem: ' + (S.issue || '-') + ' | mówi: ' + S.speaking,
      'sylwetka: ' + (S.pose ? S.diag.delegate : (S.poseError ? 'błąd' : 'ładuje')) + ' klatki ' + S.detectCount,
      m ? 'cx ' + f(m.cx) + ' barki ' + f(m.shW) + ' oczy ' + f(m.eyeY) + ' czubek ' + f(m.headTop) + (m.hipY != null ? ' biodra ' + f(m.hipY) + ' wys ' + f(m.span) : '') : 'brak osoby',
      'światło: twarz ' + (S.light.face == null ? '-' : Math.round(S.light.face)) + ' tło ' + (S.light.bg == null ? '-' : Math.round(S.light.bg)) + ' całość ' + (S.light.all == null ? '-' : Math.round(S.light.all)),
      'poziom: ' + (S.tilt.known ? S.tilt.roll.toFixed(1) + '° / pochyl. ' + S.tilt.pitch.toFixed(0) + '°' : 'brak') + ' | ruch: ' + (S.motion.unsteady ? 'TAK' : 'nie'),
      'mikrofon: ' + db(S.rms).toFixed(1) + ' dB, próg ' + db(S.thr).toFixed(1) + ' dB, tło ' + db(S.noiseFloor).toFixed(1) + ' dB',
      'nasłuch: ' + S.listenMode + ' wyników ' + S.srResults + ' „' + S.lastHeard + '”'
    ].join('\n');
  }

  /* ---------- zdarzenia ---------- */

  function nameValid(v) { return /\S{2,}\s+\S{2,}/.test(v.trim()); }
  $('btn-welcome').addEventListener('click', function () {
    var v = $('inp-name').value.replace(/\s+/g, ' ').trim();
    if (!nameValid(v)) { $('name-error').hidden = false; $('inp-name').focus(); return; }
    $('name-error').hidden = true;
    S.name = v;
    var d = new Date(), p = function (n) { return (n < 10 ? '0' : '') + n; };
    // Z linkiem klienta folder ma nazwę z linku – niezależnie od tego, jak klient wpisze imię.
    S.folder = (LINK.name || v) + (DEBUG ? ' (TEST)' : '');
    S.stamp = d.getFullYear() + '-' + p(d.getMonth() + 1) + '-' + p(d.getDate()) + ' ' + p(d.getHours()) + '-' + p(d.getMinutes());
    ensureAudio();
    openSetup();
  });
  $('inp-name').addEventListener('keydown', function (e) { if (e.key === 'Enter') $('btn-welcome').click(); });
  $('btn-setup-back').addEventListener('click', function () { if (S.shotIndex === 0) show('welcome'); else openSetup(); });
  $('btn-open-camera').addEventListener('click', openCamera);
  $('btn-cam-back').addEventListener('click', leaveCamera);
  $('btn-main').addEventListener('click', function () {
    if (S.phase === 'adjust' || S.phase === 'await') { triggerStart('przycisk'); return; }
    if (S.phase === 'recording') {
      if (recT() >= minSec()) stopRecording('przycisk');
      else caption('Please keep going until ' + clock(minSec()) + '.');
    }
  });
  $('btn-voice').addEventListener('click', function () {
    S.voiceOn = !S.voiceOn;
    this.classList.toggle('on', S.voiceOn);
    this.setAttribute('aria-pressed', String(S.voiceOn));
    if (!S.voiceOn) stopVoice();
  });
  $('btn-send').addEventListener('click', upload);
  $('btn-again').addEventListener('click', function () {
    if (S.current) {
      S.qNext = S.current.rec.qStart; // te same pytania padną jeszcze raz
      if (S.current.url) URL.revokeObjectURL(S.current.url);
    }
    S.current = null;
    openCamera();
  });
  $('btn-details-save').addEventListener('click', saveDetails);
  $('btn-details-skip').addEventListener('click', function () { log('Formularz pominięty'); afterDetails('skipped'); });
  $('btn-photos-pick').addEventListener('click', function () { $('inp-photos').click(); });
  $('inp-photos').addEventListener('change', function () { addPhotos(this.files); this.value = ''; });
  $('btn-photos-send').addEventListener('click', sendPhotos);
  $('btn-photos-skip').addEventListener('click', function () { log('Zdjęcia: później'); finishPhotos('photos_later'); });
  $('btn-photos-ai').addEventListener('click', function () { log('Zdjęcia: stylizacje AI'); finishPhotos('ai_looks'); });
  $('btn-upload-retry').addEventListener('click', function () {
    if (S.current && S.current.uploaded === 'brak Dysku') { afterUpload(); return; }
    upload();
  });
  $('btn-error-retry').addEventListener('click', function () { window.location.reload(); });

  if (DEBUG) {
    $('dbg-toggle').addEventListener('click', function () { $('ampac-dbg').hidden = !$('ampac-dbg').hidden; debugLive(); });
    $('dbg-close').addEventListener('click', function () { $('ampac-dbg').hidden = true; });
    $('dbg-vol').addEventListener('change', function () { if (S.voiceGain) S.voiceGain.gain.value = voiceVolume(); });
    $('dbg-say').addEventListener('click', function () { ensureAudio(); play('q2', true); });
    $('dbg-copy').addEventListener('click', function () {
      var text = buildReport();
      var done = function () { $('dbg-copy').textContent = 'Skopiowano ✓'; setTimeout(function () { $('dbg-copy').textContent = 'Kopiuj raport'; }, 2000); };
      if (navigator.clipboard && navigator.clipboard.writeText) navigator.clipboard.writeText(text).then(done, function () { window.prompt('Skopiuj raport:', text); });
      else window.prompt('Skopiuj raport:', text);
    });
    window.__ampac = { S: S, analyzeFraming: analyzeFraming, buildReport: buildReport, triggerStart: triggerStart, stopRecording: stopRecording, QUESTIONS: QUESTIONS, askQuestion: askQuestion, afterUpload: afterUpload, openPhotos: openPhotos, SHOTS: SHOTS };
  }
  if (/FBAN|FBAV|Instagram|Line\/|Messenger|TikTok/i.test(navigator.userAgent)) {
    $('name-error').textContent = 'For best results, open this link in Safari or Chrome.';
    $('name-error').hidden = false;
  }
  if (LINK.name) $('inp-name').value = LINK.name;
  // Ze skryptem w wersji 4+ po formularzu jest jeszcze ekran zdjęć.
  scriptVersion().then(function (v) {
    if (v >= SCRIPT_PHOTOS) {
      $('details-step').textContent = 'Almost done · optional';
      $('btn-details-save').textContent = 'Save and continue';
    } else if (MODE === 'photos') {
      fail('Photo upload isn’t available right now', 'Please try again a little later.');
    }
  });
  if (MODE === 'photos') {
    S.name = LINK.name;
    S.folder = LINK.name ? LINK.name + (DEBUG ? ' (TEST)' : '') : '';
    openPhotos();
  }
  if (!window.isSecureContext) fail('Secure connection needed', 'Please open this page with https://');
  log('Aplikacja gotowa v' + CFG.version + (DEBUG ? ' (tryb testowy)' : ''));
})();
