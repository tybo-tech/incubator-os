<?php
/**
 * Sprint 018 backfill dry run (CLI only, read-only).
 *
 * Proposes, for every grant application, the program, financial year and
 * quarter it would be stamped with. It writes nothing. The output is a
 * Markdown report meant to be reviewed before the real backfill runs.
 *
 *   podman exec incubator-os-container php /var/www/html/tools/backfill-dry-run.php
 *
 * Why the first status event is used: every existing application was imported
 * in one batch, so `created_at` is the import time, not the intake date. The
 * earliest `status_history` timestamp is the closest evidence of when the
 * application actually moved.
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../config/Database.php';
require_once __DIR__ . '/../helpers/Period.php';
require_once __DIR__ . '/../helpers/Settings.php';
require_once __DIR__ . '/backfill-lib.php';

const TENANT_ID = 1;

$database = new Database();
$db = $database->connect();

if (!$db instanceof PDO) {
    fwrite(STDERR, "Could not connect to the database.\n");
    exit(1);
}

/* -------------------------------------------------------------------------
 * Reference data
 * ---------------------------------------------------------------------- */

$reference = backfill_reference($db, TENANT_ID);
$programs = $reference['programs'];
$workflowLabels = $reference['workflow_labels'];
$workflowNames = $reference['workflow_names'];
$memberships = $reference['memberships'];

/* -------------------------------------------------------------------------
 * Read the applications
 * ---------------------------------------------------------------------- */

$applications = $db->query(
    "SELECT id, company_id, created_at, data FROM nodes WHERE type = 'grant_application' ORDER BY id"
)->fetchAll(PDO::FETCH_ASSOC);

$calendarCache = [];
$yearIdCache = [];

$rows = [];
$byProgram = [];
$byYear = [];
$byStatus = [];
$byQuarter = [];
$needsReview = [];
$approvedLike = [];
$duplicateRegistry = [];

foreach ($applications as $application) {
    $data = json_decode((string) $application['data'], true);
    $data = is_array($data) ? $data : [];

    $status = (string) ($data['status'] ?? 'unknown');
    $statusLabel = $workflowLabels[$status] ?? ucfirst(str_replace('_', ' ', $status));
    $workflowKey = (string) ($data['workflow_id'] ?? '');
    $workflowName = $workflowNames[$workflowKey] ?? null;

    $firstEvent = backfill_first_event($data, (string) $application['created_at']);
    $year = (int) substr($firstEvent, 0, 4);
    $programId = backfill_propose_program($programs, $year, $workflowName);

    $registration = trim((string) ($data['registration_number'] ?? ''));
    $companyId = $application['company_id'] !== null ? (int) $application['company_id'] : null;

    $row = [
        'id' => (int) $application['id'],
        'company_id' => $companyId,
        'company_name' => (string) ($data['company_name'] ?? ''),
        'registration' => $registration,
        'status' => $statusLabel,
        'status_key' => $status,
        'workflow' => $workflowName ?? 'none',
        'first_event' => $firstEvent,
        'intake_year' => $year,
        'program_id' => $programId,
        'program' => $programId !== null ? ($programs[$programId] ?? 'unknown') : 'NEEDS REVIEW',
        'financial_year' => 'n/a',
        'financial_year_id' => null,
        'quarter' => 'n/a',
        'has_membership' => $programId !== null && $companyId !== null
            && isset($memberships[$companyId . ':' . $programId]),
    ];

    if ($programId !== null) {
        $calendar = $calendarCache[$programId] ?? Settings::calendarFor($db, TENANT_ID, $programId);
        $calendarCache[$programId] = $calendar;
        $period = Period::resolve($firstEvent, (int) $calendar['start_month']);

        $cacheKey = $programId . ':' . $period['fy_start_year'];
        if (!array_key_exists($cacheKey, $yearIdCache)) {
            $yearIdCache[$cacheKey] = Settings::financialYearId(
                $db,
                (int) $calendar['id'],
                (int) $period['fy_start_year']
            );
        }

        $row['financial_year'] = $period['label'];
        $row['financial_year_id'] = $yearIdCache[$cacheKey];
        $row['quarter'] = 'Q' . $period['quarter'];

        $byProgram[$row['program']] = ($byProgram[$row['program']] ?? 0) + 1;
        $byQuarter[$period['label'] . ' ' . $row['quarter']] =
            ($byQuarter[$period['label'] . ' ' . $row['quarter']] ?? 0) + 1;
    } else {
        $needsReview[] = $row;
    }

    if (in_array($status, ['approved', 'stage_1780029748875'], true)) {
        $approvedLike[] = $row;
    }

    $registrationKey = backfill_normalise_registration($registration);
    if ($registrationKey !== '') {
        $duplicateRegistry[$registrationKey][] = $row['id'];
    }

    $byYear[$year] = ($byYear[$year] ?? 0) + 1;
    $byStatus[$statusLabel] = ($byStatus[$statusLabel] ?? 0) + 1;
    $rows[] = $row;
}

/* -------------------------------------------------------------------------
 * Report
 * ---------------------------------------------------------------------- */

$total = count($rows);
$mapped = $total - count($needsReview);
$missingYear = count(array_filter($rows, static fn(array $r): bool => $r['financial_year_id'] === null && $r['program_id'] !== null));
$approvedMissingCompany = array_values(array_filter(
    $approvedLike,
    static fn(array $r): bool => $r['company_id'] === null
));
$approvedMissingMembership = array_values(array_filter(
    $approvedLike,
    static fn(array $r): bool => $r['company_id'] !== null && !$r['has_membership']
));
$duplicateGroups = array_filter($duplicateRegistry, static fn(array $ids): bool => count($ids) > 1);

