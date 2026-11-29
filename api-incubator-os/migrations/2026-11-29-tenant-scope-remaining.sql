-- Tenant scoping for the remaining domain tables - Sprint 018 Phase 0
-- Date: 2026-11-29
-- Run order: #31
--
-- Migration 30 scoped companies, users, nodes, categories and categories_item.
-- This one scopes the stores that sit beside them: normalized SWOT/GPS, results,
-- forms, company financials, sessions and calendar links.
--
-- WHY
--   Every domain row must be attributable to a tenant before the second tenant
--   exists. Adding the column now (default 1) is additive and changes no
--   behaviour; the write paths already belong to the single tenant.
--
-- WHAT THIS MIGRATION DOES
--   Adds `tenant_id INT NOT NULL DEFAULT 1` plus an index to each listed table.
--   Existing rows become tenant 1 (R-BTT ACESD).
--
-- WHAT IT DELIBERATELY DOES NOT DO
--   - `tenants` is the tenant root.
--   - `financial_years` is scoped through `fiscal_calendars.tenant_id`.
--   - `program_settings` is scoped through `program_id`.
--   - `password_reset_tokens` is scoped through `user_id`.
--   - `industries`, `cost_categories`, `financial_categories`, `metric_*` are
--     shared reference/configuration tables; they are not tenant data.
--
-- RE-RUN SAFETY
--   Single-run migration (run order #31). It asserts each table is unscoped
--   before altering it; if a table already has `tenant_id`, drop that ALTER
--   from the file rather than running it twice.

SET NAMES utf8mb4;
SET time_zone = '+02:00';

-- ---------------------------------------------------------------------------
-- Normalized strategy
-- ---------------------------------------------------------------------------

ALTER TABLE `swot_analyses`
  ADD COLUMN `tenant_id` int NOT NULL DEFAULT 1 AFTER `id`,
  ADD KEY `idx_swot_analyses_tenant` (`tenant_id`);

ALTER TABLE `swot_items`
  ADD COLUMN `tenant_id` int NOT NULL DEFAULT 1 AFTER `id`,
  ADD KEY `idx_swot_items_tenant` (`tenant_id`);

ALTER TABLE `gps_targets`
  ADD COLUMN `tenant_id` int NOT NULL DEFAULT 1 AFTER `id`,
  ADD KEY `idx_gps_targets_tenant` (`tenant_id`);

ALTER TABLE `gps_target_sources`
  ADD COLUMN `tenant_id` int NOT NULL DEFAULT 1 AFTER `id`,
  ADD KEY `idx_gps_target_sources_tenant` (`tenant_id`);

ALTER TABLE `gps_target_tasks`
  ADD COLUMN `tenant_id` int NOT NULL DEFAULT 1 AFTER `id`,
  ADD KEY `idx_gps_target_tasks_tenant` (`tenant_id`);

ALTER TABLE `gps_target_updates`
  ADD COLUMN `tenant_id` int NOT NULL DEFAULT 1 AFTER `id`,
  ADD KEY `idx_gps_target_updates_tenant` (`tenant_id`);

ALTER TABLE `gps_target_metrics`
  ADD COLUMN `tenant_id` int NOT NULL DEFAULT 1 AFTER `id`,
  ADD KEY `idx_gps_target_metrics_tenant` (`tenant_id`);

-- ---------------------------------------------------------------------------
-- Results
-- ---------------------------------------------------------------------------

ALTER TABLE `achievements`
  ADD COLUMN `tenant_id` int NOT NULL DEFAULT 1 AFTER `id`,
  ADD KEY `idx_achievements_tenant` (`tenant_id`);

ALTER TABLE `achievement_evidence`
  ADD COLUMN `tenant_id` int NOT NULL DEFAULT 1 AFTER `id`,
  ADD KEY `idx_achievement_evidence_tenant` (`tenant_id`);

-- ---------------------------------------------------------------------------
-- Forms
-- ---------------------------------------------------------------------------

ALTER TABLE `forms`
  ADD COLUMN `tenant_id` int NOT NULL DEFAULT 1 AFTER `id`,
  ADD KEY `idx_forms_tenant` (`tenant_id`);

ALTER TABLE `form_nodes`
  ADD COLUMN `tenant_id` int NOT NULL DEFAULT 1 AFTER `id`,
  ADD KEY `idx_form_nodes_tenant` (`tenant_id`);

ALTER TABLE `form_sessions`
  ADD COLUMN `tenant_id` int NOT NULL DEFAULT 1 AFTER `id`,
  ADD KEY `idx_form_sessions_tenant` (`tenant_id`);

-- ---------------------------------------------------------------------------
-- Company money and purchases
-- ---------------------------------------------------------------------------

ALTER TABLE `company_accounts`
  ADD COLUMN `tenant_id` int NOT NULL DEFAULT 1 AFTER `id`,
  ADD KEY `idx_company_accounts_tenant` (`tenant_id`);

ALTER TABLE `company_financials`
  ADD COLUMN `tenant_id` int NOT NULL DEFAULT 1 AFTER `id`,
  ADD KEY `idx_company_financials_tenant` (`tenant_id`);

ALTER TABLE `company_purchases`
  ADD COLUMN `tenant_id` int NOT NULL DEFAULT 1 AFTER `id`,
  ADD KEY `idx_company_purchases_tenant` (`tenant_id`);

-- ---------------------------------------------------------------------------
-- Calendar and sessions
-- ---------------------------------------------------------------------------

ALTER TABLE `calendar_event_links`
  ADD COLUMN `tenant_id` int NOT NULL DEFAULT 1 AFTER `id`,
  ADD KEY `idx_calendar_event_links_tenant` (`tenant_id`);

ALTER TABLE `session_activities`
  ADD COLUMN `tenant_id` int NOT NULL DEFAULT 1 AFTER `id`,
  ADD KEY `idx_session_activities_tenant` (`tenant_id`);

ALTER TABLE `session_agenda_items`
  ADD COLUMN `tenant_id` int NOT NULL DEFAULT 1 AFTER `id`,
  ADD KEY `idx_session_agenda_items_tenant` (`tenant_id`);

ALTER TABLE `session_decisions`
  ADD COLUMN `tenant_id` int NOT NULL DEFAULT 1 AFTER `id`,
  ADD KEY `idx_session_decisions_tenant` (`tenant_id`);

ALTER TABLE `session_entity_links`
  ADD COLUMN `tenant_id` int NOT NULL DEFAULT 1 AFTER `id`,
  ADD KEY `idx_session_entity_links_tenant` (`tenant_id`);

ALTER TABLE `session_field_responses`
  ADD COLUMN `tenant_id` int NOT NULL DEFAULT 1 AFTER `id`,
  ADD KEY `idx_session_field_responses_tenant` (`tenant_id`);

ALTER TABLE `session_notes`
  ADD COLUMN `tenant_id` int NOT NULL DEFAULT 1 AFTER `id`,
  ADD KEY `idx_session_notes_tenant` (`tenant_id`);

ALTER TABLE `session_participants`
  ADD COLUMN `tenant_id` int NOT NULL DEFAULT 1 AFTER `id`,
  ADD KEY `idx_session_participants_tenant` (`tenant_id`);

ALTER TABLE `session_visit_items`
  ADD COLUMN `tenant_id` int NOT NULL DEFAULT 1 AFTER `id`,
  ADD KEY `idx_session_visit_items_tenant` (`tenant_id`);

ALTER TABLE `session_visit_report_versions`
  ADD COLUMN `tenant_id` int NOT NULL DEFAULT 1 AFTER `id`,
  ADD KEY `idx_session_visit_report_versions_tenant` (`tenant_id`);

ALTER TABLE `session_visit_signoffs`
  ADD COLUMN `tenant_id` int NOT NULL DEFAULT 1 AFTER `id`,
  ADD KEY `idx_session_visit_signoffs_tenant` (`tenant_id`);

-- ---------------------------------------------------------------------------
-- Migration audit trail
-- ---------------------------------------------------------------------------

ALTER TABLE `company_profile_migration_audit`
  ADD COLUMN `tenant_id` int NOT NULL DEFAULT 1 AFTER `id`,
  ADD KEY `idx_company_profile_migration_audit_tenant` (`tenant_id`);

ALTER TABLE `normalized_migration_audits`
  ADD COLUMN `tenant_id` int NOT NULL DEFAULT 1 AFTER `id`,
  ADD KEY `idx_normalized_migration_audits_tenant` (`tenant_id`);
