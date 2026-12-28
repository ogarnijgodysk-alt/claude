const { chromium, devices } = require('playwright');
const fs = require('fs'), http = require('http'), { execSync } = require('child_process');
const S = process.env.S, links = JSON.parse(fs.readFileSync(S + '/links.json'));
const get = (u) => new Promise(r => http.get(u, res => { let b = ''; res.on('data', c => b += c).on('end', () => r(b)); }));
const php = (code) => execSync(`php -r '$_SERVER["HTTP_HOST"]="localhost:8088"; require "${S}/wp/site/wp-load.php"; ${code}' 2>/dev/null`).toString();
const api = (path, body) => fetch('http://localhost:8088/wp-json/ampcp/v1/' + path, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body) }).then(async r => ({ status: r.status, ...(await r.json()) }));
const scr = (b) => fetch('http://127.0.0.1:8099/script', { method: 'POST', body: JSON.stringify(b) }).then(r => r.json());
const tok = (u) => u.split('/client/')[1].split('/')[0];
const ok = (name, cond, extra) => { console.log((cond ? 'PASS ' : 'FAIL ') + name + (extra ? ' :: ' + extra : '')); if (!cond) process.exitCode = 1; };
const hooksFor = async (ev) => JSON.parse(await get('http://127.0.0.1:8099/ctl/hooks')).filter(x => x.event === ev).map(x => JSON.parse(x.body));
(async () => {
  const browser = await chromium.launch();
  /* ---- panel: opinie, materiały, nowa wersja ---- */
  const actx = await browser.newContext({ viewport: { width: 1280, height: 900 }, storageState: S + '/admin-state.json' });
  const admin = await actx.newPage();
  await admin.goto(links.Jane.admin);
  const body = await admin.locator('.wrap').innerText();
  ok('admin shows feedback: decision, timed notes, pilot answers', body.includes('Prośba o zmiany') && body.includes('0:07') && body.includes('Styl (tempo, napisy, muzyka): do zmiany') && body.includes('Akceptacja (zgoda na publikację)'));
  ok('admin shows uploads with note + drive links', body.includes('big-clip.mp4') && body.includes('głosówka') && body.includes('New listing at 12 Oak St.') && body.includes('komplet') && (await admin.locator('.ampcp-files a').first().getAttribute('href')).startsWith('https://drive.google.com/file/d/'));
  await admin.screenshot({ path: S + '/shots/admin-client-after.png', fullPage: true });
  await admin.goto('http://localhost:8088/wp-admin/admin.php?page=ampcp');
  ok('client list shows status counts', (await admin.locator('tbody tr').filter({ hasText: 'Jane Doe' }).innerText()).includes('Uwagi klienta: 1'));
  await admin.screenshot({ path: S + '/shots/admin-list.png', fullPage: true });
  // nowa wersja filmu pilotażowego
  await admin.goto(links.Jane.admin);
  const box = admin.locator('.ampcp-video:has(h3:text("Why I became a realtor"))');
  await box.locator('summary').click();
  await box.locator('input[name=new_version]').check();
  await box.locator('.ampcp-video-form #submit').click();
  ok('new version saved', (await admin.locator('.notice p').first().innerText()).startsWith('Nowa wersja filmu zapisana'));

  const ctx = await browser.newContext({ ...devices['iPhone 13'] });
  const page = await ctx.newPage();
  await page.route('https://drive.google.com/**', r => r.fulfill({ status: 200, contentType: 'text/html', body: 'x' }));
  let broken = false;
  await page.route('https://script.google.com/macros/s/TEST/exec', async r => {
    if (broken) return r.abort('connectionfailed');
    const res = await fetch('http://127.0.0.1:8099/script', { method: 'POST', body: r.request().postData() });
    await r.fulfill({ status: 200, contentType: 'application/json', body: await res.text() });
  });
  await page.goto(links.Jane.videos);
  const first = page.locator('.card').first();
  ok('client sees updated version waiting again', (await first.locator('h2').innerText()) === 'Why I became a realtor' && (await first.locator('.tags').innerText()).includes('Updated version') && (await first.locator('.actions').count()) === 1);
  await first.getByRole('group', { name: 'Does it look and sound like you?' }).getByRole('button', { name: 'Yes', exact: true }).click();
  await first.getByRole('group', { name: 'Is this what you would say to your clients?' }).getByRole('button', { name: 'Yes', exact: true }).click();
  await first.getByRole('group', { name: /The style/ }).getByRole('button', { name: 'Love it' }).click();
  await first.getByRole('button', { name: 'Approve' }).click();
  await first.getByRole('button', { name: 'Yes, approve for publishing' }).click();
  await page.locator('.card:has(h2:text("Why I became")) .pill.approved').waitFor();
  const ap = (await hooksFor('video.approved')).filter(x => x.video.title === 'Why I became a realtor').pop();
  ok('approval of v2 webhook', ap && ap.video.version === 2 && ap.feedback.pilot_answers.style === 'love');
  // cofnięcie decyzji
  await admin.goto(links.Jane.admin);
  admin.on('dialog', d => d.accept());
  const box2 = admin.locator('.ampcp-video:has(h3:text("3 mistakes"))');
  await box2.locator('summary').click();
  await box2.locator('button[value=reopen]').click();
  ok('reopen decision', (await admin.locator('.notice p').first().innerText()).startsWith('Decyzja cofnięta'));
  await page.reload();
  ok('reopened video is reviewable again', (await page.locator('.card:has(h2:text("3 mistakes")) .actions').count()) === 1);

  /* ---- wysyłka: brak połączenia i ponowienie ---- */
  await page.goto(links.Jane.footage);
  await page.locator('input[type=file]').setInputFiles([S + '/media/photo1.jpg']);
  broken = true;
  await page.locator('#app > .btn.primary').click();
  await page.getByRole('button', { name: 'Try again' }).waitFor({ timeout: 120000 });
  ok('failed upload: clear message, nothing lost', (await page.locator('.error').innerText()).includes('didn’t go through') && (await page.locator('.f-sub.bad').innerText()).startsWith('Not sent'));
  await page.screenshot({ path: S + '/shots/footage-5-failed.png', fullPage: true });
  broken = false;
  await page.getByRole('button', { name: 'Try again' }).click();
  await page.getByText('Got it, thank you!').waitFor({ timeout: 60000 });
  const mat = (await hooksFor('materials.uploaded')).pop();
  ok('retry succeeded: one file, one event', mat.upload.file_count === 1 && mat.upload.complete === true && mat.upload.files[0].name.endsWith('photo1.jpg'));

  /* ---- przerwana paczka: zamyka się sama, potem dochodzi spóźniony plik ---- */
  const J = tok(links.Jane.videos);
  const buf = fs.readFileSync(S + '/media/photo1.jpg');
  let t = await api('upload/tickets', { token: J, files: [{ name: 'a.jpg', size: buf.length }, { name: 'b.jpg', size: buf.length }], note: 'half done' });
  const put = async (tk) => { const st = await scr({ action: 'start', ticket: tk }); const c = await scr({ action: 'chunk', ticket: tk, session: st.session, offset: 0, data: buf.toString('base64') }); return { ...c, folderUrl: st.folderUrl }; };
  let c = await put(t.tickets[0].ticket);
  let f = await api('upload/file', { token: J, batch: t.batch, ticket: t.tickets[0].ticket, file_id: c.fileId, receipt: c.receipt, folder_url: c.folderUrl });
  ok('file confirmed with real receipt', f.ok === true && f.count === 1);
  f = await api('upload/file', { token: J, batch: t.batch, ticket: t.tickets[1].ticket, file_id: c.fileId, receipt: c.receipt });
  ok('receipt is bound to its own ticket', f.status === 400);
  php(`global $wpdb; $wpdb->query("UPDATE ".ampcp_table("uploads")." SET updated_at = \\"2020-01-01 00:00:00\\" WHERE batch = \\"${t.batch}\\""); ampcp_sweep_batches();`);
  let m = (await hooksFor('materials.uploaded')).filter(x => x.upload.batch_id === t.batch);
  ok('abandoned batch reported as incomplete', m.length === 1 && m[0].upload.complete === false && m[0].upload.file_count === 1 && m[0].upload.note === 'half done');
  c = await put(t.tickets[1].ticket);
  f = await api('upload/file', { token: J, batch: t.batch, ticket: t.tickets[1].ticket, file_id: c.fileId, receipt: c.receipt });
  await api('upload/finish', { token: J, batch: t.batch });
  m = (await hooksFor('materials.uploaded')).filter(x => x.upload.batch_id === t.batch);
  ok('late file reopens batch; second event is complete with both files', m.length === 2 && m[1].upload.complete === true && m[1].upload.file_count === 2);
  f = await api('upload/finish', { token: J, batch: t.batch });
  ok('finished batch is closed', f.status === 404);

  /* ---- webhook: ponawianie ---- */
  await get('http://127.0.0.1:8099/ctl/hookfail/1');
  t = await api('upload/tickets', { token: J, note: 'retry me' });
  await api('upload/finish', { token: J, batch: t.batch });
  let st = php(`global $wpdb; echo json_encode($wpdb->get_row("SELECT status, attempts, last_error, next_try FROM ".ampcp_table("events")." ORDER BY id DESC LIMIT 1"));`);
  ok('failed webhook is kept pending with error', /"status":"pending","attempts":"?1"?,"last_error":"HTTP 500"/.test(st), st);
  php(`global $wpdb; $wpdb->query("UPDATE ".ampcp_table("events")." SET next_try = \\"2020-01-01 00:00:00\\" WHERE status = \\"pending\\""); ampcp_retry_events(); `);
  st = php(`global $wpdb; echo json_encode($wpdb->get_row("SELECT status, attempts FROM ".ampcp_table("events")." ORDER BY id DESC LIMIT 1"));`);
  ok('retry delivers it', /"status":"sent","attempts":"?2"?/.test(st) && (await hooksFor('materials.uploaded')).pop().upload.note === 'retry me', st);
  // pusty adres webhooka = nic nie wysyła, zdarzenie zostaje w dzienniku
  php(`update_option("ampcp_webhook_url", "");`);
  const before = JSON.parse(await get('http://127.0.0.1:8099/ctl/hooks')).length;
  t = await api('upload/tickets', { token: J, note: 'no hook' }); await api('upload/finish', { token: J, batch: t.batch });
  st = php(`global $wpdb; echo $wpdb->get_var("SELECT status FROM ".ampcp_table("events")." ORDER BY id DESC LIMIT 1");`);
  ok('empty webhook url: nothing sent, event logged as off', st === 'off' && JSON.parse(await get('http://127.0.0.1:8099/ctl/hooks')).length === before);
  php(`update_option("ampcp_webhook_url", "https://hook.test/abc");`);
  await admin.goto('http://localhost:8088/wp-admin/admin.php?page=ampcp-settings');
  await admin.locator('tbody tr').filter({ hasText: 'niewysłane' }).locator('button[value=resend]').click();
  ok('manual resend from the log', (await admin.locator('.notice p').first().innerText()) === 'Zdarzenie wysłane.');
  await admin.screenshot({ path: S + '/shots/admin-settings-log.png', fullPage: true });

  /* ---- panel: uprawnienia i nonce ---- */
  const anon = await browser.newContext();
  let r = await anon.request.post('http://localhost:8088/wp-admin/admin-post.php', { form: { action: 'ampcp_save_client', first_name: 'Hacker' }, maxRedirects: 0 });
  ok('anonymous admin action does nothing', r.status() !== 200 || !(await r.text()).includes('Klient dodany'), String(r.status()));
  r = await actx.request.post('http://localhost:8088/wp-admin/admin-post.php', { form: { action: 'ampcp_save_client', first_name: 'NoNonce', _wpnonce: 'bad' } });
  ok('logged-in without valid nonce is refused', r.status() === 403);
  ok('no client created by either', php(`global $wpdb; echo $wpdb->get_var("SELECT COUNT(*) FROM ".ampcp_table("clients"));`) === '2');
  r = await anon.request.get('http://localhost:8088/wp-admin/admin.php?page=ampcp', { maxRedirects: 0 });
  ok('admin page requires login', r.status() === 302);

  /* ---- nowe linki i wyłączenie klienta ---- */
  await admin.goto(links.Bob.admin);
  await admin.locator('button[value=token]').click();
  const nv = await admin.locator('.ampcp-copy input').first().inputValue();
  ok('new token issued', nv !== links.Bob.videos && (await admin.locator('.notice p').first().innerText()).startsWith('Nowe linki'));
  r = await page.goto(links.Bob.videos); ok('old link dead after regeneration', r.status() === 404);
  r = await page.goto(nv); ok('new link works', r.status() === 200);
  ok('old token dead for API too', (await api('upload/tickets', { token: tok(links.Bob.videos), note: 'x' })).status === 403);
  await admin.locator('button[value=toggle]').click();
  r = await page.goto(nv); ok('disabled client: link dead', r.status() === 404);
  ok('disabled client: API dead', (await api('upload/tickets', { token: tok(nv), note: 'x' })).status === 403);
  await admin.locator('button[value=toggle]').click();
  r = await page.goto(nv); ok('re-enabled client: link works', r.status() === 200);
  // brak adresu skryptu
  php(`update_option("ampcp_script_url", "");`);
  await page.goto(links.Jane.footage);
  ok('no script url: friendly message, no form', (await page.locator('#app').innerText()).includes('Uploads aren’t available right now') && (await page.locator('.drop').count()) === 0);
  ok('no script url: API refuses tickets', (await api('upload/tickets', { token: J, note: 'x' })).status === 503);
  php(`update_option("ampcp_script_url", "https://script.google.com/macros/s/TEST/exec");`);
  // bez ładnych linków
  r = await page.goto('http://localhost:8088/?ampcp_page=videos&ampcp_key=' + J);
  ok('plain query-string link also works', r.status() === 200 && (await page.locator('h1').innerText()) === 'Your videos');
  await browser.close();
})().catch(e => { console.error('FAIL', e); process.exit(1); });
