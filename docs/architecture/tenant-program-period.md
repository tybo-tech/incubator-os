# Tenant, Program and Period model

Status: proposed (Sprint 018)
Date: 2026-11-29

This document defines the spine of Incubator OS: **who owns the data**, **which
program it belongs to**, and **which year and quarter it happened in**. Every screen,
API and report must be able to answer those three questions before it shows a number.

---

## 1. The problem being solved

Verified against the local database on 2026-11-29:

| Finding | Evidence |
| --- | --- |
| Applications are not attached to a program | `nodes` has **342** `grant_application` rows; their JSON keys contain `workflow_id`, `status`, `status_history` — no `program_id`, no `client_id`, no year/quarter |
| Most applicants are not even companies yet | **287 of 342** applications have `company_id = NULL`; only the 55 that reached "Business Process" are linked |
| The hierarchy is hard-coded into one table | `categories` is a single table with `type enum('client','program','cohort','metric')` and `parent_id`; clients = funders, programs hang off clients, cohorts off programs |
| Membership is denormalised and late | `categories_item` (134 rows) stores `client_id`, `program_id`, `cohort_id`, `company_id`, `status` — a company only gets a program when someone promotes it to a cohort |
| Tenancy is a stub | `tenant_id` exists on 14 tables (default `1`) but **not** on `nodes`, `companies`, `users`, `swot_items`, `gps_targets`, `achievements`; there is no `tenants` table |
| Period is three different conventions | `financial_years` is **March–February**; `company_financials` labels `2025-04` as **Q2** (calendar quarters); `financial_checkin` nodes label `2024-04..06` as **Q1** (April start) |
| The active year is stale | `financial_years` still marks **FY 2024/2025** active; FY 2026/2027 (id 8) is not |
| Visitors are outside the system | Legacy `rbttacesd.co.za/admin/visitors` holds **3 176** check-ins with date, name, organisation, reason (`Meeting`, `Training`, `Other`, `Work`), email, phone, signature — no link to company, program, or appointment |
| The legacy "View" action is broken | Visitor "View" links resolve to `/admin/rooms/id-...` (room records), not the visit |

The result is the exact weakness the centre describes: two entrepreneurs in two
programs produce one unlabelled pile of data in the company profile.

---

## 2. The hierarchy

```
Tenant                     R-BTT ACESD (the centre; the isolation boundary)
└── Client                 the funder — e.g. South32, SEFA, ZCCI
    └── Program            the enduring programme — e.g. "South32 ESD Grant"
        └── Cycle          Program × Financial Year (+ optional intake quarter)
            ├── Application     one intake record, own workflow + outcome
            ├── Cohort          optional grouping of approved companies
            └── Membership      Company × Program × Cycle, with status + dates
                └── Company     the entrepreneur's business (shared identity)
                    └── Records targets, results, financials, sessions, visits —
                                each stamped with program + period
```

### Two kinds of company data (this is the core rule)

| Kind | Examples | Scoped by |
| --- | --- | --- |
| **Company identity** — shared across every program | legal name, registration, directors, contact details, compliance certificates, industry, address | `tenant_id` + `company_id` |
| **Program work** — never mixed between programs | application, SWOT, targets, results, financial measurements, sessions, coaching notes, visits, funding, purchases | `tenant_id` + `company_id` + `program_id` + `financial_year_id` + `quarter` |

The company profile therefore has two zones: a **shared header** (identity) and a
**scoped workspace** (program work) that always renders "Program · FY · Quarter".

---

## 3. Period — fully configurable

The financial year is **configuration, not code**. Nothing in the UI or API may
hard-code March, April or January.

### Configuration objects

| Object | Field | Meaning |
| --- | --- | --- |
| `fiscal_calendars` | `start_month` | 1–12. `1` = Jan–Dec, `3` = Mar–Feb, `4` = Apr–Mar, `7` = Jul–Jun |
| | `label_format` | e.g. `FY {start}/{end_short}` → "FY 2026/27"; a calendar-year tenant can use `FY {start}` |
| `tenant_settings` | `fiscal_calendar_id` | the tenant default, applied when a program has no override |
| | `program_durability` | `annual`, `perpetual` or `custom` |
| `program_settings` | `fiscal_calendar_id` | optional override — a funder whose year is Jul–Jun |
| | `durability` | `inherit` (default), `annual`, `perpetual`, `custom` |
| | `start_date`, `end_date` | explicit program life, independent of the fiscal year |
| | `default_workflow_id` | the stage engine this program uses |

