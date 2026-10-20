-- Company Profile 360 — Sprint 013 Phase 1
-- Date: 2026-10-20
-- Author: Sprint 013
-- Run order: #29
--
-- Makes the company profile a complete, structured source of truth for who the
-- business is and what it sells. This migration adds ONLY storage; it changes no
-- existing behaviour and no existing endpoint reads the new columns yet.
--
-- WHAT THIS MIGRATION DOES
--   1. Widens `companies.description` from `varchar(255)` to `TEXT` so a real
--      business description is not truncated to a tagline.
--   2. Adds `companies.buyer_type`, `companies.target_market`,
--      `companies.website`, `companies.founded_year`.
--   3. Creates `company_products_services` — company-scoped product/service
--      catalogue with price, price basis, active state and display order.
--   4. Creates `company_profile_revisions` — immutable snapshot per accepted
--      profile change (audit record).
--   5. Asserts the EXISTING `fk_companies_industry` FK. It is NOT re-added: a
--      guarded re-add would fail on a re-run, because the constraint already
--      exists (`db.sql:4452`).
--   6. Backfills `buyer_type = 'unknown'` (no invented facts) and performs the
--      one-time D7 reconciliation of `target_market` from legacy
--      `company_vision` nodes.
--   7. Records a PRE-MIGRATION BASELINE in `company_profile_migration_audit`
--      so the "no company lost name/registration_no" criterion can be verified
--      standalone, in any environment, without a manual before/after diff.
--      (The baseline is a DELTA check: some companies legitimately have no
--      registration number — e.g. test fixtures — so an absolute "every
--      company has one" assertion would report a false failure.)
--
-- DOMAIN RULES (enforced in the service layer from Sprint 013 Phase 2;
-- schema enforces what it can)
--   * An offering belongs to exactly one company. The company is resolved
--     server-side from the route/body and checked with
--     `auth_require_company_access` — never trusted from the client alone.
--   * `unit_price IS NULL` means "price not captured", NOT zero. A captured
--     price must be >= 0 (CHECK constraint below).
--   * Offerings are deactivated, never hard-deleted (`is_active = 0`), so
--     revisions, reports and future submissions never point at a vanished row.
--   * `buyer_type` and `target_market` are typed facts, never inferred from
--     products, forms or AI.
--   * `companies.target_market` is the SINGLE target-market truth (D7).
--     `company_vision.target_market` is read exactly once, by the D7 backfill
--     below, and is not written again.
--   * `service_offering` stays a one-line headline and is NOT copied into
--     `description`.
--   * `description` is plain text, max 5,000 characters (enforced in the
--     service layer; the column itself is TEXT).
--   * Completeness is DERIVED ON READ and is never stored.
--   * `revision_no` is monotonic per company; a gap or duplicate is a defect.
--
-- BACKFILL POLICY — no invented facts
--   * `buyer_type` = 'unknown' for every row. A backfill that guessed would
--     poison the completeness projection.
--   * `service_offering` is NOT copied into `description`.
--   * No offerings are created.
--   * D7: `company_vision.data.target_market` is copied into
--     `companies.target_market` ONLY where the column is empty AND the node
--     value is a non-empty string. A non-empty column is NEVER overwritten.
--     The number of copied values is reported as `d7_target_market_copied`.
--
-- Safe to re-run: every DDL statement is information_schema-guarded or uses
-- CREATE TABLE IF NOT EXISTS. The D7 backfill is a no-op on the second run
-- (the column is no longer empty), so it reports 0 copied.
--
-- Run locally:
--   Get-Content api-incubator-os/migrations/2026-10-20-company-profile-360.sql -Raw | podman exec -i incubator-os-mysql-container mysql -u docker -pdocker incubator_os
-- Production (phpMyAdmin): import after 2026-09-25-site-visits.sql, as run
-- order #29.
--
-- ---------------------------------------------------------------------------
-- ROLLBACK (manual, reverse order). Drops only what this migration created.
--
--   -- 1. Drop the new tables first (they FK to companies).
--   DROP TABLE IF EXISTS `company_profile_revisions`;
--   DROP TABLE IF EXISTS `company_products_services`;
--   DROP TABLE IF EXISTS `company_profile_migration_audit`;
--
--   -- 2. Drop the four added columns.
--   ALTER TABLE `companies`
--     DROP COLUMN `buyer_type`,
--     DROP COLUMN `target_market`,
--     DROP COLUMN `website`,
--     DROP COLUMN `founded_year`;
--
--   -- 3. Narrow `description` back to varchar(255) ONLY after a length
--   --    check — this TRUNCATES anything longer than 255 characters:
--   SELECT id, CHAR_LENGTH(description) AS len
--     FROM `companies`
--    WHERE description IS NOT NULL
--      AND CHAR_LENGTH(description) > 255;
--   -- If that query returns rows, fix or archive them BEFORE narrowing:
--   ALTER TABLE `companies`
--     MODIFY COLUMN `description` varchar(255) DEFAULT NULL;
--
-- The D7 backfill is NOT rolled back automatically: once `target_market` is
-- populated, narrowing the column away discards the migrated value. Restore
-- from the `company_vision` node if the migration is reverted.
-- ---------------------------------------------------------------------------

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS=0;

-- --------------------------------------------------------
-- 0. Baseline (recorded in the migration output + the audit table)
-- --------------------------------------------------------

-- 0.1 The migration-baseline table. It is created FIRST so the pre-migration
--     counts can be recorded before anything is changed. It exists so the
--     verify script can prove the migration lost no identity data in any
--     environment, without needing a manual before/after diff.
CREATE TABLE IF NOT EXISTS `company_profile_migration_audit` (
  `id` BIGINT NOT NULL AUTO_INCREMENT,
  `migration_key` VARCHAR(80) NOT NULL COMMENT 'Stable key of the migration this baseline belongs to',
  `companies_total` INT NOT NULL DEFAULT 0 COMMENT 'companies rows before the migration ran',
  `nodes_total` INT NOT NULL DEFAULT 0 COMMENT 'nodes rows before the migration ran',
  `companies_without_name` INT NOT NULL DEFAULT 0 COMMENT 'companies with a NULL/empty name before the migration ran',
  `companies_without_registration_no` INT NOT NULL DEFAULT 0 COMMENT 'companies with a NULL/empty registration_no before the migration ran',
  `d7_target_market_copied` INT NOT NULL DEFAULT 0 COMMENT 'How many target_market values the D7 backfill copied',
  `captured_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_cpma_migration_key` (`migration_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- 0.2 Record the baseline. INSERT IGNORE keeps the FIRST run's values, so a
--     re-run does not overwrite the true pre-migration state.
INSERT IGNORE INTO `company_profile_migration_audit` (
  migration_key, companies_total, nodes_total,
  companies_without_name, companies_without_registration_no
)
SELECT 'company-profile-360',
       (SELECT COUNT(*) FROM `companies`),
       (SELECT COUNT(*) FROM `nodes`),
       (SELECT COUNT(*) FROM `companies` WHERE name IS NULL OR TRIM(name) = ''),
       (SELECT COUNT(*) FROM `companies` WHERE registration_no IS NULL OR TRIM(registration_no) = '');

SELECT '=== company-profile-360 baseline ===' AS section;
SELECT COUNT(*) AS companies_before FROM `companies`;
SELECT COUNT(*) AS nodes_before FROM `nodes`;
SELECT migration_key, companies_total, nodes_total,
       companies_without_name, companies_without_registration_no, d7_target_market_copied
  FROM `company_profile_migration_audit`
 WHERE migration_key = 'company-profile-360';

-- --------------------------------------------------------
-- 1. companies.description — varchar(255) -> TEXT
-- --------------------------------------------------------
-- Guarded: only widen when the column is not already TEXT. Widening is
-- lossless (varchar(255) values fit in TEXT), so re-running is safe.

SET @desc_is_text := (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'companies'
    AND COLUMN_NAME = 'description'
    AND DATA_TYPE = 'text'
);
SET @sql := IF(@desc_is_text = 0,
  'ALTER TABLE `companies` MODIFY COLUMN `description` TEXT DEFAULT NULL',
  'SELECT ''companies.description already TEXT'' AS note');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

-- --------------------------------------------------------
-- 2. companies — new positioning columns
-- --------------------------------------------------------
-- Each ADD COLUMN is information_schema-guarded because MySQL 8.0 has no
-- `ADD COLUMN IF NOT EXISTS`.

-- 2.1 buyer_type
SET @has_buyer_type := (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'companies'
    AND COLUMN_NAME = 'buyer_type'
);
SET @sql := IF(@has_buyer_type = 0,
  'ALTER TABLE `companies` ADD COLUMN `buyer_type` ENUM(''b2b'',''b2c'',''both'',''unknown'') NOT NULL DEFAULT ''unknown'' COMMENT ''Who the business sells to. Typed fact, never inferred.'' AFTER `service_offering`',
  'SELECT ''companies.buyer_type already exists'' AS note');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

-- 2.2 target_market
SET @has_target_market := (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'companies'
    AND COLUMN_NAME = 'target_market'
);
SET @sql := IF(@has_target_market = 0,
  'ALTER TABLE `companies` ADD COLUMN `target_market` TEXT DEFAULT NULL COMMENT ''Target market statement. Canonical source of truth (D7); company_vision.target_market is legacy and is not written again.'' AFTER `buyer_type`',
  'SELECT ''companies.target_market already exists'' AS note');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

-- 2.3 website
SET @has_website := (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'companies'
    AND COLUMN_NAME = 'website'
);
SET @sql := IF(@has_website = 0,
  'ALTER TABLE `companies` ADD COLUMN `website` varchar(255) DEFAULT NULL COMMENT ''Public website URL. http(s) only; validated in the service layer.'' AFTER `target_market`',
  'SELECT ''companies.website already exists'' AS note');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

-- 2.4 founded_year
SET @has_founded_year := (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'companies'
    AND COLUMN_NAME = 'founded_year'
);
SET @sql := IF(@has_founded_year = 0,
  'ALTER TABLE `companies` ADD COLUMN `founded_year` smallint DEFAULT NULL COMMENT ''Year the business was founded. 1900..current year; validated in the service layer.'' AFTER `website`',
  'SELECT ''companies.founded_year already exists'' AS note');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

-- --------------------------------------------------------
-- 3. company_products_services
-- --------------------------------------------------------
-- The company-scoped product/service catalogue. Deactivated, never hard-deleted.

CREATE TABLE IF NOT EXISTS `company_products_services` (
  `id` BIGINT NOT NULL AUTO_INCREMENT,
  `tenant_id` INT NOT NULL DEFAULT 1 COMMENT 'Tenant scope; always server-derived, never client-supplied',
  `company_id` INT NOT NULL COMMENT 'FK -> companies.id; the company this offering belongs to',
  `kind` ENUM('product','service') NOT NULL DEFAULT 'product' COMMENT 'What this row describes',
  `name` VARCHAR(200) NOT NULL COMMENT 'Offering name',
  `description` TEXT DEFAULT NULL COMMENT 'Optional detail about the offering',
  `unit_price` DECIMAL(14,2) DEFAULT NULL COMMENT 'Price. NULL means "not captured", NOT zero.',
  `price_basis` ENUM('unit','hour','day','month','project','custom') NOT NULL DEFAULT 'unit' COMMENT 'What the price is per',
  `price_notes` VARCHAR(255) DEFAULT NULL COMMENT 'Required when price_basis = ''custom''',
  `currency` CHAR(3) NOT NULL DEFAULT 'ZAR' COMMENT 'ISO 4217. Only ZAR is written in this sprint.',
  `target_segment` VARCHAR(255) DEFAULT NULL COMMENT 'Optional segment this offering is aimed at',
  `is_active` TINYINT(1) NOT NULL DEFAULT 1 COMMENT '0 = deactivated (soft), never hard-deleted',
  `sort_order` INT NOT NULL DEFAULT 0 COMMENT 'Display order within the company',
  `created_by` INT DEFAULT NULL COMMENT 'users.id of the actor who created the row',
  `updated_by` INT DEFAULT NULL COMMENT 'users.id of the actor who last updated the row',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_cps_company_active` (`company_id`, `is_active`, `sort_order`),
  CONSTRAINT `fk_cps_company` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE,
  CONSTRAINT `chk_cps_unit_price` CHECK (`unit_price` IS NULL OR `unit_price` >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------
-- 4. company_profile_revisions
-- --------------------------------------------------------
-- Immutable snapshot per accepted profile change. `revision_no` is monotonic
-- per company (UNIQUE). The row is never updated after insert; `updated_at`
-- exists for convention parity with the other tables.

CREATE TABLE IF NOT EXISTS `company_profile_revisions` (
  `id` BIGINT NOT NULL AUTO_INCREMENT,
  `tenant_id` INT NOT NULL DEFAULT 1 COMMENT 'Tenant scope; always server-derived, never client-supplied',
  `company_id` INT NOT NULL COMMENT 'FK -> companies.id; the company this revision belongs to',
  `revision_no` INT NOT NULL COMMENT 'Monotonic per company. No gaps, no duplicates.',
  `snapshot_json` JSON NOT NULL COMMENT 'Profile state AFTER the change',
  `changed_fields_json` JSON DEFAULT NULL COMMENT 'Names of the fields that actually changed',
  `source` ENUM('profile_edit','submission_apply','migration') NOT NULL DEFAULT 'profile_edit' COMMENT 'What caused the revision',
  `changed_by` INT DEFAULT NULL COMMENT 'users.id of the actor; NULL for a migration-sourced revision',
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_cpr_company_revision` (`company_id`, `revision_no`),
  KEY `idx_cpr_company_created` (`company_id`, `created_at`),
  CONSTRAINT `fk_cpr_company` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------
-- 5. ASSERT the existing industries FK — do NOT re-add it
-- --------------------------------------------------------
-- The FK already exists (`db.sql:4452`, live DDL verified). The spec is to
-- ASSERT it, not to add it: a guarded re-add would fail on a re-run because
-- the constraint name is already taken.
--
-- If the FK is missing, the statement below references a table that does not
-- exist and the migration ABORTS with an error. That is intentional: a missing
-- FK must stop the migration, not pass silently.

SET @industry_fk_count := (
  SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
  WHERE CONSTRAINT_SCHEMA = DATABASE()
    AND TABLE_NAME = 'companies'
    AND CONSTRAINT_NAME = 'fk_companies_industry'
    AND CONSTRAINT_TYPE = 'FOREIGN KEY'
);
SET @sql := IF(@industry_fk_count = 1,
  'SELECT ''fk_companies_industry: PRESENT'' AS assert_industry_fk',
  'SELECT * FROM `__ASSERT_FAILED__fk_companies_industry_missing__`');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

-- --------------------------------------------------------
-- 6. Backfill — no invented facts
-- --------------------------------------------------------

-- 6.1 buyer_type: default every NULL/empty to 'unknown'. Never overwrite a
--     real value. (Adding the column already defaulted existing rows, so this
--     is normally a 0-row no-op and proves nothing was overwritten.)
UPDATE `companies`
   SET `buyer_type` = 'unknown'
 WHERE `buyer_type` IS NULL OR `buyer_type` = '';
SELECT ROW_COUNT() AS buyer_type_defaulted;

-- 6.2 D7 — one-time target_market reconciliation.
--     Copies `company_vision.data.target_market` into `companies.target_market`
--     ONLY where the column is empty AND the node value is a non-empty string.
--     A non-empty column is NEVER overwritten.
--
--     Where a company has more than one `company_vision` node, the highest
--     node id wins (most recently created), so the result is deterministic.
--
--     NOTE: this backfill is not revision-logged in Phase 1. The
--     `company_profile_revisions.source = 'migration'` value is reserved for a
--     later backfill once the Phase 2 snapshot contract is defined.

UPDATE `companies` c
  JOIN (
        SELECT n.company_id, MAX(n.id) AS node_id
          FROM `nodes` n
         WHERE n.type = 'company_vision'
           AND n.company_id IS NOT NULL
           AND JSON_UNQUOTE(JSON_EXTRACT(n.data, '$.target_market')) IS NOT NULL
           AND TRIM(JSON_UNQUOTE(JSON_EXTRACT(n.data, '$.target_market'))) <> ''
         GROUP BY n.company_id
       ) v ON v.company_id = c.id
  JOIN `nodes` n2 ON n2.id = v.node_id
   SET c.target_market = TRIM(JSON_UNQUOTE(JSON_EXTRACT(n2.data, '$.target_market')))
 WHERE c.target_market IS NULL OR TRIM(c.target_market) = '';
SET @d7_copied := ROW_COUNT();
SELECT @d7_copied AS d7_target_market_copied;

-- Record the D7 copy count on the baseline row. The count is ADDED, not
-- assigned, so a re-run (which copies 0) preserves the true original count.
UPDATE `company_profile_migration_audit`
   SET `d7_target_market_copied` = `d7_target_market_copied` + @d7_copied
 WHERE `migration_key` = 'company-profile-360';

-- 6.3 Report what the D7 backfill landed, for the migration log.
SELECT c.id AS company_id, c.name, c.target_market
  FROM `companies` c
 WHERE c.target_market IS NOT NULL
   AND TRIM(c.target_market) <> '';

-- --------------------------------------------------------
-- 7. Post-migration counts
-- --------------------------------------------------------

SELECT '=== company-profile-360 after ===' AS section;
SELECT COUNT(*) AS companies_after FROM `companies`;
SELECT COUNT(*) AS nodes_after FROM `nodes`;
SELECT COUNT(*) AS products_services_rows FROM `company_products_services`;
SELECT COUNT(*) AS profile_revisions_rows FROM `company_profile_revisions`;
SELECT buyer_type, COUNT(*) AS n
  FROM `companies`
 GROUP BY buyer_type;

SET FOREIGN_KEY_CHECKS=1;
