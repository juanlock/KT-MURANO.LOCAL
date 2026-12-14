/*
 * IT Admin = HTD-IT, screen by screen (2026-12-14): screenshots of each IT screen in HTD-IT (http://htd-it.local) and in
 * Murano (http://kt-murano.local, company 1031 'Altamira Logistics (IT demo)'), same size 1440x900, side by side to compare.
 * Sessions first: Murano  php artisan tinker --execute="$checkLogin = '1'; require 'database/scripts/protocol_panel_check.php';"
 *               HTD-IT  a tinker script that logs user 1 into the 'admin' guard and writes <scratchpad>/htd_sess.json.
 * Uses the installed Edge (channel msedge); Playwright's own browser is not downloaded on the PCs.
 *   node database/scripts/itadmin_compare_shots.cjs [locations,assets,...]
 */
const { chromium } = require('D:/WEBSITES-LOCAL/KT-MURANO.LOCAL/node_modules/playwright');
const fs = require('fs'), path = require('path');
const S = process.env.SHOTS_DIR || 'C:/Users/juanl/AppData/Local/Temp/claude/s/332323746341/scratchpad';
const ms = JSON.parse(fs.readFileSync(path.join(process.env.TEMP, 'murano_check_sess.json'), 'utf8'));
const hs = JSON.parse(fs.readFileSync(S + '/htd_sess.json', 'utf8'));
const PAIRS = [
  ['locations', '/admin/locations', '/next/itadmin/locations'], ['assets', '/admin/assets', '/next/itadmin/assets'],
  ['networks', '/admin/ip-networks', '/next/itadmin/networks'], ['isp', '/admin/isp-connections', '/next/itadmin/isp'], ['isploc', '/admin/isp-connections', '/next/itadmin/isp?location_id=26'],
  ['services', '/admin/it-services', '/next/itadmin/services'], ['providers', '/admin/providers', '/next/itadmin/providers'],
  ['licenses', '/admin/licenses', '/next/itadmin/licenses'], ['applications', '/admin/applications', '/next/itadmin/applications'],
  ['passwords', '/admin/passwords', '/next/itadmin/passwords'], ['kb', '/admin/knowledge-base/list', '/next/itadmin/knowledge-base'],
  ['purchases', '/admin/purchases', '/next/itadmin/purchases'], ['gallery', '/admin/gallery', '/next/itadmin/gallery'],
  ['netnoloc', '/admin/networks', '/next/itadmin/network-map'],
  ['locpage', '/admin/networks?location=2', '/next/itadmin/locations/37'],
  ['netmap', '/admin/networks?location=2', '/next/itadmin/network-map?location_id=37'],
  ['droplists', '/admin/settings/droplists', '/next/itadmin/droplists'], ['employees', '/admin/employees', '/next/itadmin/employees'],
  ['dashboard', '/admin/location-dashboard', '/next/itadmin/dashboard'], ['monitoring', '/admin/monitoring', '/next/itadmin/monitoring'],
];
const only = process.argv[2] ? process.argv[2].split(',') : null;
(async () => {
  const b = await chromium.launch({ channel: 'msedge' });
  const mk = async (host, ck, init) => { const c = await b.newContext({ viewport: { width: 1440, height: 900 } }); await c.addCookies([{ name: ck.name, value: ck.value, domain: host, path: '/' }]); if (init) await c.addInitScript(init); return c.newPage(); };
  const hp = await mk('htd-it.local', hs);
  const mp = await mk('kt-murano.local', ms, `localStorage.setItem('acting_company_id', '${process.env.IT_COMPANY || '1031'}');`);
  for (const [k, h, m] of PAIRS) {
    if (only && !only.includes(k)) continue;
    for (const [p, base, url, tag] of [[hp, 'http://htd-it.local', h, 'htd'], [mp, 'http://kt-murano.local', m, 'mur']]) {
      try { const r = await p.goto(base + url, { waitUntil: 'networkidle', timeout: 60000 }); await p.waitForTimeout(4000);
        await p.screenshot({ path: `${S}/shots/${k}-${tag}.png` }); console.log(k, tag, r && r.status(), p.url().replace(base, '')); }
      catch (e) { console.log(k, tag, 'ERR', String(e).slice(0, 120)); }
    }
  }
  await b.close();
})();
