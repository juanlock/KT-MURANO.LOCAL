/**
 * An employee's printouts (2026-12-02), shared by the employee page and the employees list (its Action buttons):
 *  - printEmployeeProfile(id, tx): the profile on ONE compact A4 page (GET employees/{id}/print + employees/{id}/hr);
 *  - printEmployeeBadge(id, tx): the vertical purple ID card with only a barcode (POST employees/{id}/badge: the
 *    14-character key, never printed as text), photo, name, position and DNI.
 * Each opens its window on the click (pop-up blockers allow it) and prints once the images loaded.
 * tx(en, es) = the screen's language helper.
 */
import { message } from 'ant-design-vue';
import http from './http';

const esc = v => String(v ?? '').replace(/[&<>"']/g, ch => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ch]));
const abs = p => (!p ? null : (/^(https?:|data:)/.test(String(p)) ? p : window.location.origin + '/' + String(p).replace(/^\/+/, '')));
const photoOf = p => (p && !String(p).includes('no_avatar') ? abs(p) : null);
const initialsOf = (f, l) => ((String(f || '').trim()[0] || '') + (String(l || '').trim()[0] || '')).toUpperCase() || '?';

async function printWhenLoaded(w) {
  w.document.close();
  const imgs = Array.from(w.document.images);
  await Promise.all(imgs.map(i => (i.complete ? null : new Promise(res => { i.onload = i.onerror = res; }))));
  w.focus();
  w.print();
}
function openWindow(tx) {
  const w = window.open('', '_blank');
  if (!w) message.warning(tx('Allow pop-ups to print.', 'Permita las ventanas emergentes para imprimir.'));
  return w;
}

export async function printEmployeeBadge(id, tx) {
  const w = openWindow(tx);
  if (!w) return;
  let code;
  try { code = (await http.post(`employees/${id}/badge`, {})).code; } catch (err) {
    w.close();
    message.error(err?.data?.message || tx('Could not issue the card.', 'No se pudo emitir el fotocheck.'));
    return;
  }
  let hr = null;
  let pr = null;
  try { hr = await http.get(`employees/${id}/hr`); } catch (e) { hr = null; }
  try { pr = await http.get(`employees/${id}/print`); } catch (e) { pr = null; }   // the company's name and logo
  const e = hr?.employee || {};
  const { default: JsBarcode } = await import('jsbarcode');
  const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
  JsBarcode(svg, code, { format: 'CODE128', width: 2, height: 60, displayValue: false, margin: 0 });
  const photo = photoOf(e.avatar) || (pr?.photo ? abs(pr.photo) : null);
  const logo = abs(pr?.company?.logo);
  const name = [e.firstname, e.lastname].filter(Boolean).join(' ') || pr?.name || '';
  w.document.write(`<!doctype html><html><head><meta charset="utf-8"><title>${esc(tx('ID card', 'Fotocheck'))} — ${esc(name)}</title><style>
    @page{size:54mm 85.6mm;margin:0}
    *{box-sizing:border-box;-webkit-print-color-adjust:exact;print-color-adjust:exact}
    body{margin:0;font-family:Arial,Helvetica,sans-serif;color:#fff}
    .card{width:54mm;height:85.6mm;border-radius:3mm;overflow:hidden;display:flex;flex-direction:column;align-items:center;
      background:linear-gradient(180deg,#6d34a8 0%,#5c2e91 55%,#3f1f66 100%);padding:3.5mm 3mm 2.5mm;text-align:center}
    .logo{height:9mm;display:flex;align-items:center;justify-content:center} .logo img{max-height:9mm;max-width:40mm}
    .co{font-size:7.5pt;font-weight:700;letter-spacing:.06em;text-transform:uppercase;opacity:.9}
    .ph{margin-top:3mm;width:24mm;height:29mm;border-radius:2mm;object-fit:cover;border:0.8mm solid #fff;background:#efe8f7;
      display:flex;align-items:center;justify-content:center;font-size:18pt;font-weight:700;color:#5c2e91}
    .nm{margin-top:2.5mm;font-size:10pt;font-weight:800;line-height:1.15;padding:0 1mm}
    .pos{margin-top:1mm;font-size:8pt;font-weight:700;text-transform:uppercase;color:#f3d36b}
    .k{margin-top:1.4mm;font-size:6pt;text-transform:uppercase;letter-spacing:.06em;opacity:.8} .v{font-size:8pt;font-weight:700}
    .bc{margin-top:auto;width:100%;background:#fff;border-radius:1.5mm;padding:1.6mm 1.8mm} .bc svg{display:block;width:100%;height:11mm}
    @media screen{body{padding:10mm;background:#f3f3f3;color:#fff}}
  </style></head><body><div class="card">
    <div class="logo">${logo ? `<img src="${esc(logo)}" alt="">` : `<span class="co">${esc(pr?.company?.name || '')}</span>`}</div>
    ${photo ? `<img class="ph" src="${esc(photo)}" alt="">` : `<div class="ph">${esc(initialsOf(e.firstname, e.lastname))}</div>`}
    <div class="nm">${esc(name)}</div>
    <div class="pos">${esc(e.position_title || '')}</div>
    <div class="k">DNI</div><div class="v">${esc(e.dni || '—')}</div>
    <div class="bc">${svg.outerHTML}</div>
  </div></body></html>`);
  await printWhenLoaded(w);
}

export async function printEmployeeProfile(id, tx) {
  const w = openWindow(tx);
  if (!w) return;
  try {
    const d = await http.get(`employees/${id}/print`);
    let hr = null;
    try { hr = await http.get(`employees/${id}/hr`); } catch (e) { hr = null; }   // when this role may see it
    const L = (en, es) => (d.es ? es : en);
    const kvTable = obj => {
      const rows = Object.entries(obj || {}).filter(([, v]) => v !== null && v !== '' && v !== undefined);
      return rows.length ? `<table class="kv">${rows.map(([k, v]) => `<tr><th>${esc(k)}</th><td>${esc(v)}</td></tr>`).join('')}</table>` : '';
    };
    const listTable = (cols, rows) => (!rows?.length ? '' : `<table class="list"><thead><tr>${cols.map(c => `<th>${esc(c[0])}</th>`).join('')}</tr></thead><tbody>${
      rows.map(r => `<tr>${cols.map(c => `<td>${esc(typeof c[1] === 'function' ? c[1](r) : r[c[1]])}</td>`).join('')}</tr>`).join('')}</tbody></table>`);
    const filled = o => o && Object.values(o).some(v => v !== null && v !== '' && v !== undefined);
    const sec = (title, html, wide = false) => (html ? `<section${wide ? ' class="wide"' : ''}><h2>${esc(title)}</h2>${html}</section>` : '');
    const money = v => (v == null || v === '' ? null : `S/ ${Number(v).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`);
    const fmt = v => (v ? String(v).slice(0, 10).split('-').reverse().join('-') : null);
    const e = hr?.employee || {};
    const today = new Date().toISOString().slice(0, 10);
    const cur = (hr?.contracts || []).find(c => c.start_date <= today && (!c.end_date || c.end_date >= today)) || (hr?.contracts || [])[0];
    const years = e.joining_date ? ((Date.now() - new Date(e.joining_date)) / 31557600000).toFixed(1) : null;
    const scale = (hr?.scales || []).find(s => s.id === e.salary_scale_id);
    const MODS = { fixed: L('Fixed term', 'Plazo fijo'), indefinite: L('Indefinite', 'Indefinido'), services: L('Services', 'Locación de servicios'), internship: L('Internship', 'Prácticas') };
    const general = hr ? {
      DNI: e.dni, [L('Position', 'Cargo')]: e.position_title, Sede: e.sede, [L('Joining date', 'Fecha de ingreso')]: fmt(e.joining_date),
      [L('Tenure', 'Antigüedad')]: years ? `${years} ${L('years', 'años')}` : null, [L('CTS account', 'Cuenta CTS')]: e.cts_bank, [L('Family allowance', 'Asig. familiar')]: money(e.family_allowance),
    } : null;
    const pay = hr ? {
      [L('Salary scale', 'Tipo de sueldo')]: scale?.name, [L('Contract salary', 'Sueldo en contrato')]: money(e.salary_contract), [L('Mobility', 'Movilidad')]: Number(e.salary_mobility) ? money(e.salary_mobility) : null,
      [L('Work condition', 'Condición de trabajo')]: Number(e.salary_condition) ? money(e.salary_condition) : null, [L('Internal bonus', 'Bono interno')]: Number(e.salary_bonus) ? money(e.salary_bonus) : null,
      [L('Real salary', 'Sueldo real')]: money(e.basic_salary),
    } : null;
    const contract = cur ? {
      [L('Modality', 'Modalidad')]: MODS[cur.modality] || cur.modality, [L('From', 'Desde')]: fmt(cur.start_date), [L('To', 'Hasta')]: cur.end_date ? fmt(cur.end_date) : L('indefinite', 'indefinido'),
      [L('Period', 'Periodo')]: cur.period_label, [L('Contracts this year', 'Contratos del año')]: String((hr?.contracts || []).filter(c => (c.end_date || today) >= today.slice(0, 4) + '-01-01').length),
      [L('Signed', 'Firmado')]: cur.signed_file ? L('yes', 'sí') : L('no', 'no'),
    } : null;
    const body = [
      filled(general) ? sec(L('General information', 'Información general'), kvTable(general)) : '',
      filled(pay) ? sec(L('Salary', 'Sueldo'), kvTable(pay)) : '',
      filled(contract) ? sec(L('Contract in force', 'Contrato vigente'), kvTable(contract)) : '',
      filled(d.basic) ? sec(L('Basic information', 'Datos básicos'), kvTable(d.basic)) : '',
      filled(d.company_info) ? sec(L('Company', 'Empresa'), kvTable(d.company_info)) : '',
      filled(d.user) ? sec(L('User (login)', 'Usuario (login)'), kvTable(d.user)) : '',
      filled(d.social) ? sec(L('Social media', 'Redes sociales'), kvTable(d.social)) : '',
      d.experiences?.length ? sec(L('Experiences', 'Experiencia'), listTable([[L('Title', 'Cargo'), 'title'], [L('Company', 'Empresa'), 'company_name'], [L('From', 'Desde'), 'start_date'], [L('To', 'Hasta'), 'end_date']], d.experiences), true) : '',
      d.accounts?.length ? sec(L('Bank accounts', 'Cuentas bancarias'), listTable([[L('Bank', 'Banco'), 'bank_name'], [L('Account', 'Cuenta'), 'account_no']], d.accounts)) : '',
      d.assets?.length ? sec(L('Assets assigned', 'Activos asignados'), listTable([[L('Asset', 'Activo'), r => [r.name, r.tag].filter(Boolean).join(' · ')], [L('Assigned', 'Asignado'), 'assigned_on'],
        [L('Status', 'Estado'), r => (r.overdue ? L('Overdue', 'Vencido') : r.status)]], d.assets), true) : '',
    ].join('');
    const initials = (d.name || '?').split(/\s+/).map(s => s[0]).slice(0, 2).join('').toUpperCase();
    w.document.write(`<!doctype html><html><head><meta charset="utf-8"><title>${esc(d.name)} — ${L('Employee profile', 'Ficha del empleado')}</title><style>
      @page{size:A4;margin:10mm}
      body{font:11px/1.35 system-ui,-apple-system,"Segoe UI",Roboto,Arial,sans-serif;color:#1f2937;margin:14px}
      header{display:flex;gap:14px;align-items:center;border-bottom:2px solid #1f2937;padding-bottom:8px;margin-bottom:4px}
      .photo{width:72px;height:72px;border-radius:10px;object-fit:cover;border:1px solid #ddd}
      .noph{width:72px;height:72px;border-radius:10px;background:#e5e7eb;display:flex;align-items:center;justify-content:center;font-size:24px;font-weight:700;color:#6b7280}
      h1{margin:0 0 2px;font-size:18px} .sub{color:#6b7280} .co{margin-left:auto;text-align:right} .co img{max-height:38px;max-width:140px}
      main{display:grid;grid-template-columns:1fr 1fr;gap:0 18px}
      h2{font-size:11px;text-transform:uppercase;letter-spacing:.05em;margin:9px 0 3px;color:#374151;border-bottom:1px solid #e5e7eb;padding-bottom:2px}
      table{border-collapse:collapse;width:100%} .kv th{text-align:left;width:42%;color:#6b7280;font-weight:500;padding:1px 6px 1px 0;vertical-align:top} .kv td{padding:1px 0}
      .list th,.list td{border:1px solid #e5e7eb;padding:2px 4px;text-align:left} .list th{background:#f9fafb}
      section{break-inside:avoid} section.wide{grid-column:1 / -1} footer{margin-top:10px;color:#9ca3af;font-size:9.5px}
      @media print{body{margin:0}}
    </style></head><body>
      <header>
        ${d.photo ? `<img class="photo" src="${esc(d.photo)}" alt="">` : `<div class="noph">${esc(initials)}</div>`}
        <div><h1>${esc(d.name)}</h1><div class="sub">${esc([e.position_title || d.company_info?.Designation, e.sede || d.company_info?.Department, e.dni ? 'DNI ' + e.dni : null].filter(Boolean).join(' · '))}</div></div>
        <div class="co">${d.company?.logo ? `<img src="${esc(d.company.logo)}" alt=""><br>` : ''}<b>${esc(d.company?.name || '')}</b></div>
      </header>
      <main>${body}</main>
      <footer>${L('Printed', 'Impreso el')} ${esc(d.printed_at)} ${L('by', 'por')} ${esc(d.printed_by)} · ${L('Confidential employee information', 'Información confidencial del empleado')}</footer>
    </body></html>`);
    await printWhenLoaded(w);
  } catch (e) {
    w.close();
    message.error(e?.data?.message || tx('Could not prepare the profile.', 'No se pudo preparar el perfil.'));
  }
}