**Resolution order is always program → tenant → system default.** A program with no
override follows the tenant; a tenant with no setting falls back to March–February.
The backend resolves it; the browser never sends a financial year or quarter.

### Durability

| Value | Meaning | New intake next year |
| --- | --- | --- |
| `perpetual` (default) | one enduring program, one cycle per financial year | same program, new cycle |
| `annual` | a program belongs to a single financial year | new program row |
| `custom` | explicit `start_date`/`end_date` | new program row when the window closes |

### Maths

For a date `d` and start month `s`:

```
fy_start_year = (month(d) >= s) ? year(d) : year(d) - 1
quarter       = floor(((month(d) - s + 12) % 12) / 3) + 1
period_start  = fy_start_year-s-01
period_end    = period_start + 1 year - 1 day
```

On 29 Nov 2026 the tenant default (March) yields **FY 2026/27 · Q3 · 1 Sep–30 Nov 2026**.
Under an April calendar the same date is also Q3, and under a July calendar it is Q2.
A date that separates all three is **15 September 2026**: March gives Q3, April gives
Q2, and July gives Q1. That is why a record stores the resolved `fiscal_calendar_id`
alongside the year and quarter — the numbers are meaningless without the calendar that
produced them.

Implemented in `api-incubator-os/helpers/Period.php` and resolved through
`api-incubator-os/helpers/Settings.php`. Proven by
`api-incubator-os/tools/period-self-test.php` (35 checks across Jan, Mar, Apr and Jul
calendars, quarter boundaries and a leap day).

### Scope object

Every list, KPI and report receives the same object:

```ts
interface Scope {
  tenantId: number;
  programId: number | null;   // null = all programs the user may see
  financialYearId: number;
  quarter: 1 | 2 | 3 | 4 | null; // null = whole year
}
```

Defaults come from the user's last choice (persisted per user), falling back to the
current FY and quarter. The scope is visible in the shell at all times.

**Write-time enforcement, implemented locally on 2026-11-29.** The browser shows a
program picker; the server decides the period. `helpers/Scope.php` resolves
`program_id → calendar → financial year → quarter → period_date` from the payload and
the intake date, and `api-nodes/node/add-node.php` writes those columns. A
`grant_application` without a program is rejected with `422 INVALID_SCOPE` and is never
stored as an orphan. Node types outside a program are written unchanged. Tenant
resolution lives in `Settings::tenantId()`: the first active tenant until sign-in
carries a tenant. `tools/scope-self-test.php` proves rejection, stamping and the
approval transaction, and rolls everything back.

---

## 4. Program membership

A company joins a program **once**, at application time. There is no later "move them
into a program" step.

```
application (program, cycle) → approved → membership(active) → company record
```

`memberships` (today `categories_item`) carries:

| Field | Meaning |
| --- | --- |
| `tenant_id`, `client_id`, `program_id`, `cohort_id` | where the company belongs |
| `company_id` | the business |
| `financial_year_id`, `quarter` | the cycle it joined |
| `status` | `applied` → `active` → `completed` / `withdrawn` / `declined` |
| `joined_at`, `left_at`, `notes` | lifecycle |

Rules:

- A company may have **many memberships** (one per program cycle). That is how one
  entrepreneur can be in the 2025 grant and the 2027 accelerator without mixing data.
- A record may only reference a program the company is a member of.
- Leaving a program sets `left_at`; it never deletes history.

---

## 5. Stage engine

The existing workflow engine (`nodes.type = 'grant_workflow'`) is good and is kept:
stages with `type` (`entry` / `validation` / `review` / `evaluation` / `final`),
actions with explicit targets, and `previous` for reopen.

Two changes:

1. **Bind the workflow to a program cycle.** `workflow.program_id` + `workflow.financial_year_id`;
   applications inherit both. A new intake year gets a new cycle, not a new workflow clone.
2. **Give final stages an outcome.** Add `outcome: 'success' | 'failure' | 'neutral'`
   so a stage can be a dead end (withdrawn), a success (approved), or closed for another
   reason. The UI can then show "Dead end" and "Success" markers on the stepper, and
   reports can count outcomes per stage — which is exactly the "where do applicants
   get stuck" question.

Applications and stages remain configurable per program through the existing
`workflow-settings` screen.

