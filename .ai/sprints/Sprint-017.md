# Sprint 017 — Visitors: live sign-in analytics and exports

> **Program**: Incubator OS — ESD / B-BBEE beneficiary support
> **Status**: Completed — 2026-11-01
> **Baseline**: live visitor API at `https://rbttacesd.co.za/api/api/data-item/list.php?TableName=Visitors`
> **Depends on**: existing auth shell, `app-icon`, `ViewStateService`, pdfmake
> **Previous work (locked)**: `.sw-*` design system, live API base configuration

---

## Objective

Give the centre a first-class **Visitors** workspace that reads the live sign-in API,
turns the raw node payload into useful analysis, and produces the two exports the team
actually needs:

1. One CSV per calendar month, named by month and year, covering the full history up to
   today.
2. One summary PDF that explains the whole dataset.

This is a read-only capability. It does not write to the Incubator OS database.

---

## Scope

### Data integration

- [x] Consume the live `Visitors` data-item endpoint with CORS-safe JSON fetch.
- [x] Cache the ~3 180-record payload in memory and support manual refresh.
- [x] Normalise dates, whitespace, email, phone, organisation variants, visitor identity
  and signature URLs.
- [x] Surface API/network failures with actionable messages.

### Analysis

- [x] Total visits, unique visitors, organisations, average per active month, busiest
  month, latest month.
- [x] Monthly trend with empty months included through the current month.
- [x] Reason and facility breakdowns with counts and shares.
- [x] Weekday and hour-of-day arrival patterns.
- [x] Top organisations with spelling variants merged.
- [x] Repeat visitors and visit frequency.
- [x] Data-quality completeness (email, phone, organisation, facility, signature).
- [x] Auto-generated written insights.

### Exports

- [x] Per-month CSV download (`Visitors_October_2026.csv`) containing every visit in
  that month, unaffected by screen filters.
- [x] “Download all months” sequential bulk export.
- [x] Full-history single CSV fallback.
- [x] Filtered CSV for the current selection.
- [x] Lazy-loaded pdfmake summary report with KPI table, findings, monthly table,
  breakdowns, patterns, organisations, repeat visitors, data quality and methodology.

### UX

- [x] Main-menu item and auth-guarded `/visitors` route.
- [x] Search, date range, reason/facility chips and repeat/incomplete scopes.
- [x] Sortable, paged All Visits table with signature links and repeat badges.
- [x] View-state persistence via `ViewStateService` (`visitors-view`).
- [x] Responsive layout; chart scrolls horizontally on small screens.
- [x] Popup rules are not relevant (no modals in this feature).

### Environment

- [x] The application is production-only by default: `https://app.rbttacesd.co.za/api/`.
- [x] The localhost fallback was removed from the production bundle (0 occurrences).
- [x] `ios:api-base` localStorage override switches back to Docker without a rebuild.
- [x] `ios:visitors-api` override available for the visitor endpoint.

---

## Verification

| Check | Result |
| --- | --- |
| `npm run build` | Pass — pdfmake lazy chunk, no app errors |
| Unit tests (`ng test --include='**/visitors/**/*.spec.ts'`) | 7 / 7 pass |
| Live API load | 3 180 records, April 2024 → October 2026 |
| Monthly CSV | `Visitors_October_2026.csv`, 10 records, BOM + quoted fields |
| Summary PDF | 3 pages, generated and opened in Chromium viewer |
| Filter check | Training → 1 180 visits; search South32 → 175 visits |
| View persistence | Tab, filters and paging survive reload |
| Production deploy | 78 files uploaded to `/app.rbttacesd.co.za/`; index switched last |
| Live index hash | `08421c58…92b82` (matches local build) |
| Live main hash | `main-3E2P25YF.js` → `d87eb756…11c77` (matches local build) |
| Live asset hashes | styles + Visitors + pdfmake chunks all match local builds |
| Live route | `https://app.rbttacesd.co.za/visitors` → 200, new `main` reference |
| Clean auth check | Fresh context redirects to `/login`, zero console errors |
| Live API | `validate-session.php` → 401 when unauthenticated (API reachable) |
| Production exports | Summary PDF + `Visitors_October_2026.csv` downloaded from live page |

---

## Deployment

| Item | Value |
| --- | --- |
| Target | `ftp.rbttacesd.co.za` (FileZilla site `RBTAC`) → `/app.rbttacesd.co.za/` |
| Upload | 78 files, hashed chunks first, `index.html` last |
| Backup | Previous `index.html` saved to temp, SHA-256 `f1b23cab…9ff0bf` |
| Rollback | Re-upload the backed-up `index.html`; old chunks remain on the server |
| Entry hash | `08421c58065485e1adbda308cda22150ce79925a6680beae8fd5d77c44792b82` |
| Main bundle | `main-3E2P25YF.js` → `d87eb756e5b38578c85e9f515070f56a49f8aca8a7b609b76cac4590cb911c77` |
| Visitors chunk | `chunk-3SSEIKR5.js` → `9cce51b03c52d79f829c7c6d8d7661263cbf5acfc96d57d6b787ee5f71e63ad7` |
| Manifest | `docs/deployment/angular-manifest-2026-11-01-visitors.md` |

---

## Decisions

- Read-only feature; no database tables or migrations.
- Visit month uses the API `CreateDate`, parsed as local wall-clock time.
- Monthly archive files are always unfiltered; filtered export is a separate action.
- Organisation names are merged for analysis but preserved in exported source data.
- Unique visitors are name + phone (or email) — a best-effort identity.
- PDF generation stays client-side and lazy.

---

## Risks / Open Items

- **PII exposure:** the visitor endpoint is publicly readable with wildcard CORS and
  returns names, emails, phone numbers and signature URLs. The UI is auth-guarded but
  the API is not.
- **Multiple downloads:** browsers may block 32 automatic monthly downloads; the UI
  warns and offers a single full-history file.
- **Login details:** the saved local test account has no password; a valid server
  account is needed for a normal end-to-end smoke test.
- **Historical stability:** the monthly files are generated from the live API, so a
  deleted/edited API record changes history. A server-side archive would be needed if
  immutability is required.

---

## Next

Production is deployed and the unauthenticated redirect is verified. Remaining: sign in
with a real account and run the final authenticated smoke test (one monthly CSV + summary
PDF), then agree the API authentication and privacy remediation with the system owner.
