-- verify-013-profile-360.sql - Sprint 013 Phase 1 verification
-- Date: 2026-10-20
-- Run order: #29 (company-profile-360)
--
-- WHAT THIS SCRIPT DOES
--   Verifies that the Company Profile 360 migration applied cleanly and that no
--   existing data was lost. Every check records a PASS / FAIL / ABSENT result
--   into a temporary table, the results are printed, and the script then
--   FAILS LOUDLY (SQL error, non-zero exit) if any check failed.
--
--   IMPORTANT: it performs TRANSIENT WRITES (four probe INSERTs inside a
--   transaction that is always rolled back) to prove the CHECK constraints are
--   enforced. It is not a purely read-only script. The probe rows never
--   survive the ROLLBACK, and the script asserts that.
--
--   The GATE IS THE SCRIPT ITSELF. It ends with a statement that raises a SQL
--   error when any check failed, so `mysql` exits non-zero. Do NOT grep for
--   FAIL: check the exit code.
--
-- Run locally:
--   Get-Content docs/deployment/verify-013-profile-360.sql -Raw | podman exec -i incubator-os-mysql-container mysql -u docker -pdocker incubator_os
--   if ($LASTEXITCODE -ne 0) { throw "verify-013-profile-360 FAILED" }
--
-- SCOPE: this is a POST-MIGRATION VERIFICATION, designed to be run in the
-- deployment window immediately after #29 is applied. It is safe to run later
-- too, but two checks track data that normal operation legitimately changes
-- (a company created without a registration number; a coach clearing a
-- description) and are therefore reported as INFO rather than gated. The
-- migration writes only `buyer_type`, so it cannot be the cause of either.
--
-- Production (phpMyAdmin): run the same file. Read the last line:
--   VERIFY-013-RESULT: PASS   -> all gated checks passed
--   (an error instead of that line means at least one gated check failed)
--
-- ENCODING: this file is UTF-8 WITHOUT a BOM and uses ASCII-only comments, so
-- it imports cleanly through phpMyAdmin and any tool that reads the first
-- line. Do not rewrite it with a tool that adds a BOM.

-- --------------------------------------------------------
-- 0. Result accumulator
-- --------------------------------------------------------
-- A temporary table (session-scoped, dropped when the connection closes) so
-- every check is recorded in one place and the final gate is a single
-- aggregate.

