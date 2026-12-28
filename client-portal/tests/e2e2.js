const { chromium, devices } = require('playwright');
const fs = require('fs'), crypto = require('crypto'), http = require('http');
const S = process.env.S, links = JSON.parse(fs.readFileSync(S + '/links.json'));
const get = (u) => new Promise(r => http.get(u, res => { let b = ''; res.on('data', c => b += c).on('end', () => r(b)); }));
const api = (path, body) => fetch('http://localhost:8088/wp-json/ampcp/v1/' + path, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body) }).then(async r => ({ status: r.status, ...(await r.json()) }));
const tok = (u) => u.split('/client/')[1].split('/')[0];
const ok = (name, cond, extra) => { console.log((cond ? 'PASS ' : 'FAIL ') + name + (extra ? ' :: ' + extra : '')); if (!cond) process.exitCode = 1; };
(async () => {
  const browser = await chromium.launch({ args: ['--use-fake-device-for-media-stream', '--use-fake-ui-for-media-stream', '--autoplay-policy=no-user-gesture-required'] });
  const ctx = await browser.newContext({ ...devices['iPhone 13'], permissions: ['microphone'] });
  const page = await ctx.newPage();
  const errs = []; page.on('pageerror', e => errs.push('PAGEERR ' + e.message));
  page.on('console', m => { if (m.type() === 'error' && !/drive\.google|ERR_TUNNEL|ERR_BLOCKED/.test(m.text() + m.location().url)) errs.push('CONSOLE ' + m.text() + ' ' + m.location().url); });
  await page.route('https://drive.google.com/**', r => r.fulfill({ status: 200, contentType: 'text/html', body: '<body style="background:#222;color:#fff">drive preview</body>' }));
  await page.route('https://script.google.com/macros/s/TEST/exec', async r => {
    const res = await fetch('http://127.0.0.1:8099/script', { method: 'POST', body: r.request().postData() });
    await r.fulfill({ status: 200, contentType: 'application/json', headers: { 'Access-Control-Allow-Origin': '*' }, body: await res.text() });
  });

  /* ---- nieważny link ---- */
  let r = await page.goto('http://localhost:8088/client/AAAAAAAAAAAAAAAAAAAAAAAAAAAA/videos/');
  ok('invalid token -> 404 page', r.status() === 404 && (await page.locator('h1').innerText()).includes('doesn’t work'));
  r = await page.goto(links.Jane.videos.replace('/videos/', '/admin/'));
  ok('unknown page under token is not served by plugin', r.status() === 404);

  /* ---- Your videos ---- */
  r = await page.goto(links.Jane.videos);
  const h = r.headers();
  ok('videos page 200 + headers', r.status() === 200 && h['referrer-policy'] === 'no-referrer' && /noindex/.test(h['x-robots-tag']) && /no-cache|no-store/.test(h['cache-control']), JSON.stringify([h['referrer-policy'], h['x-robots-tag'], h['cache-control']]));
  ok('greets by first name', (await page.locator('.lead').innerText()).startsWith('Hi Jane'));
  const titles = await page.locator('.card h2').allInnerTexts();
  ok('3 own videos, pilot first, none of Bob', titles.length === 3 && titles[0] === 'Why I became a realtor' && !titles.includes('Bob video'), titles.join(' | '));
  ok('summary', (await page.locator('#summary').innerText()) === '3 videos are waiting for your review.');
  ok('no horizontal scroll', await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth));
  const vid = page.locator('.card').first().locator('video');
  await vid.evaluate(v => new Promise(res => { if (v.readyState >= 1) res(); else v.addEventListener('loadedmetadata', res); }));
  ok('video metadata loads (duration)', Math.round(await vid.evaluate(v => v.duration)) === 12, String(await vid.evaluate(v => v.duration)));
  ok('video has playsinline + controls', await vid.evaluate(v => v.hasAttribute('playsinline') && v.controls));
  await page.screenshot({ path: S + '/shots/videos-1-top.png' });
  await page.screenshot({ path: S + '/shots/videos-1-full.png', fullPage: true });

  const pilot = page.locator('.card').first();
  ok('consent text next to Approve', (await pilot.locator('.consent').innerText()).includes('agree that this video can be published'));
  await pilot.getByRole('button', { name: 'Request changes' }).click();
  ok('pilot questions required', (await pilot.locator('.error').innerText()).includes('three quick questions'));
  await pilot.getByRole('group', { name: 'Does it look and sound like you?' }).getByRole('button', { name: 'Mostly' }).click();
  await pilot.getByRole('group', { name: 'Is this what you would say to your clients?' }).getByRole('button', { name: 'Yes', exact: true }).click();
  await pilot.getByRole('group', { name: /The style/ }).getByRole('button', { name: 'Change it' }).click();
  await pilot.locator('textarea').first().fill('Always mention Austin. Never say "folks".');
  await pilot.getByRole('button', { name: 'Request changes' }).click();
  await pilot.getByRole('button', { name: 'Send my notes' }).click();
  ok('empty change request blocked', (await pilot.locator('.error').innerText()) === 'Please tell us what to change.');
  await vid.evaluate(v => new Promise(res => { v.addEventListener('seeked', res, { once: true }); v.currentTime = 7.4; }));
  ok('timed note button follows playhead', (await pilot.locator('.btn.small').innerText()) === 'Add a note at 0:07', (await pilot.locator('.btn.small').innerText()) + ' ct=' + (await vid.evaluate(v => v.currentTime + ' seekable=' + (v.seekable.length ? v.seekable.end(0) : 'none'))));
  await pilot.locator('.btn.small').click();
  await pilot.locator('.tnotes textarea').fill('Caption has a typo: "realtro"');
  await vid.evaluate(v => new Promise(res => { v.addEventListener('seeked', res, { once: true }); v.currentTime = 2; }));
  await pilot.locator('.btn.small').click();
  await pilot.locator('.tnotes textarea').nth(1).fill('<b>Music</b> too loud here');
  await pilot.locator('textarea[id^=ch-]').fill('Please slow down the intro.\nSecond line.');
  await page.screenshot({ path: S + '/shots/videos-2-changes.png', fullPage: true });
  await pilot.getByRole('button', { name: 'Send my notes' }).click();
  await page.locator('.card[data-id] .pill.changes').waitFor();
  const changed = page.locator('.card:has(.pill.changes)');
  ok('changes status + own notes shown, html escaped', (await changed.locator('.panel').innerText()).includes('Music too loud here') && (await changed.locator('.panel b').count()) === 0 && (await changed.locator('.said li').count()) === 2);
  ok('summary updated', (await page.locator('#summary').innerText()) === '2 videos are waiting for your review.');

  // akceptacja drugiego filmu
  const second = page.locator('.card:has(h2:text("3 mistakes"))');
  await second.getByRole('button', { name: 'Approve' }).click();
  ok('approve confirm explains consent', (await second.locator('.panel.ok').innerText()).includes('agree that it can be published on your channels'));
  await page.screenshot({ path: S + '/shots/videos-3-approve.png', fullPage: true });
  await second.getByRole('button', { name: 'Yes, approve for publishing' }).click();
  await second.locator('.pill.approved').waitFor();
  ok('approved state', (await second.locator('.panel').innerText()).includes('cleared for publishing'));
  // Dysk: ramka podglądu, uwagi bez znacznika czasu
  const drv = page.locator('.card:has(h2:text("Market update"))');
  ok('drive video uses preview iframe', (await drv.locator('iframe').getAttribute('src')) === 'https://drive.google.com/file/d/1AbCdEfGhIjKlMnOpQrStUvWxYz012345/preview');
  await drv.getByRole('button', { name: 'Request changes' }).click();
  ok('drive: no timed-note button, hint instead', (await drv.locator('.btn.small').count()) === 0 && (await drv.locator('.panel .muted:visible').innerText()).includes('at 0:12'));
  await page.reload();
  const order = await page.locator('.card h2').allInnerTexts();
  ok('after reload: review first, then changes, then approved', order.join('|') === 'Market update (Drive)|Why I became a realtor|3 mistakes first-time buyers make', order.join('|'));
  ok('decisions persisted, no buttons on decided', (await page.locator('.card:has(.pill.approved) .actions').count()) === 0 && (await page.locator('.card:has(.pill.changes) .actions').count()) === 0);
  await page.screenshot({ path: S + '/shots/videos-4-after.png', fullPage: true });

  /* ---- webhooki ---- */
  let hooks = JSON.parse(await get('http://127.0.0.1:8099/ctl/hooks'));
  const whSecret = process.env.WH;
  const sigOk = hooks.every(x => x.sig === 'sha256=' + crypto.createHmac('sha256', whSecret).update(x.body).digest('hex'));
  hooks = hooks.filter(x => x.event !== 'test' && JSON.parse(x.body).client.videos_url === links.Jane.videos);
  ok('webhooks: changes + approved, signatures valid', hooks.map(x => x.event).join(',') === 'video.changes_requested,video.approved' && sigOk, hooks.map(x => x.event).join(','));
  const ch = JSON.parse(hooks[0].body), ap = JSON.parse(hooks[1].body);
  ok('changes payload', ch.client.ref === 'CRM-7' && ch.video.is_pilot === true && ch.feedback.timed_notes[0].time === '0:07' && ch.feedback.timed_notes[0].seconds === 7 && ch.feedback.pilot_answers.style === 'change' && ch.feedback.consent_to_publish === false && ch.feedback.comment.includes('Second line.'), JSON.stringify(ch.feedback));
  ok('approved payload', ap.feedback.consent_to_publish === true && ap.video.status === 'approved' && ap.feedback.pilot_answers === null && ap.client.videos_url === links.Jane.videos);
  fs.writeFileSync(S + '/hook-changes.json', JSON.stringify(ch, null, 2)); fs.writeFileSync(S + '/hook-approved.json', JSON.stringify(ap, null, 2));

  /* ---- bezpieczeństwo API ---- */
  const J = tok(links.Jane.videos), Bt = tok(links.Bob.videos);
  const cfgJ = await page.evaluate(() => window.AMPCP);
  const drvId = cfgJ.videos.find(v => v.kind === 'drive').id;
  let a = await api('feedback', { token: Bt, video_id: drvId, version: 1, decision: 'approved' });
  ok("Bob's token cannot approve Jane's video", a.status === 404 && a.code === 'no_video', JSON.stringify(a));
  a = await api('feedback', { token: 'x'.repeat(28), video_id: drvId, version: 1, decision: 'approved' });
  ok('bad token rejected', a.status === 403);
  a = await api('feedback', { token: J, video_id: drvId, version: 9, decision: 'approved' });
  ok('stale version rejected', a.status === 409);
  a = await api('feedback', { token: J, video_id: cfgJ.videos.find(v => v.status === 'approved').id, version: 1, decision: 'changes', comment: 'x' });
  ok('already decided video cannot be changed', a.status === 409);
  a = await api('feedback', { token: J, video_id: drvId, version: 1, decision: 'changes', comment: '   ' });
  ok('server requires a comment for changes', a.status === 400 && a.code === 'empty');
  const two = await Promise.all([1, 2].map(() => api('feedback', { token: J, video_id: drvId, version: 1, decision: 'approved' })));
  ok('double submit -> exactly one accepted', two.filter(x => x.ok).length === 1, two.map(x => x.status).join(','));
  await page.goto(links.Bob.videos);
  ok("Bob sees only Bob's video", (await page.locator('.card h2').allInnerTexts()).join('|') === 'Bob video');
  ok("Bob's page config holds no Jane data", !(await page.content()).includes('realtor') && !(await page.content()).includes(J));

  /* ---- Send us your footage ---- */
  await page.goto(links.Jane.footage);
  ok('footage page loads', (await page.locator('h1').innerText()) === 'Send us your footage');
  ok('rules mention children', (await page.locator('.rules').innerText()).includes('No children’s faces'));
  ok('send disabled when empty', await page.locator('.btn.primary').isDisabled());
  await page.screenshot({ path: S + '/shots/footage-1-empty.png', fullPage: true });
  await page.locator('input[type=file]').setInputFiles([S + '/media/photo1.jpg', S + '/media/kitchen after.jpg', S + '/media/big-clip.mp4', S + '/media/notes.txt']);
  ok('4 rows, txt flagged', (await page.locator('.files li').count()) === 4 && (await page.locator('.f-sub.bad').innerText()) === 'This file type is not supported');
  ok('send counts only valid files', (await page.locator('#app > .btn.primary').innerText()) === 'Send 3 files');
  await page.locator('#note').fill('New listing at 12 Oak St. Zażółć ✓ "quotes"');
  await page.getByRole('button', { name: 'Record a voice note' }).click();
  await page.waitForTimeout(2500);
  await page.getByRole('button', { name: 'Stop recording' }).click();
  await page.locator('.voice audio').waitFor();
  ok('voice note recorded', true);
  await page.screenshot({ path: S + '/shots/footage-2-selected.png', fullPage: true });
  await get('http://127.0.0.1:8099/ctl/failchunks/2'); // dwa kawałki padną: test wznawiania
  await page.locator('#app > .btn.primary').click();
  await page.locator('.total').waitFor();
  await page.waitForTimeout(600);
  await page.screenshot({ path: S + '/shots/footage-3-sending.png', fullPage: true });
  await page.getByText('Got it, thank you!').waitFor({ timeout: 120000 });
  ok('done screen', (await page.locator('.card.empty .muted').innerText()).startsWith('4 files and your note are with our team'), await page.locator('.card.empty .muted').innerText());
  await page.screenshot({ path: S + '/shots/footage-4-done.png', fullPage: true });

  const dir = S + '/drive/root/Client Uploads/Jane Doe/04_Materials';
  const got = fs.readdirSync(dir);
  const sha = (p) => crypto.createHash('sha256').update(fs.readFileSync(p)).digest('hex');
  const match = (src) => { const f = got.find(g => g.endsWith(' ' + src)); return f && sha(dir + '/' + f) === sha(S + '/media/' + src); };
  ok('files landed in Client Uploads/Jane Doe/04_Materials, byte-identical after resume', match('photo1.jpg') && match('kitchen after.jpg') && match('big-clip.mp4'), got.join(' | '));
  ok('voice note + note.txt on drive, txt not uploaded', got.some(g => /voice-note\.(weba|m4a|ogg)$/.test(g)) && got.some(g => g.endsWith(' note.txt')) && !got.some(g => g.includes('notes.txt')) && got.length === 5);
  ok('note text utf-8 intact', fs.readFileSync(dir + '/' + got.find(g => g.endsWith(' note.txt')), 'utf8') === 'New listing at 12 Oak St. Zażółć ✓ "quotes"');
  hooks = JSON.parse(await get('http://127.0.0.1:8099/ctl/hooks'));
  const mat = hooks.filter(x => x.event === 'materials.uploaded').map(x => JSON.parse(x.body)).filter(x => x.client.videos_url === links.Jane.videos);
  ok('one materials.uploaded webhook', mat.length === 1 && mat[0].upload.complete === true && mat[0].upload.file_count === 4 && mat[0].upload.has_voice_note === true && mat[0].upload.note.includes('Zażółć') && mat[0].upload.folder_path === 'Client Uploads/Jane Doe/04_Materials' && mat[0].upload.files.every(f => f.drive_url && f.kind) && /^https:\/\/drive\.google\.com\/drive\/folders\//.test(mat[0].upload.folder_url), JSON.stringify(mat[0] && mat[0].upload).slice(0, 400));
  if (mat[0]) fs.writeFileSync(S + '/hook-materials.json', JSON.stringify(mat[0], null, 2));

  // sama notka, bez plików
  await page.getByRole('button', { name: 'Send more' }).click();
  await page.locator('#note').fill('Just a note this time.');
  ok('note-only button', (await page.locator('#app > .btn.primary').innerText()) === 'Send my note');
  await page.locator('#app > .btn.primary').click();
  await page.getByText('Got it, thank you!').waitFor({ timeout: 30000 });
  ok('note-only done text', (await page.locator('.card.empty .muted').innerText()).startsWith('Your note is with our team'), await page.locator('.card.empty .muted').innerText());

  /* ---- bezpieczeństwo wysyłki ---- */
  a = await api('upload/tickets', { token: J, files: [{ name: 'evil.php', size: 10 }, { name: 'x.exe', size: 10 }, { name: 'ok.jpg', size: 0 }, { name: 'huge.mp4', size: 5e12 }, { name: '../../etc/passwd.jpg', size: 100 }, { name: 'shell.php.jpg', size: 100 }] });
  ok('server rejects bad types/sizes, strips path', a.tickets.slice(0, 4).every(t => t.error) && a.tickets[4].name.endsWith(' passwd.jpg') && !a.tickets[4].name.includes('/') && a.tickets[5].mime === 'image/jpeg', JSON.stringify(a.tickets.map(t => t.error || t.name)));
  const tk = a.tickets[4].ticket;
  const scr = (b) => fetch('http://127.0.0.1:8099/script', { method: 'POST', body: JSON.stringify(b) }).then(r => r.json());
  let s1 = await scr({ action: 'start', ticket: tk.slice(0, -1) + (tk.slice(-1) === 'a' ? 'b' : 'a') });
  ok('script rejects tampered ticket', s1.ok === false && s1.error === 'bad ticket');
  const forged = Buffer.from(JSON.stringify({ f: 'Bob Smith', n: 'x.jpg', m: 'image/jpeg', s: 10, k: 'file', e: 9999999999 })).toString('base64url') + '.' + tk.split('.')[1];
  s1 = await scr({ action: 'start', ticket: forged });
  ok('script rejects ticket re-pointed to another folder', s1.ok === false);
  s1 = await scr({ action: 'start', folder: 'Anyone', fileName: 'a.mp4', mimeType: 'video/mp4', size: 5 });
  ok('script rejects upload without ticket', s1.ok === false);
  s1 = await scr({ action: 'chunk', ticket: tk, session: 'https://evil.example/x', offset: 0, data: 'AAAA' });
  ok('script rejects foreign session url', s1.ok === false && s1.error === 'bad session');
  let f1 = await api('upload/file', { token: J, batch: a.batch, ticket: tk, file_id: 'file_999_abcdefghij', receipt: 'deadbeef' });
  ok('WP rejects forged receipt', f1.status === 400 && f1.code === 'bad_receipt');
  const bobT = await api('upload/tickets', { token: Bt, files: [{ name: 'b.jpg', size: 100 }] });
  f1 = await api('upload/file', { token: Bt, batch: a.batch, ticket: bobT.tickets[0].ticket, file_id: 'file_999_abcdefghij', receipt: 'x' });
  ok("Bob cannot write into Jane's batch", f1.status === 404);
  f1 = await api('upload/finish', { token: Bt, batch: a.batch });
  ok("Bob cannot finish Jane's batch", f1.status === 404);
  a = await api('upload/tickets', { token: J, files: Array.from({ length: 40 }, (_, i) => ({ name: i + '.jpg', size: 5 })) });
  ok('too many files rejected', a.status === 400 && a.code === 'too_many');
  console.log('errors:', errs);
  await browser.close();
})().catch(e => { console.error('FAIL', e); process.exit(1); });
