// Maintenance task 13 (TESTS 8): the staff shell at phone width with scripts off. Run by staff_shell.py, which installs
// the game, starts it (tap_targets.py's harness) and checks the result; CI has no browser, so this is a local check
// (CLAUDE.md, "No test may skip in CI").
//
// 1. Every staff page an administrator reaches by links from Staff home, at 390 x 844 with scripts off: the page is no
//    wider than the screen (the document's scroll width), it is in the shell, the Menu is closed with its summary a
//    44px tap target, and the navigation inside it is not shown.
// 2. The Menu with scripts off, by the real path (no crawl header): the village's Staff home link; on Staff home a tap
//    on Menu opens it and shows its entries; a tap on Settings opens the Settings page, its Menu closed again; there a
//    tap on Menu and on Back to the game reaches the village.
// 3. At 1440 x 900 with scripts off, Staff home shows its navigation with the Menu closed, the summary hidden.
// node staff-shell.js BASE OUT.json
const { chromium } = require('playwright');
const fs = require('fs');
const [base, out] = process.argv.slice(2);
const ADMIN = ['CrawlAdmin', 'Synthetic crawl admin password'];
// MAINT8A's inventory of scripts only staff can open, and a module's admin pages. The staff pages answer in staff/
// since maintenance task 164 (issue #102); the Loot Editor, an optional page the game does not ship, would stand in the game's folder.
const STAFF = /^(?:staff\/(?:superuser|user|viewpetition|moderate|bios|donators|untranslated|titleedit|creatures|taunt|masters|mounts|companions|weaponeditor|armoreditor|badword|modules|configuration|referers|stats|gamelog)|looteditor)\.php|^runmodule\.php\?(?=.*(?:admin=true|manage=true))/;
// Every link that changes something, and pages that are not a staff page's own view.
// (staff/mounts.php?op=xml is the mount list's owner lookup, an XML answer for its script, not a page.)
const SKIP = /op=(del|delete|save|saveban|delban|special|savemodule|lasthit|activate|deactivate|install|uninstall|mass|reinstall|webcron_|accountmail_|privacy_|gamelist_|maintenance_|confirm|keepalive|newsdelete|repair|close|mark|status|addbounty|cleanup|closebounty|grant|rebuild|setstat|block|unblock|xml)|logout|setnewday|fixnavs|\bsubop=|commentid|removecomment|massmod|translatortool/i;
const pageKey = (href) => {
  const [script, query = ''] = href.split('?');
  const params = new URLSearchParams(query); params.delete('c');
  const keep = ['op', 'act', 'manage', 'admin', 'module'];
  return script + '?' + [...params.keys()].sort().map(n => keep.includes(n) ? n + '=' + params.get(n) : n).join('&');
};
// What a page shows: its width, the shell's marks, the Menu's state and box, and whether its navigation shows.
const MEASURE = () => {
  // Shown: rendered, visible and with a size. checkVisibility() is false inside a closed details element, whose content
  // still has layout boxes.
  const box = (el) => { if (!el) return null; const r = el.getBoundingClientRect();
    return { w: Math.round(r.width * 10) / 10, h: Math.round(r.height * 10) / 10, shown: el.checkVisibility({ visibilityProperty: true }) && r.width > 0 && r.height > 0 }; };
  const menu = document.querySelector('details.rz-staffmenu');
  const entries = [...document.querySelectorAll('nav.rz-staffnav a.rz-navitem')];
  return { title: document.title, staff: document.body.classList.contains('rz-staff'), innerWidth: window.innerWidth,
    scrollWidth: document.documentElement.scrollWidth, open: menu ? menu.open : null, summary: box(document.querySelector('summary.rz-staffmenu-toggle')),
    entries: entries.length, entriesShown: entries.filter(a => box(a).shown).length,
    current: (document.querySelector('nav.rz-staffnav a[aria-current="page"] .rz-navlabel') || {}).textContent || null };
};
const signIn = async (page) => {
  await page.goto(base + 'home.php');
  await page.fill('input[name=name]', ADMIN[0]);
  await page.fill('input[name=password]', ADMIN[1]);
  // Enter in the password field submits the form as the button does (on a phone the game's tab bar can cover the button).
  await Promise.all([page.waitForNavigation(), page.press('input[name=password]', 'Enter')]);
};
// Follows a link as a tap on it does: its own address, the game's counter in it (on the village, a player page, the
// phone's tab bar can cover the link). A relative address resolves from the page's base element (the game's folder), as a
// browser does it: a staff page stands in staff/, whose own address would give the wrong place.
const follow = async (page, el) => page.goto(new URL(await el.getAttribute('href'), await page.evaluate(() => document.baseURI)).href);
const link = (page, prefix) => page.$(`a[href^="${prefix}"]`);
(async () => {
  const browser = await chromium.launch();
  const result = { pages: [], menu: [], desktop: null };
  const phone = { viewport: { width: 390, height: 844 }, deviceScaleFactor: 1, isMobile: true, hasTouch: true, javaScriptEnabled: false };

  // 1. Every staff page.
  let context = await browser.newContext(phone);
  let page = await context.newPage();
  await signIn(page);
  await context.setExtraHTTPHeaders({ 'X-Crawl-Acct': '1' });
  const seen = new Set(); const queue = ['staff/superuser.php'];
  while (queue.length && seen.size < 400) {
    const path = queue.shift();
    const key = pageKey(path);
    if (seen.has(key)) continue; seen.add(key);
    let status = 0;
    try { const r = await page.goto(base + path, { waitUntil: 'load', timeout: 20000 }); status = r ? r.status() : 0; }
    catch (e) { result.pages.push({ path, error: String(e).slice(0, 200) }); continue; }
    await page.evaluate(() => document.fonts.ready.then(() => true));
    result.pages.push({ path, final: page.url().replace(base, ''), status, ...(await page.evaluate(MEASURE)) });
    for (let href of await page.$$eval('a[href]', as => as.map(a => a.getAttribute('href')))) {
      href = (href || '').replace(/&amp;/g, '&').replace(/#.*$/, '');
      if (!STAFF.test(href) || SKIP.test(href)) continue;
      if (!seen.has(pageKey(href))) queue.push(href);
    }
  }
  await context.close();

  // 2. The Menu, by the real path.
  context = await browser.newContext(phone);
  page = await context.newPage();
  // A tap on the Menu's summary, where the page has one (a page without the shell has none: its steps then fail).
  const tapMenu = async () => { const summary = await page.$('summary.rz-staffmenu-toggle'); if (summary) await summary.click(); };
  const step = async (name, ok, extra = {}) => result.menu.push({ step: name, ok: !!ok, url: page.url().replace(base, ''), ...(await page.evaluate(MEASURE)), ...extra });
  await signIn(page);
  for (let n = 0; n < 3 && !page.url().includes('village.php'); n++) { const v = await link(page, 'village.php'); if (v) await follow(page, v); }
  const home = await link(page, 'staff/superuser.php');
  await step('the village offers Staff home', home);
  if (home) {
    await follow(page, home);
    let m = await page.evaluate(MEASURE);
    await step('Staff home: the Menu closed, its entries hidden', m.staff && m.open === false && m.summary && m.summary.shown && m.summary.h >= 44 && m.entriesShown === 0 && m.entries > 0);
    await tapMenu();
    m = await page.evaluate(MEASURE);
    await step('a tap on Menu opens it: every entry shown', m.open === true && m.entries > 0 && m.entriesShown === m.entries && m.scrollWidth <= 390);
    const settings = await page.$('nav.rz-staffnav a[href^="staff/configuration.php"]:not([href*="op="])');
    await step('the open Menu offers Settings', settings);
    if (settings) {
      await Promise.all([page.waitForNavigation(), settings.click()]);
      m = await page.evaluate(MEASURE);
      await step('a tap on Settings opens the Settings page, its Menu closed', m.title === 'Settings' && m.current === 'Settings' && m.open === false && m.entriesShown === 0 && m.scrollWidth <= 390);
      await tapMenu();
      const back = await page.$('nav.rz-staffnav .rz-staffnav-back a[href^="village.php"]');
      await step('there the open Menu offers Back to the game', back && (await back.isVisible()));
      if (back) {
        await Promise.all([page.waitForNavigation(), back.click()]);
        m = await page.evaluate(MEASURE);
        await step('a tap on Back to the game reaches the village, the player frame', page.url().includes('village.php') && !m.staff && m.open === null);
      }
    }
  }
  await context.close();

  // 3. A desktop.
  context = await browser.newContext({ viewport: { width: 1440, height: 900 }, deviceScaleFactor: 1, javaScriptEnabled: false });
  page = await context.newPage();
  await signIn(page);
  await context.setExtraHTTPHeaders({ 'X-Crawl-Acct': '1' });
  await page.goto(base + 'staff/superuser.php');
  const d = await page.evaluate(MEASURE);
  result.desktop = { ...d, ok: d.staff && d.open === false && d.summary && !d.summary.shown && d.entries > 0 && d.entriesShown === d.entries && d.scrollWidth <= 1440 };
  await context.close();
  await browser.close();
  fs.writeFileSync(out, JSON.stringify(result));
})();