**Implemented locally on 2026-11-29.** Workflow node 2019 (`grant-2026`) is bound to
program 24, calendar 1 and financial year 8, and its final stages carry
`approved = success` and `declined = failure`. The change is made by
`api-incubator-os/tools/bind-workflow.php` (dry by default, JSON backup written outside
the web root) and reversed with `--unbind`.

**Approval is the only promotion.** `services/grant-applications/GrantApplicationService`
checks the target stage's outcome; `ApplicationPromoter` then links the company (already
linked → registration → exact name → create, when the tenant allows it) and creates or
reactivates the membership in the application's program, cohort and period. Both happen
in one transaction with the status change: if the company or cohort cannot be resolved,
nothing is written. `tools/promote-approved-application.php` uses the same service for
repairs.

---

## 6. Roles and visibility

| Role | Sees | Can do |
| --- | --- | --- |
| System Administrator | all tenants | everything, tenant and user management |
| Tenant Administrator | own tenant | programs, clients, users, settings |
| Programme Manager | own programs | applications, stages, cohorts, reports |
| Advisor / Coach | assigned companies | sessions, coaching, targets, results |
| Receptionist | front desk only | check visitors in/out, book rooms |
| Judge / Panel | assigned applications | scoring and notes only |
| Director (entrepreneur) | own company | own profile, own records, own visits |
| Funder / Viewer | assigned program | read-only reports |

The receptionist role is the reason visitors must move into the main system: it is a
small, safe surface (check in, check out, select company/program/purpose) that does not
expose the rest of the platform.

---

## 7. Visitors (replacing the legacy module)

There is one front-desk concept: a **visit**. Walk-ins are not a separate module — an
unplanned visitor is simply a visit with no `calendar_event_id`, which is exactly why
the staff stopped using the legacy walk-ins screen. The 760-row walk-ins dashboard is
not migrated; the 3 176 visitor records are.

| Field | Notes |
| --- | --- |
| `tenant_id`, `company_id` (nullable), `program_id` (nullable) | links the visit to a business and a program |
| `calendar_event_id` (nullable) | the appointment or room booking that explains the visit; `NULL` = unplanned |
| `visitor_name`, `visitor_email`, `visitor_phone`, `organisation_text` | raw capture, so an unplanned visitor works before a company exists |
| `purpose_id` | tenant-configurable list; ships with `meeting`, `training`, `interview`, `appointment`, `program`, `delivery`, `work`, `other` |
| `host_user_id` | who they came to see (required when `tenant_settings.visitor_require_host = 1`) |
| `checked_in_at`, `checked_out_at`, `signature_url`, `badge_no` | front-desk facts |
| `matched_company_id`, `match_method` | how the visitor was matched to an existing company |

Tenant settings decide how strict the front desk is: `visitor_require_host`,
`visitor_require_purpose`. Defaults are both on; a centre can relax them.

Migration: import the 3 176 legacy visits, match on organisation/email/phone to
`companies`, keep unmatched rows as `prospect` visits. Analytics and CSV/PDF exports
from the current Visitors page are kept and re-pointed at the new table.

Naming note: the legacy app's **"Tanants"** menu means *building tenants / room
occupants*, not the platform tenant. In the new system they are **occupants** or
**leases** — never `tenants`.

---

## 8. What changes on screen

- **Shell scope bar** (always visible): `Tenant · Program · FY · Quarter`, plus a
  "whole year" option. Persisted per user.
- **Main navigation** collapses to: Portfolio, Programs, Work (Calendar · Tasks ·
  Sessions), Front Desk (Visitors), Admin.
- **Company workspace** becomes: shared header + tabs grouped as
  *Diagnose · Plan · Execute · Measure*, each filtered by the scope bar. Legacy tabs
  are removed from navigation (code kept, per project rules). **Implemented locally on
  2026-11-29:** the header shows program membership pills (active first, cohort and
  status in the tooltip) and a `Client · Program · FY · Q` scope label sourced from
  `categories_item`. The overview is split into **Shared identity** (metrics, profile,
  compliance, directors) and **Program work** (the normalized strategy cards). When the
  normalized workspace is empty, the cards are replaced by a banner that reports how
  many legacy SWOT/GPS rows exist and links to the Legacy tabs — no misleading zeros.
