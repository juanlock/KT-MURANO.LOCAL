/*
 * Protocolo Preparación -- static part (user, 2026-12-01: "un protocolo de preparación para revisar links rotos,
 * especialmente en los paneles", after Combustible Repsol opened empty in Mayte's meeting).
 *   node database/scripts/protocol_link_check.cjs
 * Reports, from the source only (no server needed):
 *   1. LINKS  -- every in-app link in a .vue / .js (to="...", :to="'...'", router.push('...'), menu `to:`) whose path
 *                matches no route of router/index.js (the router's base is /next/, menu paths drop the "/app" prefix).
 *   2. CRUD   -- every useCrudTable(...) whose page never calls <name>.fetchRows() / reload / a watcher: the table opens empty.
 *   3. HASH   -- links written the old way "#/app/..." (the router uses history mode: they land on the dashboard).
 * Exit code 1 when something is found.
 */
const fs = require('fs');
const path = require('path');
const ROOT = path.resolve(__dirname, '..', '..');
const SRC = path.join(ROOT, 'resources', 'src');

function walk(dir, out = []) {
  for (const f of fs.readdirSync(dir, { withFileTypes: true })) {
    const p = path.join(dir, f.name);
    if (f.isDirectory()) walk(p, out);
    else if (/\.(vue|js)$/.test(f.name)) out.push(p);
  }
  return out;
}
const files = walk(SRC);
const rel = p => path.relative(ROOT, p).replace(/\\/g, '/');
const lineOf = (txt, idx) => txt.slice(0, idx).split('\n').length;

// ---- routes: every `path: '...'` in the router, joined with its parents (children of '/' are top level)
const routerTxt = fs.readFileSync(path.join(SRC, 'router', 'index.js'), 'utf8');
const routePaths = new Set();
for (const m of routerTxt.matchAll(/path:\s*['"]([^'"]+)['"]/g)) {
  const p = m[1];
  if (p.includes('(.*)') || p.includes(':pathMatch')) continue;
  routePaths.add(('/' + p.replace(/^\/+/, '')).replace(/\/+$/, '') || '/');
}
const routeRes = [...routePaths].map(p => {
  const segs = p.split('/').filter(Boolean).map(s => (s.startsWith(':') ? (s.endsWith('?') ? '(?:/[^/]+)?' : '/[^/]+') : '/' + s.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')));
  return new RegExp('^' + segs.join('') + '/?$');
});
// menu.js keeps the old "/app/..." paths and maps them to the router's ('/app/fleet/values': '/fleet/values')
const menuMap = {};
for (const m of fs.readFileSync(path.join(SRC, 'config', 'menu.js'), 'utf8').matchAll(/['"](\/app\/[^'"]+)['"]\s*:\s*['"](\/[^'"]*)['"]/g)) menuMap[m[1]] = m[2];
function known(p) {
  let q = p.split(/[?#]/)[0].replace(/\/+$/, '') || '/';
  if (menuMap[q]) q = menuMap[q];
  q = q.replace(/^\/next(?=\/)/, '').replace(/^\/app(?=\/|$)/, '') || '/';
  if (q === '' || q === '/') return true;
  return routePaths.has(q) || routeRes.some(r => r.test(q));
}
// paths served by Laravel, not the SPA
const SERVER = /\.(xlsx|csv|pdf|png|jpe?g|svg|zip)$|^\/(api|import\/|login|logout|portal|pay|book|f\/|c\/|acceso|encomienda|online_store|storage|files|images|set-locale|password|manifest|google-sheets|salla|xero|quickbooks|system-update|kcoltech|hordex|website)/;

const out = { MENU: [], LINKS: [], CRUD: [], HASH: [] };
const linkRes = [
  /\bto="(\/[^"{}$]*)"/g,
  /:to="'(\/[^'{}$]*)'"/g,
  /router\.(?:push|replace)\(\s*['"`](\/[^'"`${}]*)['"`]/g,
  /\bto:\s*['"](\/[^'"]*)['"]/g,
  /\bpath:\s*['"](\/app\/[^'"]*)['"]/g,
  /return\s+['"](\/(?:app\/)?[a-z][^'"\s]*)['"]/g,
];
for (const f of files) {
  if (f.endsWith(path.join('router', 'index.js')) || f.includes(path.sep + 'portal' + path.sep)) continue; // the portal has its own router
  const txt = fs.readFileSync(f, 'utf8');
  const isMenu = f.endsWith(path.join('config', 'menu.js'));
  if (isMenu) {
    // A menu entry `to: '/app/...'` opens a screen only through MIGRATED_ROUTES (resolveTarget); without a row there it goes
    // to the old "/#/app/..." address and lands on the dashboard (Combustible Repsol, 2026-12-01).
    for (const m of txt.matchAll(/\bto:\s*['"](\/app\/[^'"]*)['"]/g)) {
      const p = m[1];
      if (!menuMap[p] && !p.startsWith('/app/itadmin/')) out.MENU.push(`${rel(f)}:${lineOf(txt, m.index)}  ${p}  (not in MIGRATED_ROUTES -> dashboard)`);
      else if (!known(menuMap[p] || p.slice(4))) out.LINKS.push(`${rel(f)}:${lineOf(txt, m.index)}  ${p} -> ${menuMap[p] || p.slice(4)}  (no such route)`);
    }
    for (const m of txt.matchAll(/['"](\/app\/[^'"]+)['"]\s*:\s*['"](\/[^'"]*)['"]/g)) {
      if (!known(m[2])) out.LINKS.push(`${rel(f)}:${lineOf(txt, m.index)}  ${m[1]} -> ${m[2]}  (no such route)`);
    }
    continue;
  }
  for (const re of linkRes) {
    for (const m of txt.matchAll(re)) {
      const p = m[1];
      if (!p || SERVER.test(p) || p.startsWith('//')) continue;
      if (!known(p)) out.LINKS.push(`${rel(f)}:${lineOf(txt, m.index)}  ${p}`);
    }
  }
  for (const m of txt.matchAll(/['"`]#\/app\/[^'"`]*/g)) out.HASH.push(`${rel(f)}:${lineOf(txt, m.index)}  ${m[0].slice(1)}`);
  // useCrudTable never fetched
  for (const m of txt.matchAll(/(?:const|let)\s+(\w+)\s*=\s*useCrudTable\(/g)) {
    const v = m[1];
    const fetched = new RegExp(`[?:=]\\s*${v}\\s*[:;,)]|\\b${v}\\.(fetchRows|reload|refresh|onSearch|setPage)\\b|\\b${v}\\.page\\.value\\s*=|useListState\\([^)]*\\b${v}\\b|:crud="${v}"[^>]*auto-?load`).test(txt)
      || new RegExp(`\\{[^}]*\\bfetchRows\\b[^}]*\\}\\s*=\\s*${v}\\b`).test(txt);
    if (!fetched) out.CRUD.push(`${rel(f)}:${lineOf(txt, m.index)}  ${v} = useCrudTable(...) never fetched`);
  }
}

let n = 0;
for (const [k, list] of Object.entries(out)) {
  const uniq = [...new Set(list)];
  n += uniq.length;
  console.log(`\n== ${k}: ${uniq.length}`);
  uniq.forEach(l => console.log('  ' + l));
}
console.log(`\nTotal: ${n}`);
process.exit(n ? 1 : 0);
