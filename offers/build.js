// Builds the client-ready PDF offers from offers/src/*.html.
// Usage: node offers/build.js
const { chromium } = require('playwright');
const path = require('path');

const docs = [
  { src: 'millions-meditating.html', out: 'SoftAIConnect - Proposal - Millions Meditating Alliance.pdf' },
  { src: 'global-angels.html', out: 'SoftAIConnect - Proposal - Global Angels.pdf' },
];

(async () => {
  const browser = await chromium.launch();
  for (const d of docs) {
    const page = await browser.newPage();
    await page.goto('file://' + path.join(__dirname, 'src', d.src));
    await page.evaluate(() => document.fonts.ready);
    await page.pdf({ path: path.join(__dirname, d.out), preferCSSPageSize: true, printBackground: true });
    await page.close();
    console.log('built', d.out);
  }
  await browser.close();
})();
