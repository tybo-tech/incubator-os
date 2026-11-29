<?php
declare(strict_types=1);

/**
 * Shared bootstrap for the Settings capability.
 *
 * Settings are configuration, not business data: they decide the fiscal
 * calendar, program durability and front-desk rules for a tenant. The
 * resolution order (program -> tenant -> system default) lives in
 * helpers/Settings.php and is reused here, never re-implemented.
 */

include_once __DIR__ . '/../../config/Database.php';
include_once __DIR__ . '/../../helpers/AuthGuard.php';
include_once __DIR__ . '/../../helpers/Period.php';
include_once __DIR__ . '/../../helpers/Settings.php';

/** JSON response and stop. */
function settings_json(array $payload, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

/** JSON request body as an array. */
function settings_body(): array
{
    $raw = file_get_contents('php://input');
    if ($raw === false || trim($raw) === '') {
        return [];
    }
    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : [];
}

/** Only administrators may change configuration. */
function settings_require_admin(array $user): void
{
    if (!auth_is_admin($user)) {
        settings_json(['error' => 'Only an administrator may change settings.'], 403);
    }
}

/** The tenant a request belongs to. Defaults to 1 while only one exists. */
function settings_tenant_id(array $user): int
{
    return (int) ($user['tenant_id'] ?? 1);
}

/** Trim a string field, returning null when empty. */
function settings_nullable_string(mixed $value): ?string
{
    if ($value === null) {
        return null;
    }
    $trimmed = trim((string) $value);
    return $trimmed === '' ? null : $trimmed;
}

/** Validate an ISO date (YYYY-MM-DD) or null. */
function settings_date_or_null(mixed $value, string $field): ?string
{
    $date = settings_nullable_string($value);
    if ($date === null) {
        return null;
    }
    $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);
    if (!$parsed || $parsed->format('Y-m-d') !== $date) {
        settings_json([
            'error' => "{$field} must be a valid date in YYYY-MM-DD format.",
            'errors' => [$field => 'Use YYYY-MM-DD.'],
        ], 422);
    }
    return $date;
}

/** Load a calendar owned by the tenant, or stop with 422. */
function settings_require_calendar(PDO $db, int $tenantId, int $calendarId): array
{
    $stmt = $db->prepare('SELECT * FROM fiscal_calendars WHERE id = :id AND tenant_id = :tenant LIMIT 1');
    $stmt->execute([':id' => $calendarId, ':tenant' => $tenantId]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$row) {
        settings_json([
            'error' => 'That fiscal calendar does not belong to this tenant.',
            'errors' => ['fiscal_calendar_id' => 'Unknown calendar.'],
        ], 422);
    }

    return $row;
}

/** Shape a calendar for the frontend. */
function settings_calendar_payload(array $row): array
{
    return [
        'id' => (int) $row['id'],
        'tenant_id' => (int) $row['tenant_id'],
        'name' => $row['name'],
        'start_month' => (int) $row['start_month'],
        'label_format' => $row['label_format'],
        'is_default' => (bool) $row['is_default'],
    ];
}

/** The human month name for a number. */
function settings_month_name(int $month): string
{
    $names = [
        1 => 'January', 2 => 'February', 3 => 'March', 4 => 'April',
        5 => 'May', 6 => 'June', 7 => 'July', 8 => 'August',
        9 => 'September', 10 => 'October', 11 => 'November', 12 => 'December',
    ];
    return $names[$month] ?? 'Unknown';
}
