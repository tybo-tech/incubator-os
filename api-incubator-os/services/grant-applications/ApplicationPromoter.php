<?php
/**
 * Promotion of an approved application into a program membership.
 *
 * An application is the entrance to a program. Approval is the only moment it
 * becomes a member, so this service is the single place that creates or links
 * the company and activates the membership. It is used by the stage-transition
 * endpoint (inside the same transaction as the status change) and by the CLI
 * repair tool.
 *
 * Resolution order for the company:
 *   1. The company already linked to the application.
 *   2. An existing company with the same registration number.
 *   3. An existing company with the same name.
 *   4. A new company from the application identity, when the tenant setting
 *      `application_auto_company` allows it.
 */

declare(strict_types=1);

require_once __DIR__ . '/../../helpers/Period.php';
require_once __DIR__ . '/../../helpers/Settings.php';

final class ApplicationPromoter
{
    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
    }

    /**
     * Describe what promotion would do, without writing anything.
     *
     * @throws InvalidArgumentException When the application cannot be promoted.
     */
    public function plan(int $applicationId, ?int $cohortId = null): array
    {
        $application = $this->loadApplication($applicationId);
        $data = $this->toArray($application['data']);

        $companyName = trim((string) ($data['company_name'] ?? ''));
        if ($companyName === '') {
            throw new InvalidArgumentException(
                "Application {$applicationId} has no company name. Complete the identity fields first."
            );
        }

        $programId = $application['program_id'] !== null ? (int) $application['program_id'] : null;
        if ($programId === null) {
            throw new InvalidArgumentException(
                "Application {$applicationId} has no program. Choose its program before approving it."
            );
        }

        $program = $this->program($programId);
        $tenantId = Settings::tenantId($this->db);
        $tenant = Settings::tenant($this->db, $tenantId);

        $existing = $this->findCompany($application, $data);
        $membership = $existing ? $this->findMembership((int) $existing['id'], $programId) : null;

        $resolvedCohortId = $cohortId
            ?? ($membership['cohort_id'] ?? null)
            ?? $this->resolveCohort($programId);
        $resolvedCohortId = (int) $resolvedCohortId;

        if ($cohortId !== null) {
            $this->assertCohortBelongsToProgram($cohortId, $programId);
        }

        $period = $this->resolvePeriod($application, $data, $tenantId, $programId);

        return [
            'application_id' => $applicationId,
            'company_name' => $companyName,
            'registration_number' => trim((string) ($data['registration_number'] ?? '')),
            'program_id' => $programId,
            'program_name' => (string) $program['name'],
            'client_id' => $program['parent_id'] !== null ? (int) $program['parent_id'] : null,
            'cohort_id' => $resolvedCohortId,
            'financial_year_id' => $period['financial_year_id'],
            'fiscal_calendar_id' => $period['fiscal_calendar_id'],
            'quarter' => $period['quarter'],
            'period_label' => $period['label'],
            'company_id' => $existing ? (int) $existing['id'] : null,
            'existing_company_name' => $existing['name'] ?? null,
            'auto_create' => (bool) ((int) ($tenant['application_auto_company'] ?? 1)),
            'membership_id' => $membership['id'] ?? null,
            'membership_status' => $membership['status'] ?? null,
        ];
    }

    /**
     * Create or link the company and activate the program membership.
     *
     * Joins the caller's transaction when one is open, so an approval can be
     * atomic with the status change. Otherwise it owns the transaction.
     *
     * @throws InvalidArgumentException When the plan cannot be applied.
     */
    public function promote(int $applicationId, ?int $cohortId = null, ?int $addedByUserId = null): array
    {
        $ownsTransaction = !$this->db->inTransaction();

        if ($ownsTransaction) {
            $this->db->beginTransaction();
        }

        try {
            $plan = $this->plan($applicationId, $cohortId);

            if ($plan['company_id'] === null) {
                if (!$plan['auto_create']) {
                    throw new InvalidArgumentException(
                        'No company matches this application and auto-create is disabled in settings. '
                        . 'Link the application to an existing company, or enable auto-create.'
                    );
                }

                $plan['company_id'] = $this->createCompany($plan, $this->toArray($this->loadApplication($applicationId)['data']));
                $plan['created_company'] = true;
            }

            $this->linkApplication($applicationId, (int) $plan['company_id']);
            $plan['membership_id'] = $this->ensureMembership($plan, $addedByUserId);

            if ($ownsTransaction) {
                $this->db->commit();
            }

            return $plan;
        } catch (Throwable $exception) {
            if ($ownsTransaction && $this->db->inTransaction()) {
                $this->db->rollBack();
            }

            throw $exception;
        }
    }

    /* ---------------------------------------------------------------------
     * Reads
     * ------------------------------------------------------------------ */

    private function loadApplication(int $applicationId): array
    {
        $stmt = $this->db->prepare(
            "SELECT id, company_id, program_id, fiscal_calendar_id, financial_year_id,
                    quarter, period_date, data
               FROM nodes
              WHERE id = :id AND type = 'grant_application'
              LIMIT 1"
        );
        $stmt->execute([':id' => $applicationId]);
        $application = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$application) {
            throw new InvalidArgumentException("Application {$applicationId} not found.");
        }

        return $application;
    }

    private function program(int $programId): array
    {
        $stmt = $this->db->prepare(
            "SELECT id, name, parent_id FROM categories
              WHERE id = :id AND type = 'program' LIMIT 1"
        );
        $stmt->execute([':id' => $programId]);
        $program = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$program) {
            throw new InvalidArgumentException("Program {$programId} not found.");
        }

        return $program;
    }

    /** Company already linked, then by registration, then by exact name. */
    private function findCompany(array $application, array $data): ?array
    {
        if ($application['company_id'] !== null) {
            $stmt = $this->db->prepare('SELECT id, name, registration_no FROM companies WHERE id = :id LIMIT 1');
            $stmt->execute([':id' => (int) $application['company_id']]);
            $company = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($company) {
                return $company;
            }
        }

        $registration = trim((string) ($data['registration_number'] ?? ''));
        if ($registration !== '') {
            $stmt = $this->db->prepare(
                "SELECT id, name, registration_no FROM companies
                  WHERE UPPER(REPLACE(registration_no, ' ', '')) = UPPER(REPLACE(:reg, ' ', ''))
                  LIMIT 1"
            );
            $stmt->execute([':reg' => $registration]);
            $company = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($company) {
                return $company;
            }
        }

        $name = trim((string) ($data['company_name'] ?? ''));
        if ($name !== '') {
            $stmt = $this->db->prepare('SELECT id, name, registration_no FROM companies WHERE LOWER(name) = LOWER(:name) LIMIT 1');
            $stmt->execute([':name' => $name]);
            $company = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($company) {
                return $company;
            }
        }

        return null;
    }

    private function findMembership(int $companyId, int $programId): ?array
    {
        $stmt = $this->db->prepare(
            'SELECT id, cohort_id, status FROM categories_item
              WHERE company_id = :company AND program_id = :program
              ORDER BY id LIMIT 1'
        );
        $stmt->execute([':company' => $companyId, ':program' => $programId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return $row ?: null;
    }

    /** The program's most-used cohort, then its first cohort. */
    private function resolveCohort(int $programId): int
    {
        $stmt = $this->db->prepare(
            'SELECT cohort_id, COUNT(*) AS n FROM categories_item
              WHERE program_id = :program
              GROUP BY cohort_id ORDER BY n DESC, cohort_id ASC LIMIT 1'
        );
        $stmt->execute([':program' => $programId]);
        $cohortId = $stmt->fetchColumn();

        if ($cohortId === false) {
            $stmt = $this->db->prepare(
                "SELECT id FROM categories WHERE type = 'cohort' AND parent_id = :program ORDER BY id LIMIT 1"
            );
            $stmt->execute([':program' => $programId]);
            $cohortId = $stmt->fetchColumn();
        }

        if ($cohortId === false) {
            throw new InvalidArgumentException(
                "Program {$programId} has no cohort. Create a cohort before approving applications."
            );
        }

        return (int) $cohortId;
    }

    private function assertCohortBelongsToProgram(int $cohortId, int $programId): void
    {
        $stmt = $this->db->prepare(
            "SELECT id FROM categories
              WHERE id = :id AND type = 'cohort' AND parent_id = :program LIMIT 1"
        );
        $stmt->execute([':id' => $cohortId, ':program' => $programId]);

        if (!$stmt->fetchColumn()) {
            throw new InvalidArgumentException(
                "Cohort {$cohortId} does not belong to program {$programId}."
            );
        }
    }

    /** Period from the application's own columns, then its intake date. */
    private function resolvePeriod(array $application, array $data, int $tenantId, int $programId): array
    {
        if ($application['financial_year_id'] !== null && $application['quarter'] !== null) {
            return [
                'financial_year_id' => (int) $application['financial_year_id'],
                'fiscal_calendar_id' => $application['fiscal_calendar_id'] !== null
                    ? (int) $application['fiscal_calendar_id']
                    : (int) Settings::calendarFor($this->db, $tenantId, $programId)['id'],
                'quarter' => (int) $application['quarter'],
                'label' => '',
            ];
        }

        $date = (string) ($application['period_date']
            ?? $data['period_date']
            ?? $data['intake_date']
            ?? (new DateTimeImmutable('now', new DateTimeZone('Africa/Johannesburg')))->format('Y-m-d'));

        $period = Settings::periodFor($this->db, $date, $tenantId, $programId);

        if ($period['financial_year_id'] === null) {
            Settings::ensureFinancialYears(
                $this->db,
                (int) $period['calendar_id'],
                (int) $period['start_month'],
                (int) $period['fy_start_year'],
                (int) $period['fy_start_year']
            );
            $period['financial_year_id'] = Settings::financialYearId(
                $this->db,
                (int) $period['calendar_id'],
                (int) $period['fy_start_year']
            );
        }

        if ($period['financial_year_id'] === null) {
            throw new InvalidArgumentException(
                'No financial year exists for ' . $period['label'] . '.'
            );
        }

        return [
            'financial_year_id' => (int) $period['financial_year_id'],
            'fiscal_calendar_id' => (int) $period['calendar_id'],
            'quarter' => (int) $period['quarter'],
            'label' => (string) $period['label'],
        ];
    }

    /* ---------------------------------------------------------------------
     * Writes
     * ------------------------------------------------------------------ */

    private function createCompany(array $plan, array $data): int
    {
        $director = is_array($data['directors'][0] ?? null) ? $data['directors'][0] : [];
        $contactPerson = trim(trim((string) ($director['name'] ?? '')) . ' ' . trim((string) ($director['surname'] ?? '')));
        $contactNumber = trim((string) ($director['cell_phone'] ?? $director['phone'] ?? ''));
        $address = trim(((string) ($data['address_line1'] ?? '')) . ' ' . ((string) ($data['address_line2'] ?? '')));

        $insert = $this->db->prepare(
            'INSERT INTO companies
                (tenant_id, contact_person, name, registration_no, contact_number,
                 email_address, address, city, suburb, industry_id)
             VALUES
                (:tenant, :contact_person, :name, :registration, :contact_number,
                 :email, :address, :city, :suburb, :industry_id)'
        );
        $insert->execute([
            ':tenant' => Settings::tenantId($this->db),
            ':contact_person' => $contactPerson !== '' ? $contactPerson : null,
            ':name' => $plan['company_name'],
            ':registration' => $plan['registration_number'] !== '' ? $plan['registration_number'] : null,
            ':contact_number' => $contactNumber !== '' ? $contactNumber : null,
            ':email' => ($data['email_address'] ?? null) ?: null,
            ':address' => $address !== '' ? $address : null,
            ':city' => ($data['city'] ?? null) ?: null,
            ':suburb' => ($data['suburb'] ?? null) ?: null,
            ':industry_id' => ($data['industry_id'] ?? null) ?: null,
        ]);

        return (int) $this->db->lastInsertId();
    }

    private function linkApplication(int $applicationId, int $companyId): void
    {
        $stmt = $this->db->prepare(
            "UPDATE nodes SET company_id = :company WHERE id = :id AND type = 'grant_application'"
        );
        $stmt->execute([':company' => $companyId, ':id' => $applicationId]);
    }

    /** Reuse the membership when it exists, reactivating it when it lapsed. */
    private function ensureMembership(array $plan, ?int $addedByUserId): int
    {
        if ($plan['membership_id'] !== null) {
            if ($plan['membership_status'] !== 'active') {
                $stmt = $this->db->prepare(
                    "UPDATE categories_item
                        SET status = 'active',
                            left_at = NULL,
                            joined_at = COALESCE(joined_at, NOW())
                      WHERE id = :id"
                );
                $stmt->execute([':id' => (int) $plan['membership_id']]);
            }

            return (int) $plan['membership_id'];
        }

        $stmt = $this->db->prepare(
            "INSERT INTO categories_item
                (tenant_id, cohort_id, program_id, client_id, fiscal_calendar_id,
                 financial_year_id, quarter, company_id, status, joined_at, notes, added_by_user_id)
             VALUES
                (:tenant, :cohort, :program, :client, :calendar,
                 :financial_year, :quarter, :company, 'active', NOW(), :notes, :added_by)"
        );
        $stmt->execute([
            ':tenant' => Settings::tenantId($this->db),
            ':cohort' => (int) $plan['cohort_id'],
            ':program' => (int) $plan['program_id'],
            ':client' => $plan['client_id'],
            ':calendar' => (int) $plan['fiscal_calendar_id'],
            ':financial_year' => (int) $plan['financial_year_id'],
            ':quarter' => (int) $plan['quarter'],
            ':company' => (int) $plan['company_id'],
            ':notes' => "Created from approved application #{$plan['application_id']}",
            ':added_by' => $addedByUserId,
        ]);

        return (int) $this->db->lastInsertId();
    }

    private function toArray(mixed $value): array
    {
        if (is_string($value)) {
            $decoded = json_decode($value, true);
            return is_array($decoded) ? $decoded : [];
        }

        return json_decode(json_encode($value), true) ?? [];
    }
}
