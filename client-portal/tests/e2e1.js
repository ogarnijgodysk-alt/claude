const { chromium } = require('playwright');
const fs = require('fs');
const S = process.env.S, B = 'http://localhost:8088';
(async () => {
  const browser = await chromium.launch();
  const ctx = await browser.newContext({ viewport: { width: 1280, height: 900 } });
  const page = await ctx.newPage();
  const errs = []; page.on('pageerror', e => errs.push('PAGEERR ' + e.message)); page.on('console', m => { if (m.type() === 'error') errs.push('CONSOLE ' + m.text()); });
  await page.goto(B + '/wp-login.php');
  await page.fill('#user_login', 'admin'); await page.fill('#user_pass', 'adminpass123'); await page.click('#wp-submit');
  await page.waitForURL(/wp-admin/);
  // ustawienia
  await page.goto(B + '/wp-admin/admin.php?page=ampcp-settings');
  await page.fill('#ampcp-script', 'https://script.google.com/macros/s/TEST/exec');
  await page.fill('#ampcp-hook', 'https://hook.test/abc');
  await page.click('#submit');
  console.log('settings:', await page.locator('.notice p').first().innerText());
  await page.click('button[value="check_script"]');
  console.log('check:', await page.locator('.notice p').first().innerText());
  await page.click('button[value="test_webhook"]');
  console.log('test hook:', await page.locator('.notice p').first().innerText());
  console.log('code has secret:', !(await page.inputValue('#ampcp-code')).includes('__AMPCP_SECRET__'));
  await page.screenshot({ path: S + '/shots/admin-settings.png', fullPage: true });
  // klienci
  const links = {};
  for (const [first, last, ref] of [['Jane', 'Doe', 'CRM-7'], ['Bob', 'Smith', 'CRM-8']]) {
    await page.goto(B + '/wp-admin/admin.php?page=ampcp');
    await page.fill('#ampcp-first', first); await page.fill('#ampcp-last', last); await page.fill('#ampcp-ref', ref);
    await page.click('#submit');
    console.log('client:', await page.locator('.notice p').first().innerText());
    const vals = await page.locator('.ampcp-copy input').evaluateAll(els => els.map(e => e.value));
    links[first] = { videos: vals[0], footage: vals[1], admin: page.url().replace(/&ampcp_msg=\w+/, '') };
  }
  // pusty tytuł / brak źródła
  await page.goto(links.Jane.admin);
  const add = page.locator('.ampcp-box:has(h2:text("Dodaj film")) form');
  await add.locator('input[name=title]').fill('No source');
  await add.locator('#submit').click();
  console.log('no source:', await page.locator('.notice p').first().innerText());
  // film pilotażowy przez bibliotekę mediów
  await add.locator('.ampcp-pick').click();
  await page.locator('.media-modal:visible #menu-item-browse').click(); await page.locator('.media-modal:visible .attachment[aria-label="pilot"]').click();
  await page.locator('.media-modal:visible .media-button-select').click();
  console.log('picked:', await add.locator('.ampcp-att-name').innerText(), '| title:', await add.locator('input[name=title]').inputValue());
  await add.locator('input[name=title]').fill('Why I became a realtor');
  await add.locator('input[name=is_pilot]').check();
  await add.locator('#submit').click();
  console.log('video1:', await page.locator('.notice p').first().innerText());
  await add.locator('.ampcp-pick').click();
  await page.locator('.media-modal:visible #menu-item-browse').click(); await page.locator('.media-modal:visible .attachment[aria-label="second"]').click();
  await page.locator('.media-modal:visible .media-button-select').click();
  await add.locator('input[name=title]').fill('3 mistakes first-time buyers make');
  await add.locator('#submit').click();
  await add.locator('input[name=title]').fill('Market update (Drive)');
  await add.locator('input[name=source_url]').fill('https://drive.google.com/file/d/1AbCdEfGhIjKlMnOpQrStUvWxYz012345/view?usp=sharing');
  await add.locator('#submit').click();
  // http link odrzucony
  await add.locator('input[name=title]').fill('Bad link');
  await add.locator('input[name=source_url]').evaluate(e => { e.type = 'text'; e.value = 'javascript:alert(1)'; });
  await add.locator('#submit').click();
  console.log('bad link:', await page.locator('.notice p').first().innerText());
  // Bob dostaje jeden film
  await page.goto(links.Bob.admin);
  const addB = page.locator('.ampcp-box:has(h2:text("Dodaj film")) form');
  await addB.locator('input[name=title]').fill('Bob video');
  await addB.locator('input[name=source_url]').fill('https://drive.google.com/file/d/1ZZZZZZZZZZZZZZZZZZZZZZZZZZZZZZZZZ/view');
  await addB.locator('#submit').click();
  await page.goto(links.Jane.admin);
  await page.screenshot({ path: S + '/shots/admin-client.png', fullPage: true });
  fs.writeFileSync(S + '/links.json', JSON.stringify(links, null, 1));
  console.log(JSON.stringify(links));
  console.log('errors:', errs);
  await ctx.storageState({ path: S + '/admin-state.json' });
  await browser.close();
})().catch(e => { console.error('FAIL', e); process.exit(1); });
