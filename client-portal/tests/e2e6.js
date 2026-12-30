// Wejścia dla automatu (od 0.3.1): klienci (załóż / zwróć istniejącego, lista z licznikami), filmy z linku YouTube'a,
// klient bez folderu na Dysku. Uruchamiać po e2e5, z aktualnym kluczem (e2e5 na końcu generuje nowy). Dane zmyślone.
const { chromium, devices } = require('playwright');
const fs = require('fs'), http = require('http');
const S = process.env.S, KEY = process.env.KEY, B = 'http://localhost:8088';
const links = JSON.parse(fs.readFileSync(S + '/links.json'));
const get = (u) => new Promise(r => http.get(u, res => { let b = ''; res.on('data', c => b += c).on('end', () => r(b)); }));
const ok = (name, cond, extra) => { console.log((cond ? 'PASS ' : 'FAIL ') + name + (extra ? ' :: ' + extra : '')); if (!cond) process.exitCode = 1; };
const hooksFor = async (ev) => JSON.parse(await get('http://127.0.0.1:8099/ctl/hooks')).filter(x => x.event === ev).map(x => JSON.parse(x.body));
const call = async (method, path, body, headers) => {
  const r = await fetch(B + '/wp-json/ampcp/v1' + path, { method, headers: { 'Content-Type': 'application/json', ...(headers || {}) }, body: body ? JSON.stringify(body) : undefined });
  let json = null; try { json = await r.json(); } catch (e) {}
  return { status: r.status, json };
};
const api = (method, path, body) => call(method, path, body, { 'X-AMPCP-Key': KEY });
const URL_RE = (page) => new RegExp('^' + B + '/client/[A-Za-z0-9]{28}/' + page + '/$');

