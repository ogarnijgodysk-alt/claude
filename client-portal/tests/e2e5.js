// Scenariusze (od 0.3.0): panel, wejście dla automatu z kluczem, strona „Your scripts” na widoku telefonu,
// „Approve all”, webhooki script_approved / script_feedback, izolacja klientów. Dane w całości zmyślone.
const { chromium, devices } = require('playwright');
const fs = require('fs'), http = require('http'), crypto = require('crypto');
const S = process.env.S, KEY = process.env.KEY, WH = process.env.WH, B = 'http://localhost:8088';
const links = JSON.parse(fs.readFileSync(S + '/links.json'));
const get = (u) => new Promise(r => http.get(u, res => { let b = ''; res.on('data', c => b += c).on('end', () => r(b)); }));
const ok = (name, cond, extra) => { console.log((cond ? 'PASS ' : 'FAIL ') + name + (extra ? ' :: ' + extra : '')); if (!cond) process.exitCode = 1; };
const allHooks = async () => JSON.parse(await get('http://127.0.0.1:8099/ctl/hooks'));
const hooksFor = async (ev) => (await allHooks()).filter(x => x.event === ev).map(x => JSON.parse(x.body));
const waitHooks = async (ev, n) => { for (let i = 0; i < 40; i++) { const h = await hooksFor(ev); if (h.length >= n) return h; await new Promise(r => setTimeout(r, 250)); } return hooksFor(ev); };
const call = async (method, path, body, headers) => {
  const r = await fetch(B + '/wp-json/ampcp/v1' + path, { method, headers: { 'Content-Type': 'application/json', ...(headers || {}) }, body: body ? JSON.stringify(body) : undefined });
  let json = null; try { json = await r.json(); } catch (e) {}
  return { status: r.status, json };
};
const api = (method, path, body) => call(method, path, body, { 'X-AMPCP-Key': KEY });
const scriptsUrl = (who) => links[who].videos.replace('/videos/', '/scripts/');
const token = (who) => links[who].videos.split('/client/')[1].split('/')[0];

