<?php
/**
 * Promote an approved application that has no company or membership (CLI only).
 *
 * Resolution order:
 *   1. Link to an existing company by registration number, then by exact name.
 *   2. Otherwise create the company from the application identity fields.
 *   3. Ensure an active membership in the application's program, reusing the
 *      program's existing cohort and the application's period.
 *
 * Dry by default. Use --apply to write. The whole operation is one transaction.
 *
 *   podman exec incubator-os-container php /var/www/html/tools/promote-approved-application.php --id=2237
 *   podman exec incubator-os-container php /var/www/html/tools/promote-approved-application.php --id=2237 --apply
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../config/Database.php';
require_once __DIR__ . '/backfill-lib.php';

$options = getopt('', ['id:', 'apply']);
$applicationId = (int) ($options['id'] ?? 0);
$apply = array_key_exists('apply', $options);

if ($applicationId <= 0) {
    fwrite(STDERR, "Usage: promote-approved-application.php --id=<application id> [--apply]\n");
    exit(1);
}

$database = new Database();
$db = $database->connect();

if (!$db instanceof PDO) {
    fwrite(STDERR, "Could not connect to the database.\n");
    exit(1);
}

$stmt = $db->prepare("SELECT id, company_id, program_id, fiscal_calendar_id, financial_year_id, quarter, data FROM nodes WHERE id = :id AND type = 'grant_application' LIMIT 1");
$stmt->execute([':id' => $applicationId]);
$application = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$application) {
    fwrite(STDERR, "Application {$applicationId} not found.\n");
    exit(1);
}

$data = json_decode((string) $application['data'], true);
$data = is_array($data) ? $data : [];

$status = (string) ($data['status'] ?? '');
if (!in_array($status, ['approved', 'stage_1780029748875'], true)) {
    fwrite(STDERR, "Application {$applicationId} is not approved-like (status: {$status}).\n");
    exit(1);
}

$companyName = trim((string) ($data['company_name'] ?? ''));
$registration = trim((string) ($data['registration_number'] ?? ''));

if ($companyName === '') {
    fwrite(STDERR, "Application {$applicationId} has no company name. Needs manual review.\n");
    exit(1);
}

$director = is_array($data['directors'][0] ?? null) ? $data['directors'][0] : [];
$contactPerson = trim(trim((string) ($director['name'] ?? '')) . ' ' . trim((string) ($director['surname'] ?? '')));
$contactNumber = trim((string) ($director['cell_phone'] ?? ''));

$programId = $application['program_id'] !== null ? (int) $application['program_id'] : null;
if ($programId === null) {
    fwrite(STDERR, "Application {$applicationId} has no program. Run the backfill first.\n");
    exit(1);
}

$programStmt = $db->prepare("SELECT id, name, parent_id FROM categories WHERE id = :id AND type = 'program' LIMIT 1");
$programStmt->execute([':id' => $programId]);
$program = $programStmt->fetch(PDO::FETCH_ASSOC);
if (!$program) {
    fwrite(STDERR, "Program {$programId} not found.\n");
    exit(1);
}

/* -------------------------------------------------------------------------
 * Company resolution
 * ---------------------------------------------------------------------- */

$existingCompany = null;

if ($registration !== '') {
    $stmt = $db->prepare(
        "SELECT id, name, registration_no FROM companies
          WHERE UPPER(REPLACE(registration_no, ' ', '')) = UPPER(REPLACE(:reg, ' ', ''))
          LIMIT 1"
    );
    $stmt->execute([':reg' => $registration]);
    $existingCompany = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
}

if (!$existingCompany) {
    $stmt = $db->prepare('SELECT id, name, registration_no FROM companies WHERE LOWER(name) = LOWER(:name) LIMIT 1');
    $stmt->execute([':name' => $companyName]);
    $existingCompany = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
}

/* -------------------------------------------------------------------------
 * Membership resolution
 * ---------------------------------------------------------------------- */

$cohortStmt = $db->prepare(
    'SELECT cohort_id, COUNT(*) AS n FROM categories_item
      WHERE program_id = :program GROUP BY cohort_id ORDER BY n DESC LIMIT 1'
);
$cohortStmt->execute([':program' => $programId]);
$cohortId = $cohortStmt->fetchColumn();

if ($cohortId === false) {
    $cohortStmt = $db->prepare(
        "SELECT id FROM categories WHERE type = 'cohort' AND parent_id = :program ORDER BY id LIMIT 1"
    );
    $cohortStmt->execute([':program' => $programId]);
    $cohortId = $cohortStmt->fetchColumn();
}

if ($cohortId === false) {
    fwrite(STDERR, "Program {$programId} has no cohort to join. Create one first.\n");
    exit(1);
}
$cohortId = (int) $cohortId;

if ($application['financial_year_id'] === null || $application['quarter'] === null) {
    fwrite(STDERR, "Application {$applicationId} has no period. Run the backfill first.\n");
    exit(1);
}

$calendar = Settings::calendarFor($db, 1, $programId);

