// Maintenance task 22d (TESTS 4): a developer's "Special event triggers" table, laid out. Run by event_triggers.py,
// which installs the game, starts it (tap_targets.py's harness) and checks the result; CI has no browser, so this is a
// local check (CLAUDE.md, "No test may skip in CI").
//
// At 1440 x 900 and at 390 x 844, each account signs in through the home page's form, and each place is opened as its
// link opens it (the crawl header lets the address through the navigation check): the installer's administrator, who
// has the Developer and Manage modules flags, opens the forest, the village, the gardens and the inn; the dead crawl
// account, given both flags by the seed, opens the graveyard. In each, every row of the table under "Special event
// triggers:" is measured: the middle of its button, or of the first cell's text where the row has no button (an
// inactive secured event, named as turned off), and the middle of the text of each chance cell.
// node event-triggers.js BASE OUT.json [WIDTH]; with RZ_EVENT_SHOTS set, the forest's table at 1440 is saved there.
const { chromium } = require('playwright');
const fs = require('fs');
const [base, out] = process.argv.slice(2);
const SHOTS = process.env.RZ_EVENT_SHOTS || '';
const ADMIN = ['CrawlAdmin', 'Synthetic crawl admin password', '1'];
const DEAD = ['CrawlDead', 'Synthetic crawl player password', '3'];
const PLACES = [['forest', 'forest.php', ADMIN], ['village', 'village.php', ADMIN], ['gardens', 'gardens.php', ADMIN],
  ['inn', 'inn.php', ADMIN], ['graveyard', 'graveyard.php', DEAD]];
const MEASURE = () => {
  const round = (v) => Math.round(v * 10) / 10;
  const middle = (rects) => rects.length ? (Math.min(...rects.map((r) => r.top)) + Math.max(...rects.map((r) => r.bottom))) / 2 : null;
  // The middle of an element's text: its lines' boxes, as a reader sees the words.
  const textMiddle = (el) => { const range = document.createRange(); range.selectNodeContents(el);
    return middle([...range.getClientRects()].filter((r) => r.width > 0 && r.height > 0)); };
  const label = [...document.querySelectorAll('.rz-content')].map((c) => c.innerHTML.indexOf('Special event triggers:')).find((i) => i >= 0);
  const table = [...document.querySelectorAll('.rz-content table')].find((t) => t.querySelector('form[action*="eventhandler="], .rz-cell-note')
    && t.querySelector('tr.trhead') && /Raw Chance/.test(t.querySelector('tr.trhead').textContent));
  if (label === undefined || !table) return { rows: [], cls: null };
  const rows = [...table.querySelectorAll('tr')].filter((tr) => !tr.classList.contains('trhead')).map((tr) => {
    const cells = [...tr.querySelectorAll(':scope > td')];
    const button = cells[0].querySelector('button');
    const anchor = button ? (button.getBoundingClientRect().top + button.getBoundingClientRect().bottom) / 2 : textMiddle(cells[0]);
    const note = cells[0].querySelector('.rz-cell-note');
    const others = cells.slice(1).map(textMiddle);
    return { name: button ? button.textContent.trim() : cells[0].firstChild.textContent.trim(), button: !!button,
      note: note ? note.textContent.trim() : '', anchor: round(anchor), cells: others.map(round),
      offsets: others.map((m) => round(m - anchor)), row: round((tr.getBoundingClientRect().top + tr.getBoundingClientRect().bottom) / 2) };
  });
  return { rows, cls: table.className };
};
const signIn = async (page, account) => {
  await page.goto(base + 'home.php');
  await page.fill('input[name=name]', account[0]);
  await page.fill('input[name=password]', account[1]);
  await Promise.all([page.waitForNavigation(), page.press('input[name=password]', 'Enter')]);
};
(async () => {
  const browser = await chromium.launch();
  const result = {};
  for (const [width, height] of [[1440, 900], [390, 844]]) {
    result[width] = {};
    const phone = width === 390 ? { isMobile: true, hasTouch: true } : {};
    const contexts = new Map();
    for (const [place, script, account] of PLACES) {
      if (!contexts.has(account[0])) {
        const context = await browser.newContext({ viewport: { width, height }, deviceScaleFactor: SHOTS && width === 1440 ? 2 : 1, ...phone });
        const page = await context.newPage();
        await signIn(page, account);
        await context.setExtraHTTPHeaders({ 'X-Crawl-Acct': account[2] });
        contexts.set(account[0], { context, page });
      }
      const { page } = contexts.get(account[0]);
      try {
        const response = await page.goto(base + script, { waitUntil: 'load', timeout: 20000 });
        await page.evaluate(() => document.fonts.ready.then(() => true));
        const measured = await page.evaluate(MEASURE);
        result[width][place] = { url: page.url().replace(base, ''), status: response ? response.status() : 0, height, ...measured };
        if (SHOTS && width === 1440 && place === 'forest' && measured.rows.length) {
          const table = await page.$('.rz-content table.rz-grid:has(.rz-cell-note), .rz-content table.rz-grid:has(form[action*="eventhandler="])');
          await table.scrollIntoViewIfNeeded();
          await table.screenshot({ path: `${SHOTS}/forest-triggers-1440.png` });
          fs.writeFileSync(`${SHOTS}/forest-triggers-1440.html`, await table.evaluate((t) => t.outerHTML));
        }
      } catch (e) {
        result[width][place] = { url: script, error: String(e).slice(0, 200) };
      }
    }
    for (const { context } of contexts.values()) await context.close();
  }
  await browser.close();
  fs.writeFileSync(out, JSON.stringify(result));
})();
