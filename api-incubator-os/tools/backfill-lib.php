<?php
/**
 * Shared helpers for the Sprint 018 backfill tools.
 *
 * Read-only: this file only computes proposals. The apply script decides
 * whether to write.
 */

declare(strict_types=1);

require_once __DIR__ . '/../helpers/Period.php';
require_once __DIR__ . '/../helpers/Settings.php';

/**
 * The earliest status event is the best evidence of the intake date, because
 * the whole dataset was imported in one batch and `created_at` is import time.
 *
 * @param array<string,mixed> $data
 */
function backfill_first_event(array $data, string $createdAt): string
{
    $history = $data['status_history'] ?? [];
    if (!is_array($history) || $history === []) {
        return $createdAt;
    }

    $timestamps = [];
    foreach ($history as $entry) {
        if (isset($entry['timestamp'])) {
            $timestamps[] = str_replace(['T', 'Z'], [' ', ''], (string) $entry['timestamp']);
        }
    }

    if ($timestamps === []) {
        return $createdAt;
    }

    sort($timestamps);
    return $timestamps[0];
}

/**
 * Find the program whose name carries the intake year, preferring a funder
 * program over a cohort that happens to contain the year.
 *
 * @param array<int,string> $programs id => name
 */
function backfill_propose_program(array $programs, int $year, ?string $workflowName): ?int
{
    $yearText = (string) $year;

    if ($workflowName !== null && str_contains($workflowName, $yearText)) {
        foreach ($programs as $id => $name) {
            if (strcasecmp($name, $workflowName) === 0) {
                return $id;
            }
        }
    }

    foreach ($programs as $id => $name) {
        if (str_contains($name, $yearText) && stripos($name, 'grant') !== false) {
            return $id;
        }
    }

    foreach ($programs as $id => $name) {
        if (str_contains($name, $yearText)) {
            return $id;
        }
    }

    return null;
}

/**
 * Treat placeholder registrations as "not captured" so they are never
 * reported as duplicates.
 */
function backfill_normalise_registration(string $value): string
{
    $normalised = strtolower(trim($value));

    if (in_array($normalised, ['', 'nil', 'n/a', 'na', 'none', '-', 'null'], true)) {
        return '';
    }

    return $normalised;
}

/**
 * Load the reference maps once.
 *
 * @return array{
 *   programs: array<int,string>,
 *   workflow_labels: array<string,string>,
 *   workflow_names: array<string,string>,
 *   memberships: array<string,bool>
 * }
 */
function backfill_reference(PDO $db, int $tenantId): array
{
    $programs = [];
    $stmt = $db->prepare(
        "SELECT id, name FROM categories WHERE type = 'program' AND tenant_id = :tenant ORDER BY name"
    );
    $stmt->execute([':tenant' => $tenantId]);
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $programs[(int) $row['id']] = (string) $row['name'];
    }

    $workflowLabels = [];
    $workflowNames = [];
    foreach ($db->query("SELECT id, data FROM nodes WHERE type = 'grant_workflow'")->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $data = json_decode((string) $row['data'], true);
        if (!is_array($data)) {
            continue;
        }
        $key = (string) ($data['id'] ?? $row['id']);
        $workflowNames[$key] = (string) ($data['name'] ?? $key);
        foreach (($data['stages'] ?? []) as $stage) {
            if (isset($stage['key'], $stage['label'])) {
                $workflowLabels[(string) $stage['key']] = (string) $stage['label'];
            }
        }
    }

    $memberships = [];
    foreach ($db->query('SELECT company_id, program_id FROM categories_item')->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $memberships[(int) $row['company_id'] . ':' . (int) $row['program_id']] = true;
    }

    return [
        'programs' => $programs,
        'workflow_labels' => $workflowLabels,
        'workflow_names' => $workflowNames,
        'memberships' => $memberships,
    ];
}
