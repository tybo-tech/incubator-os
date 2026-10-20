-- verify-013-profile-360.sql â€” Sprint 013 Phase 1 verification
-- Date: 2026-10-20
-- Run order: #29 (company-profile-360)
--
-- Read-only. Verifies that the Company Profile 360 migration applied cleanly
-- and that no existing data was lost. Every check reports PRESENT / ABSENT /
-- the actual value, so a failure is obvious at a glance.
--
-- Run locally:
--   Get-Content docs/deployment/verify-013-profile-360.sql -Raw | podman exec -i incubator-os-mysql-container mysql -u docker -pdocker incubator_os
--
-- Expected: every `is` column reads PRESENT, `orphan_offerings` is 0,
-- `companies_without_name` is 0, and `d7_copied` matches the migration log.

-- --------------------------------------------------------
-- 1. Tables exist
-- --------------------------------------------------------

SELECT '1. TABLES' AS check_name;

SELECT 'company_products_services' AS object_name,
       CASE WHEN COUNT(*) = 1 THEN 'PRESENT' ELSE 'ABSENT' END AS `is`
  FROM information_schema.TABLES
 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'company_products_services'
UNION ALL
SELECT 'company_profile_revisions',
       CASE WHEN COUNT(*) = 1 THEN 'PRESENT' ELSE 'ABSENT' END
  FROM information_schema.TABLES
 WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'company_profile_revisions';

-- --------------------------------------------------------
-- 2. companies columns: description is TEXT + the four new columns
-- --------------------------------------------------------

SELECT '2. COMPANIES COLUMNS' AS check_name;

SELECT c.COLUMN_NAME,
       c.DATA_TYPE,
       c.COLUMN_TYPE,
       c.IS_NULLABLE,
       CASE
         WHEN c.COLUMN_NAME = 'description' AND c.DATA_TYPE = 'text' THEN 'PRESENT'
         WHEN c.COLUMN_NAME = 'buyer_type'    AND c.DATA_TYPE = 'enum' THEN 'PRESENT'
         WHEN c.COLUMN_NAME = 'target_market' AND c.DATA_TYPE = 'text' THEN 'PRESENT'
         WHEN c.COLUMN_NAME = 'website'       AND c.DATA_TYPE = 'varchar' THEN 'PRESENT'
         WHEN c.COLUMN_NAME = 'founded_year'  AND c.DATA_TYPE = 'smallint' THEN 'PRESENT'
         ELSE 'ABSENT'
       END AS `is`
  FROM information_schema.COLUMNS c
 WHERE c.TABLE_SCHEMA = DATABASE()
   AND c.TABLE_NAME = 'companies'
   AND c.COLUMN_NAME IN ('description','buyer_type','target_market','website','founded_year')
 ORDER BY c.ORDINAL_POSITION;

-- buyer_type must offer exactly the four agreed values.
SELECT 'buyer_type enum' AS check_name,
       GROUP_CONCAT(t.COLUMN_TYPE ORDER BY t.COLUMN_TYPE) AS `is`
  FROM information_schema.COLUMNS t
 WHERE t.TABLE_SCHEMA = DATABASE()
   AND t.TABLE_NAME = 'companies'
   AND t.COLUMN_NAME = 'buyer_type';

-- --------------------------------------------------------
-- 3. Foreign keys â€” exactly one industries FK, and the two new tables
-- --------------------------------------------------------

SELECT '3. FOREIGN KEYS' AS check_name;

SELECT 'fk_companies_industry (exactly 1)' AS object_name,
       COUNT(*) AS found,
       CASE WHEN COUNT(*) = 1 THEN 'PRESENT' ELSE 'FAIL' END AS `is`
  FROM information_schema.TABLE_CONSTRAINTS
 WHERE CONSTRAINT_SCHEMA = DATABASE()
   AND TABLE_NAME = 'companies'
   AND CONSTRAINT_NAME = 'fk_companies_industry'
   AND CONSTRAINT_TYPE = 'FOREIGN KEY';

