# Discovery 013–016 — The Company Profile, Entrepreneur Loop, Coach Workspace and Reports

> **Program**: Incubator OS — ESD / B-BBEE beneficiary support
> **Status**: Draft — decisions D1–D7 need sign-off before Sprint 013 starts
> **Baseline**: `main` @ `4163b03` (directors, derived ownership, profile UI, production deploy)
> **Inputs**: product conversation of 2026-10-20 — "proper company profile fields", "links for
> entrepreneurs to fill in information", "reports we send out", "reports for coaches", "dashboard
> which is important for the coaches"
> **Sprints**: `Sprint-013.md` → `Sprint-014.md` → `Sprint-015.md` → `Sprint-016.md`

---

## 1. Why this arc

The application already captures a lot, but it captures it in **different places with different
owners**, and it does not yet answer the first question a coach or a funder asks:

> *Who is this business, what does it sell, to whom, at what price — and is it getting better?*

Today:

- The company record holds identity, contact, compliance and a `description` column
  (`companies` in `api-incubator-os/db.sql:311-348`). The column **is** in
  `CompanyRepository::WRITABLE` (`:150`) but it is absent from `UpdateProfileRequest` and never
  mapped in `UpdateProfile`, so it is unreachable through the capability path. Sprint 011 already
  specified exactly this fix (`Sprint-011.md:395-396`) and it is still unchecked; **Sprint 013
  supersedes that task and the editor task at `Sprint-011.md:510`.** **Sector** (`industry_id`) exists
  (FK `fk_companies_industry`, `db.sql:4452`) but the profile editor never shows it. **Buyer type**,
  **products** and **pricing** do not exist as persisted company facts at all. A `target_market`
  value exists only inside legacy `company_vision` nodes (`db.sql:2576`) — see D7.
- Products, pricing and target customers are asked in the built-in form template
  (`src/app/admin/form-templates/built-in-templates.ts:101`, `:588`) and in the coaching guide
  (`src/app/components/coaching-guide/products-services.component.ts`), but those answers live in
  `nodes` / component memory and never become profile facts.
- The entrepreneur self-service pattern already exists — but only for financial indicators
  (`/financial/:token`, `capabilities/financial-indicators/Repository/FinancialIndicatorLinkRepository.php`).
  There is no way to ask an entrepreneur to complete or refresh their profile.
- Reporting is per-company and client-side (`src/services/pdf/*` posts HTML to `docs.tybo.co.za/pdf.php`).
  There is no report catalogue, no delivery log, and no scheduled distribution.
- The home screen is an aggregate reports page (`ReportsOverviewComponent`) built on the legacy
  `CohortReports` model (`api-incubator-os/api-nodes/reports/dashboard.php`). It shows programme
  totals, not **whose companies need attention this week**.
- There is **no Coach role** in the system and no coach-to-company assignment. The codebase says so
  explicitly (`api-incubator-os/helpers/AuthGuard.php:67`). Any "coach dashboard" that ignores this
  will either invent a role or show every company to everyone.

This arc fixes the foundation (profile), then closes the loop with the entrepreneur, then gives the
coach a workspace, then turns the data into reports.

---

## 2. The four sprints

| Sprint | Name | Question it answers | Primary output |
| --- | --- | --- | --- |
| **013** | Company Profile 360 | *Who is this business and what does it sell?* | Complete, structured, scored company profile |
| **014** | Entrepreneur Self-Service | *How does the entrepreneur keep it current without a coach retyping it?* | Secure, resumable submission links + review/apply |
| **015** | Coach Workspace | *Which companies need me this week, and why?* | Portfolio dashboard + explainable company health |
| **016** | Reports & Distribution | *What do we send to entrepreneurs, coaches and funders?* | Report catalogue, generation, delivery log, schedules |

Sequential, but not rigidly blocked:

