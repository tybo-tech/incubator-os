-- Company Profile 360 - Sprint 013 Phase 1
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
--   3. Creates `company_products_services` - company-scoped product/service
--      catalogue with price, price basis, active state and display order.
--   4. Creates `company_profile_revisions` - immutable snapshot per accepted
--      profile change (audit record).
--   5. Asserts that `companies.industry_id` is a FOREIGN KEY to `industries`.
--      It is NOT added: the constraint already exists (`db.sql:4452`) and a
--      guarded re-add would fail on a re-run because the name is taken.
--   6. Records a PRE-MIGRATION BASELINE in `company_profile_migration_audit`
--      so the verification script can prove the migration lost no identity
--      data, as a DELTA check, in any environment.
--   7. REPORTS D7 candidates. It does NOT copy any of them (see below).
--
-- DOMAIN RULES (enforced in the service layer from Sprint 013 Phase 2;
-- schema enforces what it can)
--   * An offering belongs to exactly one company. The company is resolved
--     server-side from the route/body and checked with
--     `auth_require_company_access` - never trusted from the client alone.
--   * `unit_price IS NULL` means "price not captured", NOT zero. A captured
--     price must be >= 0 (CHECK constraint below).
--   * `price_basis = 'custom'` requires `price_notes` (CHECK constraint below).
--   * Offerings are deactivated, never hard-deleted (`is_active = 0`), so
--     revisions, reports and future submissions never point at a vanished row.
--   * `buyer_type` and `target_market` are typed facts, never inferred from
--     products, forms or AI.
--   * `companies.target_market` is the SINGLE target-market truth. It is
--     written ONLY by `UpdateProfile` (coach-side) or, from Sprint 014,
--     `ApplySubmission`. Nothing else may write it.
--   * `service_offering` stays a one-line headline and is NOT copied into
--     `description`.
--   * `description` is plain text, max 5,000 characters (enforced in the
--     service layer; the column itself is TEXT).
--   * Completeness is DERIVED ON READ and is never stored.
--   * `revision_no` is monotonic per company; a gap or duplicate is a defect.
--
-- BACKFILL POLICY - no invented facts
--   * `buyer_type` = 'unknown' for every row. A backfill that guessed would
--     poison the completeness projection.
--   * `service_offering` is NOT copied into `description`.
--   * No offerings are created.
--   * `target_market` is NOT backfilled. See "D7" below.
--
-- D7 - target_market is SUGGESTED, NOT COPIED
--   Legacy `company_vision` nodes carry a `target_market` value, and D7
--   originally said to copy it into the new column where the column was
--   empty. That was withdrawn after review, because the only `company_vision`
--   node in the live data is DEMO CONTENT attached to a company it does not
--   describe:
--
--     node 1916 - company_id 3, `last_updated` 2025-08-07
--       target_market  : "Health-conscious urban families"
--       vision_statement: "...grocery delivery platform..."
--       mentor_notes    : "GreenCart ... Cape Town ... 1,200 active users"
--     company 3 - "Amatshana Holdings", service_offering "Fast Food",
--                 industry "Food", created 2025-08-21 (14 days AFTER the node)
--
--   The node describes a grocery-delivery business; the company is a
--   fast-food business. Copying the value would have written a WRONG FACT
--   into a live company profile.
--
--   The migration therefore only REPORTS candidates (read-only SELECT). The
--   profile UI pre-fills a candidate when the column is empty and the coach
--   confirms it. That matches the arc's own principles: "profile owns facts;
--   everything else proposes" (D3) and "one truth per fact".
--
-- Safe to re-run: every DDL statement is information_schema-guarded or uses
-- CREATE TABLE IF NOT EXISTS. The migration writes no data that a re-run
-- could double-apply. The "target_market was written" assertion is scoped to
-- the FIRST application only (it is skipped on a re-run, because a coach may
-- legitimately have saved a target market since), so a re-run after Phase 3
-- still succeeds.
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
--   --    check - this TRUNCATES anything longer than 255 characters:
--   SELECT id, CHAR_LENGTH(description) AS len
--     FROM `companies`
--    WHERE description IS NOT NULL
--      AND CHAR_LENGTH(description) > 255;
--   -- If that query returns rows, fix or archive them BEFORE narrowing:
--   ALTER TABLE `companies`
--     MODIFY COLUMN `description` varchar(255) DEFAULT NULL;
-- ---------------------------------------------------------------------------

