# Files a module stores (CompanyFiles), public/files outside git, history rewrite

(Moved verbatim from CLAUDE.md on 2026-12-03 to cut the cost of every message; CLAUDE.md keeps the core rules and an index.)

## Development Standards

Applies every time a module is **created or modified** (Wake-up reloads it at
the start of each session).

### File uploads (user's rule, 2026-10-04)

- **Every file a module stores** -- uploads, imported email attachments,
  generated documents -- goes to **`public/files/company_{id}/{module}/`**
  (e.g. `files/company_2/helpdesk/2026/10/…`, `files/company_2/email-office/…`,
  `files/company_1/products/…`). One folder per company, one sub-folder per
  module. Never `storage/app`, never a shared folder for the whole install.
- Use **`App\Support\CompanyFiles`**: `dir($companyId, $module)`,
  `putUpload(...)` / `putBytes(...)` (adds `{Y}/{m}/{random}-{name}`),
  `owns($path, $companyId, $module)` before serving, `download($path, $name)`.
  Store the path relative to `public/` in the DB (`files/company_…`).
- **Private modules** (bills, attachments, contracts, anything nobody should
  open by URL) pass `$private = true`: the module folder gets a `.htaccess`
  that blocks direct web access, and files are served only through an
  authorized controller (permission + same company + `owns()`).
- **Only a SuperAdmin, for install-wide/global settings** (system logo,
  defaults), may write elsewhere under `public/` (e.g. `public/images/`).
  Company Admins never write outside their own `files/company_{id}/`.
- **`public/files` is NOT in git (user's rule, 2026-10-27):** production owns the
  companies' files. They travel without git: production -> PC with
  `murano:from-prod` (every morning), PC -> production with
  `protocol_prod_push.php` (Pa Llevar; never a live company's folder). A deploy
  never deletes them (`protocol_prod_deploy.php` puts back anything a commit
  removed under `public/files`). Pa Llevar copies this PC's `public/files` to
  Google Drive (`<archive>\..\files`, `protocol_files_mirror.php`, never
  deletes).
  **Git history rewritten on 2026-10-27 (user's OK) and the GitHub repository
  recreated:** removed from every commit: `public/files` (customer documents),
  `.env`, `KT-TOOLS/.env_modelo`, every database dump / backup
  (`KT-TOOLS/database`, `KT-TOOLS/SQL`, `KT-TOOLS/VERSION`, `database/dev_sync`,
  `database/snapshots`, `storage/app/public/backup`, `storage/app.zip`),
  production logs (`KT-TOOLS/prod`), invoices (`KT-TOOLS/invoicesKT.csv`, the
  POS invoice PDF) and `KT-TOOLS/app.zip` / `KT-TOOLS/sources` -- all still on
  disk, git-ignored. Old -> new commit ids (both earlier histories):
  `KT-TOOLS/history_rewrite_map.txt`; full backups of the old repo:
  `G:\My Drive\Bck_WEBSITE-LOCAL\KT-MURANO\Versions\git\*.bundle`.
  **Rotate what the old `.env` exposed** (it was on GitHub): mail / API
  passwords and keys it holds.
  **A PC still on the old history must NEVER pull / merge** (it would bring the
  old history back): `git fetch origin` then `git reset --mixed origin/main`
  (never `--hard`: it would delete `public/files` from the disk), then
  `git reflog expire --expire=now --all` and `git gc --prune=now`.
  `protocol_prod_deploy.php` re-points production's branch to the new twin of
  its old commit by itself (mixed reset on the server, disk untouched).

### Document Archive: private, encrypted, transfers (2026-12-23)

- The archive's files live in `public/files/company_{id}/documents/{Y}/{m}/`, a **private** folder (`.htaccess`), and are
  **encrypted at rest** (`App\Support\FileVault`: AES-256-GCM in 1 MB chunks, `.enc` files, `documents.encrypted`). The
  screens get short-lived signed links (route `documents.file`, `/doc-file/{d|v}/{id}`); old plain files keep working.
- **The key is not the APP_KEY** (dev PCs and production have different ones): `.env.vault` (`FILE_VAULT_KEY=base64:...`),
  git-ignored, never printed. Production's `~/murano_deploy/.env.vault` is the only source; Wake-up copies it to every PC
  (`protocol_prod_jelaf.php`; a different old key is kept as `.env.vault.old-*`), and Pa Llevar uploads this PC's only
  when production has none. **Losing that file = losing every encrypted document**: never regenerate it while
  production has one, and keep it on more than one PC (every Wake-up does).
- **Transfers** (user, 2026-12-23, Hexiosec Transfer as the model): sends (archive files by link) and requests (a link to
  upload into a folder) -- `DocumentShareController` (screens, permission `documents_share`) and
  `DocumentTransferController` (public `/transfer/{48-char token}`): expiry (company max `settings.doc_share_max_days`),
  password, email code to the listed recipients, download / file caps, revoke / extend, allowed recipient domains
  (`settings.doc_share_domains`), owner notices, and every step in `document_share_events`.
