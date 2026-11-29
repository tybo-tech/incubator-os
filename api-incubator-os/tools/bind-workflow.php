<?php
/**
 * Bind a grant workflow to a program cycle and add stage outcomes (CLI only).
 *
 * Phase 1 of Sprint 018. A workflow without a program cannot reject an
 * application that has no program, and a final stage without an outcome cannot
 * say whether it is a success or a dead end.
 *
 * Dry by default. Use --apply to write, after a JSON backup is saved.
 *
 *   podman exec incubator-os-container php /var/www/html/tools/bind-workflow.php
 *   podman exec incubator-os-container php /var/www/html/tools/bind-workflow.php --apply
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../config/Database.php';

$options = getopt('', ['key::', 'program::', 'calendar::', 'year::', 'apply', 'unbind']);

$workflowKey = (string) ($options['key'] ?? 'grant-2026');
$programId = (int) ($options['program'] ?? 24);
$calendarId = (int) ($options['calendar'] ?? 1);
$financialYearId = (int) ($options['year'] ?? 8);
$apply = array_key_exists('apply', $options);
$unbind = array_key_exists('unbind', $options);

$database = new Database();
$db = $database->connect();

if (!$db instanceof PDO) {
    fwrite(STDERR, "Could not connect to the database.\n");
    exit(1);
}

$programStmt = $db->prepare("SELECT id, name, parent_id FROM categories WHERE id = :id AND type = 'program' LIMIT 1");
$programStmt->execute([':id' => $programId]);
$program = $programStmt->fetch(PDO::FETCH_ASSOC);

if (!$program) {
    fwrite(STDERR, "Program {$programId} not found.\n");
    exit(1);
}

$yearStmt = $db->prepare('SELECT id, name, fiscal_calendar_id, fy_start_year FROM financial_years WHERE id = :id LIMIT 1');
$yearStmt->execute([':id' => $financialYearId]);
$year = $yearStmt->fetch(PDO::FETCH_ASSOC);

if (!$year) {
    fwrite(STDERR, "Financial year {$financialYearId} not found.\n");
    exit(1);
}

if ((int) $year['fiscal_calendar_id'] !== $calendarId) {
    fwrite(STDERR, "Financial year {$financialYearId} belongs to calendar {$year['fiscal_calendar_id']}, not {$calendarId}.\n");
    exit(1);
}

$stmt = $db->prepare("SELECT id, data FROM nodes WHERE type = 'grant_workflow' AND JSON_UNQUOTE(JSON_EXTRACT(data, '$.id')) = :key LIMIT 1");
$stmt->execute([':key' => $workflowKey]);
$node = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$node) {
    fwrite(STDERR, "Workflow {$workflowKey} not found.\n");
    exit(1);
}

$data = json_decode((string) $node['data'], true);
if (!is_array($data)) {
    fwrite(STDERR, "Workflow {$workflowKey} has invalid JSON.\n");
    exit(1);
}

$changes = [];

if ($unbind) {
    unset($data['program_id'], $data['fiscal_calendar_id'], $data['financial_year_id']);
    foreach (($data['stages'] ?? []) as $index => $stage) {
        if (($stage['type'] ?? '') === 'final' && array_key_exists('outcome', $stage)) {
            $changes[] = ($stage['label'] ?? $stage['key'] ?? 'stage') . ': '
                . ($stage['outcome'] ?? 'none') . ' -> none';
            unset($data['stages'][$index]['outcome']);
        }
    }
} else {
    $data['program_id'] = $programId;
    $data['fiscal_calendar_id'] = $calendarId;
    $data['financial_year_id'] = $financialYearId;

    foreach (($data['stages'] ?? []) as $index => $stage) {
        if (($stage['type'] ?? '') !== 'final') {
            continue;
        }

        $outcome = match ($stage['key'] ?? '') {
            'approved' => 'success',
            'declined' => 'failure',
            default => 'neutral',
        };

        $previous = $stage['outcome'] ?? null;
        if ($previous !== $outcome) {
            $changes[] = ($stage['label'] ?? $stage['key'] ?? 'stage') . ': '
                . ($previous ?? 'none') . ' -> ' . $outcome;
        }

        $data['stages'][$index]['outcome'] = $outcome;
    }
}

fwrite(STDOUT, "Workflow: {$workflowKey} (node #{$node['id']})\n");
fwrite(STDOUT, ($unbind ? 'Unbind from all program scope' : 'Bind to: ' . $program['name'] . " (#{$programId}), "
    . $year['name'] . " (#{$financialYearId}), calendar #{$calendarId}") . "\n");
fwrite(STDOUT, 'Final-stage outcomes: ' . (count($changes) ? implode('; ', $changes) : 'no change') . "\n");

if (!$apply) {
    fwrite(STDOUT, "\nDry run only. Re-run with --apply to write.\n");
    exit(0);
}

// Backups live outside the web root and outside the repository. The --unbind
// flag is the reliable rollback; this file is a convenience.
$backupDir = sys_get_temp_dir() . '/incubator-os-backups';
if (!is_dir($backupDir)) {
    mkdir($backupDir, 0775, true);
}

$backupPath = $backupDir . '/workflow-' . preg_replace('/[^a-z0-9-]/i', '-', $workflowKey)
    . '-' . date('Ymd-His') . '.json';

file_put_contents($backupPath, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
fwrite(STDOUT, "Backup: {$backupPath} (inside the container)\n");

try {
    $db->beginTransaction();

    $update = $db->prepare(
        "UPDATE nodes
            SET data = :data,
                program_id = :program,
                fiscal_calendar_id = :calendar,
                financial_year_id = :year,
                period_date = NULL,
                quarter = NULL
          WHERE id = :id AND type = 'grant_workflow'"
    );
    $update->execute([
        ':data' => json_encode($data, JSON_UNESCAPED_SLASHES),
        ':program' => $unbind ? null : $programId,
        ':calendar' => $unbind ? null : $calendarId,
        ':year' => $unbind ? null : $financialYearId,
        ':id' => $node['id'],
    ]);

    $db->commit();
} catch (Throwable $exception) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    fwrite(STDERR, 'Failed and rolled back: ' . $exception->getMessage() . "\n");
    exit(1);
}

$verify = $db->prepare('SELECT program_id, fiscal_calendar_id, financial_year_id, data FROM nodes WHERE id = :id');
$verify->execute([':id' => $node['id']]);
$row = $verify->fetch(PDO::FETCH_ASSOC);
$verified = json_decode((string) $row['data'], true);

fwrite(STDOUT, "\nVerification:\n");
fwrite(STDOUT, "  node program #{$row['program_id']}, calendar #{$row['fiscal_calendar_id']}, year #{$row['financial_year_id']}\n");
foreach (($verified['stages'] ?? []) as $stage) {
    if (($stage['type'] ?? '') === 'final') {
        fwrite(STDOUT, '  ' . ($stage['label'] ?? $stage['key']) . ' => ' . ($stage['outcome'] ?? 'none') . "\n");
    }
}