DROP TEMPORARY TABLE IF EXISTS `__verify_results`;
CREATE TEMPORARY TABLE `__verify_results` (
  `id` INT NOT NULL AUTO_INCREMENT,
  `check_name` VARCHAR(120) NOT NULL,
  `result` VARCHAR(10) NOT NULL,
  `detail` VARCHAR(255) DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB;

-- 0.1 The baseline recorded by the migration. If it is missing, the migration
--     did not run and nothing else in this script is meaningful.
INSERT INTO `__verify_results` (check_name, result, detail)
SELECT 'migration baseline recorded',
       CASE WHEN COUNT(*) = 1 THEN 'PASS' ELSE 'FAIL' END,
       CONCAT('rows=', COUNT(*))
  FROM `company_profile_migration_audit`
 WHERE migration_key = 'company-profile-360';

-- --------------------------------------------------------
-- 1. Tables exist
-- --------------------------------------------------------

INSERT INTO `__verify_results` (check_name, result)
SELECT 'table company_products_services',
       CASE WHEN COUNT(*) = 1 THEN 'PRESENT' ELSE 'ABSENT' END
  FROM information_schema.TABLES
 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'company_products_services';

INSERT INTO `__verify_results` (check_name, result)
SELECT 'table company_profile_revisions',
       CASE WHEN COUNT(*) = 1 THEN 'PRESENT' ELSE 'ABSENT' END
  FROM information_schema.TABLES
 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'company_profile_revisions';

-- --------------------------------------------------------
-- 2. companies columns
-- --------------------------------------------------------

INSERT INTO `__verify_results` (check_name, result, detail)
SELECT CONCAT('column companies.', c.COLUMN_NAME),
       CASE
         WHEN c.COLUMN_NAME = 'description' AND c.DATA_TYPE = 'text' THEN 'PRESENT'
         WHEN c.COLUMN_NAME = 'buyer_type'    AND c.DATA_TYPE = 'enum' THEN 'PRESENT'
         WHEN c.COLUMN_NAME = 'target_market' AND c.DATA_TYPE = 'text' THEN 'PRESENT'
         WHEN c.COLUMN_NAME = 'website'       AND c.DATA_TYPE = 'varchar' THEN 'PRESENT'
         WHEN c.COLUMN_NAME = 'founded_year'  AND c.DATA_TYPE = 'smallint' THEN 'PRESENT'
         ELSE 'ABSENT'
       END,
       CONCAT(c.DATA_TYPE, ' ', c.COLUMN_TYPE)
  FROM information_schema.COLUMNS c
 WHERE c.TABLE_SCHEMA = DATABASE()
   AND c.TABLE_NAME = 'companies'
   AND c.COLUMN_NAME IN ('description','buyer_type','target_market','website','founded_year');

-- buyer_type must offer exactly the four agreed values.
INSERT INTO `__verify_results` (check_name, result, detail)
SELECT 'buyer_type enum values',
       CASE WHEN t.COLUMN_TYPE = 'enum(''b2b'',''b2c'',''both'',''unknown'')' THEN 'PASS' ELSE 'FAIL' END,
       t.COLUMN_TYPE
  FROM information_schema.COLUMNS t
 WHERE t.TABLE_SCHEMA = DATABASE()
   AND t.TABLE_NAME = 'companies'
   AND t.COLUMN_NAME = 'buyer_type';

-- --------------------------------------------------------
-- 3. Foreign keys
-- --------------------------------------------------------

-- Exactly one industries FK on companies.industry_id. Matched by
-- (column, referenced table) so an equivalent constraint under a different
-- name still counts.
INSERT INTO `__verify_results` (check_name, result, detail)
SELECT 'companies.industry_id -> industries.id FK',
       CASE WHEN COUNT(*) = 1 THEN 'PASS' ELSE 'FAIL' END,
       CONCAT('found=', COUNT(*))
  FROM information_schema.KEY_COLUMN_USAGE k
  JOIN information_schema.REFERENTIAL_CONSTRAINTS r
    ON r.CONSTRAINT_SCHEMA = k.CONSTRAINT_SCHEMA
   AND r.CONSTRAINT_NAME = k.CONSTRAINT_NAME
 WHERE k.CONSTRAINT_SCHEMA = DATABASE()
   AND k.TABLE_NAME = 'companies'
   AND k.COLUMN_NAME = 'industry_id'
   AND k.REFERENCED_TABLE_NAME = 'industries'
   AND k.REFERENCED_COLUMN_NAME = 'id';

INSERT INTO `__verify_results` (check_name, result)
SELECT 'fk_cps_company',
       CASE WHEN COUNT(*) = 1 THEN 'PRESENT' ELSE 'ABSENT' END
  FROM information_schema.TABLE_CONSTRAINTS
 WHERE CONSTRAINT_SCHEMA = DATABASE()
   AND TABLE_NAME = 'company_products_services'
   AND CONSTRAINT_NAME = 'fk_cps_company'
   AND CONSTRAINT_TYPE = 'FOREIGN KEY';

INSERT INTO `__verify_results` (check_name, result)
SELECT 'fk_cpr_company',
       CASE WHEN COUNT(*) = 1 THEN 'PRESENT' ELSE 'ABSENT' END
  FROM information_schema.TABLE_CONSTRAINTS
 WHERE CONSTRAINT_SCHEMA = DATABASE()
   AND TABLE_NAME = 'company_profile_revisions'
   AND CONSTRAINT_NAME = 'fk_cpr_company'
   AND CONSTRAINT_TYPE = 'FOREIGN KEY';

-- --------------------------------------------------------
-- 4. Indexes and constraints
-- --------------------------------------------------------
-- information_schema.STATISTICS holds one ROW PER INDEX COLUMN, so a composite
-- index yields several rows. Count DISTINCT index names, not rows.

INSERT INTO `__verify_results` (check_name, result, detail)
SELECT 'index idx_cps_company_active',
       CASE WHEN COUNT(DISTINCT INDEX_NAME) = 1 THEN 'PRESENT' ELSE 'ABSENT' END,
       GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX)
  FROM information_schema.STATISTICS
 WHERE TABLE_SCHEMA = DATABASE()
   AND TABLE_NAME = 'company_products_services'
   AND INDEX_NAME = 'idx_cps_company_active';