- **Applications** always open inside a program cycle: "Grant Funding 2026 · FY 2026/27 ·
  Q1 · Applied (96)". No orphan pool. **Implemented locally on 2026-11-29:** the header
  selector is fed by `api/grant-applications/queries/list-scopes.php`, and the outcome
  strip (Total / In progress / Approved / Declined / Closed other) plus every chip counts
  inside the selected cycle. The manual "Promote to cohort" screen is gone; approval
  creates the membership, so promotion is no longer an operator step. The applicant
  header reads `queries/get-application-scope.php` and shows program, cycle, stage,
  outcome and membership status.

---

## 9. Migration rules

1. Every existing row gets `tenant_id = 1` (R-BTT ACESD).
2. All 342 applications are assigned to a program by year of `created_at`, with the
   unmatchable ones going to a "Needs review" queue rather than being guessed.
3. Existing `categories` programs are kept as-is for the first pass. **Resolved locally on
   2026-11-29:** `FY24 Cohort` was not mistyped — it owns cohort 6 and 39 memberships, so
   it was renamed `Grant Funding 2024`. The two empty programs `FY26 Cohort` and
   `FY26/27 Cohort` became cohorts under `Grant Funding 2026`. Nothing was deleted.
   `Maintenance Dashboard` (another client) was left alone pending evidence.
4. `company_financials.quarter` and any other stored quarter is recomputed from
   `period_date` with the **configured** calendar (tenant default March; program override
   where set). **Applied locally on 2026-11-29:** 308 of 453 financial rows corrected,
   9 nulls filled, 134 memberships given their cycle (program 24 members take the
   application's cycle), 0 node changes. `tools/recompute-quarters.php` is idempotent.
5. `financial_years.is_active` is corrected to FY 2026/2027.
6. Legacy visits are imported with a source id for idempotent re-runs. Legacy
   walk-ins are not imported.
7. Tenant 1 is seeded with a March–February calendar; every existing financial year
   is attached to it. A program that follows a different year gets its own calendar
   row through configuration — no code change.

No production data is touched until the migration is rehearsed against a restored copy
and the dry-run report is reviewed.

---

## 10. Decisions (locked 2026-11-29)

1. **Everything is configuration.** Tenant defaults are applied when the tenant is
   created; a program may override the calendar, durability and dates. No financial
   year logic is hard-coded in screens or endpoints.
2. **Calendar options are data.** January–December, March–February, April–March,
   July–June and any other 12-month start are supported by the same helper.
3. **Program durability is configuration**, defaulting to `perpetual` (one program,
   a new cycle each year). `annual` keeps the current one-program-per-year behaviour
   for funders who require it.
4. **Facilities move into this system.** Their structure is treated as data
   (`facilities → spaces → bookings → leases → service providers → maintenance`), not
   as a hard-coded module.
5. **Walk-ins are retired.** A visitor is a visitor; unplanned visits are simply visits
   without an appointment.
6. **Tenant default is March–February**, because that is what the existing
   `financial_years` data already uses. It is a seed value, not a rule.

---

## 11. Facilities

The legacy structure was inspected read-only and is small enough to model cleanly.

```
facility (building)
└── space        a room, hot desk, workshop or office (legacy "Rooms")
    ├── booking  a dated reservation (legacy "Bookings": 109 rows)
    ├── lease    an occupant/rental (legacy "Rentals": 13 rows, "Tanants": 125 rows)
    └── maintenance task (legacy "Maintenance checklist")
service_provider  external suppliers (legacy "Service Providers": 9 rows)
```

| Table | Fields carried over from the legacy screens |
| --- | --- |
| `facilities` | building name, location, address, status |
| `spaces` | name ("Training room 1", "Hot desk 2"), kind (`room`/`hot_desk`/`workshop`/`office`), capacity, availability |
| `bookings` | title, host user, company/program (nullable), space, start, finish, attendees, status, `calendar_event_id` |
| `leases` | space, company, contact person, contact cell, lease start, lease duration, type (`workshop_tenant`, `office_tenant`, …), status, notes |
| `service_providers` | name, category, contact, phone, email, status |
| `maintenance_tasks` | facility/space, title, checklist, due date, assigned user, status |

Rules:

- A booking is a calendar event plus a space; it can exist without a company.
- A lease can link to a company (the entrepreneur's business) or to an external
  occupant (name + contact only).
- Visitors can link to a booking or a lease, which is how "who is in the building and
  why" becomes answerable in one query.
- Occupants/leases are never called `tenants` in code or UI.
