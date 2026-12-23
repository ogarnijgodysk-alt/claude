/**
 * AI Models Partners – Client Portal: odbiornik materiałów klienta na Dysk Google.
 *
 * To jest OSOBNY skrypt, obok skryptu Avatar Capture (tamtego nie zmieniamy).
 * Ten sam mechanizm: telefon wysyła plik w kawałkach, skrypt składa go na Dysku (resumable upload).
 * Różnice: przyjmuje też zdjęcia, zapisuje do „Client Uploads/<klient>/04_Materials”
 * i wymaga biletu podpisanego przez wtyczkę (sam adres skryptu nie wystarcza do wgrywania).
 *
 * Wdrożenie:
 *   1. script.google.com → Nowy projekt → wklej ten plik (WordPress: Portal klienta → Ustawienia
 *      pokazuje go z wpisanym sekretem, gotowy do skopiowania).
 *   2. Wybierz funkcję „setup” → Uruchom → zezwól na uprawnienia.
 *   3. Wdróż → Nowe wdrożenie → Aplikacja internetowa. Wykonaj jako: Ja. Kto ma dostęp: Każdy.
 *   4. Adres aplikacji (…/exec) wklej w WordPressie: Portal klienta → Ustawienia.
 */

var SHARED_SECRET = '__AMPCP_SECRET__';      // ten sam co w WordPressie (Portal klienta → Ustawienia)
var ROOT_FOLDER_NAME = 'Client Uploads';     // folder główny na Dysku
var MATERIALS_FOLDER = '04_Materials';       // materiały z życia i z pracy
var MAX_FILE_BYTES = 3 * 1024 * 1024 * 1024; // 3 GB
var VERSION = 1;

/** Uruchom RAZ w edytorze i zezwól na uprawnienia. Zakłada folder „Client Uploads”. */
function setup() {
  if (ScriptApp.requireAllScopes) ScriptApp.requireAllScopes(ScriptApp.AuthMode.FULL);
  var root = folderIn_(DriveApp.getRootFolder(), ROOT_FOLDER_NAME);
  ScriptApp.getOAuthToken();
  if (!secretSet_()) throw new Error('Wpisz SHARED_SECRET (WordPress: Portal klienta → Ustawienia).');
  Logger.log('OK – folder: ' + root.getName() + ' (' + root.getUrl() + ')');
}

function doGet() {
  return json_({ ok: true, app: 'amp-client-portal-drive', version: VERSION, secret: secretSet_() });
}

function doPost(e) {
  try {
    var req = JSON.parse(e.postData.contents);
    switch (req.action) {
      case 'ping':   return json_({ ok: true, version: VERSION, secret: secretSet_() });
      case 'start':  return json_(start_(req));
      case 'chunk':  return json_(chunk_(req));
      case 'status': return json_(status_(req));
      case 'note':   return json_(note_(req));
      case 'check':  ticket_(req.ticket, ['check']); return json_({ ok: true, checked: true, version: VERSION });
      default:       return json_({ ok: false, error: 'unknown action' });
    }
  } catch (err) {
    return json_({ ok: false, error: String((err && err.message) || err) });
  }
}

/* ---------- bilet z WordPressa ---------- */

function secretSet_() {
  return SHARED_SECRET.length >= 32 && SHARED_SECRET.indexOf('AMPCP_SECRET') < 0;
}

function hmacHex_(text) {
  var raw = Utilities.computeHmacSha256Signature(text, SHARED_SECRET);
  var out = '';
  for (var i = 0; i < raw.length; i++) {
    var b = raw[i] < 0 ? raw[i] + 256 : raw[i];
    out += (b < 16 ? '0' : '') + b.toString(16);
  }
  return out;
}

function sameText_(a, b) {
  if (a.length !== b.length) return false;
  var diff = 0;
  for (var i = 0; i < a.length; i++) diff |= a.charCodeAt(i) ^ b.charCodeAt(i);
  return diff === 0;
}

/** Sprawdza podpis i ważność biletu; zwraca to, na co wtyczka pozwoliła: folder, nazwę, typ, rozmiar. */
function ticket_(value, kinds) {
  if (!secretSet_()) throw new Error('secret not configured');
  var parts = String(value || '').split('.');
  if (parts.length !== 2 || !sameText_(hmacHex_(parts[0]), parts[1])) throw new Error('bad ticket');
  var t = JSON.parse(Utilities.newBlob(Utilities.base64DecodeWebSafe(parts[0])).getDataAsString('UTF-8'));
  if (!(Number(t.e) > Date.now() / 1000)) throw new Error('ticket expired');
  if (kinds.indexOf(t.k) < 0) throw new Error('wrong ticket kind');
  return { folder: String(t.f), name: String(t.n), mime: String(t.m), size: Number(t.s), sig: parts[1] };
}

