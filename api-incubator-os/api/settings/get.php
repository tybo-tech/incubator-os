<?php
declare(strict_types=1);

/**
 * GET api/settings/get.php
 *
 * Everything the configuration screens need in one round trip: tenant
 * identity, tenant settings, fiscal calendars, programs (with their overrides)
 * and the financial years each calendar owns.
 */

include_once __DIR__ . '/_bootstrap.php';

$database = new Database();
$db = $database->connect();
$user = auth_require_user($db);
$tenantId = settings_tenant_id($user);

try {
    $tenantStmt = $db->prepare(
        'SELECT t.id, t.name, t.slug, t.status,
                ts.fiscal_calendar_id, ts.program_durability,
                ts.visitor_require_host, ts.visitor_require_purpose,
                ts.application_auto_company, ts.timezone, ts.currency, ts.week_start
           FROM tenants t
           LEFT JOIN tenant_settings ts ON ts.tenant_id = t.id
          WHERE t.id = :tenant
          LIMIT 1'
    );
    $tenantStmt->execute([':tenant' => $tenantId]);
    $tenant = $tenantStmt->fetch(PDO::FETCH_ASSOC);

    if (!$tenant) {
        settings_json(['error' => 'Tenant not found.'], 404);
    }

    $calendarStmt = $db->prepare(
        'SELECT fc.id, fc.tenant_id, fc.name, fc.start_month, fc.label_format, fc.is_default,
                (SELECT COUNT(*) FROM financial_years fy WHERE fy.fiscal_calendar_id = fc.id) AS year_count,
                (SELECT COUNT(*) FROM program_settings ps WHERE ps.fiscal_calendar_id = fc.id) AS program_override_count
           FROM fiscal_calendars fc
          WHERE fc.tenant_id = :tenant
          ORDER BY fc.is_default DESC, fc.start_month ASC, fc.name ASC'
    );
    $calendarStmt->execute([':tenant' => $tenantId]);
    $calendars = [];
    foreach ($calendarStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $calendars[] = [
            'id' => (int) $row['id'],
            'tenant_id' => (int) $row['tenant_id'],
            'name' => $row['name'],
            'start_month' => (int) $row['start_month'],
            'start_month_name' => settings_month_name((int) $row['start_month']),
            'label_format' => $row['label_format'],
            'is_default' => (bool) $row['is_default'],
            'year_count' => (int) $row['year_count'],
            'program_override_count' => (int) $row['program_override_count'],
        ];
    }

    $programStmt = $db->prepare(
        'SELECT c.id, c.name, c.description, c.parent_id,
                p.name AS client_name,
                ps.fiscal_calendar_id, ps.durability, ps.start_date, ps.end_date,
                ps.default_workflow_id, ps.auto_create_company,
                (SELECT COUNT(*) FROM categories_item ci WHERE ci.program_id = c.id) AS member_count
           FROM categories c
           LEFT JOIN categories p ON p.id = c.parent_id
           LEFT JOIN program_settings ps ON ps.program_id = c.id
          WHERE c.type = \'program\' AND c.tenant_id = :tenant
          ORDER BY p.name ASC, c.name ASC'
    );
    $programStmt->execute([':tenant' => $tenantId]);
    $programs = [];
    foreach ($programStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $programs[] = [
            'id' => (int) $row['id'],
            'name' => $row['name'],
            'description' => $row['description'],
            'client_id' => $row['parent_id'] !== null ? (int) $row['parent_id'] : null,
            'client_name' => $row['client_name'] ?? 'No funder set',
            'fiscal_calendar_id' => $row['fiscal_calendar_id'] !== null ? (int) $row['fiscal_calendar_id'] : null,
            'durability' => $row['durability'] ?? 'inherit',
            'start_date' => $row['start_date'],
            'end_date' => $row['end_date'],
            'default_workflow_id' => $row['default_workflow_id'] !== null ? (int) $row['default_workflow_id'] : null,
            'auto_create_company' => $row['auto_create_company'] !== null ? (bool) $row['auto_create_company'] : null,
            'member_count' => (int) $row['member_count'],
        ];
    }

    $yearStmt = $db->prepare(
        'SELECT id, name, fiscal_calendar_id, fy_start_year, fy_end_year, start_month,
                end_month, is_active
           FROM financial_years
          ORDER BY fy_start_year DESC, fiscal_calendar_id ASC'
    );
    $yearStmt->execute();
    $years = array_map(static function (array $row): array {
        return [
            'id' => (int) $row['id'],
            'name' => $row['name'],
            'fiscal_calendar_id' => (int) $row['fiscal_calendar_id'],
            'fy_start_year' => (int) $row['fy_start_year'],
            'fy_end_year' => (int) $row['fy_end_year'],
            'start_month' => (int) $row['start_month'],
            'end_month' => (int) $row['end_month'],
            'is_active' => (bool) $row['is_active'],
        ];
    }, $yearStmt->fetchAll(PDO::FETCH_ASSOC));

    $workflowStmt = $db->prepare(
        'SELECT id, JSON_UNQUOTE(JSON_EXTRACT(data, \'$.name\')) AS name
           FROM nodes
          WHERE type = \'grant_workflow\'
          ORDER BY id DESC'
    );
    $workflowStmt->execute();
    $workflows = array_map(static function (array $row): array {
        return [
            'id' => (int) $row['id'],
            'name' => $row['name'] ?: ('Workflow number ' . $row['id']),
        ];
    }, $workflowStmt->fetchAll(PDO::FETCH_ASSOC));

    $period = Settings::periodFor($db, date('Y-m-d'), $tenantId);

    settings_json([
        'tenant' => [
            'id' => (int) $tenant['id'],
            'name' => $tenant['name'],
            'slug' => $tenant['slug'],
            'status' => $tenant['status'],
            'fiscal_calendar_id' => $tenant['fiscal_calendar_id'] !== null ? (int) $tenant['fiscal_calendar_id'] : null,
            'program_durability' => $tenant['program_durability'] ?? 'perpetual',
            'visitor_require_host' => (bool) ($tenant['visitor_require_host'] ?? 1),
            'visitor_require_purpose' => (bool) ($tenant['visitor_require_purpose'] ?? 1),
            'application_auto_company' => (bool) ($tenant['application_auto_company'] ?? 1),
            'timezone' => $tenant['timezone'] ?? 'Africa/Johannesburg',
            'currency' => $tenant['currency'] ?? 'ZAR',
            'week_start' => (int) ($tenant['week_start'] ?? 1),
        ],
        'calendars' => $calendars,
        'programs' => $programs,
        'financial_years' => $years,
        'workflows' => $workflows,
        'current_period' => $period,
        'can_edit' => auth_is_admin($user),
    ]);
} catch (Throwable $e) {
    settings_json(['error' => 'Could not load settings.', 'detail' => $e->getMessage()], 500);
}
