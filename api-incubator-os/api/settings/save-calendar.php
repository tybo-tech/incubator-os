<?php
declare(strict_types=1);

/**
 * POST api/settings/save-calendar.php
 *
 * Create or update a fiscal calendar. The start month is the whole point: a
 * tenant can run January-December, March-February, April-March or any other
 * twelve-month window, and a program can point at a different one.
 */

include_once __DIR__ . '/_bootstrap.php';

$database = new Database();
$db = $database->connect();
$user = auth_require_user($db);
settings_require_admin($user);
$tenantId = settings_tenant_id($user);

$body = settings_body();
$errors = [];

$id = isset($body['id']) && $body['id'] !== '' ? (int) $body['id'] : null;
$name = settings_nullable_string($body['name'] ?? null);
$startMonth = (int) ($body['start_month'] ?? 0);
$labelFormat = settings_nullable_string($body['label_format'] ?? null) ?? 'FY {start}/{end_short}';
$isDefault = !empty($body['is_default']);

if ($name === null) {
    $errors['name'] = 'A calendar name is required.';
}
if ($startMonth < 1 || $startMonth > 12) {
    $errors['start_month'] = 'Choose a start month between January and December.';
}
if (!str_contains($labelFormat, '{start}')) {
    $errors['label_format'] = 'The label must contain {start}, for example FY {start}/{end_short}.';
}

if ($errors) {
    settings_json(['error' => 'Please fix the highlighted fields.', 'errors' => $errors], 422);
}

try {
    $db->beginTransaction();

    $warning = null;

    if ($id !== null) {
        $existing = settings_require_calendar($db, $tenantId, $id);

        if ((int) $existing['start_month'] !== $startMonth) {
            $countStmt = $db->prepare('SELECT COUNT(*) FROM financial_years WHERE fiscal_calendar_id = :id');
            $countStmt->execute([':id' => $id]);
            $yearCount = (int) $countStmt->fetchColumn();
            if ($yearCount > 0) {
                $warning = 'The start month changed. The ' . $yearCount
                    . ' financial years already on this calendar keep their stored names until they are regenerated.';
            }
        }

        $update = $db->prepare(
            'UPDATE fiscal_calendars
                SET name = :name, start_month = :start_month, label_format = :label_format
              WHERE id = :id AND tenant_id = :tenant'
        );
        $update->execute([
            ':name' => $name,
            ':start_month' => $startMonth,
            ':label_format' => $labelFormat,
            ':id' => $id,
            ':tenant' => $tenantId,
        ]);
    } else {
        $insert = $db->prepare(
            'INSERT INTO fiscal_calendars (tenant_id, name, start_month, label_format, is_default)
             VALUES (:tenant, :name, :start_month, :label_format, 0)'
        );
        $insert->execute([
            ':tenant' => $tenantId,
            ':name' => $name,
            ':start_month' => $startMonth,
            ':label_format' => $labelFormat,
        ]);
        $id = (int) $db->lastInsertId();
    }

    if ($isDefault) {
        $db->prepare('UPDATE fiscal_calendars SET is_default = 0 WHERE tenant_id = :tenant')
            ->execute([':tenant' => $tenantId]);
        $db->prepare('UPDATE fiscal_calendars SET is_default = 1 WHERE id = :id AND tenant_id = :tenant')
            ->execute([':id' => $id, ':tenant' => $tenantId]);

        $db->prepare(
            'INSERT INTO tenant_settings (tenant_id, fiscal_calendar_id)
             VALUES (:tenant, :calendar)
             ON DUPLICATE KEY UPDATE fiscal_calendar_id = VALUES(fiscal_calendar_id)'
        )->execute([':tenant' => $tenantId, ':calendar' => $id]);
    }

    // A calendar is only useful once it owns year records. Keep a rolling
    // window so applications can be stamped without a lookup miss.
    $currentYear = (int) date('Y');
    $yearsCreated = Settings::ensureFinancialYears($db, $id, $startMonth, $currentYear - 3, $currentYear + 5);

    $db->commit();

    $period = Settings::periodFor($db, date('Y-m-d'), $tenantId);

    settings_json([
        'success' => true,
        'message' => $isDefault ? 'Calendar saved and set as the tenant default.' : 'Calendar saved.',
        'warning' => $warning,
        'calendar_id' => $id,
        'years_created' => $yearsCreated,
        'current_period' => $period,
    ]);
} catch (Throwable $e) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    settings_json(['error' => 'Could not save the calendar.', 'detail' => $e->getMessage()], 500);
}
