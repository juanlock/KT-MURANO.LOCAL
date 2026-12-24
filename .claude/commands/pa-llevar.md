---
description: "Protocol Pa Llevar -- the end of the day on any PC: README + kt_logs by Jarvis, then ONE command (`php artisan murano:pa-llevar`) builds, backs up, commits, pushes, deploys to production WITHOUT asking (saying \"pa llevar\" is the yes), sends the dev data up except the live companies, saves this PC's dev version and pushes KT-TOOLS to the clouds. The PC is never shut down. Work not ready for production: A Dormir. Triggers on \"Claude/Jarvis, run protocol pa llevar\" / \"protocolo pa llevar\" / \"pa llevar\"."
model: sonnet
---

Run Protocol Pa Llevar (user's rules, 2026-10-19 / 2026-10-25 / 2026-10-26; ONE command since 2026-12-03 to save credits).
Saying "pa llevar" IS the user's yes to deploy. Detail of every step: `docs/rules/protocols.md`.

1. **Manual** -- only if the user asked for it in this session (`docs/rules/modules.md`, User manual); else "manual: not requested".
2. **Kelsy** -- any request of this conversation still missing its `kt_logs` row gets it now.
3. **README.md** -- a `### <YYYY-MM-DD> (<location>)` block at the top of "Latest changes" (extend today's): one bullet per
   change the user would notice, Spanish, no file names, `Setup:` lines when needed; keep the last 5 blocks. Update
   another README section only if the day's work changed it. Never secrets or customer data.
4. Run, **in the background** (`run_in_background: true`, ~5-10 min; never poll, wait for the notification):
   `php artisan murano:pa-llevar --subject="<the 2-4 main changes, short>"`
   It does, stopping at the first failure: `npm run build`; local backup tagged `pallevar` + copies to `KT-TOOLS/SQL`;
   `public/files` to Drive; pending production backups in the background; `git add` (never `.code-workspace`, `storage/`,
   `vendor/`, `.env*`; stops on files over 50 MB); commit with the body built from kt_logs; push (never forced; a clean
   pull --no-rebase when rejected); deploy (`$apply = true`); dev data up (`protocol_prod_push.php`, never a live
   company); this PC's dev version (`dev_sync save`); the answers page; KT-TOOLS push to both clouds; the user's office documents
   (`\\10.1.10.6\Users\juanlock` Desktop / Documents / Pictures / Downloads / Broker Installs -> `D:\NetLock\OneDrive\Docs_Work\HTD LLc`,
   `protocol_docs_backup.php`, copy only, never deletes; runs in the background, log `storage/logs/docs_backup-<date>.log`). No
   `murano:from-prod` at the end any more (user, 2026-12-22: Pa Llevar was 23 min): the next Wake-up brings production's copy.
   Full output: `storage/logs/pallevar-<date>.log` -- read it ONLY if a step says FAILED / STOP.
5. If it printed **STOP / FAILED**: report it; a failed deploy -> ask the user before `$rollback = true`. A push without
   SSH key: see `docs/rules/protocols.md` (create the key, never ask for a password). "rows got a new id" -> run
   `php artisan murano:from-prod`. "docs backup: skipped on KTOPTIMUM_NB" is expected (only Hogwarts / Thundera). "docs backup: ASK" (share not mapped on this PC, e.g. KT-THUNDERA the first time) ->
   ask the user to map `\\10.1.10.6\Users\juanlock` with its credentials (Explorer "Map network drive", "Remember";
   never ask for the password in the chat), then run `protocol_docs_backup.php` again. "destination not found" -> ask
   the user where this PC's OneDrive `Docs_Work\HTD LLc` is and set `DOCS_BACKUP_DEST` in `.env`.
6. Kelsy row for the protocol, then the **report in the chat** (Spanish): build, backup, commit, push, deploy, dev data,
   dev version, KT-TOOLS counts, what was left out. End with: «Para ahorrar créditos: `/clear` ahora; mañana, conversación
   nueva y "Jarvis, wake up".»

Never shut the PC down unless the user asks at that moment (`shutdown /s /t 120`, cancel with `shutdown /a`).
