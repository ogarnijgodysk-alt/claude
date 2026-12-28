// Atrapa do testów: uruchamia prawdziwy Code.gs z podstawionymi usługami Google (Dysk w pamięci/na dysku)
// oraz odbiera webhooki. Sekret podawany w argumencie.
const http = require('http'), fs = require('fs'), vm = require('vm'), crypto = require('crypto'), path = require('path');
const [codePath, secret, outDir] = process.argv.slice(2);
fs.mkdirSync(outDir, { recursive: true });
const sessions = {}, folders = {}, hooks = [];
let failChunks = 0, hookFail = 0, seq = 0;
const resp = (code, body, headers) => ({ getResponseCode: () => code, getContentText: () => body || '', getAllHeaders: () => headers || {} });
function folder(p) {
  folders[p] = folders[p] || { id: 'fld' + Object.keys(folders).length };
  return {
    getId: () => folders[p].id, getName: () => path.basename(p), getUrl: () => 'https://drive.google.com/drive/folders/' + folders[p].id,
    getFoldersByName: (n) => { const k = p + '/' + n; let used = false; return { hasNext: () => !used && !!folders[k], next: () => { used = true; return folder(k); } }; },
    createFolder: (n) => folder(p + '/' + n),
    createFile: (name, text) => { const id = 'note_' + (++seq) + '_abcdefghij'; fs.mkdirSync(path.join(outDir, p), { recursive: true }); fs.writeFileSync(path.join(outDir, p, name), text); return { getId: () => id }; }
  };
}
const ctx = {
  Utilities: {
    computeHmacSha256Signature: (t, k) => Array.from(new Int8Array(crypto.createHmac('sha256', k).update(t).digest())),
    base64DecodeWebSafe: (s) => Buffer.from(s, 'base64url'),
    base64Decode: (s) => Buffer.from(s, 'base64'),
    newBlob: (b) => ({ getDataAsString: () => Buffer.from(b).toString('utf8') })
  },
  ScriptApp: { getOAuthToken: () => 'tok', AuthMode: {} },
  MimeType: { PLAIN_TEXT: 'text/plain' },
  Logger: { log: () => {} },
  ContentService: { MimeType: { JSON: 'json' }, createTextOutput: (s) => ({ setMimeType: () => ({ text: s }) }) },
  DriveApp: { getRootFolder: () => folder('root') },
  UrlFetchApp: { fetch: (url, o) => {
    if (o.method === 'post') {
      const meta = JSON.parse(o.payload); const id = 'up' + (++seq);
      const parent = Object.keys(folders).find(k => folders[k].id === meta.parents[0]);
      sessions[id] = { name: meta.name, dir: parent, size: Number(o.headers['X-Upload-Content-Length']), mime: o.headers['X-Upload-Content-Type'], buf: [] , got: 0 };
      return resp(200, '{}', { Location: 'https://www.googleapis.com/upload/drive/v3/files?uploadType=resumable&upload_id=' + id });
    }
    const s = sessions[new URL(url).searchParams.get('upload_id')];
    if (!s) return resp(404, 'no session');
    const cr = o.headers['Content-Range'];
    let m = /^bytes \*\/(\d+)$/.exec(cr);
    if (!m) {
      m = /^bytes (\d+)-(\d+)\/(\d+)$/.exec(cr);
      if (!m || Number(m[3]) !== s.size) return resp(400, 'bad range ' + cr);
      if (failChunks > 0) { failChunks--; return resp(503, 'simulated failure'); }
      if (Number(m[1]) !== s.got) return resp(400, 'offset mismatch');
      const len = o.payload.length, last = s.got + len === s.size;
      if (!last && len % (256 * 1024)) return resp(400, 'chunk not multiple of 256KB');
      s.buf.push(Buffer.from(o.payload)); s.got += len;
    }
    if (s.got === s.size) {
      if (!s.id) { s.id = 'file_' + (++seq) + '_abcdefghij'; fs.mkdirSync(path.join(outDir, s.dir), { recursive: true }); fs.writeFileSync(path.join(outDir, s.dir, s.name), Buffer.concat(s.buf)); fs.appendFileSync(path.join(outDir, 'log.txt'), s.dir + '/' + s.name + ' | ' + s.mime + ' | ' + s.size + '\n'); }
      return resp(200, JSON.stringify({ id: s.id }));
    }
    return resp(308, '', s.got ? { Range: 'bytes=0-' + (s.got - 1) } : {});
  } }
};
vm.createContext(ctx);
vm.runInContext(fs.readFileSync(codePath, 'utf8').replace('__AMPCP_SECRET__', secret), ctx);
http.createServer((req, res) => {
  let body = [];
  req.on('data', (c) => body.push(c)).on('end', () => {
    body = Buffer.concat(body).toString('utf8');
    res.setHeader('Access-Control-Allow-Origin', '*');
    if (req.url.startsWith('/script')) {
      const out = ctx.doPost({ postData: { contents: body } });
      res.setHeader('Content-Type', 'application/json'); return res.end(out.text);
    }
    if (req.url.startsWith('/hook/')) {
      if (hookFail > 0) { hookFail--; res.statusCode = 500; return res.end('fail'); }
      hooks.push({ sig: req.headers['x-ampcp-signature'], event: req.headers['x-ampcp-event'], body }); return res.end('Accepted');
    }
    if (req.url.startsWith('/ctl/failchunks/')) { failChunks = Number(req.url.split('/').pop()); return res.end('ok'); }
    if (req.url.startsWith('/ctl/hookfail/')) { hookFail = Number(req.url.split('/').pop()); return res.end('ok'); }
    if (req.url === '/ctl/hooks') { res.setHeader('Content-Type', 'application/json'); return res.end(JSON.stringify(hooks)); }
    res.statusCode = 404; res.end('nope');
  });
}).listen(8099, '127.0.0.1', () => console.log('mock up'));
