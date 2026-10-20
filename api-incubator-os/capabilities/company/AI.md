# Company — AI Context

## Purpose
Manage company profiles, directors, product/service offerings, profile completeness, and financial
overview. Replaces multiple legacy CRUD calls with a single capability endpoint.

## Dependencies
- **Users** — directors are stored as users with role=Director
- **Financial** — financial summary aggregated from `company_financial_yearly_stats`
- **Industries** — the sector taxonomy is borrowed read-only (`industries.parent_id` hierarchy)

## Queries
- `getOverview(id)` → `CompanyOverviewResponse` — company + directors + financial summary +
  `profileCompleteness` in one call
- `getProfile(id)` → `CompanyProfileResponse` — company + resolved industry path + offerings +
  completeness + latest revision in one call
- `getDirectors(id)` → directors + ownership summary

## Commands
- `updateProfile(companyId, request, actorId)` → `CommandResult` — update company profile fields
  (PATCH) and write one profile revision
- `createProductService(companyId, request, actorId)` → `CommandResult` — add an offering
- `updateProductService(companyId, request, actorId)` → `CommandResult` — edit an offering (PATCH)
- `deactivateProductService(companyId, request, actorId)` → `CommandResult` — soft-delete an offering
- `reorderProductServices(companyId, request, actorId)` → `CommandResult` — reorder the catalogue
- `registerDirector(companyId, request)` → `CommandResult` — create user with role=Director
- `deactivateDirector(companyId, request)` → `CommandResult` — delete user if belongs to company

## Business Rules
- Directors are `User` records with `role = 'Director'` and `company_id` set
- Username defaults to email; if email is taken or missing, falls back to name-based unique username
- DeactivateDirector verifies the user belongs to the company before deleting
- All commands execute inside a `TransactionManager` — atomic commit or rollback
- **Every endpoint requires an authenticated session AND company access.** The company is resolved
  from the route, never from the request body. `auth_require_company_access` runs BEFORE any
  existence check, so a caller cannot probe which company ids exist.
- **`UpdateProfile` is the only writer of profile columns.** Sprint 014's `ApplySubmission` writes
  through it too, so there is one place that decides what a profile change means.
- **PATCH semantics.** A supplied value is written; an absent field is left untouched; an explicit
  `null` (or a name in `clearFields`) CLEARS a clearable field. `name` is never clearable.
- **A no-op update writes nothing.** A revision is written only when a value actually changed.
- **Every accepted change writes exactly ONE revision**, in the same transaction as the update.
  `revision_no` is monotonic per company.
- **Offerings are deactivated, never hard-deleted** (`is_active = 0`), so revisions, reports and
  future submissions never point at a vanished row. A deactivated offering is excluded from
  completeness.
- **`unit_price IS NULL` means the price was never captured**, not zero. A price is captured when
  `unit_price` is set, or when `price_basis = 'custom'` and `price_notes` is set.
- **Completeness is derived on read and never stored.** One implementation (`ProfileCompleteness`)
  serves the profile tab, the overview card, the portfolio dashboard and the reports, so those
  surfaces cannot disagree.
- **`target_market` is written only by `UpdateProfile` (coach-side) or, from Sprint 014,
  `ApplySubmission`.** A legacy `company_vision` node value is a SUGGESTION the coach confirms — it
  is never copied automatically (see Discovery decision D7).

## Important DTOs
- `CompanyOverviewResponse` — {company, directors[], financialSummary?, ownership?, profileCompleteness?}
- `CompanyProfileResponse` — {company, industry?, offerings[], completeness, latestRevision?}
- `DirectorSummary` — {directorId, fullName, email, phone, role, gender, idNumber}
- `FinancialSummary` — {totalRevenue, fyCount, latestFy, activeMonths, capturedMonths}
- `ProductServiceSummary` — {id, companyId, kind, name, description, unitPrice, priceBasis,
  priceNotes, currency, targetSegment, isActive, sortOrder, hasPrice}
- `ProfileCompleteness` — {score, band, missing[], met[], weights}; each item is
  {code, message, action, weight}
- `CommandResult` — {success, message, data?, auditId?, warnings[]}
- `UpdateProfileRequest` — company profile fields + `clearFields[]`
- `CreateProductServiceRequest` / `UpdateProductServiceRequest` — offering fields
- `DeactivateProductServiceRequest` — {productServiceId}
- `ReorderProductServicesRequest` — {orderedIds[]}
- `RegisterDirectorRequest` — {fullName, email?, phone?, gender?, idNumber?}
- `DeactivateDirectorRequest` — {directorId}

## Important Files
- `capabilities/company/Application/Queries/GetOverview.php`
- `capabilities/company/Application/Queries/GetProfile.php`
- `capabilities/company/Application/Commands/UpdateProfile.php`
- `capabilities/company/Application/Commands/{Create,Update,Deactivate}ProductService.php`
- `capabilities/company/Application/Commands/ReorderProductServices.php`
- `capabilities/company/Application/Commands/RegisterDirector.php`
- `capabilities/company/Contracts/Projections/ProfileCompleteness.php` — the ONE score implementation
- `capabilities/company/Contracts/Projections/ProductServiceSummary.php`
- `capabilities/company/Contracts/ProfileValidationException.php` — field-keyed validation errors
- `capabilities/company/Services/ProductServiceValidator.php`
- `capabilities/company/Repository/CompanyRepository.php`
- `capabilities/company/Repository/CompanyProductRepository.php`
- `capabilities/company/Repository/ProfileRevisionRepository.php`
- `capabilities/company/Repository/IndustryRepository.php`
- `capabilities/company/Repository/UserRepository.php`
- `api/company/queries/get-overview.php`
- `api/company/queries/get-profile.php`
- `api/company/commands/update-profile.php`
- `api/company/commands/{create,update,deactivate}-product-service.php`
- `api/company/commands/reorder-product-services.php`
- `api/company/commands/register-director.php`

## Tests
- `api-incubator-os/tests/CompanyProfile360.php` — offline suite (completeness fixtures, validation,
  PATCH semantics, revisions, cross-company access)
- `api-incubator-os/tests/http-company-profile-360.sh` — HTTP smoke test, run inside the api
  container against a fixture company

## Extension Points
- Add `GetCompliance` query use case
- Add `UploadDocument` command use case
- Add `approveCompany` / `archiveCompany` commands
- Per-offering revenue attribution (a Future Module — do not pre-build)