$lines = [];
$lines[] = '# Sprint 018 backfill dry run';
$lines[] = '';
$lines[] = 'Generated: ' . date('Y-m-d H:i:s');
$lines[] = 'Mode: **read-only**. No rows were written.';
$lines[] = '';
$lines[] = '## Summary';
$lines[] = '';
$lines[] = '| Measure | Value |';
$lines[] = '| --- | --- |';
$lines[] = '| Applications scanned | ' . $total . ' |';
$lines[] = '| Mapped to a program | ' . $mapped . ' |';
$lines[] = '| Needs review | ' . count($needsReview) . ' |';
$lines[] = '| No financial-year record for the resolved year | ' . $missingYear . ' |';
$lines[] = '| Approved-like without a company | ' . count($approvedMissingCompany) . ' |';
$lines[] = '| Approved-like without a membership | ' . count($approvedMissingMembership) . ' |';
$lines[] = '| Duplicate registration numbers | ' . count($duplicateGroups) . ' |';
$lines[] = '';
$lines[] = 'Every application was imported in one batch, so `created_at` is the import date.';
$lines[] = 'The intake year is taken from the earliest `status_history` timestamp instead.';
$lines[] = '';

$lines[] = '## Intake years';
$lines[] = '';
$lines[] = '| Year | Applications |';
$lines[] = '| --- | --- |';
ksort($byYear);
foreach ($byYear as $year => $count) {
    $lines[] = '| ' . $year . ' | ' . $count . ' |';
}
$lines[] = '';

$lines[] = '## Proposed programs';
$lines[] = '';
$lines[] = '| Program | Applications |';
$lines[] = '| --- | --- |';
arsort($byProgram);
foreach ($byProgram as $program => $count) {
    $lines[] = '| ' . $program . ' | ' . $count . ' |';
}
$lines[] = '';

$lines[] = '## Proposed periods';
$lines[] = '';
$lines[] = '| Financial year and quarter | Applications |';
$lines[] = '| --- | --- |';
ksort($byQuarter);
foreach ($byQuarter as $period => $count) {
    $lines[] = '| ' . $period . ' | ' . $count . ' |';
}
$lines[] = '';

$lines[] = '## Current statuses';
$lines[] = '';
$lines[] = '| Status | Applications |';
$lines[] = '| --- | --- |';
arsort($byStatus);
foreach ($byStatus as $status => $count) {
    $lines[] = '| ' . $status . ' | ' . $count . ' |';
}
$lines[] = '';

$lines[] = '## Approved-like applications';
$lines[] = '';
$lines[] = '| Application | Company | Registration | Status | Company linked | Membership |';
$lines[] = '| --- | --- | --- | --- | --- | --- |';
foreach ($approvedLike as $row) {
    $lines[] = '| ' . $row['id']
        . ' | ' . ($row['company_name'] ?: 'none')
        . ' | ' . ($row['registration'] ?: 'none')
        . ' | ' . $row['status']
        . ' | ' . ($row['company_id'] !== null ? 'yes' : '**no**')
        . ' | ' . ($row['has_membership'] ? 'yes' : '**no**') . ' |';
}
$lines[] = '';

$lines[] = '## Needs review';
$lines[] = '';
if ($needsReview === []) {
    $lines[] = 'No application is unmapped.';
} else {
    $lines[] = '| Application | Company | Intake year | Workflow | Reason |';
    $lines[] = '| --- | --- | --- | --- | --- |';
    foreach ($needsReview as $row) {
        $lines[] = '| ' . $row['id']
            . ' | ' . ($row['company_name'] ?: 'none')
            . ' | ' . $row['intake_year']
            . ' | ' . $row['workflow']
            . ' | No program name contains the intake year |';
    }
}
$lines[] = '';

$lines[] = '## Duplicate registration numbers';
$lines[] = '';
if ($duplicateGroups === []) {
    $lines[] = 'No duplicates found.';
} else {
    $lines[] = '| Registration | Application ids |';
    $lines[] = '| --- | --- |';
    foreach ($duplicateGroups as $registration => $ids) {
        $lines[] = '| ' . $registration . ' | ' . implode(', ', $ids) . ' |';
    }
}
$lines[] = '';

$lines[] = '## Sample of the first ten proposals';
$lines[] = '';
$lines[] = '| Application | Company | Status | First event | Program | Period | Membership |';
$lines[] = '| --- | --- | --- | --- | --- | --- | --- |';
foreach (array_slice($rows, 0, 10) as $row) {
    $lines[] = '| ' . $row['id']
        . ' | ' . ($row['company_name'] ?: 'none')
        . ' | ' . $row['status']
        . ' | ' . $row['first_event']
        . ' | ' . $row['program']
        . ' | ' . $row['financial_year'] . ' ' . $row['quarter']
        . ' | ' . ($row['has_membership'] ? 'yes' : 'no') . ' |';
}
$lines[] = '';

$lines[] = '## Recommendation';
$lines[] = '';
if (count($needsReview) === 0 && $missingYear === 0) {
    $lines[] = 'The mapping is unambiguous. Proceed to the write phase in a transaction, one';
    $lines[] = 'program at a time, with the counts above as the expected result.';
} else {
    $lines[] = 'Resolve the review rows and the missing financial-year records before writing.';
}
$lines[] = 'Do not create companies for declined or applied applications.';
$lines[] = 'Create the company only for the approved-like row that has none, after checking';
$lines[] = 'its registration number against the companies table.';
$lines[] = '';

echo implode(PHP_EOL, $lines) . PHP_EOL;
