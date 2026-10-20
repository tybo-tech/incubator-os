<?php
declare(strict_types=1);

/**
 * POST - update the company profile.
 *
 * PATCH semantics. A supplied value is written; an absent field is left
 * untouched. To CLEAR an optional field, send it as an explicit `null` (or
 * list it in `clear_fields`) - `null` on its own means "not supplied" for
 * every other field, so the two cases are distinguished here rather than
 * guessed at.
 *
 * Authorization: an authenticated session AND company access. The company is
 * resolved from the route, never from the request body.
 */

include_once '../../../config/Database.php';
include_once '../../../core/Infrastructure/TransactionManager.php';
include_once '../../../helpers/AuthGuard.php';
include_once '../../../capabilities/company/Contracts/ProfileValidationException.php';
include_once '../../../capabilities/company/Contracts/Responses/CommandResult.php';
include_once '../../../capabilities/company/Contracts/Requests/UpdateProfileRequest.php';
include_once '../../../capabilities/company/Contracts/Projections/ProductServiceSummary.php';
include_once '../../../capabilities/company/Application/Commands/UpdateProfile.php';
include_once '../../../capabilities/company/Repository/CompanyRepository.php';
include_once '../../../capabilities/company/Repository/CompanyProductRepository.php';
include_once '../../../capabilities/company/Repository/ProfileRevisionRepository.php';

$id = (int)($_GET['id'] ?? 0);
if (!$id) { http_response_code(400); echo json_encode(['error' => 'id is required']); exit; }

$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input)) { http_response_code(400); echo json_encode(['error' => 'Request body is required']); exit; }

// Booleans must be readable as false, not "missing" - null means "leave unchanged".
$toBool = static function ($value): ?bool {
    if ($value === null || $value === '') return null;
    return filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
};

// A field sent as an explicit null is a CLEAR. Everything absent is untouched.
$clearFields = [];
$explicitClear = $input['clear_fields'] ?? [];
if (is_array($explicitClear)) {
    foreach ($explicitClear as $field) {
        $clearFields[] = (string)$field;
    }
}
foreach (UpdateProfileRequest::clearableFields() as $field) {
    if (array_key_exists($field, $input) && $input[$field] === null) {
        $clearFields[] = $field;
    }
}
$clearFields = array_values(array_unique($clearFields));

try {
    $db = (new Database())->connect();
    $actor = auth_require_user($db);
    auth_require_company_access($actor, $id);

    $request = new UpdateProfileRequest(
        name: $input['name'] ?? null,
        registrationNo: $input['registration_no'] ?? null,
        tradingName: $input['trading_name'] ?? null,
        contactPerson: $input['contact_person'] ?? null,
        contactNumber: $input['contact_number'] ?? null,
        emailAddress: $input['email_address'] ?? null,
        city: $input['city'] ?? null,
        suburb: $input['suburb'] ?? null,
        address: $input['address'] ?? null,
        businessLocation: $input['business_location'] ?? null,
        serviceOffering: $input['service_offering'] ?? null,
        bbbeeLevel: $input['bbbee_level'] ?? null,
        industryId: $input['industry_id'] ?? null,
        hasValidBbbee: $toBool($input['has_valid_bbbbee'] ?? null),
        hasTaxClearance: $toBool($input['has_tax_clearance'] ?? null),
        isSarsRegistered: $toBool($input['is_sars_registered'] ?? null),
        hasCipcRegistration: $toBool($input['has_cipc_registration'] ?? null),
        cipcStatus: $input['cipc_status'] ?? null,
        description: $input['description'] ?? null,
        buyerType: $input['buyer_type'] ?? null,
        targetMarket: $input['target_market'] ?? null,
        website: $input['website'] ?? null,
        foundedYear: isset($input['founded_year']) && $input['founded_year'] !== '' ? (int)$input['founded_year'] : null,
        clearFields: $clearFields,
    );

    $result = (new UpdateProfile(
        new CompanyRepository($db),
        new TransactionManager($db),
        new ProfileRevisionRepository($db),
        new CompanyProductRepository($db),
    ))->execute($id, $request, (int)($actor['id'] ?? 0));

    echo json_encode($result);
} catch (ProfileValidationException $e) {
    http_response_code(400);
    echo json_encode(['error' => $e->getMessage(), 'errors' => $e->errors]);
} catch (Exception $e) {
    http_response_code(400);
    echo json_encode(['error' => $e->getMessage()]);
}