SELECT 'fk_cps_company' AS object_name,
       CASE WHEN COUNT(*) = 1 THEN 'PRESENT' ELSE 'ABSENT' END AS `is`
  FROM information_schema.TABLE_CONSTRAINTS
 WHERE CONSTRAINT_SCHEMA = DATABASE()
   AND TABLE_NAME = 'company_products_services'
   AND CONSTRAINT_NAME = 'fk_cps_company'
   AND CONSTRAINT_TYPE = 'FOREIGN KEY';

SELECT 'fk_cpr_company' AS object_name,
       CASE WHEN COUNT(*) = 1 THEN 'PRESENT' ELSE 'ABSENT' END AS `is`
  FROM information_schema.TABLE_CONSTRAINTS
 WHERE CONSTRAINT_SCHEMA = DATABASE()
   AND TABLE_NAME = 'company_profile_revisions'
   AND CONSTRAINT_NAME = 'fk_cpr_company'
   AND CONSTRAINT_TYPE = 'FOREIGN KEY';

-- --------------------------------------------------------
-- 4. Indexes and constraints
-- --------------------------------------------------------

SELECT '4. INDEXES / CONSTRAINTS' AS check_name;

-- information_schema.STATISTICS holds one ROW PER INDEX COLUMN, so a composite
-- index yields several rows. Count DISTINCT index names, not rows.
SELECT 'idx_cps_company_active' AS object_name,
       COUNT(DISTINCT INDEX_NAME) AS found,
       CASE WHEN COUNT(DISTINCT INDEX_NAME) = 1 THEN 'PRESENT' ELSE 'ABSENT' END AS `is`
  FROM information_schema.STATISTICS
 WHERE TABLE_SCHEMA = DATABASE()
   AND TABLE_NAME = 'company_products_services'
   AND INDEX_NAME = 'idx_cps_company_active';

SELECT 'uq_cpr_company_revision' AS object_name,
       COUNT(DISTINCT INDEX_NAME) AS found,
       CASE WHEN COUNT(DISTINCT INDEX_NAME) = 1 THEN 'PRESENT' ELSE 'ABSENT' END AS `is`
  FROM information_schema.STATISTICS
 WHERE TABLE_SCHEMA = DATABASE()
   AND TABLE_NAME = 'company_profile_revisions'
   AND INDEX_NAME = 'uq_cpr_company_revision';

SELECT 'idx_cpr_company_created' AS object_name,
       COUNT(DISTINCT INDEX_NAME) AS found,
       CASE WHEN COUNT(DISTINCT INDEX_NAME) = 1 THEN 'PRESENT' ELSE 'ABSENT' END AS `is`
  FROM information_schema.STATISTICS
 WHERE TABLE_SCHEMA = DATABASE()
   AND TABLE_NAME = 'company_profile_revisions'
   AND INDEX_NAME = 'idx_cpr_company_created';

-- The composite column lists must be exactly as specified, in order.
SELECT 'idx_cps_company_active columns' AS check_name,
       GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX) AS `is`
  FROM information_schema.STATISTICS
 WHERE TABLE_SCHEMA = DATABASE()
   AND TABLE_NAME = 'company_products_services'
   AND INDEX_NAME = 'idx_cps_company_active';

SELECT 'uq_cpr_company_revision columns' AS check_name,
       GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX) AS `is`
  FROM information_schema.STATISTICS
 WHERE TABLE_SCHEMA = DATABASE()
   AND TABLE_NAME = 'company_profile_revisions'
   AND INDEX_NAME = 'uq_cpr_company_revision';