INSERT INTO `__verify_results` (check_name, result, detail)
SELECT 'index uq_cpr_company_revision',
       CASE WHEN COUNT(DISTINCT INDEX_NAME) = 1 THEN 'PRESENT' ELSE 'ABSENT' END,
       GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX)
  FROM information_schema.STATISTICS
 WHERE TABLE_SCHEMA = DATABASE()
   AND TABLE_NAME = 'company_profile_revisions'
   AND INDEX_NAME = 'uq_cpr_company_revision';

INSERT INTO `__verify_results` (check_name, result, detail)
SELECT 'index idx_cpr_company_created',
       CASE WHEN COUNT(DISTINCT INDEX_NAME) = 1 THEN 'PRESENT' ELSE 'ABSENT' END,
       GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX)
  FROM information_schema.STATISTICS
 WHERE TABLE_SCHEMA = DATABASE()
   AND TABLE_NAME = 'company_profile_revisions'
   AND INDEX_NAME = 'idx_cpr_company_created';

-- company_profile_revisions is immutable: it must NOT carry an updated_at
-- column, because an ON UPDATE timestamp on an immutable audit row would
-- misrepresent its age.
INSERT INTO `__verify_results` (check_name, result)
SELECT 'revisions have no updated_at (immutable)',
       CASE WHEN COUNT(*) = 0 THEN 'PASS' ELSE 'FAIL' END
  FROM information_schema.COLUMNS
 WHERE TABLE_SCHEMA = DATABASE()
   AND TABLE_NAME = 'company_profile_revisions'
   AND COLUMN_NAME = 'updated_at';

-- CHECK constraints. CHECK_CLAUSE lives in information_schema.CHECK_CONSTRAINTS;
-- ENFORCED lives in information_schema.TABLE_CONSTRAINTS.
INSERT INTO `__verify_results` (check_name, result, detail)
SELECT 'constraint chk_cps_unit_price',
       CASE WHEN COUNT(*) = 1 THEN 'PRESENT' ELSE 'ABSENT' END,
       COALESCE(MAX(cc.CHECK_CLAUSE), 'none')
  FROM information_schema.CHECK_CONSTRAINTS cc
 WHERE cc.CONSTRAINT_SCHEMA = DATABASE()
   AND cc.CONSTRAINT_NAME = 'chk_cps_unit_price';

INSERT INTO `__verify_results` (check_name, result, detail)
SELECT 'constraint chk_cps_price_notes',
       CASE WHEN COUNT(*) = 1 THEN 'PRESENT' ELSE 'ABSENT' END,
       COALESCE(MAX(cc.CHECK_CLAUSE), 'none')
  FROM information_schema.CHECK_CONSTRAINTS cc
 WHERE cc.CONSTRAINT_SCHEMA = DATABASE()
   AND cc.CONSTRAINT_NAME = 'chk_cps_price_notes';

INSERT INTO `__verify_results` (check_name, result, detail)
SELECT 'both CHECK constraints enforced',
       CASE WHEN COUNT(*) = 2 THEN 'PASS' ELSE 'FAIL' END,
       CONCAT('enforced=', COUNT(*))
  FROM information_schema.TABLE_CONSTRAINTS tc
 WHERE tc.CONSTRAINT_SCHEMA = DATABASE()
   AND tc.TABLE_NAME = 'company_products_services'
   AND tc.CONSTRAINT_NAME IN ('chk_cps_unit_price','chk_cps_price_notes')
   AND tc.CONSTRAINT_TYPE = 'CHECK'
   AND tc.ENFORCED = 'YES';

-- FUNCTIONAL PROOF of the CHECK constraints. Uses INSERT IGNORE so a
-- constraint violation becomes a skipped row instead of a hard error that
-- would abort the script. ROW_COUNT() is the proof.
-- Runs inside a transaction that is always rolled back.
START TRANSACTION;

INSERT IGNORE INTO `company_products_services` (company_id, kind, name, unit_price)
  SELECT c.id, 'product', '__verify_negative_price__', -1
    FROM `companies` c LIMIT 1;
SET @neg_rows := ROW_COUNT();

INSERT IGNORE INTO `company_products_services` (company_id, kind, name, unit_price)
  SELECT c.id, 'product', '__verify_null_price__', NULL
    FROM `companies` c LIMIT 1;
SET @null_rows := ROW_COUNT();

INSERT IGNORE INTO `company_products_services` (company_id, kind, name, price_basis, price_notes)
  SELECT c.id, 'product', '__verify_custom_no_notes__', 'custom', NULL
    FROM `companies` c LIMIT 1;
