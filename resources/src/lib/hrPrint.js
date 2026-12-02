// Prints the contracts' HTML the server renders (HrContracts::render): a new window, one page per contract.
export function printHtml(html) {
  const w = window.open('', '_blank');
  if (!w) return false;
  w.document.open();
  w.document.write(html);
  w.document.close();
  w.onload = () => { w.focus(); w.print(); };
  setTimeout(() => { try { w.focus(); w.print(); } catch (e) { /* closed */ } }, 600);
  return true;
}
