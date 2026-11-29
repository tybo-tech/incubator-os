<?php
declare(strict_types=1);

/**
 * GET api/settings/preview-period.php?date=YYYY-MM-DD&program_id=123
 *
 * Answers the question the configuration screens exist to prove: for this
 * date, under this program (or the tenant default), what is the financial year
 * and which quarter is it?
 */

include_once __DIR__ . '/_bootstrap.php';

$database = new Database();
$db = $database->connect();
$user = auth_require_user($db);
$tenantId = settings_tenant_id($user);

$date = settings_nullable_string($_GET['date'] ?? null) ?? date('Y-m-d');
$parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
if (!$parsed || $parsed->format('Y-m-d') !== $date) {
    settings_json([
        'error' => 'date must be YYYY-MM-DD.',
        'errors' => ['date' => 'Use YYYY-MM-DD.'],
    ], 422);
}

$programId = isset($_GET['program_id']) && $_GET['program_id'] !== ''
    ? (int) $_GET['program_id']
    : null;

if ($programId !== null) {
    $stmt = $db->prepare(
        'SELECT id, name FROM categories WHERE id = :id AND type = \'program\' AND tenant_id = :tenant LIMIT 1'
    );
    $stmt->execute([':id' => $programId, ':tenant' => $tenantId]);
    $program = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$program) {
        settings_json(['error' => 'Unknown program for this tenant.'], 404);
    }
}

$period = Settings::periodFor($db, $date, $tenantId, $programId);
$period['date'] = $date;
$period['program_id'] = $programId;
$period['program_name'] = $program['name'] ?? null;

settings_json($period);