SET @custom_rows := ROW_COUNT();

INSERT IGNORE INTO `company_products_services` (company_id, kind, name, price_basis, price_notes)
  SELECT c.id, 'product', '__verify_custom_with_notes__', 'custom', 'quoted per brief'
    FROM `companies` c LIMIT 1;
SET @custom_ok_rows := ROW_COUNT();

ROLLBACK;

-- The result rows are inserted AFTER the ROLLBACK on purpose. Recording them
-- inside the transaction would roll the results back too, and the functional
-- proof of the CHECK constraints would silently disappear from the report.
INSERT INTO `__verify_results` (check_name, result, detail)
VALUES ('negative price rejected by engine',
        CASE WHEN @neg_rows = 0 THEN 'PASS' ELSE 'FAIL' END,
        CONCAT('rows_inserted=', @neg_rows));

INSERT INTO `__verify_results` (check_name, result, detail)
VALUES ('null price accepted (not captured)',
        CASE WHEN @null_rows = 1 THEN 'PASS' ELSE 'FAIL' END,
        CONCAT('rows_inserted=', @null_rows));

INSERT INTO `__verify_results` (check_name, result, detail)
VALUES ('custom price_basis without price_notes rejected',
        CASE WHEN @custom_rows = 0 THEN 'PASS' ELSE 'FAIL' END,
        CONCAT('rows_inserted=', @custom_rows));

INSERT INTO `__verify_results` (check_name, result, detail)
VALUES ('custom price_basis with price_notes accepted',
        CASE WHEN @custom_ok_rows = 1 THEN 'PASS' ELSE 'FAIL' END,
        CONCAT('rows_inserted=', @custom_ok_rows));

INSERT INTO `__verify_results` (check_name, result, detail)
SELECT 'no probe rows left behind',
       CASE WHEN COUNT(*) = 0 THEN 'PASS' ELSE 'FAIL' END,
       CONCAT('rows=', COUNT(*))
  FROM `company_products_services`
 WHERE name LIKE '__verify_%';

-- --------------------------------------------------------
-- 5. Identity data - DELTA checks against the recorded baseline
-- --------------------------------------------------------
-- SCOPE: this script is a POST-MIGRATION VERIFICATION. It is designed to be
-- run in the deployment window, immediately after #29 is applied. It stays
-- safe to run later, but two of the checks below track data that NORMAL
-- OPERATION legitimately changes, so they are reported as INFO rather than
-- gated:
--
--   * `registration_no` is nullable, and companies may be created without one.
--   * a coach may clear a `description` from the Profile tab.
--
-- Neither can be attributed to the migration, which writes only `buyer_type`.
-- The checks that CAN only change through corruption stay gated:
-- `companies_without_name` (name is NOT NULL in the schema, so a company
-- cannot be created without one), the orphan checks, the schema checks, and
-- the baseline checks.
--
-- COALESCE(..., 0) on the baseline subqueries: if the baseline row is missing
-- (the migration never ran, or the table was reset) the subquery returns
-- NULL and `x <= NULL` evaluates to NULL, which would render as a FAIL with
-- no detail. Coalescing keeps the report readable; the separate "migration
-- baseline recorded" check is what actually reports the missing baseline.

INSERT INTO `__verify_results` (check_name, result, detail)
SELECT 'companies_without_name not increased (gated)',
       CASE WHEN (SELECT COUNT(*) FROM `companies` WHERE name IS NULL OR TRIM(name) = '')
                 <= COALESCE((SELECT companies_without_name FROM `company_profile_migration_audit`
                               WHERE migration_key = 'company-profile-360'), 0)
            THEN 'PASS' ELSE 'FAIL' END,
       CONCAT('now=', (SELECT COUNT(*) FROM `companies` WHERE name IS NULL OR TRIM(name) = ''),
              ' baseline=', COALESCE((SELECT companies_without_name FROM `company_profile_migration_audit`
                                       WHERE migration_key = 'company-profile-360'), -1));

-- INFO: `registration_no` is nullable and a company may legitimately be
-- created without one, so this is a migration-window observation, not an
-- ongoing gate. The migration does not write registration_no.
INSERT INTO `__verify_results` (check_name, result, detail)
SELECT 'companies_without_registration_no (informational)',
       'INFO',
       CONCAT('now=', (SELECT COUNT(*) FROM `companies` WHERE registration_no IS NULL OR TRIM(registration_no) = ''),
              ' baseline=', COALESCE((SELECT companies_without_registration_no FROM `company_profile_migration_audit`
                                       WHERE migration_key = 'company-profile-360'), -1),
              ' note=registration_no is nullable; a new company may legitimately lack one');

