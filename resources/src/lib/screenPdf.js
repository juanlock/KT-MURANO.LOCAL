/**
 * PDF = a print screen of the board (user's rule, 2026-12-01: "el imprimir PDF debe ser una print screen de lo que ven
 * ellos en pantalla, en todos los tableros"; the Excel is what gets customised). The element as it is on screen, on one A4
 * landscape page, with a small line on top (what, date, company) and the time it was made at the foot.
 */
import { jsPDF } from 'jspdf';

export async function screenPdf(el, { fileName = 'Tablero.pdf', title = '', subtitle = '' } = {}) {
  if (!el) return;
  const { default: html2canvas } = await import('html2canvas');
  // Scroll areas inside the board are captured whole (their full height / width), not cut where the screen cuts them.
  const canvas = await html2canvas(el, {
    scale: Math.min(2, window.devicePixelRatio || 1) * 1.5,
    backgroundColor: '#ffffff',
    useCORS: true,
    logging: false,
    windowWidth: Math.max(el.scrollWidth, document.documentElement.clientWidth),
    ignoreElements: node => node.classList?.contains('no-print'),
  });
  const pdf = new jsPDF({ orientation: 'landscape', unit: 'mm', format: 'a4' });
  const W = pdf.internal.pageSize.getWidth();
  const H = pdf.internal.pageSize.getHeight();
  const m = 7;
  let top = m;
  if (title) {
    pdf.setFontSize(11);
    pdf.setFont('helvetica', 'bold');
    pdf.text(title, m, top + 3);
    if (subtitle) {
      pdf.setFont('helvetica', 'normal');
      pdf.setFontSize(9);
      pdf.text(subtitle, W - m, top + 3, { align: 'right' });
    }
    top += 6;
  }
  const maxW = W - 2 * m;
  const maxH = H - top - m - 3;
  const ratio = Math.min(maxW / canvas.width, maxH / canvas.height);
  const w = canvas.width * ratio;
  const h = canvas.height * ratio;
  pdf.addImage(canvas.toDataURL('image/jpeg', 0.92), 'JPEG', m + (maxW - w) / 2, top, w, h);
  pdf.setFontSize(7);
  pdf.setTextColor(140);
  pdf.text(`Murano · ${new Date().toLocaleString('es-PE')}`, W - m, H - 3, { align: 'right' });
  pdf.save(fileName);
}