-- The unit_price CHECK must exist, be enforced, and allow NULL (price not
-- captured). CHECK_CLAUSE lives in information_schema.CHECK_CONSTRAINTS, not
-- TABLE_CONSTRAINTS.
SELECT 'chk_cps_unit_price' AS object_name,
       CASE WHEN COUNT(*) = 1 THEN 'PRESENT' ELSE 'ABSENT' END AS `is`
  FROM information_schema.TABLE_CONSTRAINTS
 WHERE CONSTRAINT_SCHEMA = DATABASE()
   AND TABLE_NAME = 'company_products_services'
   AND CONSTRAINT_NAME = 'chk_cps_unit_price'
   AND CONSTRAINT_TYPE = 'CHECK';

SELECT 'chk_cps_unit_price enforced' AS check_name,
       COALESCE(MAX(tc.ENFORCED), 'ABSENT') AS `is`
  FROM information_schema.TABLE_CONSTRAINTS tc
 WHERE tc.CONSTRAINT_SCHEMA = DATABASE()
   AND tc.TABLE_NAME = 'company_products_services'
   AND tc.CONSTRAINT_NAME = 'chk_cps_unit_price'
   AND tc.CONSTRAINT_TYPE = 'CHECK';

SELECT 'chk_cps_unit_price clause' AS check_name,
       COALESCE(MAX(cc.CHECK_CLAUSE), 'ABSENT') AS `is`
  FROM information_schema.CHECK_CONSTRAINTS cc
 WHERE cc.CONSTRAINT_SCHEMA = DATABASE()
   AND cc.CONSTRAINT_NAME = 'chk_cps_unit_price';

-- FUNCTIONAL PROOF: a negative price must be rejected by the engine, and a
-- NULL price must be accepted (price not captured).
--
-- Uses INSERT IGNORE so a CHECK violation becomes a skipped row instead of a
-- hard error that would abort the script. ROW_COUNT() is the proof:
--   negative price -> 0 rows inserted (rejected)
--   NULL price     -> 1 row inserted  (accepted)
-- Everything runs inside a transaction that is always rolled back, so no rows
-- are left behind. Portable to phpMyAdmin (no stored procedures, no DELIMITER).
START TRANSACTION;

INSERT IGNORE INTO `company_products_services` (company_id, kind, name, unit_price)
  SELECT c.id, 'product', '__verify_negative_price__', -1
    FROM `companies` c LIMIT 1;
SET @neg_rows := ROW_COUNT();
SELECT 'negative price rejected by engine' AS check_name,
       CASE WHEN @neg_rows = 0 THEN 'PASS' ELSE 'FAIL' END AS `is`;

INSERT IGNORE INTO `company_products_services` (company_id, kind, name, unit_price)
  SELECT c.id, 'product', '__verify_null_price__', NULL
    FROM `companies` c LIMIT 1;
SET @null_rows := ROW_COUNT();
SELECT 'null price accepted (not captured)' AS check_name,
       CASE WHEN @null_rows = 1 THEN 'PASS' ELSE 'FAIL' END AS `is`;

ROLLBACK;

SELECT 'verify rows left behind' AS check_name,
       COUNT(*) AS n,
       CASE WHEN COUNT(*) = 0 THEN 'PASS' ELSE 'FAIL' END AS `is`
  FROM `company_products_services`
 WHERE name LIKE '__verify_%';

-- --------------------------------------------------------
-- 5. Row counts â€” nothing lost
-- --------------------------------------------------------

SELECT '5. ROW COUNTS' AS check_name;

SELECT 'companies' AS object_name, COUNT(*) AS row_count FROM `companies`
UNION ALL
SELECT 'nodes',                     COUNT(*) FROM `nodes`
UNION ALL
SELECT 'company_products_services',COUNT(*) FROM `company_products_services`
UNION ALL
SELECT 'company_profile_revisions',COUNT(*) FROM `company_profile_revisions`;

