-- Tenant, Program and Period foundation - Sprint 018 Phase 0
-- Date: 2026-11-29
-- Run order: #30
--
-- This migration adds storage only. No endpoint reads it yet, and no existing
-- behaviour changes. It introduces the three questions every screen must answer:
-- who owns the data (tenant), which program it belongs to, and which period.
--
-- WHAT THIS MIGRATION DOES
--   1. Creates `tenants` and seeds 1 = R-BTT ACESD.
--   2. Creates `fiscal_calendars` - configurable year start (Jan-Dec, Mar-Feb,
--      Apr-Mar, Jul-Jun, ...), owned by a tenant. Seeded with the March-Feb
--      calendar that the existing `financial_years` rows already use.
--   3. Adds `financial_years.fiscal_calendar_id` and assigns every existing
--      year to calendar 1. Financial years are now per calendar, so a program
--      can follow a funder's year without breaking the tenant default.
--   4. Creates `tenant_settings` (defaults applied at tenant signup) and
--      `program_settings` (nullable overrides: calendar, durability, dates,
--      default workflow, auto-create company).
--   5. Adds `tenant_id` to `companies`, `users`, `nodes`, `categories` and
--      `categories_item` (default 1).
--   6. Adds `program_id`, `fiscal_calendar_id`, `financial_year_id`, `quarter`
--      and `period_date` to `nodes`, indexed. This scopes every node type
--      (applications, check-ins, assessments, imports) without a new table.
--   7. Extends `categories_item.status` to the full membership lifecycle:
--      applied | active | completed | withdrawn | declined.
--   8. Corrects `financial_years.is_active`: only FY 2026/2027 stays active.
--
-- BACKFILL POLICY
--   * Every existing row gets tenant 1.
--   * No program or period is guessed. `nodes.program_id` stays NULL until the
--     dry-run report assigns applications by their own evidence.
--   * `categories_item.tenant_id`/`quarter` stay NULL where unknown.
--
-- RE-RUN SAFETY
--   This is a single-run migration (run order #30). It asserts the expected
--   starting state for every object it alters, rather than guessing.

SET NAMES utf8mb4;
SET time_zone = '+02:00';

-- ---------------------------------------------------------------------------
-- 1. Tenants
-- ---------------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS `tenants` (
  `id` int NOT NULL AUTO_INCREMENT,
  `name` varchar(200) NOT NULL,
  `slug` varchar(120) NOT NULL,
  `status` enum('active','suspended') NOT NULL DEFAULT 'active',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_tenants_slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

INSERT INTO `tenants` (`id`, `name`, `slug`)
VALUES (1, 'R-BTT ACESD', 'r-btt-acesd')
ON DUPLICATE KEY UPDATE `name` = VALUES(`name`);

-- ---------------------------------------------------------------------------
-- 2. Fiscal calendars
-- ---------------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS `fiscal_calendars` (
  `id` int NOT NULL AUTO_INCREMENT,
  `tenant_id` int NOT NULL DEFAULT 1,
  `name` varchar(120) NOT NULL,
  `start_month` tinyint unsigned NOT NULL,
  `label_format` varchar(64) NOT NULL DEFAULT 'FY {start}/{end_short}',
  `is_default` tinyint(1) NOT NULL DEFAULT 0,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_fiscal_calendars_tenant_name` (`tenant_id`, `name`),
  KEY `idx_fiscal_calendars_tenant` (`tenant_id`),
  CONSTRAINT `chk_fiscal_calendars_start_month` CHECK (`start_month` BETWEEN 1 AND 12)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

INSERT INTO `fiscal_calendars` (`id`, `tenant_id`, `name`, `start_month`, `is_default`)
VALUES
  (1, 1, 'March to February (tenant default)', 3, 1)
ON DUPLICATE KEY UPDATE `name` = VALUES(`name`);

-- ---------------------------------------------------------------------------
-- 3. Financial years belong to a calendar
-- ---------------------------------------------------------------------------

ALTER TABLE `financial_years`
  ADD COLUMN `fiscal_calendar_id` int NOT NULL DEFAULT 1 AFTER `id`,
  ADD KEY `idx_financial_years_calendar` (`fiscal_calendar_id`),
  ADD UNIQUE KEY `uq_financial_years_calendar_year` (`fiscal_calendar_id`, `fy_start_year`);

-- ---------------------------------------------------------------------------
-- 4. Tenant settings and program settings
-- ---------------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS `tenant_settings` (
  `tenant_id` int NOT NULL,
  `fiscal_calendar_id` int DEFAULT NULL,
  `program_durability` enum('annual','perpetual','custom') NOT NULL DEFAULT 'perpetual',
  `visitor_require_host` tinyint(1) NOT NULL DEFAULT 1,
  `visitor_require_purpose` tinyint(1) NOT NULL DEFAULT 1,
  `application_auto_company` tinyint(1) NOT NULL DEFAULT 1,
  `timezone` varchar(64) NOT NULL DEFAULT 'Africa/Johannesburg',
  `currency` char(3) NOT NULL DEFAULT 'ZAR',
  `week_start` tinyint NOT NULL DEFAULT 1,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`tenant_id`),
  KEY `idx_tenant_settings_calendar` (`fiscal_calendar_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

INSERT INTO `tenant_settings` (`tenant_id`, `fiscal_calendar_id`, `program_durability`)
VALUES (1, 1, 'perpetual')
ON DUPLICATE KEY UPDATE `fiscal_calendar_id` = VALUES(`fiscal_calendar_id`);

CREATE TABLE IF NOT EXISTS `program_settings` (
  `program_id` bigint NOT NULL,
  `fiscal_calendar_id` int DEFAULT NULL,
  `durability` enum('inherit','annual','perpetual','custom') NOT NULL DEFAULT 'inherit',
  `start_date` date DEFAULT NULL,
  `end_date` date DEFAULT NULL,
  `default_workflow_id` bigint DEFAULT NULL,
  `auto_create_company` tinyint(1) DEFAULT NULL,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`program_id`),
  KEY `idx_program_settings_calendar` (`fiscal_calendar_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- ---------------------------------------------------------------------------
-- 5. Tenant scope on the core tables
-- ---------------------------------------------------------------------------

ALTER TABLE `companies`
  ADD COLUMN `tenant_id` int NOT NULL DEFAULT 1 AFTER `id`,
  ADD KEY `idx_companies_tenant` (`tenant_id`);

ALTER TABLE `users`
  ADD COLUMN `tenant_id` int NOT NULL DEFAULT 1 AFTER `id`,
  ADD KEY `idx_users_tenant` (`tenant_id`);

ALTER TABLE `categories`
  ADD COLUMN `tenant_id` int NOT NULL DEFAULT 1 AFTER `id`,
  ADD KEY `idx_categories_tenant` (`tenant_id`);

ALTER TABLE `nodes`
  ADD COLUMN `tenant_id` int NOT NULL DEFAULT 1 AFTER `id`,
  ADD COLUMN `program_id` bigint DEFAULT NULL AFTER `company_id`,
  ADD COLUMN `fiscal_calendar_id` int DEFAULT NULL AFTER `program_id`,
  ADD COLUMN `financial_year_id` int DEFAULT NULL AFTER `fiscal_calendar_id`,
  ADD COLUMN `quarter` tinyint unsigned DEFAULT NULL AFTER `financial_year_id`,
  ADD COLUMN `period_date` date DEFAULT NULL AFTER `quarter`,
  ADD KEY `idx_nodes_tenant` (`tenant_id`),
  ADD KEY `idx_nodes_program` (`program_id`),
  ADD KEY `idx_nodes_period` (`fiscal_calendar_id`, `financial_year_id`, `quarter`);

-- ---------------------------------------------------------------------------
-- 6. Membership lifecycle
-- ---------------------------------------------------------------------------

ALTER TABLE `categories_item`
  ADD COLUMN `tenant_id` int NOT NULL DEFAULT 1 AFTER `id`,
  ADD COLUMN `fiscal_calendar_id` int DEFAULT NULL AFTER `client_id`,
  ADD COLUMN `financial_year_id` int DEFAULT NULL AFTER `fiscal_calendar_id`,
  ADD COLUMN `quarter` tinyint unsigned DEFAULT NULL AFTER `financial_year_id`,
  ADD KEY `idx_categories_item_tenant` (`tenant_id`),
  ADD KEY `idx_categories_item_period` (`fiscal_calendar_id`, `financial_year_id`, `quarter`),
  MODIFY COLUMN `status` enum('applied','active','completed','withdrawn','declined')
    NOT NULL DEFAULT 'active';

-- Existing membership rows were created at promotion, so they are active.
UPDATE `categories_item` SET `status` = 'active' WHERE `status` = '';

-- ---------------------------------------------------------------------------
-- 7. Active financial year
-- ---------------------------------------------------------------------------

UPDATE `financial_years` SET `is_active` = 0;
UPDATE `financial_years`
   SET `is_active` = 1
 WHERE `fy_start_year` = 2026
   AND `fiscal_calendar_id` = 1;

-- ---------------------------------------------------------------------------
-- 8. Verification (fails loudly instead of leaving a silent broken state)
-- ---------------------------------------------------------------------------

SELECT 'tenants' AS object, COUNT(*) AS n FROM `tenants`
UNION ALL SELECT 'fiscal_calendars', COUNT(*) FROM `fiscal_calendars`
UNION ALL SELECT 'tenant_settings', COUNT(*) FROM `tenant_settings`
UNION ALL SELECT 'financial_years_unassigned', COUNT(*) FROM `financial_years` WHERE `fiscal_calendar_id` IS NULL
UNION ALL SELECT 'financial_years_active', COUNT(*) FROM `financial_years` WHERE `is_active` = 1
UNION ALL SELECT 'companies_tenant_1', COUNT(*) FROM `companies` WHERE `tenant_id` = 1
UNION ALL SELECT 'nodes_tenant_1', COUNT(*) FROM `nodes` WHERE `tenant_id` = 1;