```
Sprint 013 ──> Sprint 014 ──> Sprint 015 ──> Sprint 016
   profile        submissions      dashboard       reports
      │                │               │              │
      └── completeness ┴── change sets ┴── health ────┘
```

Sprint 015 consumes 013's `ProfileCompleteness` and 014's request statuses. Sprint 016 consumes
everything. Do not start 015's health scoring before 013's completeness projection exists.

---

## 3. Product principles

1. **The company profile owns current business facts.** Assessments, forms, coaching notes and
   submissions *observe* or *propose*; they never silently overwrite the profile. (Already the
   decision in `Discovery-011-012.md:117-131`.)
2. **Derived, never typed.** Ownership is derived from directors; profile completeness and company
   health must be derived from stored facts with a visible reason for every component. No one types
   a "health score".
3. **Every flag explains itself.** The ownership work established the pattern: a boolean plus a
   human-readable reason plus the contributing record IDs. Health, completeness and risk use the
   same shape.
4. **One truth per fact.** Sector is the existing `industries` taxonomy — not a new sector list.
   Buyer type is one enum. Products live in one table.
5. **Reuse the proven patterns.** Capability folders + thin endpoints, `TransactionManager`,
   `AuthGuard`, `.sw-*` popup contract, `app-icon`, `ViewStateService`, session auth.
6. **Small, resumable asks.** An entrepreneur should never face a 40-field form in one sitting.

---

## 4. Decisions to sign off

| # | Decision | Recommendation | Why |
| --- | --- | --- | --- |
| **D1** | "Coach" identity | **Do not add a Coach role.** Keep `Advisor`/`Staff`/`Coordinator`/`System Administrator` and introduce `company_assignments` (user ↔ company, role `lead`/`support`/`reviewer`). "Coach" is a display label on the assignment. | The system deliberately has no Coach role (`AuthGuard.php:67`). Adding one duplicates Advisor and breaks every existing guard. Assignments are needed regardless of the label. |
| **D2** | Where the profile lives | **Own tab** `/company/:id/profile` (position 2, after Overview), with a compact summary + completeness card on Overview. | The Overview is already dense. Directors got their own tab for the same reason. |
| **D3** | What a submission does | **Never auto-applies.** A submission creates a `submission_change` with a field-level diff; an authorised user reviews and applies. Applying writes a profile revision. | Prevents an entrepreneur (or a stale link) from overwriting verified facts. Matches principle 1. |
| **D4** | Health score | **Derived and explainable**, 0–100, five weighted components, each returning a reason + evidence. | A number without reasons is not actionable and cannot be defended to a funder. |
| **D5** | Server-side reports | Reuse the existing HTML→PDF service (`docs.tybo.co.za/pdf.php`) from the **backend**, store generated files outside the web root, serve via an authenticated/signed download. Fall back to a secure HTML report link. | No composer dependencies in `api-incubator-os/`; the client already depends on this service. |
| **D6** | Sector taxonomy | Reuse `industries` (`parent_id` hierarchy). Store the most specific active industry in `companies.industry_id`; display the full path. | The taxonomy already exists, is maintained in Admin → Industries, and is used for reporting. |
| **D7** | `target_market` source of truth | Make `companies.target_market` **canonical**. A legacy `company_vision` node's `target_market` is a **suggestion only**: the profile UI pre-fills it when the column is empty and the **coach confirms** it. Nothing is copied automatically. The node stays readable for history but is no longer authoritative. | A node already stores `target_market` (`db.sql:2576`, read at `strategy-tab.component.ts:250` and `vision-mission-section.component.ts:93`). Adding a second field with no reconciliation rule would violate the plan's own "one truth per fact" principle. **The automatic copy was withdrawn after review** (Sprint 013 Phase 1): the only `company_vision` node in the live data is demo content that describes a *different* business — node 1916 says "GreenCart … Cape Town … grocery delivery", `target_market` "Health-conscious urban families", `last_updated` 2025-08-07, while its company 3 is "Amatshana Holdings", `service_offering` "Fast Food", industry "Food", created 2025-08-21 (14 days *after* the node). Copying it would have written a **wrong fact** into a live profile. Suggest-and-confirm matches principle 1 and D3. |

