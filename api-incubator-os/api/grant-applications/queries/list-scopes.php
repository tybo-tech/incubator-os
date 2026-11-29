<?php
declare(strict_types=1);

/**
 * GET api/grant-applications/queries/list-scopes.php
 *
 * Everything the applications screen needs to answer "which program, which
 * cycle?" without loading the settings screen or guessing in the browser:
 *
 *   - every program with its funder and effective fiscal calendar
 *   - the financial years that calendar owns, newest first
 *   - how many applications exist per cycle (and per quarter)
 *   - the current period for each program
 *
 * The hierarchy is client -> program -> cohort. A cycle is a program plus a
 * financial year, never a cohort.
 */

include_once '../../../config/Database.php';
include_once '../../../helpers/Period.php';
include_once '../../../helpers/Settings.php';

try {
    $db = (new Database())->connect();
    $tenantId = Settings::tenantId($db);
    $today = date('Y-m-d');

    $tenantStmt = $db->prepare(
        'SELECT t.id, t.name, ts.fiscal_calendar_id, fc.name AS calendar_name
           FROM tenants t
           LEFT JOIN tenant_settings ts ON ts.tenant_id = t.id
           LEFT JOIN fiscal_calendars fc ON fc.id = ts.fiscal_calendar_id
          WHERE t.id = :id
          LIMIT 1'
    );
    $tenantStmt->execute([':id' => $tenantId]);
    $tenant = $tenantStmt->fetch(PDO::FETCH_ASSOC) ?: ['id' => $tenantId, 'name' => 'Tenant'];

    $programStmt = $db->prepare(
        "SELECT c.id, c.name, c.parent_id, p.name AS client_name,
                ps.fiscal_calendar_id, ps.durability
           FROM categories c
           LEFT JOIN categories p ON p.id = c.parent_id
           LEFT JOIN program_settings ps ON ps.program_id = c.id
          WHERE c.type = 'program' AND c.tenant_id = :tenant
          ORDER BY p.name ASC, c.name ASC"
    );
    $programStmt->execute([':tenant' => $tenantId]);

    // One grouped read instead of a count query per program cycle.
    $countStmt = $db->query(
        "SELECT program_id, financial_year_id, quarter, COUNT(*) AS n
           FROM nodes
          WHERE type = 'grant_application' AND program_id IS NOT NULL
          GROUP BY program_id, financial_year_id, quarter"
    );

    $cycleCounts = [];
    $quarterCounts = [];
    foreach ($countStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $programId = (int) $row['program_id'];
        $yearId = $row['financial_year_id'] !== null ? (int) $row['financial_year_id'] : 0;
        $quarter = $row['quarter'] !== null ? (int) $row['quarter'] : 0;
        $count = (int) $row['n'];

        $cycleCounts[$programId][$yearId] = ($cycleCounts[$programId][$yearId] ?? 0) + $count;
        if ($quarter > 0) {
            $quarterCounts[$programId][$yearId][$quarter] =
                ($quarterCounts[$programId][$yearId][$quarter] ?? 0) + $count;
        }
    }

    $yearCache = [];
    $programs = [];

    foreach ($programStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $programId = (int) $row['id'];
        $calendar = Settings::calendarFor($db, $tenantId, $programId);
        $calendarId = (int) $calendar['id'];

        if (!array_key_exists($calendarId, $yearCache)) {
            $yearStmt = $db->prepare(
                'SELECT id, name, fy_start_year, fy_end_year, is_active
                   FROM financial_years
                  WHERE fiscal_calendar_id = :calendar
                  ORDER BY fy_start_year DESC'
            );
            $yearStmt->execute([':calendar' => $calendarId]);
            $yearCache[$calendarId] = $yearStmt->fetchAll(PDO::FETCH_ASSOC);
        }

        $cycles = [];
        foreach ($yearCache[$calendarId] as $year) {
            $yearId = (int) $year['id'];
            $cycles[] = [
                'financial_year_id' => $yearId,
                'name' => $year['name'],
                'label' => Period::label(
                    (int) $year['fy_start_year'],
                    (int) $year['fy_end_year'],
                    [],
                    (string) $calendar['label_format']
                ),
                'fy_start_year' => (int) $year['fy_start_year'],
                'fy_end_year' => (int) $year['fy_end_year'],
                'is_active' => (bool) $year['is_active'],
                'application_count' => $cycleCounts[$programId][$yearId] ?? 0,
                'quarter_counts' => $quarterCounts[$programId][$yearId] ?? (object) [],
            ];
        }

        $period = Settings::periodFor($db, $today, $tenantId, $programId);

        $programs[] = [
            'id' => $programId,
            'name' => $row['name'],
            'client_id' => $row['parent_id'] !== null ? (int) $row['parent_id'] : null,
            'client_name' => $row['client_name'] ?? null,
            'calendar_id' => $calendarId > 0 ? $calendarId : null,
            'calendar_name' => $calendar['name'],
            'durability' => $row['durability'] ?? 'inherit',
            'current_period' => [
                'financial_year_id' => $period['financial_year_id'],
                'label' => $period['label'],
                'quarter' => (int) $period['quarter'],
                'quarter_label' => $period['quarter_label'],
                'date' => $today,
            ],
            'cycles' => $cycles,
        ];
    }

    echo json_encode([
        'tenant' => [
            'id' => (int) $tenant['id'],
            'name' => $tenant['name'],
            'calendar_id' => $tenant['fiscal_calendar_id'] !== null
                ? (int) $tenant['fiscal_calendar_id']
                : null,
            'calendar_name' => $tenant['calendar_name'] ?? null,
        ],
        'today' => $today,
        'programs' => $programs,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (Throwable $exception) {
    http_response_code(400);
    echo json_encode(['error' => $exception->getMessage()]);
}
