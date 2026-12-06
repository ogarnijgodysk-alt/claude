// Screenshots of a page on a phone (iPhone 13) and on a desktop (1366x800), plus a check for
// horizontal scrolling. Usage: node shot.js <url> <folder>
// Blocks Meta, Clarity and Google so the check sends no events to the pixel and does not skew statistics.
const { chromium, devices } = require('playwright');
(async () => {
  const [url, dir] = process.argv.slice(2);
  const b = await chromium.launch();
  for (const [name, opts] of [['telefon', devices['iPhone 13']], ['komputer', { viewport: { width: 1366, height: 800 } }]]) {
    const c = await b.newContext(opts);
    const p = await c.newPage();
    await p.route(/facebook|clarity\.ms|google-analytics|googletagmanager|doubleclick/, r => r.abort());
    const res = await p.goto(url, { waitUntil: 'load', timeout: 90000 });
    await p.waitForTimeout(1500);
    const info = await p.evaluate(() => ({
      title: document.title,
      h1: (document.querySelector('h1') || {}).textContent || '',
      overflowX: document.documentElement.scrollWidth - innerWidth,
      brokenImages: [...document.images].filter(i => i.complete && i.naturalWidth === 0).length,
    }));
    console.log(name, res && res.status(), JSON.stringify(info));
    await p.screenshot({ path: `${dir}/${name}.png` });
    await p.screenshot({ path: `${dir}/${name}-cala.png`, fullPage: true });
    await c.close();
  }
  await b.close();
  console.log('Zrzuty:', dir);
})();