function receipt_(fileId, sig) {
  return hmacHex_('done|' + fileId + '|' + sig);
}

/* ---------- wysyłka ---------- */

/** Zakłada folder klienta i sesję wysyłania na Dysk. */
function start_(req) {
  var t = ticket_(req.ticket, ['file', 'voice']);
  if (!(t.size > 0) || t.size > MAX_FILE_BYTES) throw new Error('bad size');
  if (!/^(image|video|audio)\//.test(t.mime)) throw new Error('only photos, video and audio');
  var folder = materialsFolder_(t.folder);

  var resp = UrlFetchApp.fetch('https://www.googleapis.com/upload/drive/v3/files?uploadType=resumable&fields=id', {
    method: 'post',
    contentType: 'application/json; charset=UTF-8',
    headers: {
      Authorization: 'Bearer ' + ScriptApp.getOAuthToken(),
      'X-Upload-Content-Type': t.mime,
      'X-Upload-Content-Length': String(t.size)
    },
    payload: JSON.stringify({ name: cleanName_(t.name, 'file'), parents: [folder.getId()] }),
    muteHttpExceptions: true
  });
  if (resp.getResponseCode() !== 200) throw new Error('drive start ' + resp.getResponseCode() + ': ' + resp.getContentText().slice(0, 300));
  var h = resp.getAllHeaders();
  var session = h.Location || h.location;
  if (!session) throw new Error('no upload session');
  return { ok: true, session: session, folderUrl: folder.getUrl() };
}

/** Sesja wysyłania musi być adresem Dysku Google (skrypt nie wyśle danych nigdzie indziej). */
function session_(req) {
  var s = String(req.session || '');
  if (s.indexOf('https://www.googleapis.com/upload/drive/v3/files?') !== 0) throw new Error('bad session');
  return s;
}

/** Dokleja kawałek pliku (base64) do sesji wysyłania. */
function chunk_(req) {
  var t = ticket_(req.ticket, ['file', 'voice']);
  var bytes = Utilities.base64Decode(req.data);
  var offset = Number(req.offset);
  var end = offset + bytes.length - 1;
  var resp = UrlFetchApp.fetch(session_(req), {
    method: 'put',
    contentType: 'application/octet-stream',
    headers: { 'Content-Range': 'bytes ' + offset + '-' + end + '/' + t.size },
    payload: bytes,
    muteHttpExceptions: true
  });
  return uploadResult_(resp, t);
}

/** Sprawdza, ile bajtów Dysk już ma (wznawianie po zerwaniu połączenia). */
function status_(req) {
  var t = ticket_(req.ticket, ['file', 'voice']);
  var resp = UrlFetchApp.fetch(session_(req), {
    method: 'put',
    headers: { 'Content-Range': 'bytes */' + t.size },
    muteHttpExceptions: true
  });
  return uploadResult_(resp, t);
}

function uploadResult_(resp, t) {
  var code = resp.getResponseCode();
  if (code === 308) {
    var h = resp.getAllHeaders();
    var range = h.Range || h.range;
    var next = 0;
    if (range) next = Number(String(range).split('-')[1]) + 1;
    return { ok: true, done: false, next: next };
  }
  if (code === 200 || code === 201) {
    var file = JSON.parse(resp.getContentText());
    return { ok: true, done: true, fileId: file.id, receipt: receipt_(file.id, t.sig) };
  }
  return { ok: false, code: code, error: resp.getContentText().slice(0, 300) };
}

/** Zapisuje notkę klienta jako plik tekstowy obok materiałów. */
function note_(req) {
  var t = ticket_(req.ticket, ['note']);
  var text = String(req.text || '');
  if (text.length > t.size || text.length > 20000) throw new Error('note too long');
  var folder = materialsFolder_(t.folder);
  var file = folder.createFile(cleanName_(t.name, 'note.txt'), text, MimeType.PLAIN_TEXT);
  return { ok: true, done: true, fileId: file.getId(), receipt: receipt_(file.getId(), t.sig), folderUrl: folder.getUrl() };
}

function materialsFolder_(name) {
  var root = folderIn_(DriveApp.getRootFolder(), ROOT_FOLDER_NAME);
  var client = folderIn_(root, cleanName_(name, 'Unnamed client'));
  return folderIn_(client, MATERIALS_FOLDER);
}

function folderIn_(parent, name) {
  var it = parent.getFoldersByName(name);
  return it.hasNext() ? it.next() : parent.createFolder(name);
}

function cleanName_(value, fallback) {
  var s = String(value || '').replace(/[\u0000-\u001f\\\/:*?"<>|]+/g, ' ').replace(/\s+/g, ' ').trim().slice(0, 120);
  return s || fallback;
}

function json_(obj) {
  return ContentService.createTextOutput(JSON.stringify(obj)).setMimeType(ContentService.MimeType.JSON);
}
