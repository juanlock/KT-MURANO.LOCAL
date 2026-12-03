# Sales: invoice PDFs, numbering, Ruba invoice note, header icons

(Moved verbatim from CLAUDE.md on 2026-12-03 to cut the cost of every message; CLAUDE.md keeps the core rules and an index.)

- **The invoice note and terms with the card fee, late fee and (973) phones are Ruba's only (user's rule, 2026-11-06):** every other
  company and the template 999 (new companies are cloned from it) keep `sale_pdf_company_note` / `sale_pdf_terms_conditions` empty.
- **Every sale keeps its invoice PDF (user's rule, 2026-11-15):** `files/company_{id}/sales/Invoice_{Ref}.pdf` (the earlier system's name), made when the sale is
  created or edited (Sale model events -> `App\Support\SalePdfArchive::queue`, after the answer; drafts once they stop being one;
  demo sales never), in the company's language. **A deleted sale's PDF is never deleted:** renamed `Invoice_{Ref} - Delete.pdf` (also an older
  `{Ref}.pdf`; the command renames those older names). **No repeated copies** (user, 2026-11-15: "se repite"): deleting only
  renames; `sales:pdf-archive` removes repeated copies ("(2)", "(anterior)", the earlier system's zero-padded
  `Invoice_INV_0005.pdf` when INV_5 has its own). **A modified invoice keeps its earlier PDF** (user, 2026-11-15):
  `Invoice_{Ref}-ver01-modified-{Y-m-d_H-i}-{username}.pdf`, ver02... -- only when what the invoice shows changes
  (`SalePdfArchive::DOC_FIELDS`, or saving the Sales edit form, which covers line-only edits), never for a sale created in
  the same request or an internal update; the current one stays `Invoice_{Ref}.pdf`. `php artisan sales:pdf-archive [--company] [--limit] [--dry]` makes the missing ones.
- **Sale numbers are per company** (2026-10-07): `SalesController::getNumberOrder($warehouseId, $companyId)`
  = the company's own `settings.sale_prefix` + that company's highest number + 1,
  keeping its separator (Ruba INV_3604, KcolTech PP-…). Every place that creates a
  sale passes the location / company (sales, POS, bookings, contracts, online store).
- **Header icons** (2026-10-07): System Settings -> Defaults -> Users -> Header
  icons (whole company) and Profile -> Header icons (each user: Company default /
  Show / Hide), `App\Support\HeaderIcons` + `lib/headerIcons.js`, the topbar uses
  `auth.headerIcon(key)`. POS / Settings / Language keep their older switches
  (pos_settings.show_pos_button, customize_button_visible, show_language) as the
  company value. A new header icon gets a key in both lists. Each user can
  also change the icons' left-to-right order in Profile (2026-10-09; stored
  as `_order` in `users.header_icons`, `HeaderIcons::userOrder()`, topbar
  slots use `auth.headerOrder(key)` as the flex order -- a new icon goes in a
  `tb-slot` too).

