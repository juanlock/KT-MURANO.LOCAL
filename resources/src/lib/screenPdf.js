/**
 * PDF = a print screen of the board (user's rule, 2026-12-01: "el imprimir PDF debe ser una print screen de lo que ven
 * ellos en pantalla, en todos los tableros"; the Excel is what gets customised), A4 landscape, a small line on top (what,
 * date) and the time it was made at the foot.
 *   mode 'one'   -- each capture fitted on one page (the whole board at a glance);
 *   mode 'multi' -- each capture fitted to the page WIDTH and continued on the next pages (user, 2026-12-01: "dale la
 *                   opción de poner en varias hojas para que sea más legible").
 * Several captures (e.g. one per direction) = one after the other, each starting on a new page.
 */
import { jsPDF } from 'jspdf';

export async function captureEl(el) {
  const { default: html2canvas } = await import('html2canvas');
  return html2canvas(el, {
    scale: Math.min(2, window.devicePixelRatio || 1) * 1.5,
    backgroundColor: '#ffffff',
    useCORS: true,
    logging: false,
    windowWidth: Math.max(el.scrollWidth, document.documentElement.clientWidth),
    ignoreElements: node => node.classList?.contains('no-print'),
  });
}

export function canvasesToPdf(canvases, { fileName = 'Tablero.pdf', title = '', subtitle = '', mode = 'one', labels = [] } = {}) {
  const pdf = new jsPDF({ orientation: 'landscape', unit: 'mm', format: 'a4' });
  const W = pdf.internal.pageSize.getWidth();
  const H = pdf.internal.pageSize.getHeight();
  const m = 7;
  let first = true;
  const page = (label) => {
    if (!first) pdf.addPage();
    first = false;
    let top = m;
    pdf.setTextColor(20);
    pdf.setFontSize(11);
    pdf.setFont('helvetica', 'bold');
    // jsPDF's standard fonts have no arrow: "Lima → Chiclayo" is written "Lima > Chiclayo".
    pdf.text([title, label].filter(Boolean).join(' · ').replace(/→/g, '>'), m, top + 3);
    if (subtitle) {
      pdf.setFont('helvetica', 'normal');
      pdf.setFontSize(9);
      pdf.text(subtitle, W - m, top + 3, { align: 'right' });
    }
    pdf.setFontSize(7);
    pdf.setTextColor(140);
    pdf.text(`Murano · ${new Date().toLocaleString('es-PE')}`, W - m, H - 3, { align: 'right' });
    top += 6;
    return top;
  };
  canvases.forEach((canvas, i) => {
    const label = labels[i] || '';
    const maxW = W - 2 * m;
    if (mode === 'multi') {
      // Fitted to the width; the height continues on the next pages, cut in page-sized slices.
      const ratio = maxW / canvas.width;
      let y = 0;
      while (y < canvas.height) {
        const top = page(label);
        const maxH = H - top - m - 3;
        const sliceH = Math.min(canvas.height - y, Math.floor(maxH / ratio));
        const part = document.createElement('canvas');
        part.width = canvas.width;
        part.height = sliceH;
        part.getContext('2d').drawImage(canvas, 0, y, canvas.width, sliceH, 0, 0, canvas.width, sliceH);
        pdf.addImage(part.toDataURL('image/jpeg', 0.92), 'JPEG', m, top, maxW, sliceH * ratio);
        y += sliceH;
      }
    } else {
      const top = page(label);
      const maxH = H - top - m - 3;
      const ratio = Math.min(maxW / canvas.width, maxH / canvas.height);
      pdf.addImage(canvas.toDataURL('image/jpeg', 0.92), 'JPEG', m + (maxW - canvas.width * ratio) / 2, top, canvas.width * ratio, canvas.height * ratio);
    }
  });
  pdf.save(fileName);
}

export async function screenPdf(el, opts = {}) {
  if (!el) return;
  canvasesToPdf([await captureEl(el)], opts);
}
