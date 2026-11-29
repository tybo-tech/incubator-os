# Sprint 019 — Program-aware shell and company workspace

> **Program**: Incubator OS — ESD / B-BBEE beneficiary support
> **Status**: Planned
> **Spec**: `docs/architecture/tenant-program-period.md`
> **Depends on**: Sprint 018 (tenant/program/period spine, migration #30 and #31)
> **Previous work (locked)**: program-first applications, approval creating the
> membership, scoped applications screen, company membership context, normalized
> legacy migration

---

## Objective

Sprint 018 made every record know its program cycle. This sprint makes the **interface
follow the data**: one scope at the top of the app, a company workspace grouped by the
work it supports, and roles that decide who sees which surface.

1. The shell owns the scope (`Tenant · Program · FY · Quarter`) and every screen reads it.
2. The company workspace is grouped into *Diagnose · Plan · Execute · Measure*, with
   Legacy kept but out of the primary path.
3. Visibility follows the role, not the route: a director sees their company, a funder
   sees their program read-only, reception sees the front desk.
4. The visitor model is built on visits, so the legacy walk-ins module can retire.

---

## Scope

### Phase 0 — Carried over from 018 (done)

- [x] Tenant scoping for the remaining domain tables — migration
      `2026-11-29-tenant-scope-remaining.sql` (run order #31), 28 stores.
- [x] Legacy strategy migration for companies 1, 11, 20, 22 and 26 — 4 analyses /
      34 items, 29 GPS targets, 0 errors, idempotent second preview.

### Phase 1 — Global scope bar

- [ ] A shared `ScopeService` in Angular: `programId`, `financialYearId`, `quarter`,
      persisted per user; resolution chain program → tenant → current period.
- [ ] Shell scope bar, always visible: `Tenant · Program · FY · Quarter`, with a
      "whole year" quarter option and a "all programs" option for administrators.
- [x] "All programs / All cycles" in the applications selector: an explicit choice is
      persisted (including `null`), and the cycle select becomes "All cycles".
- [ ] Feed it from one place. Either promote
      `api/grant-applications/queries/list-scopes.php` to a shared
      `api/scope/` capability or add a sibling endpoint; no per-screen copies.
- [ ] Applications screen reads the global scope instead of its own local state.
- [ ] Company workspace header states the scope and links back to the program.
- **Acceptance**: change the scope once in the shell; applications, applicant detail
  and the company header all follow; the choice survives a reload.
- **Coordination**: `app-shell.component.*` and `nav.component.*` belong to a parallel
  session. Agree the insertion point before editing them.

### Phase 2 — Grouped company workspace

- [ ] Tab groups, routes unchanged:
      - **Diagnose**: Overview, Assessment, SWOT Workspace, Targets, Results
      - **Plan**: Coaching / Guide
      - **Execute**: Calendar, Sessions, Purchases, Seed Funding
      - **Measure**: Financial Indicators
      - **Shared**: Directors, BEE Compliance
      - **Legacy**: Financial (Legacy), SWOT (Legacy), GPS (Legacy)
- [ ] Group separators/labels in the tab bar; overflow menu keeps the same order.
- [ ] Legacy group is last and visually muted; it stays reachable until the centre
      signs off on removal.
- [ ] Tabs not relevant to the current program are hidden (e.g. grant tabs on a
      non-grant program), with a note instead of a dead end.
- **Acceptance**: no route changes, every existing tab still reachable, and the primary
  path reads left to right.

### Phase 3 — Roles and visibility

- [ ] Backend guards per capability: System Administrator, Tenant Administrator,
      Programme Manager, Advisor/Coach, Receptionist, Judge/Panel, Director,
      Funder/Viewer (see architecture §6).
- [ ] Director: own company, own records, own visits only.
- [ ] Funder/Viewer: read-only for the assigned program, no edits.
- [ ] Receptionist: front desk only (visits), no company or financial access.
- [ ] Hide navigation a role cannot use; never rely on hidden links for security.
- **Acceptance**: a seeded account per role sees exactly its surface, and direct URLs
  return 403 rather than data.

### Phase 4 — Visitors foundation

- [ ] `visits` table per architecture §7: tenant/company/program, optional
      `calendar_event_id` (NULL = unplanned), visitor identity, purpose, host,
      check-in/out, signature, badge, match method.
- [ ] Tenant-configurable purposes; `visitor_require_host` and
      `visitor_require_purpose` honoured.
- [ ] Import the 3 176 legacy visit records, matching company by organisation, email
      then phone; unmatched rows become prospect visits. Do not import the 760 walk-ins.
- [ ] Front-desk screen: check in, check out, today's list, search.
- [ ] Re-point the existing Visitors analytics and exports at `visits`.
- **Acceptance**: a planned and an unplanned visitor both check in and out, and the
  dashboard counts reconcile with the imported history.

### Phase 5 — Facilities (Sprint 020)

Rooms, bookings, leases/occupants and service providers move in as normal tables with
tenant/program scope; no hard-coded facility module. Not detailed here.

---

## Out of scope

- React rewrite. The Angular app and the PHP API remain the contract.
- Deleting legacy code. Legacy routes stay until the centre signs off.
- Production deployment. All work is local until the deployment note is approved.

---

## Migration and deploy notes

- Schema: migration #31 is additive and already applied locally.
- Data: the normalized migration is idempotent; rollback is `--action=clear` for the
  five companies.
- Scope bar and tab grouping need no schema change.
- Visitors needs one new table plus the import tool; write it as migration #32 with a
  dry-run report before applying.

---

## Decisions carried in

- Tenant = centre, Client = funder, Program = enduring programme, Cycle = program ×
  financial year, Company = entrepreneur business.
- A workflow stage's `outcome` decides success/failure; approval is the only promotion.
- Quarter means inside the financial year (Q1 starts on the configured start month).
- One front-desk concept: a visit. Walk-ins are a visit with no appointment.