fwrite(STDOUT, "Application {$applicationId}: {$companyName} ({$registration})\n");
fwrite(STDOUT, "Program: {$program['name']} (#{$programId}), cohort #{$cohortId}\n");
fwrite(STDOUT, "Period: FY #{$application['financial_year_id']}, Q{$application['quarter']}\n");
fwrite(STDOUT, "Company: " . ($existingCompany ? "link existing #{$existingCompany['id']} {$existingCompany['name']}" : 'create a new record') . "\n");

if ($existingCompany) {
    $companyId = (int) $existingCompany['id'];
} else {
    fwrite(STDOUT, "  name: {$companyName}\n");
    fwrite(STDOUT, "  registration: {$registration}\n");
    fwrite(STDOUT, "  contact: " . ($contactPerson ?: 'none') . ' / ' . ($contactNumber ?: 'none') . "\n");
    $companyId = 0;
}

$membershipExists = false;
if ($companyId > 0) {
    $stmt = $db->prepare('SELECT id FROM categories_item WHERE company_id = :company AND program_id = :program LIMIT 1');
    $stmt->execute([':company' => $companyId, ':program' => $programId]);
    $membershipExists = (bool) $stmt->fetchColumn();
}

fwrite(STDOUT, 'Membership: ' . ($membershipExists ? 'already present' : 'will be created') . "\n");

if (!$apply) {
    fwrite(STDOUT, "\nDry run only. Re-run with --apply to write.\n");
    exit(0);
}

/* -------------------------------------------------------------------------
 * Apply
 * ---------------------------------------------------------------------- */

try {
    $db->beginTransaction();

    if ($companyId === 0) {
        $insert = $db->prepare(
            'INSERT INTO companies
                (tenant_id, contact_person, name, registration_no, contact_number,
                 email_address, address, city, suburb, industry_id)
             VALUES
                (1, :contact_person, :name, :registration, :contact_number,
                 NULL, :address, :city, :suburb, :industry_id)'
        );
        $insert->execute([
            ':contact_person' => $contactPerson !== '' ? $contactPerson : null,
            ':name' => $companyName,
            ':registration' => $registration !== '' ? $registration : null,
            ':contact_number' => $contactNumber !== '' ? $contactNumber : null,
            ':address' => trim(((string) ($data['address_line1'] ?? '')) . ' ' . ((string) ($data['address_line2'] ?? ''))) ?: null,
            ':city' => ($data['city'] ?? null) ?: null,
            ':suburb' => ($data['suburb'] ?? null) ?: null,
            ':industry_id' => ($data['industry_id'] ?? null) ?: null,
        ]);
        $companyId = (int) $db->lastInsertId();
        fwrite(STDOUT, "Created company #{$companyId}.\n");
    }

    $update = $db->prepare("UPDATE nodes SET company_id = :company WHERE id = :id AND type = 'grant_application'");
    $update->execute([':company' => $companyId, ':id' => $applicationId]);

    if (!$membershipExists) {
        $membership = $db->prepare(
            "INSERT INTO categories_item
                (tenant_id, cohort_id, program_id, client_id, fiscal_calendar_id,
                 financial_year_id, quarter, company_id, status, joined_at, notes)
             VALUES
                (1, :cohort, :program, :client, :calendar,
                 :financial_year, :quarter, :company, 'active', NOW(), :notes)"
        );
        $membership->execute([
            ':cohort' => $cohortId,
            ':program' => $programId,
            ':client' => $program['parent_id'] !== null ? (int) $program['parent_id'] : null,
            ':calendar' => $application['fiscal_calendar_id'] !== null
                ? (int) $application['fiscal_calendar_id']
                : (int) $calendar['id'],
            ':financial_year' => (int) $application['financial_year_id'],
            ':quarter' => (int) $application['quarter'],
            ':company' => $companyId,
            ':notes' => "Created from approved application #{$applicationId}",
        ]);
        fwrite(STDOUT, "Created membership.\n");
    }

    $db->commit();
} catch (Throwable $exception) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    fwrite(STDERR, 'Failed and rolled back: ' . $exception->getMessage() . "\n");
    exit(1);
}

$verify = $db->prepare(
    "SELECT n.company_id, c.name, ci.id AS membership_id, ci.status, ci.program_id, ci.cohort_id
       FROM nodes n
       JOIN companies c ON c.id = n.company_id
       LEFT JOIN categories_item ci ON ci.company_id = n.company_id AND ci.program_id = :program
      WHERE n.id = :id"
);
$verify->execute([':program' => $programId, ':id' => $applicationId]);
$row = $verify->fetch(PDO::FETCH_ASSOC);

fwrite(STDOUT, "\nVerification:\n");
fwrite(STDOUT, "  application {$applicationId} -> company #{$row['company_id']} {$row['name']}\n");
fwrite(STDOUT, "  membership #{$row['membership_id']} status {$row['status']} program {$row['program_id']} cohort {$row['cohort_id']}\n");
