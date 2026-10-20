<?php
declare(strict_types=1);

/**
 * POST - create a product/service offering for a company.
 *
 * Authorization: an authenticated session AND company access. The company is
 * resolved from the route, never from the request body.
 */

include_once '../../../config/Database.php';
include_once '../../../core/Infrastructure/TransactionManager.php';
include_once '../../../helpers/AuthGuard.php';
include_once '../../../capabilities/company/Contracts/ProfileValidationException.php';
include_once '../../../capabilities/company/Contracts/Responses/CommandResult.php';
include_once '../../../capabilities/company/Contracts/Requests/CreateProductServiceRequest.php';
include_once '../../../capabilities/company/Contracts/Projections/ProductServiceSummary.php';
include_once '../../../capabilities/company/Services/ProductServiceValidator.php';
include_once '../../../capabilities/company/Application/Commands/CreateProductService.php';
include_once '../../../capabilities/company/Repository/CompanyProductRepository.php';

$id = (int)($_GET['id'] ?? 0);
if (!$id) { http_response_code(400); echo json_encode(['error' => 'id is required']); exit; }

$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input)) { http_response_code(400); echo json_encode(['error' => 'Request body is required']); exit; }

try {
    $db = (new Database())->connect();
    $actor = auth_require_user($db);
    auth_require_company_access($actor, $id);

    $request = new CreateProductServiceRequest(
        kind: $input['kind'] ?? null,
        name: $input['name'] ?? null,
        description: $input['description'] ?? null,
        unitPrice: isset($input['unit_price']) && $input['unit_price'] !== '' ? (float)$input['unit_price'] : null,
        priceBasis: $input['price_basis'] ?? null,
        priceNotes: $input['price_notes'] ?? null,
        currency: $input['currency'] ?? null,
        targetSegment: $input['target_segment'] ?? null,
        sortOrder: isset($input['sort_order']) ? (int)$input['sort_order'] : null,
    );

    $result = (new CreateProductService(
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
