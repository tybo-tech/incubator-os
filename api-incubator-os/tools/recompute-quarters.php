<?php
/**
 * Recompute every stored quarter from its own date (CLI only).
 *
 * Three conventions collided in the legacy data: calendar quarters, April
 * quarters and the configured March financial year. The period engine is now
 * the only source of truth, so every stored `quarter` is derived from the date
 * beside it using the calendar that owns the record.
 *
 * Rules:
 *   - `company_financials`: tenant calendar (financials are shared identity).
 *   - `categories_item`: the matching approved application's period when one
 *     exists, otherwise the join date under the program's calendar.
 *   - `nodes`: the program's calendar (tenant default when no program).
 *
 * Dry by default; --apply writes in one transaction after a JSON backup.
 *
 *   podman exec incubator-os-container php /var/www/html/tools/recompute-quarters.php
 *   podman exec incubator-os-container php /var/www/html/tools/recompute-quarters.php --apply
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../config/Database.php';
require_once __DIR__ . '/../helpers/Period.php';
require_once __DIR__ . '/../helpers/Settings.php';

$apply = in_array('--apply', $argv ?? [], true);

$database = new Database();
$db = $database->connect();

if (!$db instanceof PDO) {
    fwrite(STDERR, "Could not connect to the database.\n");
    exit(1);
}

$tenantId = Settings::tenantId($db);
$tenantCalendar = Settings::calendarFor($db, $tenantId);
$calendarCache = [];

/** Resolve the effective calendar id + start month for a program. */
$programCalendar = static function (?int $programId) use ($db, $tenantId, &$calendarCache, $tenantCalendar): array {
    if ($programId === null) {
        return $tenantCalendar;
    }

    if (!array_key_exists($programId, $calendarCache)) {
        $calendarCache[$programId] = Settings::calendarFor($db, $tenantId, $programId);
    }

    return $calendarCache[$programId];
};

/* -------------------------------------------------------------------------
 * 1. Financial rows - tenant calendar
 * ---------------------------------------------------------------------- */

$financialPlan = [];
$financialRows = $db->query(
    'SELECT id, company_id, period_date, quarter, quarter_label FROM company_financials ORDER BY id'
)->fetchAll(PDO::FETCH_ASSOC);

foreach ($financialRows as $row) {
    $period = Period::resolve((string) $row['period_date'], (int) $tenantCalendar['start_month']);
    $quarter = (int) $period['quarter'];
    $label = 'Q' . $quarter;

    if ((int) ($row['quarter'] ?? 0) === $quarter && (string) ($row['quarter_label'] ?? '') === $label) {
        continue;
    }

    $financialPlan[] = [
        'id' => (int) $row['id'],
        'company_id' => (int) $row['company_id'],
        'period_date' => $row['period_date'],
        'before' => $row['quarter'] === null ? 'none' : 'Q' . $row['quarter'],
        'after' => $label,
    ];
}

/* -------------------------------------------------------------------------
 * 2. Memberships - the application's cycle, then the join date
 * ---------------------------------------------------------------------- */

$membershipPlan = [];
$applicationPeriod = $db->prepare(
    "SELECT fiscal_calendar_id, financial_year_id, quarter
       FROM nodes
      WHERE type = 'grant_application'
        AND company_id = :company
        AND program_id = :program
        AND financial_year_id IS NOT NULL
      ORDER BY id
      LIMIT 1"
);

$memberships = $db->query(
    'SELECT id, program_id, company_id, joined_at, fiscal_calendar_id, financial_year_id, quarter
       FROM categories_item
      ORDER BY id'
)->fetchAll(PDO::FETCH_ASSOC);

foreach ($memberships as $row) {
    $programId = (int) $row['program_id'];
    $companyId = (int) $row['company_id'];

    $applicationPeriod->execute([':company' => $companyId, ':program' => $programId]);
    $fromApplication = $applicationPeriod->fetch(PDO::FETCH_ASSOC) ?: null;

    if ($fromApplication) {
        $calendarId = (int) $fromApplication['fiscal_calendar_id'];
        $financialYearId = (int) $fromApplication['financial_year_id'];
        $quarter = (int) $fromApplication['quarter'];
        $source = 'application';
    } else {
        $calendar = $programCalendar($programId);
        $period = Settings::periodFor($db, (string) $row['joined_at'], $tenantId, $programId);
        $calendarId = (int) $period['calendar_id'];
        $financialYearId = (int) ($period['financial_year_id'] ?? 0);
        $quarter = (int) $period['quarter'];
        $source = 'joined_at';
    }

    if ($financialYearId <= 0) {
        fwrite(STDERR, "Membership #{$row['id']}: no financial year for its date; skipped.\n");
        continue;
    }

    if (
        (int) ($row['fiscal_calendar_id'] ?? 0) === $calendarId
        && (int) ($row['financial_year_id'] ?? 0) === $financialYearId
        && (int) ($row['quarter'] ?? 0) === $quarter
    ) {
        continue;
    }

    $membershipPlan[] = [
        'id' => (int) $row['id'],
        'program_id' => $programId,
        'company_id' => $companyId,
        'source' => $source,
        'before' => [
            'calendar' => $row['fiscal_calendar_id'],
            'year' => $row['financial_year_id'],
            'quarter' => $row['quarter'],
        ],
        'after' => [
            'calendar' => $calendarId,
            'year' => $financialYearId,
            'quarter' => $quarter,
        ],
    ];
}

/* -------------------------------------------------------------------------
 * 3. Nodes - the program's calendar
 * ---------------------------------------------------------------------- */