If D1 is rejected and a real `Coach` role is added, Sprint 015 Phase 1 changes: the role replaces
`assignment_role` for scoping, but `company_assignments` still carries the portfolio. Do not add a
role *and* leave access unscoped.

If D7 is rejected in favour of keeping the node authoritative, Sprint 013 must **drop**
`companies.target_market` from its schema and read the vision node instead — but then completeness,
profile revisions and submissions all need a node-read path, so the column is the cheaper truth.

---

## 5. Current-state audit (what exists, what is missing)

| Area | Exists today | Gap this arc closes |
| --- | --- | --- |
| Company identity | `companies.name`, `trading_name`, `registration_no`, contact block, address, `industry_id` | Sector not surfaced; `description` 255 chars, in `WRITABLE` but missing from the DTO/mapping; no website/founded year |
| Positioning | `service_offering` (one line); `target_market` only inside `company_vision` nodes | No long description; buyer type has no home; target market has two potential homes (D7) |
| Offerings | Coaching-guide demo (in memory); form-template questions; `service_offering` text | No persisted products/services, no price, no active/inactive state |
| Profile quality | Financial summary has `capturedMonths`/`activeMonths` | No profile completeness, no gap list |
| Entrepreneur input | Financial indicator request link (`nodes` type `financial_indicator_request`, 7-day, single-use), `/financial/:token`, email dialog | Not generic; no profile scope; no drafts; no review/apply; no request inbox |
| Coach view | Aggregate `ReportsOverview` + `CohortReports` (programme/cohort totals) | No per-coach portfolio, no assignment, no attention queue, no explainable health |
| Company 360 | Overview + Directors + Assessment + SWOT/GPS/Results + Sessions + Compliance + Financial Indicators | No "at a glance" strip; health not summarised |
| Reporting | Client-side PDF exports (assessment, financial, SWOT, action plan, GPS), executive report, grant reports | No catalogue, no server generation, no delivery log, no schedules, no entrepreneur-facing report |
| Auth scoping | `auth_require_company_access` (admins all, others own company) | No staff-to-company assignment; Advisor is treated as a regular user and cannot access client companies |

### Two facts that shape the health model

- **Financial completeness cannot be inferred from zero-filled months.** `m1…m12` default to `0.00`
  and `total_amount` is a generated `COALESCE`, so an all-zero row looks identical to a real zero
  (`api-incubator-os/migrations/README.md:98-113`). `FinancialSummary.capturedMonths` does **not**
  solve this: it counts months where the value is `> 0`
  (`CompanyRepository.php:66-84`), so a genuine zero-revenue month still looks uncaptured, and
  `activeMonths` is just `row_count × 12`. **Do not use either as a completeness or recency signal.**
  Monthly recency must come from the per-month `nodes` financial-indicator records
  (`data.meta.financialYear` + `data.meta.month`), which is what the Financial Indicators screen
  actually stores.
- **`meta.month` is a calendar month, 1 = January.** The picker is `{ value: 1, label: 'January' } …
  { value: 12, label: 'December' }` (`financial-form.component.ts:115-120`), and
  `AnnualReportResponse::monthNameToNumber` maps `'January' => 1`
  (`AnnualReportResponse.php:33-36`). `MONTH_ORDER = ['March' … 'February']` is a **display ordering**
  for the annual table, not a storage encoding. Any FY conversion must not assume `1 = March`.
- **Sessions store no schedule.** Upcoming sessions resolve through
  `sessions.calendar_event_id → calendar_events` (`migrations/2026-09-23-sessions.sql:87-125`).
  A dashboard must not read a `sessions.start_at` that does not exist.

