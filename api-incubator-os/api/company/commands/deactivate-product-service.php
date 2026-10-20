<?php
declare(strict_types=1);

/**
 * POST - deactivate (soft-delete) a product/service offering.
 *
 * The row stays readable so revisions, reports and future submissions never
 * point at a vanished row. It is excluded from the completeness projection.
 *
 * Authorization: an authenticated session AND company access. The company is
 * resolved from the route, never from the request body.
 */

include_once '../../../config/Database.php';
include_once '../../../core/Infrastructure/TransactionManager.php';
include_once '../../../helpers/AuthGuard.php';
include_once '../../../capabilities/company/Contracts/ProfileValidationException.php';
include_once '../../../capabilities/company/Contracts/Responses/CommandResult.php';
include_once '../../../capabilities/company/Contracts/Requests/DeactivateProductServiceRequest.php';
include_once '../../../capabilities/company/Contracts/Projections/ProductServiceSummary.php';
include_once '../../../capabilities/company/Application/Commands/DeactivateProductService.php';
include_once '../../../capabilities/company/Repository/CompanyProductRepository.php';

$id = (int)($_GET['id'] ?? 0);
if (!$id) { http_response_code(400); echo json_encode(['error' => 'id is required']); exit; }

$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input)) { http_response_code(400); echo json_encode(['error' => 'Request body is required']); exit; }

try {
    $db = (new Database())->connect();
    $actor = auth_require_user($db);
    auth_require_company_access($actor, $id);

    $request = new DeactivateProductServiceRequest(
        productServiceId: isset($input['product_service_id']) ? (int)$input['product_service_id'] : null,
    );

    $result = (new DeactivateProductService(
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