SET NAMES utf8mb4;

-- --------------------------------------------------------
-- 0. Pre-migration baseline
-- --------------------------------------------------------

-- 0.1 The migration-baseline table. It is created FIRST so the pre-migration
--     counts can be recorded before anything is changed. It exists so the
--     verify script can prove the migration lost no identity data in any
--     environment, without needing a manual before/after diff.
--
--     Only the IDENTITY columns are used for PASS/FAIL deltas. The row-count
--     columns are informational: `nodes` grows with normal use (the app
--     writes `activity_log` nodes on every page view), so a row-count
--     equality is only true at the instant the migration ran and would false-
--     fail on any live system.
CREATE TABLE IF NOT EXISTS `company_profile_migration_audit` (
  `id` BIGINT NOT NULL AUTO_INCREMENT,
  `migration_key` VARCHAR(80) NOT NULL COMMENT 'Stable key of the migration this baseline belongs to',
  `companies_total` INT NOT NULL DEFAULT 0 COMMENT 'companies rows when the migration ran (informational)',
  `nodes_total` INT NOT NULL DEFAULT 0 COMMENT 'nodes rows when the migration ran (informational)',
  `companies_without_name` INT NOT NULL DEFAULT 0 COMMENT 'companies with a NULL/empty name - DELTA guard',
  `companies_without_registration_no` INT NOT NULL DEFAULT 0 COMMENT 'companies with a NULL/empty registration_no - DELTA guard',
  `companies_with_description` INT NOT NULL DEFAULT 0 COMMENT 'companies with a non-empty description - data-quality guard',
  `companies_with_target_market` INT NOT NULL DEFAULT 0 COMMENT 'companies with a non-empty target_market when the migration ran',
  `d7_candidates_reported` INT NOT NULL DEFAULT 0 COMMENT 'D7 candidate suggestions reported (read-only; nothing was copied)',
  `captured_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_cpma_migration_key` (`migration_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- 0.1a UPGRADE PATH for the pre-review revision of this migration, which
--       created this table with a different column set. CREATE TABLE IF NOT
--       EXISTS does NOT add columns to an existing table, so an install that
--       already applied the earlier revision would fail at the baseline
--       INSERT with error 1054 (unknown column). These guarded ALTERs close
--       that gap, and the superseded column is dropped.
--       The earlier revision was never pushed and was rolled back locally, so
--       this path exists for completeness, not because it is expected to be
--       used. Rolling back first is still the recommended route (see the
--       migrations README).

SET @has_cwd := (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'company_profile_migration_audit'
    AND COLUMN_NAME = 'companies_with_description'
);
SET @sql := IF(@has_cwd = 0,
  'ALTER TABLE `company_profile_migration_audit` ADD COLUMN `companies_with_description` INT NOT NULL DEFAULT 0 COMMENT ''companies with a non-empty description - data-quality guard''',
  'SELECT ''audit.companies_with_description already exists'' AS note');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @has_cwtm := (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'company_profile_migration_audit'
    AND COLUMN_NAME = 'companies_with_target_market'
);
SET @sql := IF(@has_cwtm = 0,
  'ALTER TABLE `company_profile_migration_audit` ADD COLUMN `companies_with_target_market` INT NOT NULL DEFAULT 0 COMMENT ''companies with a non-empty target_market when the migration ran''',
  'SELECT ''audit.companies_with_target_market already exists'' AS note');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

SET @has_d7cr := (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'company_profile_migration_audit'
    AND COLUMN_NAME = 'd7_candidates_reported'
);
SET @sql := IF(@has_d7cr = 0,
  'ALTER TABLE `company_profile_migration_audit` ADD COLUMN `d7_candidates_reported` INT NOT NULL DEFAULT 0 COMMENT ''D7 candidate suggestions reported (read-only; nothing was copied)''',
  'SELECT ''audit.d7_candidates_reported already exists'' AS note');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

-- The pre-review revision used `d7_target_market_copied` for a figure that is
-- no longer produced (nothing is copied any more). Drop it if it is there.
SET @has_old_d7 := (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'company_profile_migration_audit'
    AND COLUMN_NAME = 'd7_target_market_copied'
);
SET @sql := IF(@has_old_d7 = 1,
  'ALTER TABLE `company_profile_migration_audit` DROP COLUMN `d7_target_market_copied`',
  'SELECT ''no superseded d7_target_market_copied column'' AS note');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

-- 0.2 The baseline INSERT is deliberately NOT here: it reads `target_market`,
--     which does not exist until section 2. It runs at the end of section 2,
--     after the DDL and before the backfill. Adding a column does not change
--     any of the counted values, so the counts are still the pre-migration
--     state.

SELECT '=== company-profile-360 baseline ===' AS section;
SELECT COUNT(*) AS companies_before FROM `companies`;
SELECT COUNT(*) AS nodes_before FROM `nodes`;
-- --------------------------------------------------------
-- 1. companies.description - varchar(255) -> TEXT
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
-- 2. companies - new positioning columns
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
  'ALTER TABLE `companies` ADD COLUMN `target_market` TEXT DEFAULT NULL COMMENT ''Target market statement. Canonical source of truth; written only by UpdateProfile or ApplySubmission.'' AFTER `buyer_type`',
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
-- 2.5 Record the pre-migration baseline
-- --------------------------------------------------------
-- Runs after the DDL (so `target_market` exists) and before the backfill, so
-- the counts are the pre-migration state. INSERT IGNORE keeps the FIRST run's
-- values, so a re-run does not overwrite the true baseline.
--
-- `companies_with_target_market` must be 0: the column is new and nothing may
-- have written it yet. That is what makes the "no auto-copy" guarantee
-- checkable later.
INSERT IGNORE INTO `company_profile_migration_audit` (
  migration_key, companies_total, nodes_total,
  companies_without_name, companies_without_registration_no,
  companies_with_description, companies_with_target_market
)
SELECT 'company-profile-360',
       (SELECT COUNT(*) FROM `companies`),
       (SELECT COUNT(*) FROM `nodes`),
       (SELECT COUNT(*) FROM `companies` WHERE name IS NULL OR TRIM(name) = ''),
       (SELECT COUNT(*) FROM `companies` WHERE registration_no IS NULL OR TRIM(registration_no) = ''),
       (SELECT COUNT(*) FROM `companies` WHERE description IS NOT NULL AND TRIM(description) <> ''),
       (SELECT COUNT(*) FROM `companies` WHERE target_market IS NOT NULL AND TRIM(target_market) <> '');

-- 1 on the FIRST application, 0 on every re-run (the row already exists).
-- This is what tells the section 6.2 assertion whether it is looking at a
-- first application or a re-run.
SET @baseline_inserted := ROW_COUNT();
SELECT @baseline_inserted AS baseline_row_inserted_first_application_only;

SELECT migration_key, companies_total, nodes_total,
       companies_without_name, companies_without_registration_no,
       companies_with_description, companies_with_target_market
  FROM `company_profile_migration_audit`
 WHERE migration_key = 'company-profile-360';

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
  `price_notes` VARCHAR(255) DEFAULT NULL COMMENT 'Required when price_basis = ''custom'' (enforced by chk_cps_price_notes)',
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
  CONSTRAINT `chk_cps_unit_price` CHECK (`unit_price` IS NULL OR `unit_price` >= 0),
  CONSTRAINT `chk_cps_price_notes` CHECK (`price_basis` <> 'custom' OR (`price_notes` IS NOT NULL AND TRIM(`price_notes`) <> ''))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------
-- 4. company_profile_revisions
-- --------------------------------------------------------
-- Immutable snapshot per accepted profile change. `revision_no` is monotonic
-- per company (UNIQUE). The row is never updated after insert, so there is
-- deliberately NO `updated_at` column: an ON UPDATE timestamp on an
-- immutable audit row would misrepresent its age.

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
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_cpr_company_revision` (`company_id`, `revision_no`),
  KEY `idx_cpr_company_created` (`company_id`, `created_at`),
  CONSTRAINT `fk_cpr_company` FOREIGN KEY (`company_id`) REFERENCES `companies` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- --------------------------------------------------------
-- 5. ASSERT companies.industry_id is a FK to industries - do NOT add it
-- --------------------------------------------------------
-- The FK already exists (`db.sql:4452`, live DDL verified). The spec is to
-- ASSERT it, not to add it: a guarded re-add would fail on a re-run because
-- the constraint name is already taken.
--
-- The assertion matches on (column, referenced table) rather than on the
-- constraint NAME, so an equivalent constraint under a different name still
-- satisfies it. If no such FK exists, the statement below references a table
-- that does not exist and the migration ABORTS with an error. That is
-- intentional: a missing FK must stop the migration, not pass silently.

SET @industry_fk_count := (
  SELECT COUNT(*)
    FROM information_schema.KEY_COLUMN_USAGE k
    JOIN information_schema.REFERENTIAL_CONSTRAINTS r
      ON r.CONSTRAINT_SCHEMA = k.CONSTRAINT_SCHEMA
     AND r.CONSTRAINT_NAME = k.CONSTRAINT_NAME
   WHERE k.CONSTRAINT_SCHEMA = DATABASE()
     AND k.TABLE_NAME = 'companies'
     AND k.COLUMN_NAME = 'industry_id'
     AND k.REFERENCED_TABLE_NAME = 'industries'
     AND k.REFERENCED_COLUMN_NAME = 'id'
);
SET @sql := IF(@industry_fk_count >= 1,
  'SELECT ''companies.industry_id -> industries.id: PRESENT'' AS assert_industry_fk',
  'SELECT * FROM `__ASSERT_FAILED__industry_fk_missing__`');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

-- --------------------------------------------------------
-- 6. Backfill - no invented facts
-- --------------------------------------------------------

-- 6.1 buyer_type: default every NULL/empty to 'unknown'. Never overwrite a
--     real value. (Adding the column already defaulted existing rows, so this
--     is normally a 0-row no-op and proves nothing was overwritten.)
UPDATE `companies`
   SET `buyer_type` = 'unknown'
 WHERE `buyer_type` IS NULL OR `buyer_type` = '';
SELECT ROW_COUNT() AS buyer_type_defaulted;

-- 6.2 ASSERT the migration wrote no target_market - ON THE FIRST APPLICATION.
--     The column is new and empty, and nothing in this migration may populate
--     it. If a row already has a value here on the FIRST application,
--     something else wrote it and the run must stop.
--
--     On a RE-RUN this assertion is skipped, and it says so. A re-run happens
--     after the migration has already been applied, by which time a coach may
--     legitimately have saved a target market through the Profile UI (Phase 3).
--     Asserting "target_market is empty" unconditionally would abort every
--     subsequent re-run and would contradict the "safe to re-run" contract.
--     The one-time guarantee is what matters, and the first application is the
--     only moment at which it can be checked.
--
--     On a re-run where target_market IS set, the migration prints a WARNING
--     naming the affected companies instead of a bare PASS. That is the case
--     an install upgraded from the PRE-REVIEW revision of this migration lands
--     in: the old revision auto-copied a value, and a bare PASS would hide
--     that. The guarded ALTERs in section 0.1a fix the column set but cannot
--     detect or repair a wrong value, so the warning is the actionable part.
SET @tm_written := (
  SELECT COUNT(*) FROM `companies`
   WHERE target_market IS NOT NULL AND TRIM(target_market) <> ''
);
SET @tm_companies := (
  SELECT GROUP_CONCAT(CONCAT(id, ':', name) ORDER BY id SEPARATOR ', ')
    FROM (SELECT id, name FROM `companies`
           WHERE target_market IS NOT NULL AND TRIM(target_market) <> ''
           ORDER BY id LIMIT 10) x
);
SET @sql := IF(
  @baseline_inserted = 1,
  IF(@tm_written = 0,
    'SELECT ''first application: companies.target_market untouched by migration: PASS'' AS assert_no_target_market',
    'SELECT * FROM `__ASSERT_FAILED__target_market_was_written__`'),
  IF(@tm_written = 0,
    'SELECT ''re-run: the first application already asserted that target_market was untouched'' AS assert_no_target_market',
    CONCAT('SELECT ''WARNING (re-run): target_market is set on ', @tm_companies,
           '. The first application already asserted it was untouched. If this install was upgraded from the pre-review revision of #29, that value may be the withdrawn GreenCart demo fact: roll back and re-apply, or clear it after review.''')
  )
);
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

-- 6.3 D7 - REPORT candidates only. Nothing is copied.
--     A legacy `company_vision` node may carry a `target_market` that a coach
--     could confirm. It is a SUGGESTION, surfaced in the profile UI, never an
--     automatic write. See the header for why the copy was withdrawn.
--
--     `name_mentioned` is a crude corroboration signal: if the node's text
--     never mentions the company's own name, the node most likely describes a
--     different business and the candidate must not be pre-filled.
--
--     The subquery picks the highest node id per company and joins back to
--     fetch the row: selecting the JSON column alongside MAX(id) under
--     GROUP BY is rejected by ONLY_FULL_GROUP_BY.
SELECT c.id AS company_id,
       c.name AS company_name,
       c.service_offering,
       v.node_id,
       JSON_UNQUOTE(JSON_EXTRACT(n2.data, '$.target_market')) AS suggested_target_market,
       CASE
         WHEN JSON_UNQUOTE(JSON_EXTRACT(n2.data, '$.vision_statement')) LIKE CONCAT('%', c.name, '%')
           OR JSON_UNQUOTE(JSON_EXTRACT(n2.data, '$.mentor_notes'))    LIKE CONCAT('%', c.name, '%')
           OR JSON_UNQUOTE(JSON_EXTRACT(n2.data, '$.mission_statement')) LIKE CONCAT('%', c.name, '%')
         THEN 1 ELSE 0
       END AS name_mentioned,
       JSON_UNQUOTE(JSON_EXTRACT(n2.data, '$.last_updated')) AS node_last_updated
  FROM `companies` c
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
 WHERE c.target_market IS NULL OR TRIM(c.target_market) = ''
 ORDER BY name_mentioned ASC, c.id;

SET @d7_candidates := (
  SELECT COUNT(*)
    FROM `companies` c
    JOIN (
          SELECT n.company_id, MAX(n.id) AS node_id
            FROM `nodes` n
           WHERE n.type = 'company_vision'
             AND n.company_id IS NOT NULL
             AND JSON_UNQUOTE(JSON_EXTRACT(n.data, '$.target_market')) IS NOT NULL
             AND TRIM(JSON_UNQUOTE(JSON_EXTRACT(n.data, '$.target_market'))) <> ''
           GROUP BY n.company_id
         ) v ON v.company_id = c.id
   WHERE c.target_market IS NULL OR TRIM(c.target_market) = ''
);

-- Record the candidate count on the baseline row. This is ASSIGNED, not
-- accumulated: the migration only REPORTS candidates, it never writes them,
-- so every run reports the same set and the figure must stay accurate. (The
-- earlier D7 auto-copy needed accumulation because a re-run copied 0; that
-- behaviour no longer exists.)
UPDATE `company_profile_migration_audit`
   SET `d7_candidates_reported` = @d7_candidates
 WHERE `migration_key` = 'company-profile-360';

SELECT @d7_candidates AS d7_candidates_reported_none_copied;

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