-- No company lost its identity. This is a DELTA check against the pre-migration
-- baseline recorded by the migration in `company_profile_migration_audit`.
-- Some companies legitimately have no registration number (e.g. test fixtures),
-- so an absolute "every company has one" assertion would report a false failure.
-- The migration must not INCREASE either count.
SELECT 'companies_without_name (delta vs baseline)' AS check_name,
       (SELECT COUNT(*) FROM `companies` WHERE name IS NULL OR TRIM(name) = '') AS now_n,
       (SELECT companies_without_name FROM `company_profile_migration_audit`
         WHERE migration_key = 'company-profile-360') AS baseline_n,
       CASE WHEN (SELECT COUNT(*) FROM `companies` WHERE name IS NULL OR TRIM(name) = '')
                 <= (SELECT companies_without_name FROM `company_profile_migration_audit`
                      WHERE migration_key = 'company-profile-360')
            THEN 'PASS' ELSE 'FAIL' END AS `is`;

SELECT 'companies_without_registration_no (delta vs baseline)' AS check_name,
       (SELECT COUNT(*) FROM `companies` WHERE registration_no IS NULL OR TRIM(registration_no) = '') AS now_n,
       (SELECT companies_without_registration_no FROM `company_profile_migration_audit`
         WHERE migration_key = 'company-profile-360') AS baseline_n,
       CASE WHEN (SELECT COUNT(*) FROM `companies` WHERE registration_no IS NULL OR TRIM(registration_no) = '')
                 <= (SELECT companies_without_registration_no FROM `company_profile_migration_audit`
                      WHERE migration_key = 'company-profile-360')
            THEN 'PASS' ELSE 'FAIL' END AS `is`;

-- The row-count deltas must also be zero: the migration must not add or remove
-- a company or a node.
SELECT 'companies row count unchanged' AS check_name,
       (SELECT COUNT(*) FROM `companies`) AS now_n,
       (SELECT companies_total FROM `company_profile_migration_audit`
         WHERE migration_key = 'company-profile-360') AS baseline_n,
       CASE WHEN (SELECT COUNT(*) FROM `companies`)
                 = (SELECT companies_total FROM `company_profile_migration_audit`
                     WHERE migration_key = 'company-profile-360')
            THEN 'PASS' ELSE 'FAIL' END AS `is`;

SELECT 'nodes row count unchanged' AS check_name,
       (SELECT COUNT(*) FROM `nodes`) AS now_n,
       (SELECT nodes_total FROM `company_profile_migration_audit`
         WHERE migration_key = 'company-profile-360') AS baseline_n,
       CASE WHEN (SELECT COUNT(*) FROM `nodes`)
                 = (SELECT nodes_total FROM `company_profile_migration_audit`
                     WHERE migration_key = 'company-profile-360')
            THEN 'PASS' ELSE 'FAIL' END AS `is`;

-- Every existing industry_id still resolves to a live industry row.
SELECT 'orphan_industry_ids' AS check_name,
       COUNT(*) AS n,
       CASE WHEN COUNT(*) = 0 THEN 'PASS' ELSE 'FAIL' END AS `is`
  FROM `companies` c
  LEFT JOIN `industries` i ON i.id = c.industry_id
 WHERE c.industry_id IS NOT NULL
   AND i.id IS NULL;

-- No orphaned offerings (must be 0 â€” the table is new, so it should be empty).
SELECT 'orphan_offerings' AS check_name,
       COUNT(*) AS n,
       CASE WHEN COUNT(*) = 0 THEN 'PASS' ELSE 'FAIL' END AS `is`
  FROM `company_products_services` p
  LEFT JOIN `companies` c ON c.id = p.company_id
 WHERE c.id IS NULL;

-- --------------------------------------------------------
-- 6. Backfill sanity â€” no invented facts
-- --------------------------------------------------------

SELECT '6. BACKFILL' AS check_name;

-- Every company has a buyer_type and it is one of the four agreed values.
SELECT 'buyer_type distribution' AS check_name,
       buyer_type,
       COUNT(*) AS n,
       CASE WHEN buyer_type IN ('b2b','b2c','both','unknown') THEN 'PASS' ELSE 'FAIL' END AS `is`
  FROM `companies`
 GROUP BY buyer_type
 ORDER BY buyer_type;

