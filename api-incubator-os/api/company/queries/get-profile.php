<?php
declare(strict_types=1);

/**
 * GET the complete company profile.
 *
 * One call: identity + positioning, the resolved sector path, the offerings,
 * the completeness projection and the latest revision.
 *
 * Authorization: an authenticated session AND company access. The company is
 * resolved from the route, never from the request body.
 */

include_once '../../../config/Database.php';
include_once '../../../core/Infrastructure/TransactionManager.php';
include_once '../../../helpers/AuthGuard.php';
include_once '../../../capabilities/company/Contracts/Responses/CompanyProfileResponse.php';
include_once '../../../capabilities/company/Contracts/Projections/ProductServiceSummary.php';
include_once '../../../capabilities/company/Contracts/Projections/ProfileCompleteness.php';
include_once '../../../capabilities/company/Application/Queries/GetProfile.php';
include_once '../../../capabilities/company/Repository/CompanyRepository.php';
include_once '../../../capabilities/company/Repository/CompanyProductRepository.php';
include_once '../../../capabilities/company/Repository/IndustryRepository.php';
include_once '../../../capabilities/company/Repository/ProfileRevisionRepository.php';

$id = (int)($_GET['id'] ?? 0);
if (!$id) { http_response_code(400); echo json_encode(['error' => 'id is required']); exit; }

try {
    $db = (new Database())->connect();
    $actor = auth_require_user($db);
    auth_require_company_access($actor, $id);

    $result = (new GetProfile(
        new CompanyRepository($db),
        new CompanyProductRepository($db),
        new IndustryRepository($db),
        new ProfileRevisionRepository($db),
    ))->execute($id);

    echo json_encode($result);
} catch (Exception $e) {
    http_response_code(400);
    echo json_encode(['error' => $e->getMessage()]);
}
