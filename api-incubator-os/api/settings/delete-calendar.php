<?php
declare(strict_types=1);

/**
 * POST api/settings/delete-calendar.php
 *
 * A calendar is configuration and must never disappear while anything still
 * points at it. The endpoint reports exactly what is holding it instead of
 * cascading a silent data change.
 */

include_once __DIR__ . '/_bootstrap.php';

$database = new Database();
$db = $database->connect();
$user = auth_require_user($db);
settings_require_admin($user);
$tenantId = settings_tenant_id($user);

$body = settings_body();
$id = (int) ($body['id'] ?? 0);

if ($id <= 0) {
    settings_json(['error' => 'A calendar id is required.'], 422);
}

settings_require_calendar($db, $tenantId, $id);

$countStmt = $db->prepare('SELECT COUNT(*) FROM fiscal_calendars WHERE tenant_id = :tenant');
$countStmt->execute([':tenant' => $tenantId]);
if ((int) $countStmt->fetchColumn() <= 1) {
    settings_json(['error' => 'A tenant must keep at least one fiscal calendar.'], 409);
}

$references = [];

$stmt = $db->prepare('SELECT COUNT(*) FROM tenant_settings WHERE tenant_id = :tenant AND fiscal_calendar_id = :id');
$stmt->execute([':tenant' => $tenantId, ':id' => $id]);
if ((int) $stmt->fetchColumn() > 0) {
    $references[] = 'It is the tenant default calendar.';
}

$stmt = $db->prepare('SELECT COUNT(*) FROM program_settings WHERE fiscal_calendar_id = :id');
$stmt->execute([':id' => $id]);
$programCount = (int) $stmt->fetchColumn();
if ($programCount > 0) {
    $references[] = $programCount . ' program overrides point at it.';
}

$stmt = $db->prepare('SELECT COUNT(*) FROM financial_years WHERE fiscal_calendar_id = :id');
$stmt->execute([':id' => $id]);
$yearCount = (int) $stmt->fetchColumn();

// Financial-year rows are derived from the calendar, but only once nothing
// points at them. If records already use a year, the calendar is in use.
if ($yearCount > 0) {
    $stmt = $db->prepare(
        'SELECT
            (SELECT COUNT(*) FROM nodes n
               JOIN financial_years fy ON fy.id = n.financial_year_id
              WHERE fy.fiscal_calendar_id = :id) AS node_refs,
            (SELECT COUNT(*) FROM categories_item ci
               JOIN financial_years fy ON fy.id = ci.financial_year_id
              WHERE fy.fiscal_calendar_id = :id) AS membership_refs'
    );
    $stmt->execute([':id' => $id]);
    $refs = $stmt->fetch(PDO::FETCH_ASSOC);

    if ((int) $refs['node_refs'] > 0 || (int) $refs['membership_refs'] > 0) {
        $references[] = 'Records already use its financial years.';
    }
}

if ($references) {
    settings_json([
        'error' => 'This calendar cannot be deleted yet. ' . implode(' ', $references),
        'references' => $references,
    ], 409);
}

try {
    $db->beginTransaction();

    if ($yearCount > 0) {
        $db->prepare('DELETE FROM financial_years WHERE fiscal_calendar_id = :id')
            ->execute([':id' => $id]);
    }

    $db->prepare('DELETE FROM fiscal_calendars WHERE id = :id AND tenant_id = :tenant')
        ->execute([':id' => $id, ':tenant' => $tenantId]);

    $db->commit();

    settings_json(['success' => true, 'message' => 'Calendar deleted.']);
} catch (Throwable $e) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    settings_json(['error' => 'Could not delete the calendar.', 'detail' => $e->getMessage()], 500);
}
