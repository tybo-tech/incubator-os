<?php
/**
 * Promote an approved application into its program (CLI only).
 *
 * The same ApplicationPromoter that runs when an application is approved from
 * the screen. Useful for repairing records, or for approving in bulk after an
 * import:
 *
 *   1. Link the company already attached to the application.
 *   2. Otherwise link by registration number, then by exact name.
 *   3. Otherwise create the company from the application identity fields, when
 *      the tenant allows auto-create.
 *   4. Ensure an active membership in the application's program and period.
 *
 * Dry by default. Use --apply to write. With --apply the whole operation is one
 * transaction.
 *
 *   podman exec incubator-os-container php /var/www/html/tools/promote-approved-application.php --id=2237
 *   podman exec incubator-os-container php /var/www/html/tools/promote-approved-application.php --id=2237 --apply
 *   ... --id=2237 --apply --cohort=25
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../config/Database.php';
require_once __DIR__ . '/../services/grant-applications/ApplicationPromoter.php';

$options = getopt('', ['id:', 'cohort::', 'apply']);
$applicationId = (int) ($options['id'] ?? 0);
$cohortId = isset($options['cohort']) ? (int) $options['cohort'] : null;
$apply = array_key_exists('apply', $options);

if ($applicationId <= 0) {
    fwrite(STDERR, "Usage: promote-approved-application.php --id=<application id> [--cohort=<id>] [--apply]\n");
    exit(1);
}

$database = new Database();
$db = $database->connect();

if (!$db instanceof PDO) {
    fwrite(STDERR, "Could not connect to the database.\n");
    exit(1);
}

try {
    $promoter = new ApplicationPromoter($db);
    $plan = $promoter->plan($applicationId, $cohortId);
} catch (InvalidArgumentException $exception) {
    fwrite(STDERR, $exception->getMessage() . "\n");
    exit(1);
}

fwrite(STDOUT, "Application {$plan['application_id']}: {$plan['company_name']}"
    . ($plan['registration_number'] !== '' ? " ({$plan['registration_number']})" : '') . "\n");
fwrite(STDOUT, "Program: {$plan['program_name']} (#{$plan['program_id']}), cohort #{$plan['cohort_id']}\n");
fwrite(STDOUT, "Period: FY #{$plan['financial_year_id']}, Q{$plan['quarter']}"
    . ($plan['period_label'] !== '' ? " ({$plan['period_label']})" : '') . "\n");

if ($plan['company_id'] !== null) {
    fwrite(STDOUT, "Company: link existing #{$plan['company_id']} {$plan['existing_company_name']}\n");
} elseif ($plan['auto_create']) {
    fwrite(STDOUT, "Company: create a new record\n");
} else {
    fwrite(STDOUT, "Company: none matches and auto-create is disabled in tenant settings\n");
}

fwrite(STDOUT, 'Membership: ' . ($plan['membership_id'] !== null
    ? "present (#{$plan['membership_id']}, {$plan['membership_status']})"
    : 'will be created') . "\n");

if (!$apply) {
    fwrite(STDOUT, "\nDry run only. Re-run with --apply to write.\n");
    exit(0);
}

try {
    $result = $promoter->promote($applicationId, $cohortId);
} catch (Throwable $exception) {
    fwrite(STDERR, 'Failed and rolled back: ' . $exception->getMessage() . "\n");
    exit(1);
}

$verify = $db->prepare(
    "SELECT n.company_id, c.name, ci.id AS membership_id, ci.status,
            ci.program_id, ci.cohort_id, ci.financial_year_id, ci.quarter
       FROM nodes n
       JOIN companies c ON c.id = n.company_id
       LEFT JOIN categories_item ci
              ON ci.company_id = n.company_id AND ci.program_id = :program
      WHERE n.id = :id"
);
$verify->execute([
    ':program' => $result['program_id'],
    ':id' => $applicationId,
]);
$row = $verify->fetch(PDO::FETCH_ASSOC);

fwrite(STDOUT, "\nVerification:\n");
fwrite(STDOUT, "  application {$applicationId} -> company #{$row['company_id']} {$row['name']}\n");
fwrite(STDOUT, "  membership #{$row['membership_id']} status {$row['status']} program {$row['program_id']}"
    . " cohort {$row['cohort_id']} FY #{$row['financial_year_id']} Q{$row['quarter']}\n");
