# Sprint 018 — local smoke test

Date: 2026-11-29
Environment: local Docker API (`http://localhost:8080/`) and `ng serve`
(`http://localhost:4200/`), signed in as the seeded System Administrator.

Start the stack if it is not running:

```powershell
podman start incubator-os-container incubator-os-mysql-container incubator-os-phpmyadmin-container
npx ng serve
```

Set the local API base once in the browser console, then reload:

```js
localStorage.setItem('ios:api-base', 'http://localhost:8080/');
location.reload();
```

Sign in with `admin@incubator-os.local` / `DevAdmin!2026` (see
`docs/development/local-environment.md`).

---

## 1. Applications screen (`/admin/grant-funding/applications`)

| Check | Expected |
| --- | --- |
| Program selector | Grant Funding 2024, Grant Funding 2025, Grant Funding 2026, Maintenance Dashboard |
| Default selection | Grant Funding 2026 · FY 2026/27 · Full year |
| Total | 342 |
| In progress | 151 |
| Approved | 1 |
| Declined | 190 |
| Closed other | 0 |
| Chips | Applied 96, Business Process 55, Approved 1, Declined 190; 96 + 55 = 151 open |
| Cycle selector | Each year shows its application count; FY 2026/27 shows (342) |
| Quarter = Q1 | Counts stay 342 (all applications are Q1); reload keeps Q1 |
| Program = All programs | Cycle shows "All cycles"; totals aggregate across programs (342 today); the choice survives a reload |
| Add Application | Opens with the selected program pre-filled; submitting without a program is blocked |
| Promote / Undo buttons | Gone |

## 2. Applicant detail

Open `/admin/grant-funding/applications/2237/overview`:

- Program `Grant Funding 2026`, cycle `FY 2026/27 Q1`.
- Membership pill `Member: active · Cohort 1`.
- Stage `Approved` with a green **Success** marker.
- Registration and calendar (`March to February`) under the name.

Open `/admin/grant-funding/applications/2023/overview` (declined):

- `No membership yet`.
- Stage `Declined` with a red **Dead end** marker.

## 3. Company profile (`/company/1/overview` and `/company/900212/overview`)

Company 1 (Agrimika Holdings):

- Header pill `Grant Funding 2025`; tooltip shows Principal 1 · Cohorts 1 · active ·
  joined 28/08/2025; scope label `Principal 1 · Grant Funding 2025 · FY 2025/26 · Q2`.
- Two sections: **Shared identity** (metrics, profile, compliance, directors) and
  **Program work**.
- Program work shows the normalized strategy cards (SWOT 5, Targets 0) because the
  legacy data was migrated; the amber legacy banner should be gone.

Company 900212 (Zandi urban Warehouse):

- Header pill `Grant Funding 2026`; scope `Principal 1 · Grant Funding 2026 · FY
  2026/27 · Q1`.
- Program work shows the neutral **No strategy data captured yet** state with Start
  SWOT / Start Targets, not five zero cards.

## 4. Workflow settings

Open Workflow on the applications screen:

- Expand `Approved` and `Declined`; both are `final` stages and show an **Outcome**
  select: Success and Failure respectively.
- Save and reload; the outcomes persist.

## 5. Settings (`/admin/settings`)

- General, Financial year, Programs, Front desk tabs still load.
- The March–February calendar is the tenant default; previewing a date shows the same
  FY/quarter as the applications screen.

---

## Automated checks

```powershell
podman exec incubator-os-container php /var/www/html/tools/period-self-test.php
podman exec incubator-os-container php /var/www/html/tools/scope-self-test.php
podman exec incubator-os-container php /var/www/html/tools/tenant-scope-check.php
podman exec incubator-os-container php /var/www/html/tools/recompute-quarters.php
podman exec incubator-os-container php /var/www/html/tools/cleanup-program-categories.php
```

Expected: 35/35, 19/19, 34/34, 0 changes, and nothing to change (the last two are
idempotent dry runs).
