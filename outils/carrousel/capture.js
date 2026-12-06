// Capture des diapositives en PNG (appelé par outils/carrousel.py).
// Entrée (stdin) : [{html, png, w, h}, …]
const { chromium } = require('playwright');

(async () => {
  let input = '';
  for await (const c of process.stdin) input += c;
  const taches = JSON.parse(input);
  const browser = await chromium.launch();
  const page = await browser.newPage();
  for (const t of taches) {
    await page.setViewportSize({ width: t.w, height: t.h });
    await page.goto('file://' + t.html, { waitUntil: 'networkidle' });
    await page.evaluate(async () => {
      await document.fonts.ready;
      // Le texte réduit jusqu'à tenir dans la diapositive
      const main = document.querySelector('main');
      const root = document.documentElement;
      let k = 1;
      while (main.scrollHeight > main.clientHeight + 1 && k > 0.45) {
        k -= 0.03;
        root.style.setProperty('--k', k.toFixed(2));
      }
    });
    await page.screenshot({ path: t.png });
    process.stdout.write('.');
  }
  process.stdout.write('\n');
  await browser.close();
})().catch((e) => { console.error(e); process.exit(1); });
