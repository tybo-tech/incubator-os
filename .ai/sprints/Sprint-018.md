# Sprint 018 — Tenant, Program and Period spine (foundation + program-first applications)

> **Program**: Incubator OS — ESD / B-BBEE beneficiary support
> **Status**: Planned
> **Spec**: `docs/architecture/tenant-program-period.md`
> **Depends on**: Docker stack, `financial_years`, `categories`, grant workflow engine
> **Previous work (locked)**: `.sw-*` design system, sessions/calendar capability pair,
> Visitors read-only analytics, production deployment process

---

## Objective

Stop data from mixing. Make **tenant → client → program → cycle** and
**financial year + quarter** first-class, so that:

1. an application is born inside a program cycle, never in an orphan pool;
2. approving an application creates the company and its membership in one move;
3. every piece of program work can be filtered by program and period;
4. the company profile always states which program and period it is showing.

This sprint delivers the foundation and the grant-funding slice. Visitors, roles and
the scope bar UI follow in Sprint 019–020.

---

## Scope

### Phase 0 — Foundation (no visible change) — schema and maths shipped

Migration: `api-incubator-os/migrations/2026-11-29-tenant-program-period.sql` (run order #30).
Rehearsed on the local Docker database on 2026-11-29; pre-migration dump at
`tmp/agent/incubator_os_pre_sprint018.sql`.

- [x] `tenants` table, seeded `1 = R-BTT ACESD`.
- [x] `fiscal_calendars` table — configurable `start_month` + `label_format`.
      Seeded with the March–February calendar (id 1) used by the existing years.
- [x] `financial_years.fiscal_calendar_id`; all existing years attached to calendar 1.
- [x] `tenant_settings` (calendar, durability, visitor rules, timezone, currency).
- [x] `program_settings` (calendar override, durability, dates, default workflow,
      auto-create company).
- [x] `tenant_id` on `companies`, `users`, `nodes`, `categories`, `categories_item`.
- [x] `program_id`, `fiscal_calendar_id`, `financial_year_id`, `quarter`, `period_date`
      on `nodes`, indexed.
- [x] Membership lifecycle on `categories_item`
      (`applied | active | completed | withdrawn | declined`).
- [x] `financial_years.is_active` corrected to FY 2026/2027 only.
- [x] Period engine: `api-incubator-os/helpers/Period.php` (pure maths) and
      `api-incubator-os/helpers/Settings.php` (program → tenant → default resolution).
- [x] Self-test: `api-incubator-os/tools/period-self-test.php` — **35/35 pass** across
      Jan, Mar, Apr and Jul calendars, quarter boundaries and a leap day.
- [x] Add `tenant_id` to the remaining domain tables — migration
      `2026-11-29-tenant-scope-remaining.sql` (run order #31). 28 stores: normalized
      SWOT/GPS, achievements, forms, company accounts/financials/purchases, calendar
      links, `session_*` and the migration audit tables. Applied locally; all existing
      rows are tenant 1. Reference tables and tables scoped through a parent are
      deliberately excluded (listed in the migration header).
- [x] Backfill `program_id` + period on `grant_application` nodes. The intake date
      comes from the earliest `status_history` event, not `created_at` (all 342 were
      imported in one batch). Applied locally: 342 of 342 stamped with program 24
      (Grant Funding 2026), calendar 1, financial year 8 (FY 2026/27), Q1; zero left
      without a program. One approved application (#2237) has no company record and is
      flagged for review rather than guessed.
- [x] Resolve approved application #2237 (no company): added
      `tools/promote-approved-application.php` (links by registration or exact name
      before creating anything). Company #900212 created and membership #1603 activated
      in program 24, cohort 25.
- [x] Recompute every stored `quarter` from `period_date` using the configured calendar:
      `tools/recompute-quarters.php` (dry by default, `--apply`, JSON backup). Applied
      locally: 308 financial rows, 134 memberships (user cycle), 0 nodes (already
      correct). Second dry run reports 0 changes. Program categories cleaned up with
      `tools/cleanup-program-categories.php`: `FY24 Cohort` renamed
      `Grant Funding 2024` (it owns 39 members, so it was not mistyped); `FY26 Cohort`
      and `FY26/27 Cohort` reclassified as cohorts under `Grant Funding 2026`; nothing
      deleted.
- [x] Store the dry-run report under `docs/deployment/sprint-018-backfill-dry-run.md`
      (0 needs review, 0 real duplicates after ignoring "Nil" registrations).

### Phase 0b — Configuration screens (shipped local)

- [x] Settings API under `api/settings/`: `get`, `save-tenant`, `save-calendar`,
      `delete-calendar`, `save-program`, `preview-period`.
- [x] Tenant settings: calendar, durability, currency, timezone, week start, visitor
      rules, auto-create company.
- [x] Fiscal calendar CRUD with a delete guard that reports every reference.
- [x] Per-program overrides: calendar, durability, start/end, default workflow,
      auto-create company.
- [x] Period preview: pick a date and a program, see year, quarter, quarter range and
      which calendar resolved it.
- [x] Angular service (`settings.service.ts`), screen
      (`admin/settings/settings-page.component.ts`), route `/admin/settings`, nav item.
- [x] End-to-end UI test: create a July–June calendar, override program 24, preview
      `2026-09-15` → Q1, reset to inherit → Q3, delete the test calendar.
- [x] Generate `financial_years` rows when a calendar is created — `save-calendar.php`
      calls `Settings::ensureFinancialYears` for the current year ±3/+5, so a program on
      a new calendar has a year record immediately.
- [x] Backfill dry run (applications → program/cycle, quarter recompute) — report at
      `docs/deployment/sprint-018-backfill-dry-run.md`; applied and verified.

### Phase 0c — Settings UI redesign (shipped local)

- [x] Tabs: General, Financial year, Programs, Front desk.
- [x] Two-column layout: form on the left, live preview on the right.
- [x] Financial-year preview: label, span, quarter ranges, month ribbon.
- [x] Program resolution chain: tenant default to override to effective period.
- [x] Front-desk preview of the reception check-in form.
- [x] `calendar-preview.ts` mirror of the backend maths with 8 unit tests (passing).
- [x] Saving a calendar generates its financial-year rows; deleting it cleans them up
      when nothing references them.
- [x] `docs/architecture/ui-conventions.md` records the pattern and the custom-CSS
      retirement backlog.

### Phase 1 — Program-first grant funding

- [x] Workflow binding: `workflow.program_id` + `workflow.financial_year_id`; the
      existing `grant-2026` workflow (node 2019) is bound to program 24, calendar 1 and
      FY 2026/2027 via `tools/bind-workflow.php` (dry by default, JSON backup saved).
- [x] Stage outcome: `outcome` added to final stages; `approved = success`,
      `declined = failure`. It is editable in the workflow settings screen for final
      stages, and the TypeScript contract carries the optional field.
- [x] New application form requires a program; the API rejects an application without
      one (`422 INVALID_SCOPE`) and stamps the program, calendar, financial year,
      quarter and period date server-side (`helpers/Scope.php`). The create modal lists
      the programs and the server owns the period.
- [x] Applications screen: program + cycle + quarter selector in the header, fed by
      `queries/list-scopes.php` (programs, cycles, per-cycle counts, current period).
      Chips, search, turnover toggles, price filters and the table all read through
      `scopedApplications()`. "Add application" defaults to the program in scope. The
      orphan-pool messaging is gone. Scope and filters persist in `localStorage`.
- [x] Approval flow: `approved` → create/link `companies` row (if absent) → create or
      reactivate the membership with `program_id`, `financial_year_id`, `quarter`,
      `status = active` in the same transaction (`ApplicationPromoter`, used by the
      stage-transition endpoint). If the company or cohort cannot be resolved, the
      status change is rolled back.
- [x] Applicant detail: `queries/get-application-scope.php` supplies program, funder,
      cycle, quarter, stage, outcome and membership; the shell shows them as chips and
      marks success / dead end next to the stage badge.
- [x] Program overview: Total, In progress, Approved, Declined and Closed other for the
      selected cycle, above the status chips.
- [x] Removed the "Promote to cohort" / "Undo import" UI. Approval creates the
      membership now; the backend import/undo commands remain for legacy repair.

### Phase 2 — Company profile context (start, finish in 019)

- [x] Company header: program membership pills + current scope label. `get-company-
      participation.php` now returns the cycle (calendar, year, quarter); the shell shows
      active memberships (then the most recent), with cohort/status in the tooltip and
      `Client · Program · FY · Q` as the scope label.
- [x] Split the profile visually into **Shared identity** and **Program work**. The
      overview now shows shared identity (metrics, profile, compliance, directors) first,
      then a program-work section with its scope and membership.
- [x] Normalized workspace gap: `get-overview.php` returns `legacyStrategy` counts from
      `action_items`. When the normalized totals are zero, the cards are replaced by an
      amber banner ("legacy data not migrated", with links to the Legacy tabs) or a
      neutral "no strategy data yet" state, instead of misleading zeros.
- [x] Legacy strategy migration: previewed then applied for companies 1, 11, 20, 22 and
      26 — 4 SWOT analyses / 34 items and 4 GPS groups / 29 targets, 0 errors, 38
      autosave duplicates skipped. Second preview reports 0 created. Legacy nodes and
      `action_items` are retained as the archive.

---

## Out of scope (Sprint 019–020)

- Global scope bar in the shell and scope-aware APIs for every screen.
- Visitors module, legacy import (3 176 rows), receptionist role. Walk-ins are retired
  as a concept and not migrated.
- Facilities tables (`facilities`, `spaces`, `bookings`, `leases`,
  `service_providers`, `maintenance_tasks`) and their data migration.
- Role matrix enforcement and navigation regroup.
- Removing legacy tabs from the company shell.

---

## Verification

| Check | Expected |
| --- | --- |
| Migration dry run | Every application has program + FY + quarter, or is in the review queue |
| Orphan applications | 0 (queue reviewed) |
| New application without program | API returns 400 |
| Approval | Company + active membership created once, idempotent on retry |
| Same company, two cycles | Two memberships, separate record lists, no mixing |
| Quarter labels | `2025-04` = FY 2025/26 Q1, `2026-11` = FY 2026/27 Q3 (March default) |
| Configurable calendars | Jan, Mar, Apr and Jul all resolve correctly, including quarter boundaries |
| Active FY | FY 2026/2027 only |
| Existing screens | No regression in applications, clients, process tracker, reports |
| Tests | `tools/period-self-test.php` → 35/35 pass (done) |
| Schema rehearsal | Local migration ran clean; 140 companies and 2 628 nodes carry tenant 1 |

---

## Risks

- **Data loss on migration**: all writes are additive first; destructive cleanup is a
  separate, reviewed step with a backup.
- **Duplicate programs**: `FY24 Cohort` / `FY26 Cohort` are programs in `categories`.
  Reclassify only after the dry run confirms membership impact.
- **287 applications have no company**: approval now creates one, but historical
  approved rows may create duplicates if registration numbers are inconsistent.
  Deduplicate on normalised registration number, then name.
- **Quarter confusion**: the stored legacy labels still disagree until the quarter
  recompute runs. Every new write must use `Settings::periodFor()` so the two systems do
  not drift further while the backfill is being prepared.

---

## Next

Sprint 019: global scope bar, scope-aware APIs, company workspace groups.
Sprint 020: visitors module + legacy import + receptionist role + legacy retirement.
