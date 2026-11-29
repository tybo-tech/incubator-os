<?php
declare(strict_types=1);

/**
 * POST api/settings/save-program.php
 *
 * Per-program overrides. A program inherits everything from the tenant until a
 * field is set here, so an empty override set is the normal state.
 */

include_once __DIR__ . '/_bootstrap.php';

$database = new Database();
$db = $database->connect();
$user = auth_require_user($db);
settings_require_admin($user);
$tenantId = settings_tenant_id($user);

$body = settings_body();
$errors = [];

$programId = (int) ($body['program_id'] ?? 0);
if ($programId <= 0) {
    $errors['program_id'] = 'A program is required.';
} else {
    $stmt = $db->prepare(
        'SELECT id, name FROM categories WHERE id = :id AND type = \'program\' AND tenant_id = :tenant LIMIT 1'
    );
    $stmt->execute([':id' => $programId, ':tenant' => $tenantId]);
    if (!$stmt->fetch(PDO::FETCH_ASSOC)) {
        $errors['program_id'] = 'That program does not belong to this tenant.';
    }
}

$durability = (string) ($body['durability'] ?? 'inherit');
if (!in_array($durability, ['inherit', 'annual', 'perpetual', 'custom'], true)) {
    $errors['durability'] = 'Use inherit, annual, perpetual or custom.';
}

$calendarId = $body['fiscal_calendar_id'] ?? null;
$calendarId = ($calendarId === null || $calendarId === '') ? null : (int) $calendarId;
if ($calendarId !== null) {
    settings_require_calendar($db, $tenantId, $calendarId);
}

$startDate = settings_date_or_null($body['start_date'] ?? null, 'start_date');
$endDate = settings_date_or_null($body['end_date'] ?? null, 'end_date');
if ($startDate !== null && $endDate !== null && $startDate > $endDate) {
    $errors['end_date'] = 'The end date must be on or after the start date.';
}

$workflowId = $body['default_workflow_id'] ?? null;
$workflowId = ($workflowId === null || $workflowId === '') ? null : (int) $workflowId;
if ($workflowId !== null) {
    $stmt = $db->prepare('SELECT id FROM nodes WHERE id = :id AND type = \'grant_workflow\' LIMIT 1');
    $stmt->execute([':id' => $workflowId]);
    if (!$stmt->fetchColumn()) {
        $errors['default_workflow_id'] = 'Unknown workflow.';
    }
}

if ($errors) {
    settings_json(['error' => 'Please fix the highlighted fields.', 'errors' => $errors], 422);
}

$autoCompany = $body['auto_create_company'] ?? null;
$autoCompanyValue = $autoCompany === null || $autoCompany === ''
    ? null
    : (empty($autoCompany) ? 0 : 1);

try {
    $stmt = $db->prepare(
        'INSERT INTO program_settings
            (program_id, fiscal_calendar_id, durability, start_date, end_date,
             default_workflow_id, auto_create_company)
         VALUES
            (:program, :calendar, :durability, :start_date, :end_date,
             :workflow, :auto_company)
         ON DUPLICATE KEY UPDATE
            fiscal_calendar_id = VALUES(fiscal_calendar_id),
            durability = VALUES(durability),
            start_date = VALUES(start_date),
            end_date = VALUES(end_date),
            default_workflow_id = VALUES(default_workflow_id),
            auto_create_company = VALUES(auto_create_company)'
    );
    $stmt->execute([
        ':program' => $programId,
        ':calendar' => $calendarId,
        ':durability' => $durability,
        ':start_date' => $startDate,
        ':end_date' => $endDate,
        ':workflow' => $workflowId,
        ':auto_company' => $autoCompanyValue,
    ]);

    settings_json(['success' => true, 'message' => 'Program settings saved.']);
} catch (Throwable $e) {
    settings_json(['error' => 'Could not save the program settings.', 'detail' => $e->getMessage()], 500);
}
