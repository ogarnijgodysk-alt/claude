// Testy przeglądarkowe Team Panelu na lokalnym WordPressie (widok iPhone'a 13). Wszystkie dane są zmyślone.
// Uruchomienie: patrz tests/README.md.
const { chromium, devices, request } = require('playwright');
const fs = require('fs');

const BASE = process.env.BASE || 'http://localhost:8089';
const SHOTS = process.env.SHOTS || '';
let pass = 0, fail = 0;
function ok(cond, name) { if (cond) { pass++; } else { fail++; console.log('  NIE PRZESZŁO: ' + name); } }
function eq(got, want, name) { ok(JSON.stringify(got) === JSON.stringify(want), `${name} (jest: ${JSON.stringify(got)}, ma być: ${JSON.stringify(want)})`); }
// Czas polski w marcu 2031 to UTC+1.
const pl = (s) => Math.floor(Date.parse(s.replace(' ', 'T') + ':00+01:00') / 1000);

const HEAD = ['Data zakupu', 'Imię', 'Nazwisko', 'Telefon', 'Email', 'Branża', 'Strefa czasowa', 'Filmy / mies.', 'Posty / mies.', 'Rundy poprawek', 'Publikacja', 'Uwagi niestandardowe', 'Potwierdzone przez Michała', 'Etap', 'Etap od', 'Na kogo czeka', 'Konto HeyGen', 'Folder klienta', 'Brief', 'Następny krok', 'Termin', 'Strona klienta'];
const row = (o) => HEAD.map((h) => o[h] || '');
const JAN = { 'Data zakupu': '2031-03-01', 'Imię': 'Jan', 'Nazwisko': 'Testowy', 'Telefon': '+15550100001', 'Email': 'jan@example.com', 'Branża': 'Real Estate', 'Strefa czasowa': 'EST', 'Filmy / mies.': '4', 'Etap': '11. Kontrola próbek', 'Etap od': '2031-03-13', 'Na kogo czeka': 'Marek', 'Konto HeyGen': 'Konto A', 'Folder klienta': 'https://drive.example.com/folders/jan', 'Brief': 'https://docs.example.com/brief-jan', 'Następny krok': 'Zatwierdź próbki', 'Termin': '2031-03-14', 'Strona klienta': 'https://example.com/client/abc/videos/' };
const ANNA = { 'Data zakupu': '2031-03-02', 'Imię': 'Anna', 'Nazwisko': 'Przykładowa', 'Telefon': '+15550100002', 'Branża': 'Roofing', 'Filmy / mies.': '8', 'Etap': '13. Scenariusze', 'Etap od': '2031-03-10', 'Na kogo czeka': 'Claude (klient: odpowiedź na powitanie)', 'Brief': 'brak brief.md; transkrypcja: https://docs.example.com/transkrypcja-anna' };
const PIOTR = { 'Imię': 'Piotr', 'Nazwisko': 'Zmyślony', 'Telefon': '+15550100003', 'Etap': '5. Nagranie i zdjęcia', 'Etap od': '2031-03-05', 'Na kogo czeka': 'klient', 'Następny krok': 'Nagranie od klienta', 'Uwagi niestandardowe': '<script>window.__xss=1</script><b>pogrubienie</b>' };
const EWA = { 'Imię': 'Ewa', 'Nazwisko': 'Fikcyjna', 'Telefon': '+15550100004', 'Etap': '9. Zgoda', 'Etap od': '2031-03-12', 'Na kogo czeka': 'klient' };
const OLGA = { 'Imię': 'Olga', 'Nazwisko': 'Wymyślona', 'Email': 'olga@example.com', 'Etap': '17', 'Na kogo czeka': 'Claude', 'Następny krok': 'Render paczki' };
const FHEAD = ['Klient', 'Miesiąc', 'Nr', 'Tytuł', 'Status scenariusza', 'Status filmu', 'Wysłany', 'Zaakceptowany', 'Opublikowany', 'Link', 'Uwagi'];
const FILMS = [FHEAD,
  ['Jan Testowy', '2031-03', '1', 'Pilot: trzy błędy przy sprzedaży', 'zaakceptowany', 'wysłany', '2031-03-12', '', '', 'https://example.com/film1', 'czeka na klienta'],
  ['Jan Testowy', '2031-03', '2', 'Jak wycenić dom', 'zaakceptowany', 'w produkcji'],
  ['+1 555 010 0002', '2031-03', '1', 'Dach po zimie', 'wysłany', ''],
  ['Ktoś Spoza Listy', '2031-03', '1', 'Film bez klienta', '', ''],
];
const payload = (clients, films) => ({ spreadsheetId: 'test', valueRanges: [{ range: 'Klienci!A1:Z1000', majorDimension: 'ROWS', values: [HEAD, ...clients.map(row)] }].concat(films ? [{ range: "'Filmy'!A1:Z2000", values: films }] : []) });