-- INFO: a coach may clear a description from the Profile tab, and the
-- migration never writes description, so this is a data-quality observation
-- rather than a migration invariant.
INSERT INTO `__verify_results` (check_name, result, detail)
SELECT 'descriptions still present (informational data-quality guard)',
       'INFO',
       CONCAT('now=', (SELECT COUNT(*) FROM `companies` WHERE description IS NOT NULL AND TRIM(description) <> ''),
              ' baseline=', COALESCE((SELECT companies_with_description FROM `company_profile_migration_audit`
                                       WHERE migration_key = 'company-profile-360'), -1));

-- Every existing industry_id still resolves to a live industry row.
INSERT INTO `__verify_results` (check_name, result, detail)
SELECT 'no orphan industry_ids',
       CASE WHEN COUNT(*) = 0 THEN 'PASS' ELSE 'FAIL' END,
       CONCAT('orphans=', COUNT(*))
  FROM `companies` c
  LEFT JOIN `industries` i ON i.id = c.industry_id
 WHERE c.industry_id IS NOT NULL
   AND i.id IS NULL;

-- No orphaned offerings.
INSERT INTO `__verify_results` (check_name, result, detail)
SELECT 'no orphan offerings',
       CASE WHEN COUNT(*) = 0 THEN 'PASS' ELSE 'FAIL' END,
       CONCAT('orphans=', COUNT(*))
  FROM `company_products_services` p
  LEFT JOIN `companies` c ON c.id = p.company_id
 WHERE c.id IS NULL;

-- --------------------------------------------------------
-- 6. Backfill sanity - no invented facts
-- --------------------------------------------------------

INSERT INTO `__verify_results` (check_name, result, detail)
SELECT 'every buyer_type is one of the four allowed values',
       CASE WHEN COUNT(*) = 0 THEN 'PASS' ELSE 'FAIL' END,
       CONCAT('invalid=', COUNT(*))
  FROM `companies`
 WHERE buyer_type IS NULL
    OR buyer_type NOT IN ('b2b','b2c','both','unknown');

-- The migration must NOT have populated target_market. If the column is
-- populated, a coach has confirmed it since the migration ran, which is
-- correct behaviour. So this is reported, not asserted.
INSERT INTO `__verify_results` (check_name, result, detail)
SELECT 'target_market values (coach-confirmed since migration)',
       'INFO',
       CONCAT('now=', (SELECT COUNT(*) FROM `companies` WHERE target_market IS NOT NULL AND TRIM(target_market) <> ''),
              ' at_migration=', (SELECT companies_with_target_market FROM `company_profile_migration_audit`
                                  WHERE migration_key = 'company-profile-360'));

-- D7 candidates still awaiting a coach decision. Reported, not asserted:
-- a candidate is a legacy node value, never an automatic copy.
INSERT INTO `__verify_results` (check_name, result, detail)
SELECT 'D7 candidates awaiting coach confirmation',
       'INFO',
       CONCAT('candidates=', (SELECT COUNT(*)
                                 FROM `companies` c
                                 JOIN (SELECT n.company_id, MAX(n.id) AS node_id
                                         FROM `nodes` n
                                        WHERE n.type = 'company_vision'
                                          AND n.company_id IS NOT NULL
                                          AND JSON_UNQUOTE(JSON_EXTRACT(n.data, '$.target_market')) IS NOT NULL
                                          AND TRIM(JSON_UNQUOTE(JSON_EXTRACT(n.data, '$.target_market'))) <> ''
                                        GROUP BY n.company_id) v ON v.company_id = c.id
                                WHERE c.target_market IS NULL OR TRIM(c.target_market) = ''),
              ' reported_at_migration=', (SELECT d7_candidates_reported FROM `company_profile_migration_audit`
                                            WHERE migration_key = 'company-profile-360'));

