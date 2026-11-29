<?php
/**
 * Period and settings self-test (CLI only).
 *
 * Proves the financial year and quarter maths for every supported calendar
 * start month, then checks the configured tenant calendar in the database.
 *
 *   podman exec incubator-os-container php /var/www/html/tools/period-self-test.php
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../config/Database.php';
require_once __DIR__ . '/../helpers/Period.php';
require_once __DIR__ . '/../helpers/Settings.php';

$failures = 0;
$checks = 0;

function expect(string $label, mixed $actual, mixed $expected): void
{
    global $failures, $checks;
    $checks++;
    if ($actual === $expected) {
        fwrite(STDOUT, sprintf("PASS  %-62s %s\n", $label, (string) $actual));
        return;
    }
    $failures++;
    fwrite(STDOUT, sprintf(
        "FAIL  %-62s got %s, expected %s\n",
        $label,
        var_export($actual, true),
        var_export($expected, true)
    ));
}

// ---------------------------------------------------------------------------
// March-February (tenant default): 2026-11-29 is FY 2026/27 Q3.
// ---------------------------------------------------------------------------
$p = Period::resolve('2026-11-29', 3);
expect('Mar start: 2026-11-29 year', $p['label'], 'FY 2026/27');
expect('Mar start: 2026-11-29 quarter', $p['quarter'], 3);
expect('Mar start: 2026-11-29 period start', $p['period_start'], '2026-03-01');
expect('Mar start: 2026-11-29 period end', $p['period_end'], '2027-02-28');
expect('Mar start: 2026-11-29 quarter start', $p['quarter_start'], '2026-09-01');
expect('Mar start: 2026-11-29 quarter end', $p['quarter_end'], '2026-11-30');

$p = Period::resolve('2026-03-01', 3);
expect('Mar start: 2026-03-01 quarter', $p['quarter'], 1);
$p = Period::resolve('2026-02-28', 3);
expect('Mar start: 2026-02-28 year', $p['label'], 'FY 2025/26');
expect('Mar start: 2026-02-28 quarter', $p['quarter'], 4);
$p = Period::resolve('2025-04-15', 3);
expect('Mar start: 2025-04-15 year', $p['label'], 'FY 2025/26');
expect('Mar start: 2025-04-15 quarter', $p['quarter'], 1);

// ---------------------------------------------------------------------------
// January-December: Q4 is Oct-Dec, Q1 starts 1 January.
// ---------------------------------------------------------------------------
$p = Period::resolve('2026-11-29', 1);
expect('Jan start: 2026-11-29 year', $p['label'], 'FY 2026/27');
expect('Jan start: 2026-11-29 quarter', $p['quarter'], 4);
$p = Period::resolve('2026-01-01', 1);
expect('Jan start: 2026-01-01 quarter', $p['quarter'], 1);
$p = Period::resolve('2025-12-31', 1);
expect('Jan start: 2025-12-31 year', $p['label'], 'FY 2025/26');
expect('Jan start: 2025-12-31 quarter', $p['quarter'], 4);

// ---------------------------------------------------------------------------
// April-March (the convention the old check-in data used).
// ---------------------------------------------------------------------------
$p = Period::resolve('2026-04-01', 4);
expect('Apr start: 2026-04-01 year', $p['label'], 'FY 2026/27');
expect('Apr start: 2026-04-01 quarter', $p['quarter'], 1);
$p = Period::resolve('2026-03-31', 4);
expect('Apr start: 2026-03-31 year', $p['label'], 'FY 2025/26');
expect('Apr start: 2026-03-31 quarter', $p['quarter'], 4);

// ---------------------------------------------------------------------------
// July-June (a common funder year).
// ---------------------------------------------------------------------------
$p = Period::resolve('2026-07-01', 7);
expect('Jul start: 2026-07-01 quarter', $p['quarter'], 1);
$p = Period::resolve('2026-06-30', 7);
expect('Jul start: 2026-06-30 year', $p['label'], 'FY 2025/26');
expect('Jul start: 2026-06-30 quarter', $p['quarter'], 4);

// ---------------------------------------------------------------------------
// Quarter boundaries and leap day.
// ---------------------------------------------------------------------------
$quarters = Period::quarters(2026, 3);
expect('Mar start: quarter count', count($quarters), 4);
expect('Mar start: Q1 end', $quarters[0]['end'], '2026-05-31');
expect('Mar start: Q2 end', $quarters[1]['end'], '2026-08-31');
expect('Mar start: Q3 end', $quarters[2]['end'], '2026-11-30');
expect('Mar start: Q4 end', $quarters[3]['end'], '2027-02-28');

$p = Period::resolve('2028-02-29', 3);
expect('Leap day in Feb belongs to previous FY', $p['label'], 'FY 2027/28');
expect('Leap day is Q4', $p['quarter'], 4);

// ---------------------------------------------------------------------------
// Configured tenant calendar (database).
// ---------------------------------------------------------------------------
$database = new Database();
$db = $database->connect();

if (!$db instanceof PDO) {
    fwrite(STDERR, "Could not connect to the database.\n");
    exit(1);
}

$calendar = Settings::calendarFor($db, 1);
expect('DB: tenant 1 calendar source', $calendar['source'], 'tenant');
expect('DB: tenant 1 start month', $calendar['start_month'], 3);

$period = Settings::periodFor($db, '2026-11-29', 1);
expect('DB: 2026-11-29 label', $period['label'], 'FY 2026/27');
expect('DB: 2026-11-29 quarter', $period['quarter'], 3);
expect('DB: 2026-11-29 has financial_year_id', $period['financial_year_id'] !== null, true);

fwrite(STDOUT, "\n");
fwrite(STDOUT, $failures === 0
    ? "ALL {$checks} CHECKS PASSED\n"
    : "{$failures} OF {$checks} CHECKS FAILED\n");

exit($failures === 0 ? 0 : 1);
