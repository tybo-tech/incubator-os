<?php
/**
 * Sprint 018 backfill apply (CLI only).
 *
 * Stamps every grant application with the program, fiscal calendar, financial
 * year, quarter and period anchor proposed by the dry run. It creates no
 * companies and no memberships: those already exist for every approved-like
 * application except the one flagged for manual review.
 *
 *   podman exec incubator-os-container php /var/www/html/tools/backfill-apply.php
 *   podman exec incubator-os-container php /var/www/html/tools/backfill-apply.php --apply
 *
 * Without --apply it only prints the plan. With --apply it runs in a single
 * transaction and prints the verification counts.
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../config/Database.php';
require_once __DIR__ . '/backfill-lib.php';

const TENANT_ID = 1;

$apply = in_array('--apply', $argv ?? [], true);

$database = new Database();
$db = $database->connect();

if (!$db instanceof PDO) {
    fwrite(STDERR, "Could not connect to the database.\n");
    exit(1);
}

$reference = backfill_reference($db, TENANT_ID);
$programs = $reference['programs'];
$workflowNames = $reference['workflow_names'];
$memberships = $reference['memberships'];

$applications = $db->query(
    "SELECT id, company_id, created_at, data FROM nodes WHERE type = 'grant_application' ORDER BY id"
)->fetchAll(PDO::FETCH_ASSOC);

$calendarCache = [];
$yearIdCache = [];
$plan = [];
$review = [];
$byPeriod = [];
$byProgram = [];

foreach ($applications as $application) {
    $data = json_decode((string) $application['data'], true);
    $data = is_array($data) ? $data : [];

    $workflowKey = (string) ($data['workflow_id'] ?? '');
    $workflowName = $workflowNames[$workflowKey] ?? null;
    $firstEvent = backfill_first_event($data, (string) $application['created_at']);
    $year = (int) substr($firstEvent, 0, 4);
    $programId = backfill_propose_program($programs, $year, $workflowName);

    if ($programId === null) {
        $review[] = ['id' => (int) $application['id'], 'reason' => 'No program matches intake year ' . $year];
        continue;
    }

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
    $financialYearId = $yearIdCache[$cacheKey];

    if ($financialYearId === null) {
        $review[] = [
            'id' => (int) $application['id'],
            'reason' => 'No financial-year row for ' . $period['label'] . ' in calendar ' . $calendar['name'],
        ];
        continue;
    }

    $plan[] = [
        'id' => (int) $application['id'],
        'program_id' => $programId,
        'program' => $programs[$programId],
        'calendar_id' => (int) $calendar['id'],
        'financial_year_id' => $financialYearId,
        'quarter' => (int) $period['quarter'],
        'period_date' => substr($firstEvent, 0, 10),
        'period' => $period['label'] . ' Q' . $period['quarter'],
    ];

    $byProgram[$programs[$programId]] = ($byProgram[$programs[$programId]] ?? 0) + 1;
    $byPeriod[$period['label'] . ' Q' . $period['quarter']] =
        ($byPeriod[$period['label'] . ' Q' . $period['quarter']] ?? 0) + 1;
}

$approvedWithoutCompany = $db->query(
    "SELECT id, JSON_UNQUOTE(JSON_EXTRACT(data, '\$.company_name')) AS company_name
       FROM nodes
      WHERE type = 'grant_application'
        AND company_id IS NULL
        AND JSON_UNQUOTE(JSON_EXTRACT(data, '\$.status')) IN ('approved', 'stage_1780029748875')"
)->fetchAll(PDO::FETCH_ASSOC);

fwrite(STDOUT, "Applications scanned: " . count($applications) . "\n");
fwrite(STDOUT, "Planned for update:   " . count($plan) . "\n");
fwrite(STDOUT, "Needs review:         " . count($review) . "\n");
foreach ($byProgram as $program => $count) {
    fwrite(STDOUT, "  program {$program}: {$count}\n");
}
foreach ($byPeriod as $period => $count) {
    fwrite(STDOUT, "  period {$period}: {$count}\n");
}
foreach ($review as $row) {
    fwrite(STDOUT, "  REVIEW #{$row['id']}: {$row['reason']}\n");
}
foreach ($approvedWithoutCompany as $row) {
    fwrite(STDOUT, "  FLAG approved-like without company: #{$row['id']} {$row['company_name']}\n");
}
fwrite(STDOUT, "Memberships already present for approved-like companies: "
    . count($memberships) . " rows across all programs\n");

if (!$apply) {
    fwrite(STDOUT, "\nDry run only. Re-run with --apply to write.\n");
    exit(0);
}

if ($review !== []) {
    fwrite(STDERR, "\nRefusing to apply while rows are in review. Resolve them first.\n");
    exit(1);
}

try {
    $db->beginTransaction();

    $stmt = $db->prepare(
        "UPDATE nodes
            SET program_id = :program,
                fiscal_calendar_id = :calendar,
                financial_year_id = :financial_year,
                quarter = :quarter,
                period_date = :period_date
          WHERE id = :id AND type = 'grant_application'"
    );

    $updated = 0;
    foreach ($plan as $row) {
        $stmt->execute([
            ':program' => $row['program_id'],
            ':calendar' => $row['calendar_id'],
            ':financial_year' => $row['financial_year_id'],
            ':quarter' => $row['quarter'],
            ':period_date' => $row['period_date'],
            ':id' => $row['id'],
        ]);
        $updated += $stmt->rowCount();
    }

    $db->commit();
} catch (Throwable $exception) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    fwrite(STDERR, 'Backfill failed and was rolled back: ' . $exception->getMessage() . "\n");
    exit(1);
}

fwrite(STDOUT, "\nUpdated rows: {$updated}\n");

$verify = $db->query(
    "SELECT program_id, fiscal_calendar_id, financial_year_id, quarter, COUNT(*) AS n
       FROM nodes
      WHERE type = 'grant_application'
      GROUP BY program_id, fiscal_calendar_id, financial_year_id, quarter
      ORDER BY program_id, quarter"
)->fetchAll(PDO::FETCH_ASSOC);

fwrite(STDOUT, "Verification:\n");
foreach ($verify as $row) {
    fwrite(STDOUT, '  program ' . ($row['program_id'] ?? 'none')
        . ' calendar ' . ($row['fiscal_calendar_id'] ?? 'none')
        . ' year ' . ($row['financial_year_id'] ?? 'none')
        . ' Q' . ($row['quarter'] ?? 'none')
        . ' => ' . $row['n'] . "\n");
}

$unstamped = (int) $db->query(
    "SELECT COUNT(*) FROM nodes WHERE type = 'grant_application' AND program_id IS NULL"
)->fetchColumn();
fwrite(STDOUT, "Applications still without a program: {$unstamped}\n");