$nodePlan = [];
$nodes = $db->query(
    'SELECT id, program_id, period_date, quarter FROM nodes WHERE period_date IS NOT NULL ORDER BY id'
)->fetchAll(PDO::FETCH_ASSOC);

foreach ($nodes as $row) {
    $calendar = $programCalendar($row['program_id'] !== null ? (int) $row['program_id'] : null);
    $period = Period::resolve((string) $row['period_date'], (int) $calendar['start_month']);
    $quarter = (int) $period['quarter'];

    if ((int) ($row['quarter'] ?? 0) === $quarter) {
        continue;
    }

    $nodePlan[] = [
        'id' => (int) $row['id'],
        'period_date' => $row['period_date'],
        'before' => $row['quarter'],
        'after' => $quarter,
    ];
}

/* -------------------------------------------------------------------------
 * Report
 * ---------------------------------------------------------------------- */

fwrite(STDOUT, "Tenant calendar: #{$tenantCalendar['id']} {$tenantCalendar['name']}"
    . " (starts month {$tenantCalendar['start_month']})\n\n");

fwrite(STDOUT, "company_financials: " . count($financialRows) . " scanned, "
    . count($financialPlan) . " would change\n");
foreach (array_slice($financialPlan, 0, 5) as $row) {
    fwrite(STDOUT, "  #{$row['id']} {$row['period_date']}: {$row['before']} -> {$row['after']}\n");
}

fwrite(STDOUT, "\ncategories_item: " . count($memberships) . " scanned, "
    . count($membershipPlan) . " would change\n");
foreach (array_slice($membershipPlan, 0, 5) as $row) {
    $before = 'cal ' . ($row['before']['calendar'] ?? 'none')
        . ' / FY ' . ($row['before']['year'] ?? 'none')
        . ' / Q' . ($row['before']['quarter'] ?? 'none');
    $after = 'cal ' . $row['after']['calendar']
        . ' / FY ' . $row['after']['year']
        . ' / Q' . $row['after']['quarter'];
    fwrite(STDOUT, "  #{$row['id']} program {$row['program_id']} ({$row['source']}): {$before} -> {$after}\n");
}

fwrite(STDOUT, "\nnodes: " . count($nodes) . " scanned, " . count($nodePlan) . " would change\n");
foreach (array_slice($nodePlan, 0, 5) as $row) {
    fwrite(STDOUT, "  #{$row['id']} {$row['period_date']}: Q{$row['before']} -> Q{$row['after']}\n");
}

if (!$apply) {
    fwrite(STDOUT, "\nDry run only. Re-run with --apply to write.\n");
    exit(0);
}

/* -------------------------------------------------------------------------
 * Apply
 * ---------------------------------------------------------------------- */

$backupDir = sys_get_temp_dir() . '/incubator-os-backups';
if (!is_dir($backupDir)) {
    mkdir($backupDir, 0775, true);
}

$backupPath = $backupDir . '/quarters-' . date('Ymd-His') . '.json';
file_put_contents($backupPath, json_encode([
    'company_financials' => $financialPlan,
    'categories_item' => $membershipPlan,
    'nodes' => $nodePlan,
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
fwrite(STDOUT, "\nBackup: {$backupPath} (inside the container)\n");

try {
    $db->beginTransaction();

    $updateFinancial = $db->prepare(
        'UPDATE company_financials SET quarter = :quarter, quarter_label = :label WHERE id = :id'
    );
    foreach ($financialPlan as $row) {
        $updateFinancial->execute([
            ':quarter' => (int) substr($row['after'], 1),
            ':label' => $row['after'],
            ':id' => $row['id'],
        ]);
    }

    $updateMembership = $db->prepare(
        'UPDATE categories_item
            SET fiscal_calendar_id = :calendar,
                financial_year_id = :year,
                quarter = :quarter
          WHERE id = :id'
    );
    foreach ($membershipPlan as $row) {
        $updateMembership->execute([
            ':calendar' => $row['after']['calendar'],
            ':year' => $row['after']['year'],
            ':quarter' => $row['after']['quarter'],
            ':id' => $row['id'],
        ]);
    }

    $updateNode = $db->prepare('UPDATE nodes SET quarter = :quarter WHERE id = :id');
    foreach ($nodePlan as $row) {
        $updateNode->execute([':quarter' => $row['after'], ':id' => $row['id']]);
    }

    $db->commit();
} catch (Throwable $exception) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    fwrite(STDERR, 'Failed and rolled back: ' . $exception->getMessage() . "\n");
    exit(1);
}

fwrite(STDOUT, "\nUpdated: " . count($financialPlan) . " financial rows, "
    . count($membershipPlan) . " memberships, " . count($nodePlan) . " nodes.\n");

/* -------------------------------------------------------------------------
 * Verify
 * ---------------------------------------------------------------------- */

$nullFinancial = (int) $db->query(
    'SELECT COUNT(*) FROM company_financials WHERE quarter IS NULL'
)->fetchColumn();
$nullMembership = (int) $db->query(
    'SELECT COUNT(*) FROM categories_item WHERE quarter IS NULL OR financial_year_id IS NULL'
)->fetchColumn();

fwrite(STDOUT, "Verification: company_financials without quarter: {$nullFinancial}; "
    . "memberships without a cycle: {$nullMembership}\n");

foreach ($db->query(
    'SELECT quarter, COUNT(*) n FROM company_financials GROUP BY quarter ORDER BY quarter'
) as $row) {
    fwrite(STDOUT, "  financials Q{$row['quarter']}: {$row['n']}\n");
}
