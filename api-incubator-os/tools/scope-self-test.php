<?php
/**
 * Program scope and approval self-test (CLI only).
 *
 * Proves two ends of the same contract:
 *   - an application cannot be written without a program, and the server
 *     stamps the calendar, financial year, quarter and period date;
 *   - moving an application into a success stage creates or links the company
 *     and activates the membership in one transaction.
 *
 * Everything runs inside a transaction that is rolled back, so the database is
 * left exactly as it was found.
 *
 *   podman exec incubator-os-container php /var/www/html/tools/scope-self-test.php
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../config/Database.php';
require_once __DIR__ . '/../models/Node.php';
require_once __DIR__ . '/../helpers/Scope.php';
require_once __DIR__ . '/../services/grant-applications/GrantApplicationService.php';

$failures = 0;
$checks = 0;

function expect(string $label, mixed $actual, mixed $expected): void
{
    global $failures, $checks;
    $checks++;

    if ($actual === $expected) {
        fwrite(STDOUT, sprintf(
            "PASS  %-62s %s\n",
            $label,
            is_array($actual) ? json_encode($actual) : (string) $actual
        ));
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

$database = new Database();
$db = $database->connect();

if (!$db instanceof PDO) {
    fwrite(STDERR, "Could not connect to the database.\n");
    exit(1);
}

$programId = (int) $db->query(
    "SELECT id FROM categories WHERE type = 'program' AND name = 'Grant Funding 2026' LIMIT 1"
)->fetchColumn();

if ($programId === 0) {
    $programId = (int) $db->query(
        "SELECT id FROM categories WHERE type = 'program' ORDER BY id LIMIT 1"
    )->fetchColumn();
}

if ($programId === 0) {
    fwrite(STDERR, "No program exists. Run the tenant/program migration first.\n");
    exit(1);
}

// ---------------------------------------------------------------------------
// Scope: rejection without a program.
// ---------------------------------------------------------------------------

try {
    Scope::forWrite($db, 'grant_application', ['data' => ['company_name' => 'Scope test']]);
    expect('Scope: application without program', 'accepted', 'rejected');
} catch (InvalidArgumentException) {
    expect('Scope: application without program', 'rejected', 'rejected');
}

try {
    Scope::forWrite($db, 'grant_application', [
        'program_id' => 999999,
        'data' => ['company_name' => 'Scope test'],
    ]);
    expect('Scope: unknown program', 'accepted', 'rejected');
} catch (InvalidArgumentException) {
    expect('Scope: unknown program', 'rejected', 'rejected');
}

$unscoped = Scope::forWrite($db, 'note', ['data' => []]);
expect('Scope: non-program type writes no columns', $unscoped['columns'], []);

// ---------------------------------------------------------------------------
// Scope: the server owns the period.
// ---------------------------------------------------------------------------

$scope = Scope::forWrite($db, 'grant_application', [
    'program_id' => $programId,
    'period_date' => '2026-11-29',
    'data' => ['company_name' => 'Scope test'],
]);

expect('Scope: program stamped', $scope['columns']['program_id'], $programId);
expect('Scope: calendar stamped', $scope['columns']['fiscal_calendar_id'] > 0, true);
expect('Scope: financial year stamped', $scope['columns']['financial_year_id'] !== null, true);
expect('Scope: quarter stamped', $scope['columns']['quarter'], 3);
expect('Scope: period date stamped', $scope['columns']['period_date'], '2026-11-29');

// ---------------------------------------------------------------------------
// Approval: company and membership in one write.
// ---------------------------------------------------------------------------

$marker = 'Scope Self Test ' . date('YmdHis');
$registration = 'SCOPE/TEST/' . date('His');

$db->beginTransaction();

try {
    $node = new Node($db);

    $application = $node->add(
        'grant_application',
        [
            'company_name' => $marker,
            'registration_number' => $registration,
            'workflow_id' => 'grant-2026',
            'status' => 'applied',
            'status_history' => [['status' => 'applied', 'timestamp' => date('c')]],
            'directors' => [[
                'name' => 'Scope',
                'surname' => 'Tester',
                'cell_phone' => '0000000000',
            ]],
        ],
        null,
        null,
        null,
        null,
        $scope['columns']
    );

    expect('Write: application created', is_array($application) && $application['id'] > 0, true);
    expect('Write: program column', (int) $application['program_id'], $programId);
    expect('Write: quarter column', (int) $application['quarter'], 3);

    $service = new GrantApplicationService($node);
    $result = $service->updateApplication((int) $application['id'], [
        'status' => 'approved',
        'status_history' => [
            ['status' => 'applied', 'timestamp' => date('c')],
            ['status' => 'approved', 'timestamp' => date('c')],
        ],
    ]);

    expect('Approval: promotion reported', isset($result['promotion']), true);
    expect('Approval: application linked to company', (int) $result['company_id'] > 0, true);

    $companyId = (int) $result['company_id'];
    $membershipId = (int) ($result['promotion']['membership_id'] ?? 0);

    expect('Approval: membership created', $membershipId > 0, true);

    $membership = $db->prepare(
        'SELECT status, program_id, financial_year_id, quarter
           FROM categories_item WHERE id = :id'
    );
    $membership->execute([':id' => $membershipId]);
    $row = $membership->fetch(PDO::FETCH_ASSOC);

    expect('Membership: active', $row['status'] ?? null, 'active');
    expect('Membership: program', (int) ($row['program_id'] ?? 0), $programId);
    expect('Membership: period copied from application', (int) ($row['quarter'] ?? 0), 3);

    // A later edit must not create a second membership.
    $service->updateApplication((int) $application['id'], ['status_history' => [
        ['status' => 'approved', 'timestamp' => date('c')],
    ]]);

    $count = $db->prepare(
        'SELECT COUNT(*) FROM categories_item WHERE company_id = :company AND program_id = :program'
    );
    $count->execute([':company' => $companyId, ':program' => $programId]);
    expect('Approval: no duplicate membership', (int) $count->fetchColumn(), 1);
} catch (Throwable $exception) {
    fwrite(STDERR, 'Test failed with an exception: ' . $exception->getMessage() . "\n");
    $failures++;
} finally {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
}

$leftover = $db->prepare("SELECT COUNT(*) FROM nodes WHERE type = 'grant_application' AND data->>'$.company_name' = :name");
$leftover->execute([':name' => $marker]);
expect('Cleanup: test application rolled back', (int) $leftover->fetchColumn(), 0);

fwrite(STDOUT, "\n");
fwrite(STDOUT, $failures === 0
    ? "ALL {$checks} CHECKS PASSED\n"
    : "{$failures} OF {$checks} CHECKS FAILED\n");

exit($failures === 0 ? 0 : 1);
