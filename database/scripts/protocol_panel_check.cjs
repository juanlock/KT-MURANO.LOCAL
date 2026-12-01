/*
 * Protocolo Preparación -- live part, step 2 (user, 2026-12-01: "revisar links rotos, especialmente en los paneles").
 * Signs in with the session made by protocol_panel_check.php and, as that login sees Murano on this PC:
 *   - opens every option of its side menu (every group expanded) and every board tab of the dashboard;
 *   - reports per screen: REDIRECT (the link landed somewhere else, e.g. the dashboard), NOT AVAILABLE ("Página no disponible"),
 *     JS errors, API answers >= 400, and EMPTY tables (a table showing "no data": opened empty, check it's right).
 *   node database/scripts/protocol_panel_check.cjs [baseUrl=http://kt-murano.local] [outDir=KT-TOOLS/Temp]
 * Writes <outDir>/panel_check_<user>_<date>.json and prints the summary. Exit code 1 when something broke.
 */
const fs = require('fs');
const path = require('path');
const ROOT = path.resolve(__dirname, '..', '..');
const { chromium } = require(path.join(ROOT, 'node_modules', 'playwright'));
const BASE = (process.argv[2] || 'http://kt-murano.local').replace(/\/+$/, '');
const OUT = process.argv[3] || path.join(ROOT, 'KT-TOOLS', 'Temp');
const sess = JSON.parse(fs.readFileSync(path.join(process.env.TEMP, 'murano_check_sess.json'), 'utf8'));
const host = new URL(BASE).hostname;
const wait = ms => new Promise(r => setTimeout(r, ms));

(async () => {
  const browser = await chromium.launch();
  const ctx = await browser.newContext({ viewport: { width: 1440, height: 900 }, locale: 'es-PE' });
  await ctx.addCookies([{ name: sess.name, value: sess.value, domain: host, path: '/' }]);
  const page = await ctx.newPage();
  let cur = null;
  const newRec = (kind, label, target) => ({ kind, label, target, url: '', errors: [], http: [], api: 0, issues: [] });
  page.on('pageerror', e => cur && cur.errors.push(String(e).slice(0, 200)));
  page.on('response', r => {
    if (!cur || !r.url().includes('/api/')) return;
    cur.api++;
    if (r.status() >= 400 && r.status() !== 401) cur.http.push(`${r.status()} ${r.url().replace(BASE, '').slice(0, 120)}`);
  });
  async function inspect(rec) {
    await page.waitForLoadState('networkidle', { timeout: 20000 }).catch(() => {});
    await wait(1500);
    rec.url = page.url().replace(BASE, '');
    const body = await page.evaluate(() => document.body.innerText || '');
    if (/Página no disponible|Page not available/i.test(body)) rec.issues.push('NOT AVAILABLE');
    const empty = await page.$$eval('.ant-table .ant-empty, .ant-table-placeholder .ant-empty', els => els.filter(e => e.offsetParent !== null).length).catch(() => 0);
    if (empty) rec.issues.push(`EMPTY x${empty}`);
    if (rec.errors.length) rec.issues.push('JS ERROR');
    if (rec.http.length) rec.issues.push('API ERROR');
  }

  const results = [];
  // ---- the side menu: expand every group, read every option (data-menu-id = "<group>|<next|legacy>|<path>")
  await page.goto(`${BASE}/next/dashboard`, { waitUntil: 'networkidle', timeout: 90000 });
  await wait(2500);
  for (let round = 0; round < 8; round++) {
    const closed = await page.$$('.ant-layout-sider .ant-menu-submenu:not(.ant-menu-submenu-open) > .ant-menu-submenu-title, aside .ant-menu-submenu:not(.ant-menu-submenu-open) > .ant-menu-submenu-title');
    if (!closed.length) break;
    for (const c of closed) { await c.click().catch(() => {}); await wait(120); }
  }
  const items = await page.$$eval('[data-menu-id]', els => els.filter(e => e.classList.contains('ant-menu-item'))
    .map(e => ({ id: e.getAttribute('data-menu-id') || '', label: (e.innerText || '').trim() })));
  const seen = new Set();
  for (const it of items) {
    const m = it.id.match(/\|(next|legacy|external)\|([^|]+)/);
    if (!m || seen.has(m[2])) continue;
    seen.add(m[2]);
    const [, type, target] = m;
    const rec = newRec('menu', it.label, target);
    if (type === 'external') continue;
    if (type === 'legacy') { rec.issues.push('BROKEN LINK (old /#/app address: lands on the dashboard)'); results.push(rec); continue; }
    cur = rec;
    await page.goto(`${BASE}/next${target}`, { waitUntil: 'domcontentloaded', timeout: 60000 }).catch(e => rec.errors.push(String(e).slice(0, 120)));
    await inspect(rec);
    const want = target.split('?')[0].replace(/\/+$/, '');
    if (!rec.url.split('?')[0].includes(want)) rec.issues.push(`REDIRECT -> ${rec.url}`);
    results.push(rec);
  }

  // ---- the dashboard's boards (every tab of the dark bar)
  cur = null;
  await page.goto(`${BASE}/next/dashboard`, { waitUntil: 'networkidle', timeout: 90000 });
  await wait(2500);
  const tabs = await page.$$eval('.bt-tab', els => els.map(e => (e.innerText || '').trim()).filter(Boolean));
  for (const t of tabs) {
    const rec = newRec('board', t, 'dashboard');
    cur = rec;
    const el = page.locator('.bt-tab', { hasText: t }).first();
    await el.click({ timeout: 8000 }).catch(e => rec.errors.push('click: ' + String(e).slice(0, 100)));
    await inspect(rec);
    results.push(rec);
  }
  await browser.close();

  const bad = results.filter(r => r.issues.some(i => !i.startsWith('EMPTY')));
  const empty = results.filter(r => r.issues.length && r.issues.every(i => i.startsWith('EMPTY')));
  fs.mkdirSync(OUT, { recursive: true });
  const file = path.join(OUT, `panel_check_${sess.user}_${new Date().toISOString().slice(0, 10)}.json`);
  fs.writeFileSync(file, JSON.stringify({ user: sess.user, base: BASE, at: new Date().toISOString(), results }, null, 2));
  console.log(`Login ${sess.user}: ${results.filter(r => r.kind === 'menu').length} menu options, ${tabs.length} boards checked.`);
  console.log(`\n== BROKEN: ${bad.length}`);
  bad.forEach(r => console.log(`  [${r.kind}] ${r.label} (${r.target}) -> ${r.issues.join('; ')}${r.http.length ? '\n      ' + r.http.slice(0, 3).join('\n      ') : ''}${r.errors.length ? '\n      ' + r.errors.slice(0, 2).join('\n      ') : ''}`));
  console.log(`\n== EMPTY (review): ${empty.length}`);
  empty.forEach(r => console.log(`  [${r.kind}] ${r.label} (${r.target}) ${r.issues.join('; ')} api=${r.api}`));
  console.log(`\nReport: ${file}`);
  process.exit(bad.length ? 1 : 0);
})().catch(e => { console.error(e); process.exit(2); });
