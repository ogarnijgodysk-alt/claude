// Odporność stron klienta (od 0.3.3): jeden ukośnik w adresie API, automatyczne ponowienie po 2 s,
// zrozumiały komunikat zamiast surowej odpowiedzi serwera, przycisk zostaje aktywny. Uruchamiać po e2e7. Dane zmyślone.
const { chromium, devices } = require('playwright');
const S = process.env.S, KEY = process.env.KEY, B = 'http://localhost:8088';
const ok = (name, cond, extra) => { console.log((cond ? 'PASS ' : 'FAIL ') + name + (extra ? ' :: ' + extra : '')); if (!cond) process.exitCode = 1; };
const api = async (method, path, body) => { const r = await fetch(B + '/wp-json/ampcp/v1' + path, { method, headers: { 'Content-Type': 'application/json', 'X-AMPCP-Key': KEY }, body: body ? JSON.stringify(body) : undefined }); return r.json(); };
const FRIENDLY = 'We couldn’t save that. Please try again in a minute.';
const NO_ROUTE = { status: 404, contentType: 'application/json', body: JSON.stringify({ code: 'rest_no_route', message: 'No route was found matching the URL and request method.', data: { status: 404 } }) };

(async () => {
  const c = await api('POST', '/clients', { client_ref: 'CRM-40', first_name: 'Alex', last_name: 'Reed', folder: 'Alex Reed' });
  await api('POST', '/scripts', { client_ref: 'CRM-40', scripts: [1, 2, 3, 4, 5, 6, 7].map(n => ({ external_id: 'r-' + n, number: n, title: 'Retry script ' + n, body: 'Body ' + n + '.' })) });
  for (const n of [1, 2]) await api('POST', '/videos', { client_ref: 'CRM-40', title: 'Retry video ' + n, youtube_url: 'https://youtu.be/dQw4w9WgXcQ', external_id: 'rv-' + n });
  const status = async (n) => (await api('GET', '/scripts?client_ref=CRM-40')).scripts.find(s => s.number === n).status;

  const browser = await chromium.launch();
  const ctx = await browser.newContext({ ...devices['iPhone 13'] });
  const page = await ctx.newPage();
  const errs = []; page.on('pageerror', e => errs.push(e.message));
  const calls = [];
  let plan = [];   // kolejka zachowań dla kolejnych wywołań API: 'pass' | 'noroute' | 'html500' | 'abort' | 'lost'
  await page.route('**/wp-json/ampcp/v1/**', async (route) => {
    calls.push({ url: route.request().url(), t: Date.now() });
    const what = plan.length ? plan.shift() : 'pass';
    if (what === 'noroute') return route.fulfill(NO_ROUTE);
    if (what === 'html500') return route.fulfill({ status: 500, contentType: 'text/html', body: '<h1>Internal Server Error</h1><p>There has been a critical error on this website.</p>' });
    if (what === 'abort') return route.abort('internetdisconnected');
    if (what === 'lost') { await route.fetch(); return route.abort('connectionreset'); } // serwer zapisał, odpowiedź zginęła
    return route.continue();
  });
  await page.route('https://www.youtube-nocookie.com/**', r => r.fulfill({ status: 200, contentType: 'text/html', body: '<body>player</body>' }));
  const card = (n) => page.locator('.card.script', { has: page.locator('.num', { hasText: new RegExp('^Script ' + n + '$') }) });
  const approve = (n) => card(n).locator('button', { hasText: 'Approve' });
  const shown = async () => (await page.locator('body').innerText());

  await page.goto(c.scripts_url);
  ok('config: API base as WordPress gives it (ends with a slash)', (await page.evaluate(() => window.AMPCP.api)).endsWith('/ampcp/v1/'));

  // 1. zwykłe kliknięcie: jeden ukośnik, jedno wywołanie
  await approve(1).click();
  await card(1).locator('.pill.approved').waitFor();
  ok('scripts: address has single slashes', calls.length === 1 && calls[0].url === B + '/wp-json/ampcp/v1/script-feedback', calls.map(x => x.url).join());

  // 2. pierwsza próba: „No route…”, druga przechodzi sama po ~2 s
  calls.length = 0; plan = ['noroute'];
  await approve(2).click();
  await card(2).locator('.pill.approved').waitFor({ timeout: 8000 });
  ok('scripts: one automatic retry after about 2 seconds saves the approval', calls.length === 2 && calls[1].t - calls[0].t >= 1900 && calls[1].t - calls[0].t < 3500 && (await status(2)) === 'approved', String(calls[1] && calls[1].t - calls[0].t));
  ok('scripts: client never saw the raw server message', !(await shown()).includes('No route was found') && (await card(2).locator('.error').count()) === 0);

  // 3. obie próby nieudane: zrozumiały tekst, przycisk aktywny, nic nie zapisane
  calls.length = 0; plan = ['noroute', 'noroute'];
  await approve(3).click();
  await card(3).locator('.error:not([hidden])').waitFor({ timeout: 8000 });
  ok('scripts: after two failures a plain English message', (await card(3).locator('.error').innerText()) === FRIENDLY && !(await shown()).includes('No route was found') && !(await shown()).includes('rest_no_route'));
  ok('scripts: exactly two tries, nothing saved, buttons stay active', calls.length === 2 && (await status(3)) === 'review' && await approve(3).isEnabled() && await card(3).locator('button', { hasText: 'Request changes' }).isEnabled());
  await page.screenshot({ path: S + '/shots/retry-message.png' });
  await approve(3).click();
  await card(3).locator('.pill.approved').waitFor();
  ok('scripts: tapping again works once the server is back', (await status(3)) === 'approved');

  // 4. błąd 500 ze stroną HTML, potem brak sieci
  calls.length = 0; plan = ['html500', 'abort'];
  await approve(4).click();
  await card(4).locator('.error:not([hidden])').waitFor({ timeout: 8000 });
  ok('scripts: HTML error page and no network -> same plain message', (await card(4).locator('.error').innerText()) === FRIENDLY && !(await shown()).includes('critical error') && !(await shown()).includes('Failed to fetch') && calls.length === 2 && await approve(4).isEnabled());

  // 5. uwagi: po nieudanej wysyłce wpisany tekst zostaje
  await card(4).locator('button', { hasText: 'Request changes' }).click();
  await card(4).locator('textarea').fill('Keep my note.');
  plan = ['abort', 'html500'];
  await card(4).locator('button', { hasText: 'Send my notes' }).click();
  await card(4).locator('.error:not([hidden])').waitFor({ timeout: 8000 });
  ok('scripts: failed "Send my notes" keeps the typed note and the button', (await card(4).locator('textarea').inputValue()) === 'Keep my note.' && (await card(4).locator('.error').innerText()) === FRIENDLY && await card(4).locator('button', { hasText: 'Send my notes' }).isEnabled());
  await card(4).locator('button', { hasText: 'Send my notes' }).click();
  await card(4).locator('.pill.changes').waitFor();
  ok('scripts: note sent on the next tap', (await status(4)) === 'changes');

  // 6. serwer zapisał, ale odpowiedź zginęła: ponowienie nie robi drugiej decyzji, strona pokazuje stan z serwera
  calls.length = 0; plan = ['lost'];
  await approve(5).click();
  await card(5).locator('.pill.approved').waitFor({ timeout: 10000 });
  ok('scripts: lost reply -> page shows the saved approval, no error, no duplicate', (await status(5)) === 'approved' && (await card(5).locator('.error').count()) === 0 && !(await shown()).includes('was updated'));

  // 7. Approve all
  calls.length = 0; plan = ['noroute'];
  await page.locator('#approve-all button:visible').click();
  await page.locator('#approve-all button', { hasText: 'Yes, approve all 2' }).click();
  await page.locator('#summary.warn').waitFor({ timeout: 8000 });
  ok('approve all: retried automatically, single slash', calls.length === 2 && calls[0].url === B + '/wp-json/ampcp/v1/scripts-approve-all' && (await status(6)) === 'approved' && (await status(7)) === 'approved');

  /* ---- filmy ---- */
  await page.goto(c.videos_url);
  const v = (n) => page.locator('.card', { has: page.locator('h2', { hasText: 'Retry video ' + n }) });
  calls.length = 0; plan = ['noroute'];
  await v(1).getByRole('button', { name: 'Approve' }).click();
  await v(1).getByRole('button', { name: 'Yes, approve for publishing' }).click();
  await v(1).locator('.pill.approved').waitFor({ timeout: 8000 });
  ok('videos: automatic retry saves the approval; single slash', calls.length === 2 && calls[0].url === B + '/wp-json/ampcp/v1/feedback' && !(await shown()).includes('No route was found'));
  calls.length = 0; plan = ['noroute', 'html500'];
  await v(2).getByRole('button', { name: 'Approve' }).click();
  await v(2).getByRole('button', { name: 'Yes, approve for publishing' }).click();
  await v(2).locator('.error:not([hidden])').waitFor({ timeout: 8000 });
  ok('videos: two failures -> plain message, button active', (await v(2).locator('.error').innerText()) === FRIENDLY && !(await shown()).includes('No route was found') && await v(2).getByRole('button', { name: 'Yes, approve for publishing' }).isEnabled() && calls.length === 2);
  await v(2).getByRole('button', { name: 'Yes, approve for publishing' }).click();
  await v(2).locator('.pill.approved').waitFor();
  ok('videos: tapping again works', (await api('GET', '/videos?client_ref=CRM-40')).videos.every(x => x.status === 'approved'));

  /* ---- materiały ---- */
  await page.goto(c.footage_url);
  await page.locator('textarea').first().fill('Just a note for the retry test.');
  calls.length = 0; plan = ['noroute', 'noroute'];
  const send = page.locator('button', { hasText: /^Send/ }).first();
  await send.click();
  await page.locator('.error:not([hidden])').first().waitFor({ timeout: 8000 });
  ok('footage: two failures -> plain message, "Try again" active', (await page.locator('.error:not([hidden])').first().innerText()) === FRIENDLY && !(await shown()).includes('No route was found') && calls.length === 2 && calls[0].url === B + '/wp-json/ampcp/v1/upload/tickets' && await page.locator('button', { hasText: 'Try again' }).isEnabled(), calls.map(x => x.url).join());
  calls.length = 0; plan = ['abort'];
  await page.locator('button', { hasText: 'Try again' }).click();
  await page.locator('.error:not([hidden])').first().waitFor({ timeout: 8000 });
  ok('footage: starting a batch is not repeated blindly when the network drops', calls.length === 1 && (await page.locator('.error:not([hidden])').first().innerText()) === FRIENDLY);
  await page.locator('button', { hasText: 'Try again' }).click();
  await page.locator('.done-ico').waitFor({ timeout: 20000 });
  ok('footage: next try goes through; all addresses have single slashes', calls.every(x => !/\/\/(?!localhost)/.test(x.url.replace('http://', ''))), calls.map(x => x.url).join());
  ok('no JS errors on client pages', errs.length === 0, errs.join(' | '));
  await browser.close();
})().catch(e => { console.log('FAIL crashed :: ' + e.stack); process.exitCode = 1; });