(async () => {
  const browser = await chromium.launch();
  const actx = await browser.newContext({ viewport: { width: 1280, height: 900 }, storageState: S + '/admin-state.json' });
  const admin = await actx.newPage();
  const notice = () => admin.locator('.notice p').first().innerText();

  /* ---- panel: linki, wklejanie paczki ---- */
  await admin.goto(links.Jane.admin);
  const copies = await admin.locator('.ampcp-copy input').evaluateAll(a => a.map(i => i.value));
  ok('admin: third client link is the scripts page', copies.length === 3 && copies[2] === scriptsUrl('Jane') && copies[0] === links.Jane.videos, copies.join(' | '));
  const paste = async (text, batch) => {
    const f = admin.locator('.ampcp-box:has(h2:text("Dodaj scenariusze")) form');
    await f.locator('input[name=batch]').fill(batch || '');
    await f.locator('textarea[name=pasted]').fill(text);
    await f.locator('#submit').click();
    return notice();
  };
  ok('admin: block without body is rejected, nothing saved', (await paste('1. Only a title\n---\n2. Second\nBody here')).startsWith('Nie dodano scenariuszy') && !(await admin.locator('.ampcp-script').count()));
  const pasted = [
    '1. Three mistakes first-time buyers make\nHook: Most first-time buyers lose money before they even see a house.\nMistake one: shopping before you know your budget.\n\nMistake two: skipping the inspection.\nMistake three: waiting for the perfect rate.',
    'Script 2: Why your quote is higher than the neighbor’s\nhook: Two roofs, same street, very different price.\nHere is what actually drives the cost of a roof.',
    'A day on the job <img src=x onerror="window.__xss=1">\nNo hook in this one, just the story of a kitchen remodel.\nLine two & "quotes".'
  ].join('\n---\n');
  ok('admin: batch of three pasted', (await paste(pasted, 'Month 1')).startsWith('Scenariusze dodane'));
  const rows = await admin.locator('.ampcp-script h3').allInnerTexts();
  ok('admin: numbers and titles parsed, missing number assigned', rows.length === 3 && rows[0].startsWith('1. Three mistakes first-time buyers make') && rows[1].startsWith('2. Why your quote is higher') && rows[2].startsWith('3. A day on the job'), rows.join(' | '));
  ok('admin: status, version and batch shown', rows[0].includes('Czeka na klienta') && rows[0].includes('wersja 1') && rows[0].includes('paczka: Month 1'));
  const firstBox = admin.locator('.ampcp-script').first();
  ok('admin: hook parsed out of the body', (await firstBox.innerText()).includes('Hook: Most first-time buyers lose money') && !(await firstBox.locator('details').first().innerText()).includes('Hook:'));
  await admin.goto(links.Bob.admin);
  ok('admin: script for the second client', (await paste('Bob private script\nHook: Only Bob may read this.\nBob body text.')).startsWith('Scenariusze dodane'));
  await admin.goto(B + '/wp-admin/admin.php?page=ampcp');
  const listRow = await admin.locator('tr:has-text("Jane Doe")').innerText();
  ok('admin: client list counts scripts and offers the link', listRow.includes('Czeka na klienta: 3') && (await admin.locator('tr:has-text("Jane Doe") [data-copy]').evaluateAll(a => a.map(b => b.dataset.copy))).includes(scriptsUrl('Jane')));

  /* ---- wejście dla automatu ---- */
  await admin.goto(B + '/wp-admin/admin.php?page=ampcp-settings');
  const settings = await admin.locator('.wrap').innerHTML();
  ok('settings: endpoint and key shown', settings.includes('/wp-json/ampcp/v1/scripts') && settings.includes(KEY) && settings.includes('X-AMPCP-Key'));
  const two = { client_ref: 'CRM-7', batch: 'Month 2', scripts: [
    { external_id: 'm2-01', number: 11, title: 'What staging really costs', hook: 'Staging is cheaper than your first price cut.', body: 'Body of script eleven.\nSecond line.' },
    { external_id: 'm2-02', number: 12, title: 'Three questions to ask a contractor', hook: '', body: 'Body of script twelve.' }
  ] };
  ok('api: no key -> 401', (await call('POST', '/scripts', two)).status === 401);
  ok('api: wrong key -> 401', (await call('POST', '/scripts', two, { 'X-AMPCP-Key': KEY.slice(0, -1) + (KEY.slice(-1) === 'a' ? 'b' : 'a') })).status === 401);
  ok('api: key in the query string is not accepted', (await call('POST', '/scripts?key=' + KEY + '&x_ampcp_key=' + KEY, two)).status === 401);
  ok('api: status list without key -> 401', (await call('GET', '/scripts?client_ref=CRM-7')).status === 401);
  let r = await api('POST', '/scripts', { ...two, client_ref: 'CRM-404' });
  ok('api: unknown client -> 404', r.status === 404 && r.json.code === 'no_client', JSON.stringify(r.json));
  r = await api('POST', '/scripts', { client_ref: 'CRM-7', scripts: [] });
  ok('api: empty batch -> 400', r.status === 400 && r.json.code === 'no_scripts');
  r = await api('POST', '/scripts', { client_ref: 'CRM-7', scripts: [two.scripts[0], { external_id: 'bad-1', title: 'No body' }] });
  ok('api: one bad script rejects the whole batch', r.status === 400 && r.json.code === 'bad_script' && r.json.index === 1, JSON.stringify(r.json));
  r = await api('GET', '/scripts?client_ref=CRM-7');
  ok('api: nothing was saved from the rejected batch', r.status === 200 && r.json.scripts.length === 3, String(r.json.scripts && r.json.scripts.length));
  r = await api('POST', '/scripts', { client_ref: 'CRM-7', scripts: Array.from({ length: 51 }, (_, i) => ({ title: 'T' + i, body: 'B' })) });
  ok('api: more than 50 scripts -> 400', r.status === 400 && r.json.code === 'too_many');
  r = await api('POST', '/scripts', two);
  ok('api: batch created', r.status === 200 && r.json.ok && r.json.created.length === 2 && r.json.updated.length === 0 && r.json.scripts_url === scriptsUrl('Jane') && r.json.created[0].number === 11 && r.json.created[0].status === 'review' && r.json.created[0].batch === 'Month 2', JSON.stringify(r.json).slice(0, 300));
  r = await api('POST', '/scripts', two);
  ok('api: same batch again changes nothing (safe retry)', r.status === 200 && r.json.created.length === 0 && r.json.unchanged.length === 2);
  r = await api('POST', '/scripts', { client_id: 1, scripts: [{ ...two.scripts[1], body: 'Body of script twelve, rewritten.' }] });
  ok('api: changed text -> new version', r.status === 200 && r.json.updated.length === 1 && r.json.updated[0].version === 2 && r.json.updated[0].number === 12);
  r = await api('POST', '/scripts', { client_id: 1, client_ref: 'CRM-8', scripts: two.scripts });
  ok('api: client_id and client_ref that disagree -> 409', r.status === 409 && r.json.code === 'client_mismatch');
  r = await api('GET', '/scripts?client_ref=CRM-7');
  ok('api: status list has five scripts, no duplicates', r.json.scripts.length === 5 && r.json.scripts.map(s => s.number).join() === '1,2,3,11,12');
  const jane = Object.fromEntries(r.json.scripts.map(s => [s.number, s]));
  const bob = (await api('GET', '/scripts?client_ref=CRM-8')).json; // link Boba wymienia wcześniejszy test, więc bierzemy aktualny
  const bobId = bob.scripts[0].id, bobScripts = bob.scripts_url;

  /* ---- strona klienta na telefonie ---- */
  const hooks0 = (await allHooks()).length;
  const ctx = await browser.newContext({ ...devices['iPhone 13'] });
  const page = await ctx.newPage();
  const errs = []; page.on('pageerror', e => errs.push(e.message));
  const resp = await page.goto(scriptsUrl('Jane'));
  const hdr = resp.headers();
  ok('page: 200, noindex, no-referrer, no cache', resp.status() === 200 && /noindex/.test(hdr['x-robots-tag'] || '') && hdr['referrer-policy'] === 'no-referrer' && /no-store|no-cache/.test(hdr['cache-control'] || ''), JSON.stringify([hdr['x-robots-tag'], hdr['referrer-policy'], hdr['cache-control']]));
  ok('page: title and three tabs, Scripts active', (await page.locator('h1').innerText()) === 'Your scripts' && (await page.locator('.tabs a').allInnerTexts()).join('|') === 'Scripts|Videos|Send footage' && (await page.locator('.tabs a.on').innerText()) === 'Scripts');
  ok('page: tabs keep the same client link', (await page.locator('.tabs a').nth(1).getAttribute('href')) === links.Jane.videos && (await page.locator('.tabs a').nth(2).getAttribute('href')) === links.Jane.footage);
  const card = (n) => page.locator('.card.script', { has: page.locator('.num', { hasText: new RegExp('^Script ' + n + '$') }) });
  ok('page: five scripts, ordered by number', (await page.locator('.card.script .num').allTextContents()).join() === 'Script 1,Script 2,Script 3,Script 11,Script 12');
  ok('page: summary counts waiting scripts', (await page.locator('#summary').innerText()) === '5 scripts are waiting for your review.');
  const c1 = card(1);
  ok('page: number, title, hook, body, status', (await c1.locator('h2').innerText()).includes('Three mistakes first-time buyers make') && (await c1.locator('.hook p').innerText()).startsWith('Most first-time buyers lose money') && (await c1.locator('.script-body').innerText()).includes('Mistake two: skipping the inspection.') && (await c1.locator('.pill').first().innerText()) === 'Waiting for your review');
  ok('page: paragraphs of the script are kept', (await c1.locator('.script-body').evaluate(e => getComputedStyle(e).whiteSpace)) === 'pre-wrap' && (await c1.locator('.script-body').evaluate(e => e.textContent)).includes('budget.\n\nMistake two'));
  ok('page: readable on a phone (>=17px body, no sideways scroll)', (await c1.locator('.script-body').evaluate(e => parseFloat(getComputedStyle(e).fontSize))) >= 17 && await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth));
  ok('page: script without hook shows no hook block; updated one is tagged', (await card(3).locator('.hook').count()) === 0 && (await card(12).locator('.pill.plain').innerText()) === 'Updated version' && (await card(12).locator('.script-body').innerText()) === 'Body of script twelve, rewritten.');
  ok('page: markup pasted into a script is stripped, nothing runs', (await card(3).locator('h2').textContent()) === 'Script 3A day on the job' && await page.evaluate(() => !window.__xss && !document.querySelector('.card img')));
  const html = (await page.content()).toLowerCase();
  ok('page: no tool names in what the client gets', !/heygen|grok|make\.com|metricool|elevenlabs|chatgpt|openai|claude|wordpress/.test(html));
  ok('page: tap targets at least 44px', (await page.locator('.card.script button:visible, .tabs a, #approve-all button:visible').evaluateAll(a => a.every(b => b.getBoundingClientRect().height >= 44))));
  ok('page: nobody else\'s script in the page', !html.includes('bob private script') && !html.includes('only bob may read'));
  await page.screenshot({ path: S + '/shots/scripts-1-list.png', fullPage: true });

  // uwagi
  await card(2).locator('button', { hasText: 'Request changes' }).click();
  ok('changes: "What to change" field appears', (await card(2).locator('label.field-label').innerText()) === 'What to change' && await card(2).locator('textarea').isVisible());
  await card(2).locator('button', { hasText: 'Send my notes' }).click();
  ok('changes: empty note is not sent', (await card(2).locator('.error').innerText()) === 'Please tell us what to change.' && (await allHooks()).length === hooks0);
  const note = 'I never say "neighbor’s roof".\nPlease mention the free estimate <b>at the end</b>.';
  await card(2).locator('textarea').fill(note);
  await page.screenshot({ path: S + '/shots/scripts-2-changes.png' });
  await card(2).locator('button', { hasText: 'Send my notes' }).click();
  await card(2).locator('.pill.changes').waitFor();
  const c2txt = await card(2).locator('.panel.warn').innerText();
  ok('changes: state and own note shown', c2txt.includes('You asked for changes on ') && c2txt.includes('I never say "neighbor’s roof".') && c2txt.includes('free estimate at the end'), c2txt);
  let fb = await waitHooks('script_feedback', 1);
  ok('webhook script_feedback: client id, script number, note', fb.length === 1 && fb[0].client.ref === 'CRM-7' && fb[0].client.id === 1 && fb[0].script.number === 2 && fb[0].script.id === jane[2].id && fb[0].script.status === 'changes' && fb[0].script.batch === 'Month 1' && fb[0].feedback.decision === 'changes' && fb[0].feedback.comment === 'I never say "neighbor’s roof".\nPlease mention the free estimate at the end.' && fb[0].feedback.approved_all === false && /^\d{4}-\d\d-\d\dT[\d:]+Z$/.test(fb[0].feedback.decided_at) && /^evt_/.test(fb[0].event_id), JSON.stringify(fb[0]));
  ok('webhook: client block carries the scripts link', fb[0].client.scripts_url === scriptsUrl('Jane') && fb[0].client.videos_url === links.Jane.videos);

  // akceptacja jednego
  await card(11).locator('button', { hasText: 'Approve' }).click();
  await card(11).locator('.pill.approved').waitFor();
  const c11 = await card(11).locator('.panel.ok').innerText();
  const today = new Date().toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric', timeZone: 'UTC' });
  ok('approve: "Approved" with the date', /^Approved on [A-Z][a-z]{2} \d{1,2}, \d{4}\./.test(c11), c11 + ' (today ' + today + ')');
  ok('approve: buttons gone on the approved script', (await card(11).locator('button').count()) === 0);
  let ap = await waitHooks('script_approved', 1);
  ok('webhook script_approved: client id, script number, external id', ap.length === 1 && ap[0].event === 'script_approved' && ap[0].client.ref === 'CRM-7' && ap[0].script.number === 11 && ap[0].script.external_id === 'm2-01' && ap[0].script.status === 'approved' && ap[0].feedback.decision === 'approved' && ap[0].feedback.comment === '' && ap[0].feedback.approved_all === false, JSON.stringify(ap[0]));
  const raw = (await allHooks()).filter(x => /^script_/.test(x.event));
  ok('webhook: header and signature', raw.length === 2 && raw.every(x => x.sig === 'sha256=' + crypto.createHmac('sha256', WH).update(x.body).digest('hex')));
  ok('summary: three still waiting', (await page.locator('#summary').innerText()) === '3 scripts are waiting for your review.');

  // scenariusz dodany po otwarciu strony nie może zostać zaakceptowany w ciemno przez „Approve all”
  r = await api('POST', '/scripts', { client_ref: 'CRM-7', scripts: [{ external_id: 'late-1', number: 20, title: 'Added after the page was opened', body: 'The client has not seen this one.' }] });
  const lateId = r.json.created[0].id;
  const all = page.locator('#approve-all');
  ok('approve all: offered for the three on screen', (await all.locator('button:visible').innerText()).trim() === 'Approve all 3 scripts');
  await all.locator('button:visible').click();
  ok('approve all: asks to confirm first', (await all.locator('.panel p').innerText()).startsWith('Approve all 3 scripts that are waiting?') && (await hooksFor('script_approved')).length === 1);
  await page.screenshot({ path: S + '/shots/scripts-3-approve-all.png' });
  await all.locator('button', { hasText: 'Go back' }).click();
  ok('approve all: "Go back" approves nothing', (await page.locator('.pill.review').count()) === 3 && await all.locator('button', { hasText: 'Approve all 3 scripts' }).isVisible());
  await all.locator('button:visible').click();
  await all.locator('button', { hasText: 'Yes, approve all 3' }).click();
  await page.locator('.card.script[data-id="' + lateId + '"]').waitFor();
  ok('approve all: the three are approved', (await page.locator('.pill.approved').count()) === 4 && (await card(1).locator('.panel.ok').innerText()).startsWith('Approved on '));
  ok('approve all: script the client had not seen stays waiting and is now shown first', (await card(20).locator('.pill').first().innerText()) === 'Waiting for your review' && (await page.locator('.card.script .num').first().textContent()) === 'Script 20' && (await page.locator('#summary').innerText()) === '1 script is waiting for your review.');
  ok('approve all: button hidden when fewer than two wait', await all.isHidden());
  ap = await waitHooks('script_approved', 4);
  ok('webhook: one script_approved per script, marked approved_all', ap.length === 4 && ap.slice(1).every(x => x.feedback.approved_all === true && x.client.ref === 'CRM-7') && ap.slice(1).map(x => x.script.number).sort((a, b) => a - b).join() === '1,3,12' && ap.find(x => x.script.number === 12).script.version === 2, ap.map(x => x.script.number + ':' + x.feedback.approved_all).join());
  await page.reload();
  ok('reload: decisions persist', (await page.locator('.pill.approved').count()) === 4 && (await page.locator('.pill.changes').count()) === 1 && (await page.locator('.pill.review').count()) === 1 && (await card(2).locator('.panel.warn .quote').innerText()).includes('free estimate'));
  await page.screenshot({ path: S + '/shots/scripts-4-after.png', fullPage: true });

  /* ---- bezpieczeństwo strony klienta ---- */
  const T = token('Jane');
  r = await call('POST', '/script-feedback', { token: T, script_id: bobId, version: 1, decision: 'approved' });
  ok('isolation: cannot decide on another client\'s script', r.status === 404 && r.json.code === 'no_script');
  r = await call('POST', '/scripts-approve-all', { token: T, scripts: [{ id: bobId, version: 1 }, { id: lateId, version: 99 }] });
  ok('isolation: approve-all skips foreign ids and wrong versions', r.status === 200 && r.json.approved === 0 && !JSON.stringify(r.json).includes('Bob private'));
  r = await api('GET', '/scripts?client_ref=CRM-8');
  ok('isolation: other client\'s script untouched', r.json.scripts[0].status === 'review');
  r = await call('POST', '/script-feedback', { token: T, script_id: jane[1].id, version: 1, decision: 'changes', comment: 'too late' });
  ok('decided script cannot be decided again -> 409', r.status === 409 && r.json.code === 'stale');
  r = await call('POST', '/script-feedback', { token: T, script_id: lateId, version: 7, decision: 'approved' });
  ok('wrong version -> 409', r.status === 409);
  r = await call('POST', '/script-feedback', { token: T, script_id: lateId, version: 1, decision: 'maybe' });
  ok('unknown decision -> 400', r.status === 400 && r.json.code === 'bad_decision');
  r = await call('POST', '/script-feedback', { token: 'A'.repeat(28), script_id: lateId, version: 1, decision: 'approved' });
  ok('bad token -> 403', r.status === 403);
  r = await call('POST', '/scripts-approve-all', { token: 'A'.repeat(28), scripts: [{ id: lateId, version: 1 }] });
  ok('bad token on approve-all -> 403', r.status === 403);
  const both = await Promise.all([1, 2].map(() => call('POST', '/script-feedback', { token: T, script_id: lateId, version: 1, decision: 'approved' })));
  ok('double tap: one decision recorded, one event', both.filter(x => x.status === 200).length === 1 && both.filter(x => x.status === 409).length === 1 && (await waitHooks('script_approved', 5)).length === 5, both.map(x => x.status).join());
  const nf = await page.goto(B + '/client/' + 'A'.repeat(28) + '/scripts/');
  ok('unknown link -> generic 404', nf.status() === 404 && !(await page.content()).includes('script-body'));
  await page.goto(bobScripts);
  ok('second client sees only their script', (await page.locator('.card.script').count()) === 1 && (await page.locator('h2').first().innerText()).includes('Bob private script') && !(await page.content()).includes('Three mistakes'));
  ok('single waiting script: no "Approve all"', await page.locator('#approve-all').isHidden());
  await page.goto(bobScripts.replace('/scripts/', '/videos/'));
  ok('videos page has the Scripts tab', (await page.locator('.tabs a').first().getAttribute('href')) === bobScripts);

  /* ---- panel: uwagi klienta, nowa wersja, cofnięcie, usunięcie ---- */
  await admin.goto(links.Jane.admin);
  const box = (t) => admin.locator('.ampcp-script', { has: admin.locator('h3', { hasText: t }) });
  const b2 = await box('Why your quote is higher').innerText();
  ok('admin: client note and status visible', b2.includes('Uwagi klienta') && b2.includes('I never say "neighbor’s roof".') && b2.includes('free estimate at the end'));
  ok('admin: approve-all marked in history', (await box('Three mistakes').innerText()).includes('Akceptacja („Approve all”)') && (await box('What staging really costs').innerText()).includes('Akceptacja ·'));
  await admin.screenshot({ path: S + '/shots/admin-scripts.png', fullPage: true });
  const edit = box('Why your quote is higher');
  await edit.locator('summary', { hasText: 'Zmień scenariusz' }).click();
  ok('admin: "new version" pre-ticked after client notes', await edit.locator('input[name=new_version]').isChecked());
  await edit.locator('textarea[name=body]').fill('Here is what actually drives the cost of a roof.\nCall us for a free estimate.');
  await edit.locator('.ampcp-script-form #submit').click();
  ok('admin: new version saved', (await notice()).startsWith('Nowa wersja scenariusza zapisana') && (await box('Why your quote is higher').locator('h3').innerText()).includes('wersja 2'));
  await page.goto(scriptsUrl('Jane'));
  ok('client: updated script waits again, old note kept out of the way', (await card(2).locator('.pill').first().innerText()) === 'Waiting for your review' && (await card(2).locator('.pill.plain').innerText()) === 'Updated version' && (await card(2).locator('.script-body').innerText()).includes('free estimate') && (await card(2).locator('.panel.warn').count()) === 0);
  await card(2).locator('button', { hasText: 'Approve' }).click();
  await card(2).locator('.pill.approved').waitFor();
  ok('client: all approved message', (await page.locator('#summary').innerText()) === 'All scripts are approved. Thank you!');
  ap = await waitHooks('script_approved', 6);
  ok('webhook: approval of version 2', ap.length === 6 && ap[5].script.number === 2 && ap[5].script.version === 2);
  await admin.goto(links.Jane.admin);
  const e3 = box('A day on the job');
  await e3.locator('summary', { hasText: 'Zmień scenariusz' }).click();
  await e3.locator('input[name=title]').fill('A day on the job');
  await e3.locator('input[name=number]').fill('4');
  await e3.locator('.ampcp-script-form #submit').click();
  ok('admin: plain edit keeps the decision', (await notice()) === 'Scenariusz zapisany.' && (await box('A day on the job').locator('h3').innerText()).startsWith('4. A day on the job') && (await box('A day on the job').locator('h3').innerText()).includes('Zaakceptowany'));
  admin.on('dialog', d => d.accept());
  const e4 = box('A day on the job');
  await e4.locator('summary', { hasText: 'Zmień scenariusz' }).click();
  await e4.locator('button', { hasText: 'Cofnij decyzję klienta' }).click();
  ok('admin: reopen puts the script back to waiting', (await notice()).startsWith('Decyzja cofnięta') && (await box('A day on the job').locator('h3').innerText()).includes('Czeka na klienta'));
  const e5 = box('Added after the page was opened');
  await e5.locator('summary', { hasText: 'Zmień scenariusz' }).click();
  await e5.locator('button', { hasText: 'Usuń scenariusz' }).click();
  ok('admin: delete removes the script', (await notice()) === 'Scenariusz usunięty.' && (await box('Added after the page was opened').count()) === 0 && (await api('GET', '/scripts?client_ref=CRM-7')).json.scripts.length === 5);

  // nonce i uprawnienia
  const anon = await browser.newContext();
  let res = await anon.request.post(B + '/wp-admin/admin-post.php', { form: { action: 'ampcp_add_scripts', client_id: '1', pasted: 'Injected\nBody' }, maxRedirects: 0 });
  ok('admin handlers: logged-out request does nothing', (await api('GET', '/scripts?client_ref=CRM-7')).json.scripts.length === 5, String(res.status()));
  res = await actx.request.post(B + '/wp-admin/admin-post.php', { form: { action: 'ampcp_add_scripts', client_id: '1', pasted: 'Injected\nBody', _wpnonce: 'bad' }, maxRedirects: 0 });
  ok('admin handlers: bad nonce rejected', res.status() === 403 && (await api('GET', '/scripts?client_ref=CRM-7')).json.scripts.length === 5, String(res.status()));
  res = await actx.request.post(B + '/wp-admin/admin-post.php', { form: { action: 'ampcp_script_state', script_id: String(jane[1].id), do: 'delete', _wpnonce: 'bad' }, maxRedirects: 0 });
  ok('admin handlers: delete with bad nonce rejected', res.status() === 403 && (await api('GET', '/scripts?client_ref=CRM-7')).json.scripts.length === 5);

  // nowy klucz
  await admin.goto(B + '/wp-admin/admin.php?page=ampcp-settings');
  await admin.locator('button', { hasText: 'Wygeneruj nowy klucz' }).click();
  ok('settings: new key generated', (await notice()).startsWith('Nowy klucz wygenerowany'));
  const newKey = await admin.locator('tr:has-text("Klucz (X-AMPCP-Key)") input').inputValue();
  ok('api: old key stops working, new one works', newKey !== KEY && newKey.length === 48 && (await api('GET', '/scripts?client_ref=CRM-7')).status === 401 && (await call('GET', '/scripts?client_ref=CRM-7', null, { 'X-AMPCP-Key': newKey })).status === 200);
  const log = await admin.locator('.wrap').innerText();
  ok('settings: event log lists script events', log.includes('script_approved') && log.includes('script_feedback'));

  ok('no JS errors on client pages', errs.length === 0, errs.join(' | '));
  await browser.close();
})().catch(e => { console.log('FAIL crashed :: ' + e.stack); process.exitCode = 1; });
