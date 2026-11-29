<?php
declare(strict_types=1);

/**
 * POST api/settings/save-tenant.php
 *
 * Tenant identity and operating defaults. These are the values applied when a
 * program does not override them.
 */

include_once __DIR__ . '/_bootstrap.php';

$database = new Database();
$db = $database->connect();
$user = auth_require_user($db);
settings_require_admin($user);
$tenantId = settings_tenant_id($user);

$body = settings_body();
$errors = [];

$name = settings_nullable_string($body['name'] ?? null);
if ($name === null) {
    $errors['name'] = 'A tenant name is required.';
}

$durability = (string) ($body['program_durability'] ?? 'perpetual');
if (!in_array($durability, ['annual', 'perpetual', 'custom'], true)) {
    $errors['program_durability'] = 'Use annual, perpetual or custom.';
}

$weekStart = (int) ($body['week_start'] ?? 1);
if ($weekStart < 0 || $weekStart > 6) {
    $errors['week_start'] = 'Week start must be between 0 and 6.';
}

$currency = strtoupper((string) ($body['currency'] ?? 'ZAR'));
if (!preg_match('/^[A-Z]{3}$/', $currency)) {
    $errors['currency'] = 'Use a three-letter currency code, for example ZAR.';
}

$timezone = settings_nullable_string($body['timezone'] ?? null) ?? 'Africa/Johannesburg';
try {
    new DateTimeZone($timezone);
} catch (Throwable $e) {
    $errors['timezone'] = 'Unknown timezone.';
}

$calendarId = $body['fiscal_calendar_id'] ?? null;
$calendarId = ($calendarId === null || $calendarId === '') ? null : (int) $calendarId;
if ($calendarId !== null) {
    $calendar = settings_require_calendar($db, $tenantId, $calendarId);
    if ($calendar['tenant_id'] !== $tenantId) {
        $errors['fiscal_calendar_id'] = 'Unknown calendar.';
    }
}

if ($errors) {
    settings_json(['error' => 'Please fix the highlighted fields.', 'errors' => $errors], 422);
}

try {
    $db->beginTransaction();

    $updateTenant = $db->prepare('UPDATE tenants SET name = :name WHERE id = :tenant');
    $updateTenant->execute([':name' => $name, ':tenant' => $tenantId]);

    $settings = $db->prepare(
        'INSERT INTO tenant_settings
            (tenant_id, fiscal_calendar_id, program_durability, visitor_require_host,
             visitor_require_purpose, application_auto_company, timezone, currency, week_start)
         VALUES
            (:tenant, :calendar, :durability, :require_host,
             :require_purpose, :auto_company, :timezone, :currency, :week_start)
         ON DUPLICATE KEY UPDATE
            fiscal_calendar_id = VALUES(fiscal_calendar_id),
            program_durability = VALUES(program_durability),
            visitor_require_host = VALUES(visitor_require_host),
            visitor_require_purpose = VALUES(visitor_require_purpose),
            application_auto_company = VALUES(application_auto_company),
            timezone = VALUES(timezone),
            currency = VALUES(currency),
            week_start = VALUES(week_start)'
    );
    $settings->execute([
        ':tenant' => $tenantId,
        ':calendar' => $calendarId,
        ':durability' => $durability,
        ':require_host' => !empty($body['visitor_require_host']) ? 1 : 0,
        ':require_purpose' => !empty($body['visitor_require_purpose']) ? 1 : 0,
        ':auto_company' => !empty($body['application_auto_company']) ? 1 : 0,
        ':timezone' => $timezone,
        ':currency' => $currency,
        ':week_start' => $weekStart,
    ]);

    $db->commit();
} catch (Throwable $e) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    settings_json(['error' => 'Could not save tenant settings.', 'detail' => $e->getMessage()], 500);
}

$period = Settings::periodFor($db, date('Y-m-d'), $tenantId);

settings_json([
    'success' => true,
    'message' => 'Tenant settings saved.',
    'current_period' => $period,
]);