### Security incident found during the audit

The plan's original "harden `mail/send.php`" note was **wrong about the architecture** and
**understated the exposure**. `api-incubator-os/mail/` is a **self-contained app root** (its own
`config/` and `vendor/` with PHPMailer), deployed to a **different host**
(`https://mail.rbttacesd.co.za/send.php`, called directly from the browser in
`src/services/email/email.service.ts:22`). It has:

- **no authentication** — anyone on the internet can send arbitrary mail through the organisation's
  SMTP account, with a forced BCC to `accounts@tybo.co.za` (an open relay + spam/phishing vector);
- **SMTP credentials committed in plaintext** (`mail/send.php`), which means the secret is in git
  history and must be **rotated**, not merely moved;
- **dead escaping** — `$message = htmlspecialchars(...)` is immediately overwritten with the raw
  value (`send.php`), so HTML injection into the mail body is remotely triggerable;
- no rate limit and no recipient allow-list.

`mail/config/headers.php` returns `Access-Control-Allow-Origin: *`, so a session-cookie fix cannot
work cross-origin. The correct fix is to stop the browser calling the mail host at all and proxy
through the authenticated API with a shared secret. This is tracked as
[`Incident-001-mail-relay.md`](Incident-001-mail-relay.md) and must be handled **before** Sprint 014,
not inside it.

The same audit found that `api-incubator-os/config/Database.php` also carries a committed production
password. Rotation is an operator action and is listed in the incident file.

### Legacy link storage

The existing financial-indicator request link is 256-bit and 7-day, but the **raw token is stored in
plaintext** in `nodes.token` (`FinancialIndicatorLinkRepository.php:22`). Sprint 014 hashes tokens in
the new capability and deliberately leaves the legacy path working; a follow-up must migrate or
invalidate remaining legacy rows once no live links remain.

---

## 6. Data ownership after this arc

| Fact | Owner | Written by | Read by |
| --- | --- | --- | --- |
| Identity, sector, positioning, market | `companies` (Sprint 013) | `UpdateProfile` + apply-submission | Profile, Overview, reports, dashboard |
| Products, services, prices | `company_products_services` (013) | product commands + apply-submission | Profile, coaching guide, reports, dashboard |
| Profile completeness | derived (013) | — | Profile, Overview, dashboard |
| Entrepreneur submissions | `submission_links` / `submission_drafts` / `submission_changes` (014) | public endpoints + review commands | Profile request panel, dashboard |
| Coach assignment | `company_assignments` (015) | admin assignment screen | portfolio scope, nav, reports |
| Company health | derived (015), snapshots nightly | — | dashboard, reports |
| Report artefacts | `report_runs` / `report_deliveries` (016) | report commands + cron | reports UI, email |

**Never duplicated:** director ownership (already derived), compliance score, financial indicators,
GPS/Results. Reports and dashboards *read* these; they do not re-store them.

