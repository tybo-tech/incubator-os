<?php
declare(strict_types=1);

/**
 * POST - update a product/service offering.
 *
 * PATCH semantics: only the supplied fields are written. A field named in
 * `clear_fields` is set to NULL; an absent field is left untouched.
 *
 * Authorization: an authenticated session AND company access. The company is
 * resolved from the route, never from the request body.
 */

include_once '../../../config/Database.php';
include_once '../../../core/Infrastructure/TransactionManager.php';
include_once '../../../helpers/AuthGuard.php';
include_once '../../../capabilities/company/Contracts/ProfileValidationException.php';
include_once '../../../capabilities/company/Contracts/Responses/CommandResult.php';
include_once '../../../capabilities/company/Contracts/Requests/UpdateProductServiceRequest.php';
include_once '../../../capabilities/company/Contracts/Projections/ProductServiceSummary.php';
include_once '../../../capabilities/company/Services/ProductServiceValidator.php';
include_once '../../../capabilities/company/Application/Commands/UpdateProductService.php';
include_once '../../../capabilities/company/Repository/CompanyProductRepository.php';

$id = (int)($_GET['id'] ?? 0);
if (!$id) { http_response_code(400); echo json_encode(['error' => 'id is required']); exit; }

$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input)) { http_response_code(400); echo json_encode(['error' => 'Request body is required']); exit; }

$clearFields = $input['clear_fields'] ?? [];
if (!is_array($clearFields)) {
    http_response_code(400);
    echo json_encode(['error' => 'clear_fields must be an array of field names']);
    exit;
}

try {
    $db = (new Database())->connect();
    $actor = auth_require_user($db);
    auth_require_company_access($actor, $id);

    $request = new UpdateProductServiceRequest(
        productServiceId: isset($input['product_service_id']) ? (int)$input['product_service_id'] : null,
        kind: $input['kind'] ?? null,
        name: $input['name'] ?? null,
        description: $input['description'] ?? null,
        unitPrice: isset($input['unit_price']) && $input['unit_price'] !== '' ? (float)$input['unit_price'] : null,
        priceBasis: $input['price_basis'] ?? null,
        priceNotes: $input['price_notes'] ?? null,
        currency: $input['currency'] ?? null,
        targetSegment: $input['target_segment'] ?? null,
        sortOrder: isset($input['sort_order']) ? (int)$input['sort_order'] : null,
        clearFields: array_values(array_map('strval', $clearFields)),
    );

    $result = (new UpdateProductService(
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
