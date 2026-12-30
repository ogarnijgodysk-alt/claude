// YouTube jako źródło filmu: panel, strona klienta na widoku telefonu, webhook. Odtwarzacz YouTube'a jest atrapą
// (strona podstawiona pod youtube-nocookie.com, która mówi tym samym protokołem wiadomości co prawdziwy).
const { chromium, devices } = require('playwright');
const fs = require('fs'), http = require('http');
const S = process.env.S, links = JSON.parse(fs.readFileSync(S + '/links.json'));
const get = (u) => new Promise(r => http.get(u, res => { let b = ''; res.on('data', c => b += c).on('end', () => r(b)); }));
const ok = (name, cond, extra) => { console.log((cond ? 'PASS ' : 'FAIL ') + name + (extra ? ' :: ' + extra : '')); if (!cond) process.exitCode = 1; };
const hooksFor = async (ev) => JSON.parse(await get('http://127.0.0.1:8099/ctl/hooks')).filter(x => x.event === ev).map(x => JSON.parse(x.body));
const FAKE = (silent) => `<body style="margin:0;background:#123;color:#fff;font:14px sans-serif">fake youtube<script>
  var t = 42.4, cmds = [];
  function tell() { parent.postMessage(JSON.stringify({ event: 'infoDelivery', id: 1, info: { currentTime: t, playerState: 1 } }), '*'); }
  window.addEventListener('message', function (e) {
    var d = JSON.parse(e.data); window.__origin = e.origin;
    if (${silent ? 'true' : 'false'}) return;
    if (d.event === 'listening') { parent.postMessage(JSON.stringify({ event: 'initialDelivery', id: 1, info: { currentTime: t } }), '*'); }
    if (d.event === 'command') { cmds.push(d.func); if (d.func === 'seekTo') t = d.args[0]; tell(); }
    window.__cmds = cmds;
  });
</script></body>`;
(async () => {
  const browser = await chromium.launch();
  const actx = await browser.newContext({ viewport: { width: 1280, height: 900 }, storageState: S + '/admin-state.json' });
  const admin = await actx.newPage();
  await admin.goto(links.Jane.admin);
  const add = admin.locator('.ampcp-box:has(h2:text("Dodaj film")) form');
  const addVideo = async (title, url, aspect) => {
    await add.locator('input[name=title]').fill(title);
    await add.locator('input[name=source_url]').fill(url);
    if (aspect) await add.locator('select[name=aspect]').selectOption(aspect);
    await add.locator('#submit').click();
    return admin.locator('.notice p').first().innerText();
  };
  ok('admin: field describes YouTube forms', (await add.innerText()).includes('youtube.com/shorts/'));
  for (const bad of ['https://www.youtube.com/@aimodelspartners', 'https://www.youtube.com/watch?v=tooShort', 'https://youtu.be/', 'https://www.youtube.com/playlist?list=PLabc']) {
    const m = await addVideo('Bad YT', bad);
    ok('admin rejects unrecognised YouTube link: ' + bad, m.startsWith('Nie rozpoznaję tego linku YouTube'), m);
  }
  ok('admin: watch link accepted', (await addVideo('YT horizontal', 'https://www.youtube.com/watch?v=dQw4w9WgXcQ&t=5s')).startsWith('Film dodany'));
  ok('admin: shorts link accepted', (await addVideo('YT short', 'https://youtube.com/shorts/a-B_c1D2e3F?feature=share')).startsWith('Film dodany'));
  ok('admin: youtu.be link + vertical accepted', (await addVideo('YT vertical watch', 'https://youtu.be/Zz9_yY8-xX7?si=abc', 'vertical')).startsWith('Film dodany'));
  ok('admin: embed link accepted', (await addVideo('YT embed', 'https://www.youtube.com/embed/Emb3dEmb3d0')).startsWith('Film dodany'));
  const txt = await admin.locator('.wrap').innerText();
  ok('admin tags source and format', txt.includes('YouTube · poziomy') && txt.includes('YouTube · pionowy'));
  ok('admin "Otwórz film" goes to YouTube', (await admin.locator('.ampcp-video:has(h3:text("YT short")) a').first().getAttribute('href')) === 'https://www.youtube.com/shorts/a-B_c1D2e3F');
  await admin.screenshot({ path: S + '/shots/admin-youtube.png', fullPage: true });

  /* ---- strona klienta ---- */
  const ctx = await browser.newContext({ ...devices['iPhone 13'] });
  const page = await ctx.newPage();
  const errs = []; page.on('pageerror', e => errs.push(e.message));
  const referers = [];
  let silent = false;
  await page.route('https://www.youtube-nocookie.com/**', r => { referers.push(r.request().headers().referer || ''); r.fulfill({ status: 200, contentType: 'text/html', body: FAKE(silent) }); });
  await page.route('https://drive.google.com/**', r => r.fulfill({ status: 200, contentType: 'text/html', body: 'x' }));
  await page.goto(links.Jane.videos);
  const card = (t) => page.locator('.card', { has: page.locator('h2', { hasText: new RegExp('^' + t + '$') }) });
  const h = card('YT horizontal'), s = card('YT short'), vw = card('YT vertical watch'), em = card('YT embed');
  const src = new URL(await h.locator('iframe').getAttribute('src'));
  ok('embed uses youtube-nocookie with id, playsinline, rel=0', src.origin === 'https://www.youtube-nocookie.com' && src.pathname === '/embed/dQw4w9WgXcQ' && src.searchParams.get('playsinline') === '1' && src.searchParams.get('rel') === '0' && src.searchParams.get('enablejsapi') === '1' && src.searchParams.get('origin') === 'http://localhost:8088', src.href);
  ok('other link forms resolve to their ids', (await s.locator('iframe').getAttribute('src')).includes('/embed/a-B_c1D2e3F?') && (await vw.locator('iframe').getAttribute('src')).includes('/embed/Zz9_yY8-xX7?') && (await em.locator('iframe').getAttribute('src')).includes('/embed/Emb3dEmb3d0?'));
  ok('iframe allows fullscreen, sends origin-only referrer', (await h.locator('iframe').getAttribute('referrerpolicy')) === 'strict-origin-when-cross-origin' && (await h.locator('iframe').getAttribute('allowfullscreen')) !== null);
  await em.scrollIntoViewIfNeeded(); await page.waitForTimeout(1500); // ramki ładują się leniwie
  for (const c of [h, s, vw, em]) await c.scrollIntoViewIfNeeded();
  await page.waitForTimeout(800);
  ok('Referer to YouTube is the bare origin (no client token)', referers.length >= 4 && referers.every(x => x === 'http://localhost:8088/'), JSON.stringify([...new Set(referers)]));
  const box = async (c) => c.locator('.player').boundingBox();
  const bh = await box(h), bs = await box(s), bv = await box(vw), vp = page.viewportSize();
  ok('horizontal player is 16:9 at full card width', Math.abs(bh.width / bh.height - 16 / 9) < 0.02 && bh.width > 300, JSON.stringify(bh));
  ok('Shorts player is 9:16 and fits the screen', Math.abs(bs.width / bs.height - 9 / 16) < 0.02 && bs.height <= vp.height * 0.71 && bs.height > 400, JSON.stringify(bs) + ' vp ' + vp.height);
  ok('watch link marked vertical is 9:16 too', Math.abs(bv.width / bv.height - 9 / 16) < 0.02);
  ok('no horizontal scroll', await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth));
  ok('fallback link says YouTube', (await s.locator('.open-link a').innerText()) === 'Open it on YouTube' && (await s.locator('.open-link a').getAttribute('href')) === 'https://www.youtube.com/shorts/a-B_c1D2e3F');
  ok('same Approve / Request changes + consent text as MP4', (await s.locator('.actions button').allInnerTexts()).join('|') === 'Approve|Request changes' && (await s.locator('.consent').innerText()).includes('can be published'));
  await s.scrollIntoViewIfNeeded();
  await page.screenshot({ path: S + '/shots/youtube-1-short.png' });
  await h.scrollIntoViewIfNeeded();
  await page.screenshot({ path: S + '/shots/youtube-2-horizontal.png' });

  // uwagi do momentu: czas z odtwarzacza YouTube'a
  await s.getByRole('button', { name: 'Request changes' }).click();
  await s.locator('.btn.small').waitFor({ state: 'visible' });
  ok('timed-note button shows player time', (await s.locator('.btn.small').innerText()) === 'Add a note at 0:42');
  await s.locator('.btn.small').click();
  await s.locator('.tnotes textarea').fill('Wrong price on screen');
  const yt = page.frames().find(f => f.url().includes('/embed/a-B_c1D2e3F'));
  await yt.waitForFunction(() => window.__cmds && window.__cmds.length, null, { timeout: 5000 }).catch(() => {}); // wiadomość do ramki dochodzi asynchronicznie
  const ytSeen = await yt.evaluate(() => [(window.__cmds || []).join(','), window.__origin]);
  ok('player got pause command; messages addressed to page origin', ytSeen[0] === 'pauseVideo' && ytSeen[1] === 'http://localhost:8088', ytSeen.join(' | '));
  await yt.evaluate(() => { t = 75; tell(); });
  await page.waitForFunction(() => [...document.querySelectorAll('.btn.small')].some(b => b.textContent === 'Add a note at 1:15'));
  await s.locator('.btn.small', { hasText: 'Add a note at 1:15' }).waitFor();
  await s.locator('.tnotes .time').click();
  await s.locator('.btn.small', { hasText: 'Add a note at 0:42' }).waitFor();
  ok('tapping the time chip seeks the YouTube player back', (await yt.evaluate(() => window.__cmds.join(','))) === 'pauseVideo,seekTo', await yt.evaluate(() => window.__cmds.join(',')));
  await s.locator('textarea[id^=ch-]').fill('Shorter ending please.');
  await s.getByRole('button', { name: 'Send my notes' }).click();
  await card('YT short').locator('.pill.changes').waitFor();
  ok('changes saved; decided card keeps the player', (await card('YT short').locator('iframe').count()) === 1 && (await card('YT short').locator('.said').innerText()).includes('0:42'));
  await h.getByRole('button', { name: 'Approve' }).click();
  ok('approve confirmation identical', (await h.locator('.panel.ok').innerText()).includes('agree that it can be published on your channels'));
  await h.getByRole('button', { name: 'Yes, approve for publishing' }).click();
  await card('YT horizontal').locator('.pill.approved').waitFor();
  const ch = (await hooksFor('video.changes_requested')).filter(x => x.video.title === 'YT short').pop();
  const ap = (await hooksFor('video.approved')).filter(x => x.video.title === 'YT horizontal').pop();
  ok('webhook changes: source youtube, id, url, timed note', ch && ch.video.source === 'youtube' && ch.video.youtube_id === 'a-B_c1D2e3F' && ch.video.url === 'https://www.youtube.com/shorts/a-B_c1D2e3F' && ch.feedback.timed_notes[0].time === '0:42' && ch.feedback.comment === 'Shorter ending please.', JSON.stringify(ch && ch.video));
  ok('webhook approved: source youtube, consent', ap && ap.video.source === 'youtube' && ap.video.youtube_id === 'dQw4w9WgXcQ' && ap.video.url === 'https://www.youtube.com/watch?v=dQw4w9WgXcQ' && ap.feedback.consent_to_publish === true, JSON.stringify(ap && ap.video));
  if (ch) fs.writeFileSync(S + '/hook-youtube.json', JSON.stringify(ch, null, 2));
  const older = (await hooksFor('video.approved')).concat(await hooksFor('video.changes_requested')).filter(x => !x.video.title.startsWith('YT'));
  ok('MP4 and Drive events carry source too', older.length > 0 && older.every(x => ['file', 'drive'].includes(x.video.source) && x.video.youtube_id === null), [...new Set(older.map(x => x.video.source))].join(','));

  // odtwarzacz, który nie podaje czasu: bez przycisku, z podpowiedzią
  silent = true;
  await page.reload();
  await card('YT vertical watch').getByRole('button', { name: 'Request changes' }).click();
  await page.waitForTimeout(2500);
  ok('silent player: no timed-note button, typed-time hint instead', !(await card('YT vertical watch').locator('.btn.small').isVisible()) && (await card('YT vertical watch').locator('.panel:not([hidden]) .muted:visible').innerText()).includes('at 0:12'));
  await card('YT vertical watch').locator('textarea[id^=ch-]').fill('At 0:10 the logo is cut off.');
  await card('YT vertical watch').getByRole('button', { name: 'Send my notes' }).click();
  await card('YT vertical watch').locator('.pill.changes').waitFor();
  ok('changes without timed notes still go through', true);
  // nowa wersja z innym linkiem
  await admin.goto(links.Jane.admin);
  const vbox = admin.locator('.ampcp-video:has(h3:text("YT short"))');
  await vbox.locator('summary').click();
  ok('edit form keeps link and format', (await vbox.locator('input[name=source_url]').inputValue()) === 'https://youtube.com/shorts/a-B_c1D2e3F?feature=share');
  await vbox.locator('input[name=source_url]').fill('https://www.youtube.com/watch?v=NewVers1on_');
  await vbox.locator('select[name=aspect]').selectOption('vertical');
  await vbox.locator('input[name=new_version]').check();
  await vbox.locator('.ampcp-video-form #submit').click();
  await page.reload();
  ok('new YouTube version shown for review, still vertical', (await card('YT short').locator('iframe').getAttribute('src')).includes('/embed/NewVers1on_?') && (await card('YT short').locator('.player.vertical').count()) === 1 && (await card('YT short').locator('.actions').count()) === 1);
  console.log('page errors:', errs);
  await browser.close();
})().catch(e => { console.error('FAIL', e); process.exit(1); });
