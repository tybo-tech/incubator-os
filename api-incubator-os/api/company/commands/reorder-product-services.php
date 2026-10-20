<?php
declare(strict_types=1);

/**
 * POST - reorder a company's product/service offerings.
 *
 * The submitted array order becomes sort_order 0..n-1. Ids belonging to
 * another company are ignored, never written.
 *
 * Authorization: an authenticated session AND company access. The company is
 * resolved from the route, never from the request body.
 */

include_once '../../../config/Database.php';
include_once '../../../core/Infrastructure/TransactionManager.php';
include_once '../../../helpers/AuthGuard.php';
include_once '../../../capabilities/company/Contracts/ProfileValidationException.php';
include_once '../../../capabilities/company/Contracts/Responses/CommandResult.php';
include_once '../../../capabilities/company/Contracts/Requests/ReorderProductServicesRequest.php';
include_once '../../../capabilities/company/Contracts/Projections/ProductServiceSummary.php';
include_once '../../../capabilities/company/Application/Commands/ReorderProductServices.php';
include_once '../../../capabilities/company/Repository/CompanyProductRepository.php';

$id = (int)($_GET['id'] ?? 0);
if (!$id) { http_response_code(400); echo json_encode(['error' => 'id is required']); exit; }

$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input)) { http_response_code(400); echo json_encode(['error' => 'Request body is required']); exit; }

$orderedIds = $input['ordered_ids'] ?? [];
if (!is_array($orderedIds)) {
    http_response_code(400);
    echo json_encode(['error' => 'ordered_ids must be an array of offering ids']);
    exit;
}

try {
    $db = (new Database())->connect();
    $actor = auth_require_user($db);
    auth_require_company_access($actor, $id);

    $request = new ReorderProductServicesRequest(
        orderedIds: array_values(array_map('intval', $orderedIds)),
    );

    $result = (new ReorderProductServices(
        new CompanyProductRepository($db),
        new TransactionManager($db),
    ))->execute($id, $request, (int)($actor['id'] ?? 0));

    echo json_encode($result);
} catch (ProfileValidationException $e) {
    http_response_code(400);
    echo json_encode(['error' => $e->getMessage(), 'errors' => $e->errors]);
} catch (Exception $e) {
    http_response_code(400);
    echo json_encode(['error' => $e->getMessage()]);
}
