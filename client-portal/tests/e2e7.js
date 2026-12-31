// Wycofywanie przez automat (od 0.3.2): DELETE /scripts i "active": false w POST /clients.
// Uruchamiać po e2e6 (korzysta z klienta CRM-20 i jego scenariuszy s-1, s-2), z tym samym kluczem. Dane zmyślone.
const { chromium, devices } = require('playwright');
const S = process.env.S, KEY = process.env.KEY, B = 'http://localhost:8088';
const ok = (name, cond, extra) => { console.log((cond ? 'PASS ' : 'FAIL ') + name + (extra ? ' :: ' + extra : '')); if (!cond) process.exitCode = 1; };
const call = async (method, path, body, headers) => {
  const r = await fetch(B + '/wp-json/ampcp/v1' + path, { method, headers: { 'Content-Type': 'application/json', ...(headers || {}) }, body: body ? JSON.stringify(body) : undefined });
  let json = null; try { json = await r.json(); } catch (e) {}
  return { status: r.status, json };
};
const api = (method, path, body) => call(method, path, body, { 'X-AMPCP-Key': KEY });
const scripts = async (ref) => (await api('GET', '/scripts?client_ref=' + ref)).json.scripts;

(async () => {
  const m = (await api('POST', '/clients', { client_ref: 'CRM-20' })).json;
  const token = m.scripts_url.split('/')[4];
  let list = await scripts('CRM-20');
  ok('start: client has scripts s-1 (with a client note) and s-2', list.length === 2 && list[0].external_id === 's-1' && list[0].status === 'changes' && list[1].external_id === 's-2');
  const janeBefore = await scripts('CRM-7');

  /* ---- DELETE /scripts ---- */
  ok('delete: no key -> 401', (await call('DELETE', '/scripts', { client_ref: 'CRM-20', external_id: 's-1' })).status === 401);
  ok('delete: wrong key -> 401', (await call('DELETE', '/scripts', { client_ref: 'CRM-20', external_id: 's-1' }, { 'X-AMPCP-Key': 'x'.repeat(48) })).status === 401);
  ok('delete (POST fallback): no key -> 401', (await call('POST', '/scripts/delete', { client_ref: 'CRM-20', external_id: 's-1' })).status === 401);
  let r = await api('DELETE', '/scripts', { client_ref: 'CRM-20' });
  ok('delete: neither external_id nor id -> 400', r.status === 400 && r.json.code === 'no_script_id');
  r = await api('DELETE', '/scripts', { external_id: 's-1' });
  ok('delete: no client -> 400', r.status === 400 && r.json.code === 'no_client');
  r = await api('DELETE', '/scripts', { client_ref: 'CRM-404', external_id: 's-1' });
  ok('delete: unknown client -> 404', r.status === 404 && r.json.code === 'no_client');
  r = await api('DELETE', '/scripts', { client_ref: 'CRM-20', external_id: 'nope' });
  ok('delete: unknown external_id -> 404', r.status === 404 && r.json.code === 'no_script');
  r = await api('DELETE', '/scripts', { client_ref: 'CRM-20', id: janeBefore[0].id });
  ok('delete: another client\'s script id -> 404, script untouched', r.status === 404 && r.json.code === 'no_script' && (await scripts('CRM-7')).length === janeBefore.length);
  r = await api('DELETE', '/scripts', { client_ref: 'CRM-7', external_id: 's-1' });
  ok('delete: external_id of another client -> 404', r.status === 404 && (await scripts('CRM-20')).length === 2);
  r = await api('DELETE', '/scripts', { client_ref: 'CRM-20', id: list[1].id, external_id: 's-1' });
  ok('delete: id and external_id that disagree -> 409, nothing deleted', r.status === 409 && r.json.code === 'script_mismatch' && (await scripts('CRM-20')).length === 2);

  r = await api('DELETE', '/scripts', { client_ref: 'CRM-20', external_id: 's-1' });
  ok('delete by external_id', r.status === 200 && r.json.ok && r.json.deleted.id === list[0].id && r.json.deleted.external_id === 's-1' && r.json.deleted.title === 'First script' && r.json.client.ref === 'CRM-20', JSON.stringify(r.json));
  list = await scripts('CRM-20');
  ok('deleted script is gone, the other stays', list.length === 1 && list[0].external_id === 's-2');
  r = await api('DELETE', '/scripts', { client_ref: 'CRM-20', external_id: 's-1' });
  ok('delete again -> 404 (nothing else removed)', r.status === 404 && (await scripts('CRM-20')).length === 1);
  r = await call('POST', '/script-feedback', { token, script_id: r.json && r.json.deleted ? 0 : 999999, version: 1, decision: 'approved' });
  ok('client cannot act on a removed script', r.status === 404);
  r = await api('POST', '/scripts', { client_ref: 'CRM-20', scripts: [{ external_id: 's-1', title: 'First script, take two', body: 'Fresh body.' }] });
  ok('same external_id can be sent again: fresh script, no old note', r.json.created.length === 1 && r.json.created[0].version === 1 && (await scripts('CRM-20')).find(x => x.external_id === 's-1').comment === '');
  const fresh = r.json.created[0];
  r = await api('DELETE', '/scripts?client_ref=CRM-20&id=' + fresh.id);
  ok('delete by id, parameters in the address', r.status === 200 && r.json.deleted.id === fresh.id);
  r = await api('POST', '/scripts', { client_ref: 'CRM-20', scripts: [{ external_id: 's-3', title: 'Third script', body: 'Body three.' }] });
  r = await api('POST', '/scripts/delete', { client_id: m.client.id, external_id: 's-3' });
  ok('POST /scripts/delete does the same (for tools without DELETE)', r.status === 200 && r.json.deleted.external_id === 's-3' && (await scripts('CRM-20')).length === 1);
  ok('other clients\' scripts untouched', JSON.stringify(await scripts('CRM-7')) === JSON.stringify(janeBefore));
  const cl = (await api('GET', '/clients?client_ref=CRM-20')).json.clients[0];
  ok('counters follow the deletion', cl.scripts.total === 1);

  /* ---- active: false ---- */
  const browser = await chromium.launch();
  const ctx = await browser.newContext({ ...devices['iPhone 13'] });
  const page = await ctx.newPage();
  ok('before: client page opens', (await page.goto(m.scripts_url)).status() === 200);
  r = await api('POST', '/clients', { client_ref: 'CRM-20', active: false });
  ok('active:false -> client switched off, same links reported', r.status === 200 && r.json.created === false && r.json.updated === true && r.json.client.active === false && r.json.scripts_url === m.scripts_url, JSON.stringify(r.json.client));
  for (const [name, url] of [['scripts', m.scripts_url], ['videos', m.videos_url], ['footage', m.footage_url]]) {
    const resp = await page.goto(url);
    ok('switched off: ' + name + ' link -> generic 404, no client data', resp.status() === 404 && !(await page.content()).includes('Maria') && !(await page.content()).includes('Second script'));
  }
  r = await call('POST', '/script-feedback', { token, script_id: list[0].id, version: list[0].version, decision: 'approved' });
  ok('switched off: client API refuses the token', r.status === 403);
  r = await call('POST', '/scripts-approve-all', { token, scripts: [{ id: list[0].id, version: list[0].version }] });
  ok('switched off: approve-all refuses the token', r.status === 403 && (await scripts('CRM-20'))[0].status === 'review');
  r = await api('GET', '/clients?client_ref=CRM-20');
  ok('switched off: data kept, still listed as inactive with counters', r.json.clients.length === 1 && r.json.clients[0].client.active === false && r.json.clients[0].scripts.total === 1 && r.json.clients[0].videos.total === 4 && r.json.clients[0].client.name === 'Maria Lopez');
  r = await api('POST', '/clients', { client_ref: 'CRM-20', first_name: 'Maria' });
  ok('call without "active" leaves the client switched off', r.json.client.active === false && r.json.updated === false);
  r = await api('POST', '/scripts', { client_ref: 'CRM-20', scripts: [{ external_id: 's-4', title: 'While off', body: 'Body.' }] });
  ok('automation can still prepare scripts for a switched-off client', r.status === 200 && r.json.created.length === 1);
  const actx = await browser.newContext({ viewport: { width: 1280, height: 900 }, storageState: S + '/admin-state.json' });
  const admin = await actx.newPage();
  await admin.goto(B + '/wp-admin/admin.php?page=ampcp');
  ok('admin: client shown as switched off', (await admin.locator('tr:has-text("CRM-20")').innerText()).includes('wyłączony'));
  r = await api('POST', '/clients', { client_ref: 'CRM-20', active: true });
  ok('active:true -> switched back on, token unchanged', r.json.client.active === true && r.json.updated === true && r.json.videos_url === m.videos_url);
  const back = await page.goto(m.scripts_url);
  ok('switched on: same link works again with the data', back.status() === 200 && (await page.locator('.card.script').count()) === 2);
  r = await api('POST', '/clients', { client_ref: 'CRM-30', first_name: 'Dana', active: false });
  ok('new client can be created switched off', r.json.created === true && r.json.client.active === false && (await page.goto(r.json.scripts_url)).status() === 404);
  r = await api('POST', '/clients', { client_ref: 'CRM-30', active: 'false' });
  ok('"false" as text is read as false', r.json.client.active === false && r.json.updated === false);
  ok('other clients stay active', (await api('GET', '/clients')).json.clients.filter(x => !x.client.active).map(x => x.client.ref).join() === 'CRM-30');
  await browser.close();
})().catch(e => { console.log('FAIL crashed :: ' + e.stack); process.exitCode = 1; });