(async () => {
  /* ---- klienci ---- */
  const maria = { client_ref: 'CRM-20', first_name: 'Maria', last_name: 'Lopez' };
  ok('clients: POST without key -> 401', (await call('POST', '/clients', maria)).status === 401);
  ok('clients: GET without key -> 401', (await call('GET', '/clients')).status === 401);
  ok('clients: wrong key -> 401', (await call('POST', '/clients', maria, { 'X-AMPCP-Key': 'x'.repeat(48) })).status === 401);
  let r = await api('POST', '/clients', { first_name: 'Nobody' });
  ok('clients: client_ref required -> 400', r.status === 400 && r.json.code === 'no_ref');
  r = await api('POST', '/clients', { client_ref: 'CRM-20', last_name: 'Lopez' });
  ok('clients: first_name required to create -> 400, nothing saved', r.status === 400 && r.json.code === 'no_name' && (await api('GET', '/clients?client_ref=CRM-20')).json.clients.length === 0);
  r = await api('POST', '/clients', maria);
  const m = r.json;
  ok('clients: created without a folder', r.status === 200 && m.ok && m.created === true && m.client.ref === 'CRM-20' && m.client.name === 'Maria Lopez' && m.client.id > 2 && m.client.folder === '' && m.footage_enabled === false, JSON.stringify(m));
  ok('clients: three private links returned', URL_RE('scripts').test(m.scripts_url) && URL_RE('videos').test(m.videos_url) && URL_RE('footage').test(m.footage_url) && m.scripts_url.split('/')[4] === m.videos_url.split('/')[4]);
  r = await api('POST', '/clients', maria);
  ok('clients: same call again -> same client, same links', r.json.created === false && r.json.updated === false && r.json.client.id === m.client.id && r.json.scripts_url === m.scripts_url && (await api('GET', '/clients?client_ref=CRM-20')).json.clients.length === 1);
  r = await api('POST', '/clients', { client_ref: 'CRM-20' });
  ok('clients: lookup with client_ref only', r.status === 200 && r.json.created === false && r.json.client.name === 'Maria Lopez');
  r = await api('POST', '/clients', { client_ref: 'CRM-20', first_name: 'Maria', last_name: 'Lopez-Reed', folder: 'Maria Lopez / Roofing' });
  ok('clients: changed name and folder are updated, token kept', r.json.created === false && r.json.updated === true && r.json.client.name === 'Maria Lopez-Reed' && r.json.client.folder === 'Maria Lopez Roofing' && r.json.footage_enabled === true && r.json.videos_url === m.videos_url, JSON.stringify(r.json.client));
  r = await api('POST', '/clients', { client_ref: 'CRM-20', first_name: 'Maria' });
  ok('clients: fields left out stay as they were', r.json.updated === false && r.json.client.last_name === 'Lopez-Reed' && r.json.client.folder === 'Maria Lopez Roofing');
  r = await api('POST', '/clients', { client_ref: 'CRM-20', last_name: 'Lopez', folder: '' });
  ok('clients: empty folder is allowed and clears it', r.json.updated === true && r.json.client.folder === '' && r.json.footage_enabled === false && r.json.client.name === 'Maria Lopez');
  r = await api('POST', '/clients', { client_ref: 'CRM-7', first_name: 'Jane' });
  ok('clients: client added in the panel is returned, links untouched', r.json.created === false && r.json.updated === false && r.json.client.id === 1 && r.json.videos_url === links.Jane.videos && r.json.client.folder === 'Jane Doe', JSON.stringify(r.json));
  const pair = await Promise.all([1, 2].map(() => api('POST', '/clients', { client_ref: 'CRM-21', first_name: 'Sam', folder: 'Sam Carter' })));
  ok('clients: two calls at once -> one client', pair.filter(x => x.json.created).length === 1 && pair[0].json.client.id === pair[1].json.client.id && (await api('GET', '/clients?client_ref=CRM-21')).json.clients.length === 1);

  // dwóch klientów z tym samym identyfikatorem (zrobione ręcznie w panelu) -> 409
  const browser = await chromium.launch();
  const actx = await browser.newContext({ viewport: { width: 1280, height: 900 }, storageState: S + '/admin-state.json' });
  const admin = await actx.newPage();
  const setRef = async (ref) => { await admin.goto(links.Bob.admin); await admin.fill('#ampcp-ref', ref); await admin.locator('form:has(#ampcp-ref) #submit').click(); };
  await setRef('CRM-7');
  r = await api('POST', '/clients', { client_ref: 'CRM-7', first_name: 'Jane' });
  ok('clients: two clients with the same ref -> 409', r.status === 409 && r.json.code === 'ambiguous_client');
  ok('videos: two clients with the same ref -> 409', (await api('POST', '/videos', { client_ref: 'CRM-7', title: 'T', youtube_url: 'https://youtu.be/dQw4w9WgXcQ' })).status === 409);
  await setRef('CRM-8');
  ok('clients: back to 200 once the duplicate is fixed', (await api('POST', '/clients', { client_ref: 'CRM-7' })).status === 200);

  /* ---- klient bez folderu: strony ---- */
  const ctx = await browser.newContext({ ...devices['iPhone 13'] });
  const page = await ctx.newPage();
  const errs = []; page.on('pageerror', e => errs.push(e.message));
  await page.route('https://www.youtube-nocookie.com/**', x => x.fulfill({ status: 200, contentType: 'text/html', body: '<body>player</body>' }));
  let resp = await page.goto(m.scripts_url);
  ok('no folder: scripts page works, footage tab hidden', resp.status() === 200 && (await page.locator('.tabs a').allInnerTexts()).join('|') === 'Scripts|Videos' && (await page.locator('.card.empty h2').innerText()) === 'No scripts yet');
  resp = await page.goto(m.footage_url);
  const ftxt = await page.locator('#app').innerText();
  ok('no folder: footage link shows a polite message, no upload form, no error', resp.status() === 200 && ftxt.startsWith('Uploads aren’t available right now.') && (await page.locator('input[type=file], .drop').count()) === 0 && errs.length === 0, ftxt);
  await page.screenshot({ path: S + '/shots/footage-no-folder.png' });
  const mToken = m.videos_url.split('/')[4];
  r = await call('POST', '/upload/tickets', { token: mToken, files: [{ name: 'a.jpg', size: 1000, type: 'image/jpeg' }], note: '' });
  ok('no folder: upload API refuses', r.status === 503 && r.json.code === 'not_ready', JSON.stringify(r.json));
  await api('POST', '/clients', { client_ref: 'CRM-20', folder: 'Maria Lopez' });
  await page.goto(m.videos_url);
  ok('folder set later: footage tab is back', (await page.locator('.tabs a').allInnerTexts()).join('|') === 'Scripts|Videos|Send footage');
  await page.goto(m.footage_url);
  ok('folder set later: upload form shown', (await page.locator('.drop').count()) === 1);

  /* ---- filmy ---- */
  const vid = { client_ref: 'CRM-20', title: 'Why I started roofing', youtube_url: 'https://www.youtube.com/watch?v=dQw4w9WgXcQ&t=3s', pilot: true, external_id: 'v-01', format: 'pionowy' };
  ok('videos: POST without key -> 401', (await call('POST', '/videos', vid)).status === 401);
  ok('videos: GET without key -> 401', (await call('GET', '/videos?client_ref=CRM-20')).status === 401);
  ok('videos: unknown client -> 404', (await api('POST', '/videos', { ...vid, client_ref: 'CRM-404' })).status === 404);
  r = await api('POST', '/videos', { ...vid, title: ' ' });
  ok('videos: title required -> 400', r.status === 400 && r.json.code === 'no_title');
  for (const bad of ['https://www.youtube.com/@somechannel', 'https://www.youtube.com/playlist?list=PLabc', 'https://example.com/film.mp4', 'http://youtu.be/dQw4w9WgXcQ', '']) {
    r = await api('POST', '/videos', { ...vid, youtube_url: bad });
    ok('videos: rejected link "' + bad + '" -> 400', r.status === 400 && r.json.code === 'bad_youtube');
  }
  r = await api('POST', '/videos', { ...vid, format: 'square' });
  ok('videos: unknown format -> 400', r.status === 400 && r.json.code === 'bad_format');
  ok('videos: nothing saved by rejected calls', (await api('GET', '/videos?client_ref=CRM-20')).json.videos.length === 0);
  r = await api('POST', '/videos', vid);
  const v = r.json.video;
  ok('videos: created from a YouTube link', r.status === 200 && r.json.result === 'created' && v.source === 'youtube' && v.youtube_id === 'dQw4w9WgXcQ' && v.is_pilot === true && v.format === 'vertical' && v.status === 'review' && v.version === 1 && v.external_id === 'v-01' && r.json.videos_url === m.videos_url && r.json.client.ref === 'CRM-20', JSON.stringify(r.json));
  r = await api('POST', '/videos', vid);
  ok('videos: same call again -> unchanged, no duplicate', r.json.result === 'unchanged' && r.json.video.id === v.id && (await api('GET', '/videos?client_ref=CRM-20')).json.videos.length === 1);
  r = await api('POST', '/videos', { ...vid, title: 'Why I started roofing (final)', pilot: false, format: 'horizontal' });
  ok('videos: changed title/pilot/format -> updated, same version', r.json.result === 'updated' && r.json.video.version === 1 && r.json.video.title === 'Why I started roofing (final)' && r.json.video.is_pilot === false && r.json.video.format === 'horizontal');
  r = await api('POST', '/videos', { client_ref: 'CRM-20', title: 'Storm season checklist', youtube_url: 'https://youtube.com/shorts/a-B_c1D2e3F', external_id: 'v-02' });
  ok('videos: shorts link, defaults (not pilot, automatic format)', r.json.result === 'created' && r.json.video.youtube_id === 'a-B_c1D2e3F' && r.json.video.is_pilot === false && r.json.video.format === '' && r.json.video.url === 'https://www.youtube.com/shorts/a-B_c1D2e3F');
  const v2 = r.json.video;
  await api('POST', '/videos', { client_id: m.client.id, title: 'No external id', youtube_url: 'https://youtu.be/Zz9_yY8-xX7' });
  await api('POST', '/videos', { client_id: m.client.id, title: 'No external id', youtube_url: 'https://youtu.be/Zz9_yY8-xX7' });
  ok('videos: without external_id each call adds a video', (await api('GET', '/videos?client_ref=CRM-20')).json.videos.length === 4);

  await page.goto(m.videos_url);
  const card = (t) => page.locator('.card', { has: page.locator('h2', { hasText: t }) });
  ok('client page: videos from the API are listed with the player', (await page.locator('.card').count()) === 4 && (await card('Why I started roofing (final)').locator('iframe').getAttribute('src')).includes('youtube-nocookie.com/embed/dQw4w9WgXcQ?') && (await card('Storm season checklist').locator('.player.embed.vertical').count()) === 1);
  const before = (await hooksFor('video.approved')).length;
  const c = card('Why I started roofing (final)');
  await c.getByRole('button', { name: 'Approve' }).click();
  await c.getByRole('button', { name: 'Yes, approve for publishing' }).click();
  await c.locator('.pill.approved').waitFor();
  const s = card('Storm season checklist');
  await s.getByRole('button', { name: 'Request changes' }).click();
  await s.locator('textarea').last().fill('Please cut the first three seconds.');
  await s.getByRole('button', { name: 'Send my notes' }).click();
  await s.locator('.pill.changes').waitFor();
  r = await api('GET', '/videos?client_ref=CRM-20');
  const by = Object.fromEntries(r.json.videos.map(x => [x.external_id || x.id, x]));
  ok('videos GET: approval readable without the webhook', by['v-01'].status === 'approved' && by['v-01'].feedback.decision === 'approved' && /^\d{4}-\d\d-\d\dT/.test(by['v-01'].decided_at), JSON.stringify(by['v-01']));
  ok('videos GET: client notes readable without the webhook', by['v-02'].status === 'changes' && by['v-02'].feedback.comment === 'Please cut the first three seconds.' && Array.isArray(by['v-02'].feedback.timed_notes), JSON.stringify(by['v-02']));
  const ev = await hooksFor('video.approved');
  ok('webhook still fires for API-added videos', ev.length === before + 1 && ev[ev.length - 1].client.ref === 'CRM-20' && ev[ev.length - 1].video.youtube_id === 'dQw4w9WgXcQ');
  r = await api('POST', '/videos', { ...vid, title: 'Why I started roofing (final)', pilot: false, format: 'horizontal', youtube_url: 'https://youtu.be/Emb3dEmb3d0' });
  ok('videos: new link under the same external_id -> new version, client decides again', r.json.result === 'updated' && r.json.video.version === 2 && r.json.video.status === 'review' && r.json.video.youtube_id === 'Emb3dEmb3d0' && r.json.video.decided_at === null);
  r = await api('GET', '/videos?client_ref=CRM-8');
  ok('videos GET: another client\'s list does not contain these', r.status === 200 && !JSON.stringify(r.json).includes('roofing'));

  /* ---- scenariusze klienta założonego automatem + lista klientów ---- */
  r = await api('POST', '/scripts', { client_ref: 'CRM-20', batch: 'Month 1', scripts: [{ external_id: 's-1', title: 'First script', body: 'Body one.' }, { external_id: 's-2', title: 'Second script', body: 'Body two.' }] });
  ok('scripts: batch for the API-created client', r.status === 200 && r.json.created.length === 2 && r.json.scripts_url === m.scripts_url);
  await call('POST', '/script-feedback', { token: mToken, script_id: r.json.created[0].id, version: 1, decision: 'changes', comment: 'Shorter, please.' });
  r = await api('GET', '/scripts?client_ref=CRM-20');
  ok('scripts GET: note text included', r.json.scripts[0].status === 'changes' && r.json.scripts[0].comment === 'Shorter, please.' && r.json.scripts[1].comment === '');
  r = await api('GET', '/clients');
  const list = Object.fromEntries(r.json.clients.map(x => [x.client.ref, x]));
  const ml = list['CRM-20'];
  ok('clients GET: all clients with links', r.status === 200 && r.json.clients.length === 4 && ml.scripts_url === m.scripts_url && ml.videos_url === m.videos_url && ml.footage_url === m.footage_url && ml.client.name === 'Maria Lopez' && list['CRM-7'].videos_url === links.Jane.videos, Object.keys(list).join());
  ok('clients GET: script counters by status', JSON.stringify(ml.scripts) === JSON.stringify({ review: 1, approved: 0, changes: 1, total: 2 }), JSON.stringify(ml.scripts));
  ok('clients GET: video counters by status', JSON.stringify(ml.videos) === JSON.stringify({ review: 3, approved: 0, changes: 1, total: 4 }), JSON.stringify(ml.videos));
  const jv = (await api('GET', '/videos?client_ref=CRM-7')).json.videos, js = (await api('GET', '/scripts?client_ref=CRM-7')).json.scripts;
  const count = (a, st) => a.filter(x => x.status === st).length;
  ok('clients GET: counters match the per-client lists for a panel client', list['CRM-7'].videos.total === jv.length && list['CRM-7'].videos.approved === count(jv, 'approved') && list['CRM-7'].scripts.total === js.length && list['CRM-7'].scripts.approved === count(js, 'approved') && list['CRM-7'].scripts.review === count(js, 'review'), JSON.stringify([list['CRM-7'].videos, list['CRM-7'].scripts]));
  ok('clients GET: filter by client_ref; unknown ref -> empty list', (await api('GET', '/clients?client_ref=CRM-21')).json.clients.length === 1 && (await api('GET', '/clients?client_ref=CRM-404')).json.clients.length === 0);

  /* ---- panel ---- */
  await admin.goto(B + '/wp-admin/admin.php?page=ampcp');
  const rows = await admin.locator('table.widefat tbody').innerText();
  ok('admin: API-created clients are in the list', rows.includes('Maria Lopez') && rows.includes('CRM-20') && rows.includes('Sam') && rows.includes('CRM-21'));
  await api('POST', '/clients', { client_ref: 'CRM-21', folder: '' });
  await admin.reload();
  ok('admin: client without a folder is marked', (await admin.locator('tr:has-text("CRM-21")').innerText()).includes('brak (materiały wyłączone)'));
  await admin.goto(B + '/wp-admin/admin.php?page=ampcp&client=' + ml.client.id);
  ok('admin: client page shows API-added video and scripts', (await admin.locator('.wrap').innerText()).includes('Storm season checklist') && (await admin.locator('.wrap').innerText()).includes('Shorter, please.'));
  await admin.goto(B + '/wp-admin/admin.php?page=ampcp-settings');
  const st = await admin.locator('.wrap').innerText();
  ok('settings: new endpoints listed', st.includes('/wp-json/ampcp/v1/clients') && st.includes('/wp-json/ampcp/v1/videos'));
  ok('no JS errors on client pages', errs.length === 0, errs.join(' | '));
  await browser.close();
})().catch(e => { console.log('FAIL crashed :: ' + e.stack); process.exitCode = 1; });
