<?php
declare(strict_types=1);

/**
 * GET api/grant-applications/queries/get-application-scope.php?applicantId=123
 *
 * The scope of one application: which program and funder it belongs to, which
 * cycle and quarter, the stage and its outcome, and the membership it produced
 * (if it has been approved).
 *
 * The application detail screen shows this so nobody has to guess whether a
 * record is in a cycle, or whether approval actually created a member.
 */

include_once '../../../config/Database.php';
include_once '../../../models/Node.php';
include_once '../../../helpers/Period.php';
include_once '../../../helpers/Settings.php';

$applicantId = (int) ($_GET['applicantId'] ?? 0);

if (!$applicantId) {
    http_response_code(400);
    echo json_encode(['error' => 'applicantId is required']);
    exit;
}

try {
    $db = (new Database())->connect();

    $stmt = $db->prepare(
        "SELECT id, company_id, program_id, fiscal_calendar_id, financial_year_id,
                quarter, period_date, data
           FROM nodes
          WHERE id = :id AND type = 'grant_application'
          LIMIT 1"
    );
    $stmt->execute([':id' => $applicantId]);
    $application = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$application) {
        http_response_code(404);
        echo json_encode(['error' => 'Application not found']);
        exit;
    }

    $data = json_decode((string) $application['data'], true);
    $data = is_array($data) ? $data : [];

    $programId = $application['program_id'] !== null ? (int) $application['program_id'] : null;
    $companyId = $application['company_id'] !== null ? (int) $application['company_id'] : null;
    $tenantId = Settings::tenantId($db);

    /* ---------------------------------------------------------------------
     * Program and funder
     * ------------------------------------------------------------------ */

    $program = null;
    if ($programId !== null) {
        $programStmt = $db->prepare(
            'SELECT c.id, c.name, c.parent_id, p.name AS client_name
               FROM categories c
               LEFT JOIN categories p ON p.id = c.parent_id
              WHERE c.id = :id AND c.type = \'program\'
              LIMIT 1'
        );
        $programStmt->execute([':id' => $programId]);
        $row = $programStmt->fetch(PDO::FETCH_ASSOC);
        if ($row) {
            $program = [
                'id' => (int) $row['id'],
                'name' => $row['name'],
                'client_id' => $row['parent_id'] !== null ? (int) $row['parent_id'] : null,
                'client_name' => $row['client_name'] ?? null,
            ];
        }
    }

    /* ---------------------------------------------------------------------
     * Cycle and quarter
     * ------------------------------------------------------------------ */

    $calendar = null;
    if ($programId !== null) {
        $calendar = Settings::calendarFor($db, $tenantId, $programId);
    }

    $financialYear = null;
    if ($application['financial_year_id'] !== null) {
        $yearStmt = $db->prepare(
            'SELECT id, name, fy_start_year, fy_end_year FROM financial_years WHERE id = :id LIMIT 1'
        );
        $yearStmt->execute([':id' => (int) $application['financial_year_id']]);
        $financialYear = $yearStmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    $label = '';
    if ($financialYear) {
        $label = Period::label(
            (int) $financialYear['fy_start_year'],
            (int) $financialYear['fy_end_year'],
            [],
            $calendar['label_format'] ?? 'FY {start}/{end_short}'
        );
    } elseif ($application['period_date'] !== null) {
        $period = Settings::periodFor(
            $db,
            (string) $application['period_date'],
            $tenantId,
            $programId
        );
        $label = (string) $period['label'];
    }

    $quarter = $application['quarter'] !== null ? (int) $application['quarter'] : null;

    /* ---------------------------------------------------------------------
     * Stage and outcome
     * ------------------------------------------------------------------ */

    $statusKey = (string) ($data['status'] ?? '');
    $workflowId = (string) ($data['workflow_id'] ?? 'grant-2026');
    $stage = null;

    $node = new Node($db);
    foreach ($node->getByType('grant_workflow') as $workflow) {
        $definition = json_decode(json_encode($workflow['data']), true) ?? [];
        if ((string) ($definition['id'] ?? '') !== $workflowId) {
            continue;
        }

        foreach (($definition['stages'] ?? []) as $candidate) {
            if ((string) ($candidate['key'] ?? '') !== $statusKey) {
                continue;
            }

            $outcome = array_key_exists('outcome', $candidate)
                ? (string) $candidate['outcome']
                : match ($statusKey) {
                    'approved' => 'success',
                    'declined' => 'failure',
                    default => null,
                };

            $stage = [
                'key' => $statusKey,
                'label' => $candidate['label'] ?? $statusKey,
                'color' => $candidate['color'] ?? 'gray',
                'type' => $candidate['type'] ?? 'review',
                'outcome' => $outcome,
            ];
            break 2;
        }
    }

    if ($stage === null && $statusKey !== '') {
        $stage = [
            'key' => $statusKey,
            'label' => $statusKey,
            'color' => 'gray',
            'type' => 'review',
            'outcome' => match ($statusKey) {
                'approved' => 'success',
                'declined' => 'failure',
                default => null,
            },
        ];
    }

    /* ---------------------------------------------------------------------
     * Membership produced by approval
     * ------------------------------------------------------------------ */

    $membership = null;
    if ($companyId !== null && $programId !== null) {
        $membershipStmt = $db->prepare(
            'SELECT ci.id, ci.status, ci.joined_at, ci.left_at, ci.cohort_id, co.name AS cohort_name
               FROM categories_item ci
               LEFT JOIN categories co ON co.id = ci.cohort_id
              WHERE ci.company_id = :company AND ci.program_id = :program
              ORDER BY ci.id
              LIMIT 1'
        );
        $membershipStmt->execute([':company' => $companyId, ':program' => $programId]);
        $row = $membershipStmt->fetch(PDO::FETCH_ASSOC);

        if ($row) {
            $membership = [
                'id' => (int) $row['id'],
                'status' => $row['status'],
                'cohort_id' => $row['cohort_id'] !== null ? (int) $row['cohort_id'] : null,
                'cohort_name' => $row['cohort_name'] ?? null,
                'joined_at' => $row['joined_at'],
                'left_at' => $row['left_at'],
            ];
        }
    }

    echo json_encode([
        'application_id' => $applicantId,
        'program' => $program,
        'cycle' => [
            'financial_year_id' => $application['financial_year_id'] !== null
                ? (int) $application['financial_year_id']
                : null,
            'name' => $financialYear['name'] ?? null,
            'label' => $label,
            'quarter' => $quarter,
            'quarter_label' => $quarter !== null ? 'Q' . $quarter : null,
            'period_date' => $application['period_date'],
            'calendar_id' => $application['fiscal_calendar_id'] !== null
                ? (int) $application['fiscal_calendar_id']
                : null,
            'calendar_name' => $calendar['name'] ?? null,
        ],
        'stage' => $stage,
        'membership' => $membership,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
} catch (Throwable $exception) {
    http_response_code(400);
    echo json_encode(['error' => $exception->getMessage()]);
}