-- The D7 candidate list, with the corroboration signal, so a reviewer can see
-- at a glance which legacy nodes describe a DIFFERENT business.
--
-- The subquery picks the highest node id per company and joins back to fetch
-- the row: selecting the JSON column alongside MAX(id) under GROUP BY is
-- rejected by ONLY_FULL_GROUP_BY.
SELECT c.id AS company_id,
       c.name AS company_name,
       c.service_offering,
       JSON_UNQUOTE(JSON_EXTRACT(n2.data, '$.target_market')) AS suggested_target_market,
       CASE
         WHEN JSON_UNQUOTE(JSON_EXTRACT(n2.data, '$.vision_statement')) LIKE CONCAT('%', c.name, '%')
           OR JSON_UNQUOTE(JSON_EXTRACT(n2.data, '$.mentor_notes')) LIKE CONCAT('%', c.name, '%')
           OR JSON_UNQUOTE(JSON_EXTRACT(n2.data, '$.mission_statement')) LIKE CONCAT('%', c.name, '%')
         THEN 'name_mentioned' ELSE 'NAME_NOT_MENTIONED_review_before_prefill'
       END AS corroboration
  FROM `companies` c
  JOIN (SELECT n.company_id, MAX(n.id) AS node_id
          FROM `nodes` n
         WHERE n.type = 'company_vision'
           AND n.company_id IS NOT NULL
           AND JSON_UNQUOTE(JSON_EXTRACT(n.data, '$.target_market')) IS NOT NULL
           AND TRIM(JSON_UNQUOTE(JSON_EXTRACT(n.data, '$.target_market'))) <> ''
         GROUP BY n.company_id) v ON v.company_id = c.id
  JOIN `nodes` n2 ON n2.id = v.node_id
 WHERE c.target_market IS NULL OR TRIM(c.target_market) = '';

-- --------------------------------------------------------
-- 7. Informational counts (NOT asserted)
-- --------------------------------------------------------
-- `nodes` grows with normal use (the app writes `activity_log` nodes on every
-- page view) and `companies` grows when a company is created. These counts
-- are recorded for the migration log only. Asserting them would make this
-- script fail on any live system that has been used since the migration ran.

INSERT INTO `__verify_results` (check_name, result, detail)
SELECT 'row counts (informational, not asserted)',
       'INFO',
       CONCAT('companies=', (SELECT COUNT(*) FROM `companies`),
              ' (at migration=', (SELECT companies_total FROM `company_profile_migration_audit`
                                    WHERE migration_key = 'company-profile-360'), ')',
              ' nodes=', (SELECT COUNT(*) FROM `nodes`),
              ' (at migration=', (SELECT nodes_total FROM `company_profile_migration_audit`
                                    WHERE migration_key = 'company-profile-360'), ')',
              ' offerings=', (SELECT COUNT(*) FROM `company_products_services`),
              ' revisions=', (SELECT COUNT(*) FROM `company_profile_revisions`));

-- --------------------------------------------------------
-- 8. Idempotency evidence
-- --------------------------------------------------------

INSERT INTO `__verify_results` (check_name, result, detail)
SELECT 'new columns present exactly once',
       CASE WHEN COUNT(*) = 4 THEN 'PASS' ELSE 'FAIL' END,
       CONCAT('found=', COUNT(*))
  FROM information_schema.COLUMNS
 WHERE TABLE_SCHEMA = DATABASE()
   AND TABLE_NAME = 'companies'
   AND COLUMN_NAME IN ('buyer_type','target_market','website','founded_year');

INSERT INTO `__verify_results` (check_name, result, detail)
SELECT 'exactly one migration baseline row',
       CASE WHEN COUNT(*) = 1 THEN 'PASS' ELSE 'FAIL' END,
       CONCAT('rows=', COUNT(*))
  FROM `company_profile_migration_audit`
 WHERE migration_key = 'company-profile-360';

-- --------------------------------------------------------
-- 9. Results and the GATE
-- --------------------------------------------------------

SELECT id AS seq, check_name, result, detail
  FROM `__verify_results`
 ORDER BY id;

SET @fails := (
  SELECT COUNT(*) FROM `__verify_results`
   WHERE result IN ('FAIL','ABSENT')
);

-- The gate. When nothing failed, this prints the result line and exits 0.
-- When anything failed, it references a table that does not exist, which
-- raises SQL error 1146 and makes `mysql` exit non-zero. That is the gate -
-- the exit code, not a grep for 'FAIL'.
--
-- NOTE: the marker table name is deliberately not a real table, and the
-- error is the intended signal. Do not "fix" it by creating that table.
SET @sql := IF(@fails = 0,
  'SELECT ''VERIFY-013-RESULT: PASS'' AS verify_result',
  'SELECT * FROM `__VERIFY_013_FAILED__`');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;