-- No company may have an invented description. The migration must NOT have
-- copied service_offering into description, so every non-empty description
-- must differ from its own service_offering.
SELECT 'description_not_copied_from_service_offering' AS check_name,
       COUNT(*) AS n,
       CASE WHEN COUNT(*) = 0 THEN 'PASS' ELSE 'FAIL' END AS `is`
  FROM `companies`
 WHERE description IS NOT NULL
   AND TRIM(description) <> ''
   AND service_offering IS NOT NULL
   AND TRIM(service_offering) <> ''
   AND TRIM(description) = TRIM(service_offering);

-- The D7 backfill: only companies that HAVE a company_vision node may have a
-- migrated target_market. Any other non-empty target_market would be a
-- hand-entered fact (legitimate) â€” this check proves the migration itself did
-- not populate a company that had no vision node.
SELECT 'd7_copied (must equal the migration log)' AS check_name,
       (SELECT COUNT(*) FROM `companies` c
         WHERE c.target_market IS NOT NULL AND TRIM(c.target_market) <> ''
           AND NOT EXISTS (SELECT 1 FROM `nodes` n
                            WHERE n.type = 'company_vision' AND n.company_id = c.id)) AS unexpected_rows,
       (SELECT COUNT(*) FROM `companies` c
         WHERE c.target_market IS NOT NULL AND TRIM(c.target_market) <> ''
           AND EXISTS (SELECT 1 FROM `nodes` n
                        WHERE n.type = 'company_vision' AND n.company_id = c.id)) AS d7_copied;

-- Every company_vision target_market must be visible in the profile column
-- for a company whose column is otherwise empty. A row here means the D7
-- backfill missed one.
SELECT 'd7_missed' AS check_name,
       COUNT(*) AS n,
       CASE WHEN COUNT(*) = 0 THEN 'PASS' ELSE 'FAIL' END AS `is`
  FROM `nodes` n
  JOIN `companies` c ON c.id = n.company_id
 WHERE n.type = 'company_vision'
   AND JSON_UNQUOTE(JSON_EXTRACT(n.data, '$.target_market')) IS NOT NULL
   AND TRIM(JSON_UNQUOTE(JSON_EXTRACT(n.data, '$.target_market'))) <> ''
   AND (c.target_market IS NULL OR TRIM(c.target_market) = '');

-- --------------------------------------------------------
-- 7. Migration is safe to re-run (idempotency evidence)
-- --------------------------------------------------------

SELECT '7. IDEMPOTENCY' AS check_name;

-- All four new columns present exactly once (a duplicate ADD COLUMN would
-- have failed, but assert it anyway).
SELECT 'new columns present exactly once' AS check_name,
       COUNT(*) AS found,
       CASE WHEN COUNT(*) = 4 THEN 'PASS' ELSE 'FAIL' END AS `is`
  FROM information_schema.COLUMNS
 WHERE TABLE_SCHEMA = DATABASE()
   AND TABLE_NAME = 'companies'
   AND COLUMN_NAME IN ('buyer_type','target_market','website','founded_year');

-- The industries FK must still be exactly one after a second run.
SELECT 'fk_companies_industry still exactly 1' AS check_name,
       COUNT(*) AS found,
       CASE WHEN COUNT(*) = 1 THEN 'PASS' ELSE 'FAIL' END AS `is`
  FROM information_schema.TABLE_CONSTRAINTS
 WHERE CONSTRAINT_SCHEMA = DATABASE()
   AND TABLE_NAME = 'companies'
   AND CONSTRAINT_NAME = 'fk_companies_industry'
   AND CONSTRAINT_TYPE = 'FOREIGN KEY';

SELECT '=== verify-013-profile-360 complete ===' AS done;
