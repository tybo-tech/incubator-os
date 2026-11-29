<?php
/**
 * Clean up categories that were typed as programs by mistake (CLI only).
 *
 * History: the legacy UI stored everything in one `categories` table, so
 * cohorts were sometimes created with type = 'program'. That makes them appear
 * in the new program selector with zero applications.
 *
 * What this tool does:
 *   1. "FY24 Cohort" (id 5) is NOT mistyped: it owns cohort 6 and 39 real
 *      memberships. It is renamed to "Grant Funding 2024" and stays a program.
 *   2. "FY26 Cohort" (id 27) and "FY26/27 Cohort" (id 28) are empty programs.
 *      They become cohorts under "Grant Funding 2026" (id 24).
 *   3. "Maintenance Dashboard" is left alone: it is a different client's
 *      workspace and not enough evidence exists to reclassify it.
 *
 * Nothing is deleted. Dry by default; --apply writes in one transaction after a
 * JSON backup of the affected rows.
 *
 *   podman exec incubator-os-container php /var/www/html/tools/cleanup-program-categories.php
 *   podman exec incubator-os-container php /var/www/html/tools/cleanup-program-categories.php --apply
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../config/Database.php';

const PROGRAM_2026 = 24;

$apply = in_array('--apply', $argv ?? [], true);

$database = new Database();
$db = $database->connect();

if (!$db instanceof PDO) {
    fwrite(STDERR, "Could not connect to the database.\n");
    exit(1);
}

$load = $db->prepare('SELECT id, name, type, parent_id, depth FROM categories WHERE id = :id LIMIT 1');
$load->execute([':id' => 5]);
$fy24 = $load->fetch(PDO::FETCH_ASSOC);

$emptyPrograms = [];
foreach ([27, 28] as $id) {
    $load->execute([':id' => $id]);
    $row = $load->fetch(PDO::FETCH_ASSOC);
    if ($row) {
        $emptyPrograms[$id] = $row;
    }
}

/* -------------------------------------------------------------------------
 * Guards
 * ---------------------------------------------------------------------- */

if (!$fy24) {
    fwrite(STDERR, "FY24 category #5 is missing; nothing to do.\n");
    exit(1);
}

if ((string) $fy24['type'] !== 'program' || (string) $fy24['name'] !== 'FY24 Cohort') {
    fwrite(STDERR, "Category #5 is no longer 'FY24 Cohort' (program). Skipping it.\n");
    $fy24 = null;
}

$program24 = $db->prepare("SELECT id, name FROM categories WHERE id = :id AND type = 'program' LIMIT 1");
$program24->execute([':id' => PROGRAM_2026]);
$target = $program24->fetch(PDO::FETCH_ASSOC);

if (!$target) {
    fwrite(STDERR, 'Program ' . PROGRAM_2026 . " (Grant Funding 2026) is missing.\n");
    exit(1);
}

$membershipCount = $db->prepare('SELECT COUNT(*) FROM categories_item WHERE program_id = :id');
$childCount = $db->prepare('SELECT COUNT(*) FROM categories WHERE parent_id = :id');

foreach ($emptyPrograms as $id => $row) {
    if ((string) $row['type'] !== 'program') {
        fwrite(STDERR, "Category #{$id} is not a program any more; skipping.\n");
        unset($emptyPrograms[$id]);
        continue;
    }

    $membershipCount->execute([':id' => $id]);
    if ((int) $membershipCount->fetchColumn() > 0) {
        fwrite(STDERR, "Category #{$id} has memberships; refusing to reclassify it.\n");
        unset($emptyPrograms[$id]);
        continue;
    }

    $childCount->execute([':id' => $id]);
    if ((int) $childCount->fetchColumn() > 0) {
        fwrite(STDERR, "Category #{$id} has children; refusing to reclassify it.\n");
        unset($emptyPrograms[$id]);
    }
}

/* -------------------------------------------------------------------------
 * Plan
 * ---------------------------------------------------------------------- */

fwrite(STDOUT, "Plan:\n");

if ($fy24) {
    fwrite(STDOUT, "  RENAME  #5 'FY24 Cohort' -> 'Grant Funding 2024' (stays a program; "
        . "its cohort and memberships are untouched)\n");
}

foreach ($emptyPrograms as $id => $row) {
    fwrite(STDOUT, "  RECLASSIFY  #{$id} '{$row['name']}' program -> cohort under "
        . "'{$target['name']}' (#" . PROGRAM_2026 . ")\n");
}

if (!$fy24 && $emptyPrograms === []) {
    fwrite(STDOUT, "Nothing to change.\n");
    exit(0);
}

fwrite(STDOUT, "\nNo rows are deleted. Program 31 'Maintenance Dashboard' is left alone.\n");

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

$affected = [];
if ($fy24) {
    $affected[] = $fy24;
}
foreach ($emptyPrograms as $row) {
    $affected[] = $row;
}

$backupPath = $backupDir . '/program-categories-' . date('Ymd-His') . '.json';
file_put_contents($backupPath, json_encode($affected, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
fwrite(STDOUT, "Backup: {$backupPath} (inside the container)\n");

try {
    $db->beginTransaction();

    if ($fy24) {
        $rename = $db->prepare("UPDATE categories SET name = 'Grant Funding 2024' WHERE id = 5 AND type = 'program'");
        $rename->execute();
    }

    if ($emptyPrograms !== []) {
        $reclassify = $db->prepare(
            "UPDATE categories
                SET type = 'cohort', parent_id = :parent, depth = 3
              WHERE id = :id AND type = 'program'"
        );
        foreach ($emptyPrograms as $id => $row) {
            $reclassify->execute([':parent' => PROGRAM_2026, ':id' => $id]);
        }
    }

    $db->commit();
} catch (Throwable $exception) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    fwrite(STDERR, 'Failed and rolled back: ' . $exception->getMessage() . "\n");
    exit(1);
}

/* -------------------------------------------------------------------------
 * Verify
 * ---------------------------------------------------------------------- */

$verify = $db->prepare('SELECT id, name, type, parent_id, depth FROM categories WHERE id IN (5, 27, 28) ORDER BY id');
$verify->execute();

fwrite(STDOUT, "\nVerification:\n");
foreach ($verify->fetchAll(PDO::FETCH_ASSOC) as $row) {
    fwrite(STDOUT, "  #{$row['id']} {$row['name']} -> {$row['type']}"
        . ($row['parent_id'] !== null ? " under #{$row['parent_id']}" : '')
        . " (depth {$row['depth']})\n");
}

$programs = $db->query(
    "SELECT c.id, c.name, p.name AS client_name,
            (SELECT COUNT(*) FROM nodes n WHERE n.program_id = c.id AND n.type = 'grant_application') AS apps
       FROM categories c
       LEFT JOIN categories p ON p.id = c.parent_id
      WHERE c.type = 'program'
      ORDER BY p.name, c.name"
)->fetchAll(PDO::FETCH_ASSOC);

fwrite(STDOUT, "\nPrograms now:\n");
foreach ($programs as $row) {
    fwrite(STDOUT, "  #{$row['id']} {$row['name']} ({$row['client_name']}) - {$row['apps']} applications\n");
}
