<?php
/**
 * Tenant scoping check (CLI only).
 *
 * Verifies that every domain store carries `tenant_id` and that no row is
 * outside the configured tenant. Run it after migrations #30 and #31, and again
 * after any restore.
 *
 *   podman exec incubator-os-container php /var/www/html/tools/tenant-scope-check.php
 *
 * Exit code 0 = all checks pass, 1 = something is missing or unscoped.
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../config/Database.php';
require_once __DIR__ . '/../helpers/Settings.php';

$database = new Database();
$db = $database->connect();

if (!$db instanceof PDO) {
    fwrite(STDERR, "Could not connect to the database.\n");
    exit(1);
}

$tenantId = Settings::tenantId($db);

/**
 * Tables that must be tenant-scoped.
 *
 * Core tables from migration #30, the remaining domain stores from #31, and the
 * tables that already carried it before Sprint 018.
 */
$tables = [
    // Core (migration #30)
    'companies',
    'users',
    'nodes',
    'categories',
    'categories_item',
    // Strategy and results (migration #31)
    'swot_analyses',
    'swot_items',
    'gps_targets',
    'gps_target_sources',
    'gps_target_tasks',
    'gps_target_updates',
    'gps_target_metrics',
    'achievements',
    'achievement_evidence',
    // Forms (migration #31)
    'forms',
    'form_nodes',
    'form_sessions',
    // Money (migration #31)
    'company_accounts',
    'company_financials',
    'company_purchases',
    // Calendar and sessions (migration #31)
    'calendar_event_links',
    'session_activities',
    'session_agenda_items',
    'session_decisions',
    'session_entity_links',
    'session_field_responses',
    'session_notes',
    'session_participants',
    'session_visit_items',
    'session_visit_report_versions',
    'session_visit_signoffs',
    // Audit (migration #31)
    'company_profile_migration_audit',
    'normalized_migration_audits',
    // Existing scoped stores
    'action_items',
];

$failures = 0;
$checks = 0;

$columnStmt = $db->prepare(
    'SELECT COUNT(*) FROM information_schema.COLUMNS
      WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = :table AND COLUMN_NAME = :column'
);

foreach ($tables as $table) {
    $checks++;

    $columnStmt->execute([':table' => $table, ':column' => 'tenant_id']);
    if ((int) $columnStmt->fetchColumn() === 0) {
        $failures++;
        fwrite(STDOUT, sprintf("FAIL  %-32s missing tenant_id\n", $table));
        continue;
    }

    // Skip tables that do not exist rather than guessing.
    $columnStmt->execute([':table' => $table, ':column' => 'id']);
    if ((int) $columnStmt->fetchColumn() === 0) {
        $failures++;
        fwrite(STDOUT, sprintf("FAIL  %-32s table missing\n", $table));
        continue;
    }

    $scoped = $db->prepare(
        "SELECT COUNT(*) FROM `{$table}` WHERE tenant_id IS NULL OR tenant_id <> :tenant"
    );
    $scoped->execute([':tenant' => $tenantId]);
    $outside = (int) $scoped->fetchColumn();

    if ($outside > 0) {
        $failures++;
        fwrite(STDOUT, sprintf("FAIL  %-32s %d row(s) outside tenant %d\n", $table, $outside, $tenantId));
    } else {
        fwrite(STDOUT, sprintf("PASS  %-32s tenant %d\n", $table, $tenantId));
    }
}

fwrite(STDOUT, "\n");
fwrite(STDOUT, $failures === 0
    ? "ALL {$checks} TABLES ARE TENANT-SCOPED\n"
    : "{$failures} OF {$checks} CHECKS FAILED\n");

exit($failures === 0 ? 0 : 1);