(async () => {
  const api = await request.newContext({ baseURL: BASE });
  const post = (path, data, headers = {}) => api.post('/wp-json/' + path, { data, headers });
  let secret = (await (await post('amptp-test/v1/reset', {})).json()).secret;
  const setNow = (s) => post('amptp-test/v1/now', { ts: pl(s) });
  const state = async () => (await api.get('/wp-json/amptp-test/v1/state')).json();
  const sync = (body, s = secret) => post('amptp/v1/sync', body, { 'X-AMPTP-Secret': s });
  const outbox = async () => (await api.get('/wp-json/amptp/v1/outbox', { headers: { 'X-AMPTP-Secret': secret } })).json();
  await setNow('2031-03-14 08:00');

  console.log('1. Sekret i walidacja synchronizacji');
  eq((await post('amptp/v1/sync', payload([JAN]))).status(), 401, 'bez sekretu: 401');
  eq((await sync(payload([JAN]), 'zly-sekret')).status(), 401, 'zły sekret: 401');
  eq((await api.get('/wp-json/amptp/v1/outbox')).status(), 401, 'outbox bez sekretu: 401');
  eq((await api.get('/wp-json/amptp/v1/ping')).status(), 401, 'ping bez sekretu: 401');
  eq((await api.post('/wp-json/amptp/v1/sync', { data: 'to nie json', headers: { 'X-AMPTP-Secret': secret, 'Content-Type': 'application/json' } })).status(), 400, 'zły JSON: 400');
  eq((await sync({ valueRanges: [{ range: 'Filmy!A1:Z', values: FILMS }] })).status(), 422, 'brak zakładki Klienci: 422');
  eq((await sync({ valueRanges: [{ range: 'Klienci!A1:Z', values: [['Imię', 'Nazwisko'], ['Jan', 'Testowy']] }] })).status(), 422, 'brak kolumny Etap: 422');
  eq((await state()).clients.length, 0, 'odrzucone ładunki nic nie zapisały');

  console.log('2. Pierwsza synchronizacja');
  let r = await sync(payload([JAN, ANNA, PIOTR, EWA, OLGA], FILMS));
  eq(r.status(), 200, 'synchronizacja: 200');
  let j = await r.json();
  eq([j.clients, j.films, j.new_clients, j.stage_changes, j.queued], [5, 4, 5, 0, 0], 'liczniki pierwszej synchronizacji');
  let st = await state();
  eq(st.history.map((h) => [h.name, +h.stage_no, h.entered_on, h.source]), [['Jan Testowy', 11, '2031-03-13', 'arkusz'], ['Anna Przykładowa', 13, '2031-03-10', 'arkusz'], ['Piotr Zmyślony', 5, '2031-03-05', 'arkusz'], ['Ewa Fikcyjna', 9, '2031-03-12', 'arkusz'], ['Olga Wymyślona', 17, '2031-03-14', 'panel']], 'historia: wejście w etap przy pierwszym zobaczeniu');
  eq(st.clients.map((c) => c.who), ['Marek', 'Claude', 'klient', 'klient', 'Claude'], 'na kogo czeka');
  j = await (await sync(payload([JAN, ANNA, PIOTR, EWA, OLGA], FILMS))).json();
  eq([j.clients, j.films, j.new_clients, j.stage_changes], [5, 4, 0, 0], 'powtórna synchronizacja nic nie dubluje');
  eq((await state()).history.length, 5, 'historia bez duplikatów');
  j = await (await api.get('/wp-json/amptp/v1/ping', { headers: { 'X-AMPTP-Secret': secret } })).json();
  ok(j.ok && j.version && j.last_sync && j.chat_set === false, 'ping z sekretem');

  console.log('3. Dostęp');
  const browser = await chromium.launch();
  const mobile = { ...devices['iPhone 13'], baseURL: BASE };
  const login = async (user, pass_) => {
    const ctx = await browser.newContext(mobile);
    const page = await ctx.newPage();
    await page.goto('/wp-login.php');
    await page.fill('#user_login', user);
    await page.fill('#user_pass', pass_);
    await page.click('#wp-submit');
    await page.waitForLoadState('domcontentloaded');
    return { ctx, page };
  };
  const anon = await browser.newContext(mobile);
  const ap = await anon.newPage();
  await ap.goto('/wp-admin/admin.php?page=amptp');
  ok(ap.url().includes('wp-login.php'), 'niezalogowany trafia na logowanie');
  await anon.close();
  const mi = await login('michal', 'michalpass123');
  let resp = await mi.page.goto('/wp-admin/admin.php?page=amptp');
  ok(resp.status() === 403 && !(await mi.page.content()).includes('Jan Testowy'), 'konto bez uprawnienia: odmowa i brak danych');
  await mi.page.goto('/wp-admin/');
  eq(await mi.page.locator('#toplevel_page_amptp').count(), 0, 'konto bez uprawnienia: brak pozycji w menu');

  const ad = await login('admin', 'adminpass123');
  const page = ad.page;
  let dialogs = 0;
  page.on('dialog', (d) => { dialogs++; d.accept(); });
  const noOverflow = async (name) => ok(await page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1), 'bez przewijania w poziomie: ' + name);
  const shot = async (name) => { if (SHOTS) { await page.screenshot({ path: `${SHOTS}/${name}.png`, fullPage: true }); } };

  console.log('4. Dziś do zrobienia');
  await page.goto('/wp-admin/admin.php?page=amptp');
  ok((await page.locator('[data-amptp="sync-note"]').innerText()).includes('klienci: 5, filmy: 4'), 'notka o synchronizacji');
  const groups = await page.locator('.amptp > section.amptp-group').evaluateAll((els) => els.map((e) => e.dataset.amptpPerson));
  eq(groups, ['Marek', 'Michał', 'Claude', 'klient'], 'grupy na dziś i zaległe');
  const cards = (person) => page.locator(`.amptp > section[data-amptp-person="${person}"] .amptp-task`).allInnerTexts();
  let c = await cards('Marek');
  ok(c.length === 1 && c[0].includes('Jan Testowy') && c[0].includes('Zatwierdź próbki') && c[0].includes('dziś') && c[0].includes('11. Kontrola próbek'), 'zadanie Marka na dziś');
  c = await cards('Claude');
  ok(c.length === 3 && c[0].includes('Anna Przykładowa') && c[0].includes('zaległe 2 dni') && c[1].includes('Przypomnienie do klienta (2 dni') && c[2].includes('Olga Wymyślona') && c[2].includes('bez terminu'), 'zadania Claude: zaległe, przypomnienie, sprawa bez terminu');
  c = await cards('Michał');
  ok(c.length === 1 && c[0].includes('Piotr Zmyślony') && c[0].includes('Zadzwoń do klienta (9 dni'), 'telefon Michała do milczącego klienta');
  ok((await page.locator('[data-amptp="bucket-later"]').innerText()).includes('Później (1)'), 'zadania późniejsze policzone');
  await page.locator('[data-amptp="bucket-later"] summary').click();
  ok((await page.locator('[data-amptp="bucket-later"]').innerText()).includes('Ewa Fikcyjna'), 'zadanie późniejsze widoczne po rozwinięciu');
  await noOverflow('dziś');
  await shot('1-dzis');

  console.log('5. Lista klientów');
  await page.click('.amptp-tab:has-text("Klienci")');
  await page.waitForSelector('.amptp-client');
  const names = await page.locator('.amptp-client .amptp-name').allInnerTexts();
  eq(names, ['Anna Przykładowa', 'Piotr Zmyślony', 'Jan Testowy', 'Ewa Fikcyjna', 'Olga Wymyślona'], 'kolejność: po terminie, zagrożone, w terminie, bez terminu');
  const card = async (name) => (await page.locator('.amptp-client', { hasText: name }).innerText()).replace(/\s+/g, ' ');
  let t = await card('Anna Przykładowa');
  ok(t.includes('po terminie · 2 dni') && t.includes('13. Scenariusze') && t.includes('OD 10.03.2031') && t.includes('4 dni · limit 2 dni') && t.includes('Claude') && t.includes('12.03.2031 (z limitu etapu)'), 'karta na liście: Anna (po terminie): ' + t);
  ok(!t.includes('do ustalenia'), 'limit z PROCES.md bez dopisku');
  t = await card('Jan Testowy');
  ok(t.includes('zagrożone') && t.includes('limit 1 dzień (do ustalenia)') && t.includes('Marek') && t.includes('Zatwierdź próbki') && t.includes('TERMIN 14.03.2031'), 'karta na liście: Jan (zagrożone, limit do ustalenia): ' + t);
  t = await card('Ewa Fikcyjna');
  ok(t.includes('w terminie') && t.includes('Doprowadzić do: Klient kliknął link ze zgodą') && t.includes('klient'), 'karta na liście: Ewa (w terminie, krok domyślny)');
  t = await card('Olga Wymyślona');
  ok(t.includes('brak terminu') && t.includes('17. Paczka filmów') && t.includes('brak daty'), 'karta na liście: Olga (etap podany samym numerem, bez dat)');
  await noOverflow('klienci');
  await shot('2-klienci');

  console.log('6. Karta klienta');
  await page.locator('.amptp-client', { hasText: 'Jan Testowy' }).click();
  await page.waitForSelector('.amptp-timeline');
  ok((await page.locator('[data-amptp="client-name"]').innerText()).includes('Jan Testowy'), 'nagłówek karty');
  eq(await page.locator('.amptp-timeline li').count(), 21, 'oś ma 21 etapów');
  eq([await page.locator('.amptp-timeline li.is-done').count(), await page.locator('.amptp-timeline li.is-current').count(), await page.locator('.amptp-timeline li.is-todo').count()], [10, 1, 10], 'etapy: zrobione, bieżący, przed nami');
  ok((await page.locator('.amptp-timeline li.is-current').innerText()).includes('od 13.03.2031'), 'bieżący etap z datą wejścia');
  const links = await page.locator('.amptp-links a').evaluateAll((els) => els.map((e) => [e.textContent, e.href]));
  eq(links, [['Folder klienta', 'https://drive.example.com/folders/jan'], ['Brief', 'https://docs.example.com/brief-jan'], ['Strona klienta', 'https://example.com/client/abc/videos/']], 'linki z karty');
  eq(await page.locator('.amptp-film').count(), 2, 'filmy klienta');
  t = (await page.locator('.amptp-film').first().innerText()).replace(/\s+/g, ' ');
  ok(t.includes('Film 1 – Pilot: trzy błędy przy sprzedaży') && t.includes('zaakceptowany') && t.includes('wysłany') && t.includes('2031-03-12'), 'dane filmu');
  t = await page.locator('.amptp-data').innerText();
  ok(t.includes('jan@example.com') && t.includes('Konto A') && t.toLowerCase().includes('filmy / mies.'), 'dane z karty');
  await noOverflow('karta');
  await shot('3-karta');
  await page.goto('/wp-admin/admin.php?page=amptp&tab=clients');
  await page.locator('.amptp-client', { hasText: 'Anna Przykładowa' }).click();
  await page.waitForSelector('.amptp-timeline');
  eq(await page.locator('.amptp-film').count(), 1, 'film przypisany po numerze telefonu');
  eq(await page.locator('.amptp-links a').evaluateAll((els) => els.map((e) => e.href)), ['https://docs.example.com/transkrypcja-anna'], 'link wyłuskany z opisu w kolumnie Brief');
  ok((await page.locator('.amptp-summary').innerText()).includes('Claude (klient: odpowiedź na powitanie)'), 'pełny opis „na kogo czeka”');
  await page.goto('/wp-admin/admin.php?page=amptp&tab=clients');
  await page.locator('.amptp-client', { hasText: 'Piotr Zmyślony' }).click();
  await page.waitForSelector('.amptp-timeline');
  ok((await page.locator('.amptp-data').innerText()).includes('<script>window.__xss=1</script><b>pogrubienie</b>'), 'treść z arkusza pokazana jako tekst');
  ok(dialogs === 0 && !(await page.evaluate(() => window.__xss)) && (await page.locator('.amptp-data b').count()) === 0, 'kod z arkusza nie wykonuje się');
  await page.goto('/wp-admin/admin.php?page=amptp&tab=client&id=99999');
  ok((await page.locator('.amptp-empty').innerText()).includes('Nie ma takiego klienta'), 'nieistniejący klient');

  console.log('7. Zmiana etapu, usunięcie klienta');
  await setNow('2031-03-15 09:00');
  const JAN2 = { ...JAN, 'Etap': '12. Wybór klona', 'Etap od': '2031-03-14', 'Na kogo czeka': 'klient', 'Następny krok': '', 'Termin': '' };
  const ANNA2 = { ...ANNA, 'Etap': '14. Akceptacja scenariuszy', 'Na kogo czeka': 'klient' };
  const EWA2 = { ...EWA, 'Na kogo czeka': 'Marek: przełącz konto HeyGen' };
  j = await (await sync(payload([JAN2, ANNA2, EWA2, OLGA], FILMS))).json();
  eq([j.clients, j.new_clients, j.stage_changes, j.queued], [4, 0, 2, 0], 'liczniki po zmianach (brak rozmowy Telegrama: nic w kolejce)');
  st = await state();
  eq(st.history.slice(5).map((h) => [h.name, +h.stage_no, h.entered_on, h.source]), [['Jan Testowy', 12, '2031-03-14', 'arkusz'], ['Anna Przykładowa', 14, '2031-03-15', 'panel']], 'historia: data z arkusza albo dzień zauważenia');
  eq(st.clients.filter((x) => +x.active === 0).map((x) => x.name), ['Piotr Zmyślony'], 'klient usunięty z arkusza jest nieaktywny');
  eq(st.outbox.length, 0, 'bez identyfikatora rozmowy kolejka pusta');
  await page.goto('/wp-admin/admin.php?page=amptp&tab=clients');
  ok(!(await page.locator('.amptp-list').innerText()).includes('Piotr'), 'usunięty klient znika z listy');
  await page.locator('.amptp-client', { hasText: 'Jan Testowy' }).click();
  await page.waitForSelector('.amptp-timeline');
  ok((await page.locator('.amptp-timeline li[data-amptp-stage="11"]').innerText()).includes('od 13.03.2031') && (await page.locator('.amptp-timeline li[data-amptp-stage="12"]').innerText()).includes('od 14.03.2031'), 'oś pokazuje daty obu etapów');
  eq(await page.locator('.amptp-history li').count(), 2, 'historia zmian etapu na karcie');
  const piotrId = st.clients.find((x) => x.name === 'Piotr Zmyślony').id;
  await page.goto('/wp-admin/admin.php?page=amptp&tab=client&id=' + piotrId);
  ok((await page.locator('.amptp').innerText()).includes('nie ma już w zakładce'), 'karta usuniętego klienta z ostrzeżeniem');
  // Synchronizacja bez zakładki Filmy nie kasuje filmów.
  j = await (await sync(payload([JAN2, ANNA2, EWA2, OLGA]))).json();
  await page.goto('/wp-admin/admin.php?page=amptp&tab=client&id=' + st.clients.find((x) => x.name === 'Jan Testowy').id);
  eq(await page.locator('.amptp-film').count(), 2, 'brak zakładki Filmy w ładunku nie kasuje filmów');

  console.log('8. Ustawienia');
  await page.goto('/wp-admin/admin.php?page=amptp&tab=settings');
  ok((await page.inputValue('input[name="amptp_secret_view"]')) === secret, 'sekret widoczny w ustawieniach');
  await page.fill('input[name="limit[14]"]', '0');
  await page.check('input[name="agreed[11]"]');
  await page.fill('input[name="amptp_tg_chat"]', 'abc');
  await page.click('button[name="amptp_save"]');
  await page.waitForSelector('[data-amptp="saved"]');
  eq(await page.inputValue('input[name="amptp_tg_chat"]'), '', 'zły identyfikator rozmowy odrzucony');
  eq(await page.inputValue('input[name="limit[14]"]'), '0', 'limit zapisany');
  ok(await page.isChecked('input[name="agreed[11]"]') && !(await page.isChecked('input[name="agreed[2]"]')), '„ustalone” zapisane dla etapu 11, etap 2 nadal do ustalenia');
  await page.goto('/wp-admin/admin.php?page=amptp&tab=clients');
  ok((await card('Anna Przykładowa')).includes('bez limitu'), 'limit 0: bez limitu');
  await noOverflow('ustawienia');
  await page.goto('/wp-admin/admin.php?page=amptp&tab=settings');
  await noOverflow('ustawienia');
  await shot('4-ustawienia');
  await page.check('label.amptp-check:has-text("Michał Testowy") input');
  await page.click('button[name="amptp_save"]');
  await page.waitForSelector('[data-amptp="saved"]');
  resp = await mi.page.goto('/wp-admin/admin.php?page=amptp');
  ok(resp.status() === 200 && (await mi.page.locator('.amptp').innerText()).includes('Dziś do zrobienia'), 'po nadaniu dostępu Michał widzi panel');
  eq(await mi.page.locator('.amptp-tab').allInnerTexts(), ['Dziś', 'Klienci'], 'Michał nie widzi zakładki Ustawienia');
  await mi.page.goto('/wp-admin/admin.php?page=amptp&tab=settings');
  ok(!(await mi.page.content()).includes(secret), 'Michał nie zobaczy sekretu');
  resp = await mi.ctx.request.post(BASE + '/wp-admin/admin-post.php', { form: { action: 'amptp_save_settings', amptp_tg_chat: '123456' } });
  eq(resp.status(), 403, 'zapis ustawień bez uprawnień: 403');
  resp = await ad.ctx.request.post(BASE + '/wp-admin/admin-post.php', { form: { action: 'amptp_save_settings', amptp_tg_chat: '123456' } });
  ok(resp.status() === 403 && (await (await api.get('/wp-json/amptp/v1/ping', { headers: { 'X-AMPTP-Secret': secret } })).json()).chat_set === false, 'zapis bez nonce odrzucony');
  await page.goto('/wp-admin/admin.php?page=amptp&tab=settings');
  await page.click('button[name="amptp_new_secret"]');
  await page.waitForSelector('[data-amptp="saved"]');
  const secret2 = await page.inputValue('input[name="amptp_secret_view"]');
  ok(secret2 && secret2 !== secret && secret2.length >= 32, 'nowy sekret wygenerowany');
  eq((await sync(payload([JAN2, ANNA2, EWA2, OLGA]))).status(), 401, 'stary sekret przestaje działać');
  secret = secret2;
  eq((await sync(payload([JAN2, ANNA2, EWA2, OLGA]))).status(), 200, 'nowy sekret działa');
  ok(!(await page.isChecked('label.amptp-check:has-text("Michał Testowy") input')) === false, 'dostęp Michała przetrwał zmianę sekretu');

  console.log('9. Telegram: kolejka wiadomości');
  let o = await outbox();
  eq([o.chat_set, o.count], [false, 0], 'bez identyfikatora rozmowy: nic do wysłania');
  eq((await state()).outbox.length, 0, 'bez identyfikatora rozmowy: nic nie przygotowano');
  await page.fill('input[name="amptp_tg_chat"]', '700000001');
  await page.click('button[name="amptp_save"]');
  await page.waitForSelector('[data-amptp="saved"]');
  await setNow('2031-03-16 06:30');
  const OLGA2 = { ...OLGA, 'Na kogo czeka': 'Marek', 'Etap od': '2031-03-15' };
  j = await (await sync(payload([JAN2, ANNA2, EWA2, OLGA2]))).json();
  eq(j.queued, 1, 'zmiana „na kogo czeka” na Marka trafia do kolejki');
  o = await outbox();
  eq(o.count, 0, 'przed godziną zestawienia: cisza');
  await setNow('2031-03-16 07:05');
  o = await outbox();
  eq(o.messages.map((m) => m.kind), ['wait', 'digest'], 'rano: powiadomienie i zestawienie');
  ok(o.messages.every((m) => m.chat_id === '700000001'), 'każda wiadomość ma identyfikator rozmowy z ustawień');
  ok(o.messages[0].text.includes('Czeka na Marka: Olga Wymyślona') && o.messages[0].text.includes('17. Paczka filmów'), 'treść powiadomienia');
  const dg = o.messages[1].text;
  ok(dg.startsWith('📋 Dziś do zrobienia – 16.03.2031') && dg.includes('MAREK') && dg.includes('Ewa Fikcyjna') && dg.includes('Olga Wymyślona') && dg.includes('Panel: '), 'treść zestawienia: ' + dg);
  eq((await outbox()).count, 0, 'drugi odbiór: nic');
  j = await (await sync(payload([JAN2, ANNA2, EWA2, OLGA2]))).json();
  eq(j.queued, 0, 'ten sam stan nie powtarza powiadomienia');
  await setNow('2031-03-16 12:00');
  const JAN3 = { ...JAN2, 'Na kogo czeka': 'Claude', 'Następny krok': 'Wyślij próbki głosu', 'Termin': '2031-03-16 13:00' };
  await sync(payload([JAN3, ANNA2, EWA2, OLGA2]));
  eq((await outbox()).count, 0, 'zestawienie raz dziennie, termin jeszcze nie minął');
  await setNow('2031-03-16 13:01');
  o = await outbox();
  ok(o.count === 1 && o.messages[0].kind === 'late' && o.messages[0].text.includes('Termin minął: Jan Testowy') && o.messages[0].text.includes('16.03.2031 13:00'), 'termin z godziną minął: powiadomienie od razu');
  eq((await outbox()).count, 0, 'termin zgłoszony tylko raz');
  await setNow('2031-03-16 22:30');
  const ANNA3 = { ...ANNA2, 'Na kogo czeka': 'Marek' };
  await sync(payload([JAN3, ANNA3, EWA2, OLGA2]));
  eq((await outbox()).count, 0, 'wieczorem cisza');
  await setNow('2031-03-17 07:00');
  o = await outbox();
  eq(o.messages.map((m) => m.kind), ['wait', 'digest'], 'następny ranek: zaległe powiadomienie i nowe zestawienie, bez dubli o terminach');
  ok(o.messages[1].text.includes('⚠️ Jan Testowy – Wyślij próbki głosu'), 'zaległość w zestawieniu');

  console.log('10. Stare dane');
  await setNow('2031-03-17 12:00');
  await page.goto('/wp-admin/admin.php?page=amptp');
  ok((await page.locator('[data-amptp="sync-note"]').innerText()).includes('ponad 3 godziny temu'), 'ostrzeżenie o starych danych');

  await browser.close();
  console.log(`e2e: ${pass} z ${pass + fail} asercji`);
  process.exit(fail ? 1 : 0);
})().catch((e) => { console.error(e); process.exit(2); });
