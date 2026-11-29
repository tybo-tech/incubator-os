# Sprint 018 migration and deployment note

Status: **local only**. Nothing in this note has been applied to production.
Last updated: 2026-11-29.

This note is the handover for the tenant, program and period foundation plus the
configuration screens. Keep it current as more of Sprint 018 lands.

---

## 1. What exists now (local)

| Area | Artefact | State |
| --- | --- | --- |
| Schema | `api-incubator-os/migrations/2026-11-29-tenant-program-period.sql` | Applied to local Docker MySQL |
| Schema | `api-incubator-os/migrations/2026-11-29-tenant-scope-remaining.sql` (run order #31) | Applied to local Docker MySQL |
| Period maths | `api-incubator-os/helpers/Period.php` | 35 self-test checks pass |
| Resolution | `api-incubator-os/helpers/Settings.php` | Program → tenant → default |
| Settings API | `api-incubator-os/api/settings/` (`get`, `save-tenant`, `save-calendar`, `delete-calendar`, `save-program`, `preview-period`) | Tested with a live session |
| Tenant seeder | `api-incubator-os/tools/seed-dev-admin.php` | Local accounts only |
| Period self-test | `api-incubator-os/tools/period-self-test.php` | CLI only |
| Frontend service | `src/services/settings.service.ts` | Wired |
| Frontend screen | `src/app/admin/settings/settings-page.component.ts` | Route `/admin/settings`, admin-guarded |
| Navigation | `src/app/components/nav/nav.component.ts` | Settings item added |

Local pre-migration dump: `tmp/agent/incubator_os_pre_sprint018.sql`.

---

## 2. What the migration changes

Additive only. No data is deleted and no existing endpoint changes behaviour.

1. Creates `tenants`, seeds `1 = R-BTT ACESD`.
2. Creates `fiscal_calendars`, seeds the March–February default (id 1).
3. Adds `financial_years.fiscal_calendar_id`; attaches every existing year to
   calendar 1; adds a unique key on (calendar, start year).
4. Creates `tenant_settings` and `program_settings`.
5. Adds `tenant_id` to `companies`, `users`, `nodes`, `categories`,
   `categories_item` (default 1).
6. Adds `program_id`, `fiscal_calendar_id`, `financial_year_id`, `quarter`,
   `period_date` to `nodes`, with indexes.
7. Extends `categories_item.status` to
   `applied | active | completed | withdrawn | declined`.
8. Sets exactly one active financial year (2026/2027).

It deliberately does **not**:
- backfill `program_id` or quarters (that is the Phase 0 dry run);
- move files or data;
- create visitors or facilities tables (Sprint 019–020).

### Tenant scoping for the remaining domain tables (run order #31)

`2026-11-29-tenant-scope-remaining.sql` adds `tenant_id INT NOT NULL DEFAULT 1` plus
an index to 28 stores that sit beside the core tables: normalized SWOT/GPS,
achievements, forms, company accounts/financials/purchases, calendar links, all
`session_*` tables and the migration audit tables. Existing rows become tenant 1.
It is additive and changes no behaviour.

Deliberately excluded: `tenants` (root), `financial_years` (scoped through its
calendar), `program_settings` (scoped through its program), `password_reset_tokens`
(scoped through its user), and the shared reference tables (`industries`,
`cost_categories`, `financial_categories`, `metric_*`).

Rollback is `ALTER TABLE ... DROP COLUMN tenant_id` for the 28 tables (or restore the
backup). No data is rewritten.

---

## 3. Local apply (already done)

```powershell
podman cp api-incubator-os/migrations/2026-11-29-tenant-program-period.sql incubator-os-mysql-container:/tmp/mig30.sql
podman exec incubator-os-mysql-container sh -c "mysql -udocker -pdocker incubator_os < /tmp/mig30.sql"
podman cp api-incubator-os/migrations/2026-11-29-tenant-scope-remaining.sql incubator-os-mysql-container:/tmp/mig31.sql
podman exec incubator-os-mysql-container sh -c "mysql -udocker -pdocker incubator_os < /tmp/mig31.sql"
podman exec incubator-os-container php /var/www/html/tools/period-self-test.php
```

Expected self-test result: `ALL 35 CHECKS PASSED`.

Local configuration smoke test (done):

1. `GET /api/settings/get.php` returns one tenant, one calendar, six programs,
   ten financial years, and the current period `FY 2026/27 · Q3`.
2. Create a July–June calendar, override one program, preview `2026-09-15` →
   `Q1` under the program and `Q3` under the tenant.
3. Deleting a calendar still referenced by a program returns `409`.
4. Clearing the override and deleting the test calendar succeeds.

---

## 4. Production preflight

Do not start until all of these are true.

- [ ] A current production database backup exists, outside the web root.
- [ ] The backup has been restored once into a scratch database and the migration
      has run there without error.
- [ ] The dry-run report for the application backfill has been reviewed.
- [ ] The deployment window is agreed with the centre (the settings screen changes
      labels and defaults; staff should know).
- [ ] The Angular build in `dist/nodes` is the one you intend to ship (hash noted).
- [ ] The previous `index.html` is saved for rollback.

---

## 5. Production apply order

Backend first, because the new frontend calls it.

1. **Database**
   - Open cPanel → phpMyAdmin → select the production database.
   - Import `2026-11-29-tenant-program-period.sql`.
   - Import `2026-11-29-tenant-scope-remaining.sql`.
   - Run the verification queries in section 6 before continuing.
2. **PHP files** (FileZilla, backend doc root)
   - `helpers/Period.php`
   - `helpers/Settings.php`
   - `api/settings/` (all six endpoints and `_bootstrap.php`)
   - `tools/seed-dev-admin.php` and `tools/period-self-test.php` only if you want
     them on the server; they are CLI-only and unnecessary in production.
3. **Frontend** (FileZilla, frontend doc root)
   - Upload hashed assets first.
   - Upload `index.html` last, so no user loads a page that references a missing
     chunk.

Never run `seed-dev-admin.php` against production. It is a development tool.

---

## 6. Verification

Database:

```sql
SELECT COUNT(*) AS tenants FROM tenants;                       -- 1
SELECT COUNT(*) AS calendars FROM fiscal_calendars;            -- 1
SELECT COUNT(*) AS unassigned_years
  FROM financial_years WHERE fiscal_calendar_id IS NULL;       -- 0
SELECT COUNT(*) AS active_years
  FROM financial_years WHERE is_active = 1;                    -- 1
SELECT COUNT(*) AS companies_tenant_1
  FROM companies WHERE tenant_id = 1;                          -- all companies
```

API (signed in as an administrator):

- `GET api/settings/get.php` → `200`, tenant `R-BTT ACESD`, `can_edit: true`.
- `GET api/settings/preview-period.php?date=2026-09-15` → `Q3`, calendar 1.
- `GET api/settings/preview-period.php?date=2026-09-15&program_id=<id>` → the
  program override if one is set, otherwise the tenant calendar.
- `POST api/settings/save-tenant.php` with an unchanged payload → `200`, no drift.
- `POST api/settings/delete-calendar.php` on calendar 1 → `409`, because it is the
  tenant default.

UI:

- `/admin/settings` loads for an administrator and is refused for a Director.
- The tenant name, currency, timezone and week start round-trip on save.
- A new calendar appears in the list and can be set as default.
- The program override changes the period preview immediately after save.
- No popup closes on a backdrop click; the calendar modal keeps its header and
  footer fixed and scrolls its body.

---

## 7. Rollback

Application rollback:

1. Restore the previous `index.html` (the old hashed chunks remain on the server).
2. Remove or rename `api/settings/` to take the new endpoints offline.

Database rollback:

- The migration is additive, so the old application keeps working if the new
  frontend is reverted. The new tables and columns can stay in place.
- If a full revert is required, restore the pre-migration backup. Do not hand-drop
  columns on a live database.

---

## 7a. Application backfill (local, applied 2026-11-29)

Tools:

- `api-incubator-os/tools/backfill-lib.php` — shared read-only helpers.
- `api-incubator-os/tools/backfill-dry-run.php` — Markdown report, writes nothing.
- `api-incubator-os/tools/backfill-apply.php` — dry by default; `--apply` writes in one
  transaction.

Result on the local database:

| Measure | Value |
| --- | --- |
| Applications scanned | 342 |
| Stamped with program, calendar, year and quarter | 342 |
| Needs review | 0 |
| Left without a program | 0 |
| Program | 24, Grant Funding 2026 |
| Calendar | 1, March–February |
| Financial year | 8, FY 2026/27 |
| Quarter | Q1 (all first events fall between 19 April and 31 May 2026) |
| Approved-like without a company | 1 initially, resolved the same day (application #2237 → company #900212, membership #1603) |

The intake date comes from the earliest `status_history` event. `created_at` is the
import time for every row, so it cannot identify the intake year.

Production run order: dry run, review, then `--apply` with a database backup in place.
The apply script refuses to run while any row is in review.

### Workflow binding

After the migration and the application backfill, bind the grant workflow to its
program cycle:

```powershell
podman exec incubator-os-container php /var/www/html/tools/bind-workflow.php
podman exec incubator-os-container php /var/www/html/tools/bind-workflow.php --apply
```

That sets the workflow node's `program_id`, `fiscal_calendar_id` and
`financial_year_id`, and adds `outcome` to the final stages (`approved = success`,
`declined = failure`). It is idempotent and writes a JSON backup outside the web root.
`--unbind` reverses it.

### Scope enforcement and approval

This is code, not a separate migration step, but it depends on migration 30:

- `api-nodes/node/add-node.php` now resolves `helpers/Scope.php` for every write. A
  `grant_application` without `program_id` is rejected with **422** and nothing is
  created. Deploy the backend **after** migration 30 and the backfill; before that,
  every new application write will fail its scope check.
- `api/grant-applications/commands/update-application.php` promotes an approved
  application in the same transaction: company linked or created, membership active in
  the program, cohort and period. If the company or cohort cannot be resolved, the
  response is **422** and the status is unchanged.
- Auto-create follows the tenant setting `application_auto_company`. Set it to `0` if
  approvals must only ever link existing companies.

Run both checks on the server after deploying:

```powershell
podman exec incubator-os-container php /var/www/html/tools/scope-self-test.php
podman exec incubator-os-container php /var/www/html/tools/tenant-scope-check.php
podman exec incubator-os-container php /var/www/html/tools/promote-approved-application.php --id=<id>
```

### Program cleanup and quarter recompute

Two one-off tools run after the backfill, both dry by default with `--apply` and a JSON
backup outside the web root:

```powershell
podman exec incubator-os-container php /var/www/html/tools/cleanup-program-categories.php
podman exec incubator-os-container php /var/www/html/tools/cleanup-program-categories.php --apply
podman exec incubator-os-container php /var/www/html/tools/recompute-quarters.php
podman exec incubator-os-container php /var/www/html/tools/recompute-quarters.php --apply
```

`cleanup-program-categories.php` renames `FY24 Cohort` to `Grant Funding 2024` (it owns a
cohort and 39 memberships, so it is a program, not a mis-typed cohort) and reclassifies
the two empty `FY26`/`FY26/27` programs as cohorts under `Grant Funding 2026`. Nothing is
deleted.

`recompute-quarters.php` derives every stored quarter from its own date with the
configured calendar: 453 financial rows (308 changed, 9 previously null), 135
memberships (134 changed; program 24 members take their application's cycle), and 342
nodes (0 changed). A second dry run must report 0 changes.

### Legacy normalized migration

The existing migrator (`api-nodes/imports/normalized-migrate-cli.php`) was previewed and
then applied locally for the five companies that still had legacy strategy data
(1, 11, 20, 22, 26):

```powershell
podman exec incubator-os-container php /var/www/html/api-nodes/imports/normalized-migrate-cli.php --action=preview --companyIds=1,11,20,22,26
podman exec incubator-os-container php /var/www/html/api-nodes/imports/normalized-migrate-cli.php --action=migrate --companyIds=1,11,20,22,26 --dryRun=0
```

Result: 4 SWOT analyses and 34 items; 4 GPS groups and 29 targets with 29 sources;
0 errors. Company 11 had 38 autosave duplicates — only the latest node per company was
migrated. A second preview reports 0 created, so the run is idempotent. Legacy nodes and
`action_items` are retained as the archive. Rollback for those companies:

```powershell
podman exec incubator-os-container php /var/www/html/api-nodes/imports/normalized-migrate-cli.php --action=clear --companyIds=1,11,20,22,26
```

---

## 8. Known gaps to close before production

- No foreign keys on the new `program_id` / `fiscal_calendar_id` columns; they are
  indexed but unconstrained while the backfill is in progress.
- `Settings::periodFor()` returns `financial_year_id = null` for a calendar that has
  no `financial_years` row yet (for example a newly created July–June calendar).
  Decide whether saving a calendar should generate its year rows.
- The application backfill is a reproducible tool, not part of migration 30. It has run
  locally, and the quarter recompute is done (0 changes on a second dry run). Production
  still needs both runs.
- Application #2237 was resolved locally with
  `tools/promote-approved-application.php` (company #900212, membership #1603). The
  same tool handles any future approved application that has no company or membership;
  it links by registration or exact name before creating anything.
- The seeded dev accounts are local only.

---

## 9. Deployment checklist

| Step | Owner | Done |
| --- | --- | --- |
| Production backup verified | | No |
| Migration rehearsed on restored copy | | No |
| Backfill dry-run reviewed | | No |
| Backend uploaded | | No |
| Hashed assets uploaded | | No |
| `index.html` uploaded last | | No |
| Verification queries pass | | No |
| Settings screen smoke test | | No |
| Rollback assets stored | | No |