**Reconciliation (D7):** a `company_vision` node's `target_market` is a **suggestion**, never an
automatic copy. Sprint 013 Phase 1 (run order #29) **reports** the candidates read-only, with a
corroboration signal (`name_mentioned`) so a node that never mentions the company's own name is
flagged for review before it is even offered as a pre-fill. The coach confirms; the confirmed value
is written to `companies.target_market` by `UpdateProfile` and nothing else. The vision UI
(`strategy-tab`, `vision-mission-section`) reads the company profile afterwards. The node is kept
for history but is no longer authoritative.

**Migration run orders.** The highest applied order is **#26** (`migrations/README.md:54`) and
Sprint 012 has reserved **#27–#28** (`Sprint-012.md:311-312`). This arc therefore reserves:

| Sprint | File | Run order |
| --- | --- | ---: |
| 013 | `2026-10-20-company-profile-360.sql` | **#29** |
| 014 | `2026-10-21-submissions.sql` | **#30** |
| 015 | `2026-10-22-company-assignments.sql` | **#31** |
| 016 | `2026-10-23-reports.sql` | **#32** |

Verification scripts live in **`docs/deployment/`** (the existing convention:
`verify-007-008-compact.sql`, `verify-all-compact.sql`), not under `migrations/`.

---

## 7. Locked architecture (do not redesign)

- `capabilities/{feature}/` + thin `api/{feature}/queries|commands/*.php`. **No new `api-nodes/`
  business logic.**
- `helpers/AuthGuard.php` + `helpers/Session.php`; tenant is server-derived (`1`).
- `core/Infrastructure/TransactionManager.php`; one transaction per command.
- `database` access via repository classes; no SQL in controllers.
- Angular standalone components, lazy routes under `CompanyShellComponent`, signals, `ViewStateService`.
- `.sw-modal` contract: fixed header/footer, scrollable body, **never close on backdrop click**.
- `app-icon` semantic names only (Font Awesome is forbidden in new work).
- Migrations: new dated, idempotent SQL files; never edit an applied migration; add rollback notes.
- `config/Database.php` and `mail/` credentials are production-specific and are **never uploaded**.
  New config must follow the same never-upload discipline. Note that `api-incubator-os/mail/` is a
  separate mini-app with its own `config/` and `vendor/`; configuration for it belongs at
  `api-incubator-os/mail/config/mail.php`, not in the API's `config/`.
- **Legacy reuse is explicit.** `api-nodes/industry/*` is node-era code, but it is the only source for
  the industries taxonomy (`list-industry-tree.php`). Sprint 013 may consume it read-only; it must not
  add business logic there.

---

## 8. Risks and mitigations

| Risk | Mitigation |
| --- | --- |
| Profile becomes a second source of truth beside form answers | One-way flow: profile owns; forms/submissions propose. Reports read the profile. |
| Coach dashboard shows everything to everyone | Explicit scope resolver + assignment table + tests for Advisor/Staff/Director/Admin |
| Health score becomes a vanity metric | Reasons + evidence on every component; thresholds configurable in one class |
| Public submission links leak company data | 256-bit tokens stored hashed, scope-bound, expiring, revocable, rate-limited, audit-logged |
| Report generation blocks shared hosting | Queue/CLI worker, bounded batch size, timeout, retry, failure surfaced in the UI |
| A stale link overwrites coach-verified facts | Review/apply with diff + conflict detection; never auto-apply |
| Scope creep into "AI enrichment" or document vaults | Explicit Out of Scope in every sprint |
| `target_market` exists in both a node and a column | D7: column canonical; the node value is a suggestion the coach confirms, never an automatic copy; the vision UI switches to the profile |
| External PDF renderer (`docs.tybo.co.za`) is not in this repo and may be unavailable | Timeout + bounded retries + `%PDF-` validation + HTML fallback; confirm server-to-server reachability before Phase 2 ships |
| Report storage path may not be writable outside the web root on shared hosting | Confirm the writable path in Phase 1; fall back to a deny-all `.htaccess` plus random filenames and signed downloads |
| Committed SMTP/DB secrets | `Incident-001` — rotate first, then remove from the working tree; history remains and is accepted only after rotation |

---

## 9. What "good" looks like at the end

- A coach opens `/portfolio` and sees their assigned companies ranked by need, each with the reason
  ("no financials captured for 2 months", "B-BBEE expired 12 days ago", "profile 45% complete").
- A coach opens a company and understands the business in one screen: sector, what it does, who it
  sells to, what it sells, prices, ownership, compliance, financial trend, next session.
- A coach sends one link; the entrepreneur completes or refreshes their profile on a phone, saves
  progress, and submits. The coach reviews a diff and applies it.
- A funder receives a programme report with the same numbers the coach sees — because both read the
  same derived projections.
- Nothing is retyped twice, and no number is stored twice.
