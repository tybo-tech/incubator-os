<?php
declare(strict_types=1);

/**
 * Sprint 013 Phase 2 - Company Profile 360 backend suite.
 *
 * Runs against the LOCAL MySQL database using a dedicated fixture company, so
 * real data is never touched. The fixture is removed at the end.
 *
 * Proves:
 *   1. Completeness fixture scores: empty profile 0, contact + location 25,
 *      fully populated with priced offerings 100, one unpriced offering loses
 *      the 10 pricing weight.
 *   2. Deactivated offerings are excluded from completeness.
 *   3. A custom price basis with no price notes is refused.
 *   4. Profile update validation: description length, buyer type enum,
 *      website format, founded year range - each returns a field-keyed error.
 *   5. PATCH semantics: an absent field is untouched, a supplied value is
 *      written, an explicit null CLEARS a clearable field.
 *   6. A no-op update writes NO revision; an accepted update writes exactly
 *      one, with a monotonic revision_no.
 *   7. Cross-company access: an offering of another company can never be
 *      read, updated, deactivated or reordered through this company's
 *      commands.
 *
 * Run:
 *   php api-incubator-os/tests/CompanyProfile360.php
 */

error_reporting(E_ALL);
ini_set('display_errors', '1');

$root = dirname(__DIR__);
require_once $root . '/config/Database.php';
require_once $root . '/core/Infrastructure/TransactionManager.php';
require_once $root . '/helpers/AuthGuard.php';
require_once $root . '/capabilities/company/Contracts/ProfileValidationException.php';
require_once $root . '/capabilities/company/Contracts/Responses/CommandResult.php';
require_once $root . '/capabilities/company/Contracts/Responses/CompanyOverviewResponse.php';
require_once $root . '/capabilities/company/Contracts/Responses/CompanyProfileResponse.php';
require_once $root . '/capabilities/company/Contracts/Projections/DirectorSummary.php';
require_once $root . '/capabilities/company/Contracts/Projections/OwnershipSummary.php';
require_once $root . '/capabilities/company/Contracts/Projections/FinancialSummary.php';
require_once $root . '/capabilities/company/Contracts/Projections/ProductServiceSummary.php';
require_once $root . '/capabilities/company/Contracts/Projections/ProfileCompleteness.php';
require_once $root . '/capabilities/company/Contracts/Requests/UpdateProfileRequest.php';
require_once $root . '/capabilities/company/Contracts/Requests/CreateProductServiceRequest.php';
require_once $root . '/capabilities/company/Contracts/Requests/UpdateProductServiceRequest.php';
require_once $root . '/capabilities/company/Contracts/Requests/DeactivateProductServiceRequest.php';
require_once $root . '/capabilities/company/Contracts/Requests/ReorderProductServicesRequest.php';
require_once $root . '/capabilities/company/Services/ProductServiceValidator.php';
require_once $root . '/capabilities/company/Application/Queries/GetProfile.php';
require_once $root . '/capabilities/company/Application/Queries/GetOverview.php';
require_once $root . '/capabilities/company/Application/Commands/UpdateProfile.php';
require_once $root . '/capabilities/company/Application/Commands/CreateProductService.php';
require_once $root . '/capabilities/company/Application/Commands/UpdateProductService.php';
require_once $root . '/capabilities/company/Application/Commands/DeactivateProductService.php';
require_once $root . '/capabilities/company/Application/Commands/ReorderProductServices.php';
require_once $root . '/capabilities/company/Repository/CompanyRepository.php';
require_once $root . '/capabilities/company/Repository/UserRepository.php';
require_once $root . '/capabilities/company/Repository/CompanyProductRepository.php';
require_once $root . '/capabilities/company/Repository/ProfileRevisionRepository.php';
require_once $root . '/capabilities/company/Repository/IndustryRepository.php';

$pass = 0;
$fail = 0;
$failures = [];

function check(string $name, bool $ok, string $detail = ''): void
{
    global $pass, $fail, $failures;
    if ($ok) {
        $pass++;
        echo "  [PASS] {$name}\n";
        return;
    }
    $fail++;
    $failures[] = $name . ($detail !== '' ? " -- {$detail}" : '');
    echo "  [FAIL] {$name}" . ($detail !== '' ? " -- {$detail}" : '') . "\n";
}

function section(string $t): void
{
    echo "\n-- {$t} --\n";
}

/** Runs the callable and returns the throwable it raised, or null. */
function expectThrow(callable $fn): ?Throwable
{
    try {
        $fn();
        return null;
    } catch (Throwable $e) {
        return $e;
    }
}

/** @param array<string,string> $errors */
function hasFieldError(array $errors, string $field): bool
{
    return array_key_exists($field, $errors);
}

$db = (new Database())->connect();
$companyRepo = new CompanyRepository($db);
$productRepo = new CompanyProductRepository($db);
$revisionRepo = new ProfileRevisionRepository($db);
$industryRepo = new IndustryRepository($db);
$tx = new TransactionManager($db);

// ---------------------------------------------------------------------------
// Fixture: two companies so cross-company access can be proven.
// ---------------------------------------------------------------------------

$fixtureNames = ['__cp360_a__', '__cp360_b__'];
$fixtureIds = [];

try {
    $insert = $db->prepare("INSERT INTO companies (name, service_offering) VALUES (?, ?)");
    foreach ($fixtureNames as $name) {
        $insert->execute([$name, 'Fixture']);
        $fixtureIds[] = (int)$db->lastInsertId();
    }
    [$companyA, $companyB] = $fixtureIds;

    section('Fixture');
    check('fixture company A created', $companyA > 0, "id={$companyA}");
    check('fixture company B created', $companyB > 0, "id={$companyB}");

    // -----------------------------------------------------------------------
    // 1. Completeness fixture scores
    // -----------------------------------------------------------------------
    section('Profile completeness projection');

    $empty = ProfileCompleteness::for([], []);
    check('empty profile scores 0', $empty['score'] === 0, 'score=' . $empty['score']);
    check('empty profile band is thin', $empty['band'] === 'thin', $empty['band']);

    $contactAndLocation = ProfileCompleteness::for([
        'contact_person' => 'Lusizo Sithole',
        'contact_number' => '0656245003',
        'email_address' => 'sizwelusizo1@gmail.com',
        'city' => 'eSikhawini',
        'business_location' => 'Shop 4, Main Road',
    ], []);
    check('contact + location scores 25', $contactAndLocation['score'] === 25, 'score=' . $contactAndLocation['score']);

    $fullCompany = [
        'industry' => ['id' => 9, 'name' => 'Food', 'path' => 'Food', 'isActive' => true],
        'description' => str_repeat('A real business description that comfortably exceeds the minimum length. ', 3),
        'buyer_type' => 'b2c',
        'target_market' => str_repeat('Health-conscious urban families in the local area. ', 2),
        'contact_person' => 'Lusizo Sithole',
        'contact_number' => '0656245003',
        'email_address' => 'sizwelusizo1@gmail.com',
        'city' => 'eSikhawini',
        'business_location' => 'Shop 4, Main Road',
    ];
    $pricedOffering = [
        'name' => 'Special',
        'unit_price' => 25.0,
        'price_basis' => 'unit',
        'price_notes' => null,
        'is_active' => true,
    ];
    $full = ProfileCompleteness::for($fullCompany, [$pricedOffering]);
    check('fully populated with priced offerings scores 100', $full['score'] === 100, 'score=' . $full['score']);
    check('full profile band is complete', $full['band'] === 'complete', $full['band']);
    check('full profile has no gaps', $full['missing'] === [], json_encode($full['missing']));

    $unpriced = ProfileCompleteness::for($fullCompany, [[
        'name' => 'Special',
        'unit_price' => null,
        'price_basis' => 'unit',
        'price_notes' => null,
        'is_active' => true,
    ]]);
    check('one unpriced offering loses the 10 pricing weight', $unpriced['score'] === 90, 'score=' . $unpriced['score']);
    check(
        'unpriced offering reports the pricing gap code',
        in_array('profile_unpriced_offerings', array_column($unpriced['missing'], 'code'), true),
        json_encode(array_column($unpriced['missing'], 'code'))
    );

    $inactive = ProfileCompleteness::for($fullCompany, [[
        'name' => 'Retired',
        'unit_price' => 25.0,
        'price_basis' => 'unit',
        'price_notes' => null,
        'is_active' => false,
    ]]);
    // Deactivating the only offering loses BOTH the offerings weight (15) and
    // the pricing weight (10): 100 - 25 = 75.
    check('deactivated offerings are excluded', $inactive['score'] === 75, 'score=' . $inactive['score']);
    check(
        'deactivated offering opens the offerings gap',
        in_array('profile_no_offerings', array_column($inactive['missing'], 'code'), true)
    );

    $custom = ProfileCompleteness::for($fullCompany, [[
        'name' => 'Quoted',
        'unit_price' => null,
        'price_basis' => 'custom',
        'price_notes' => 'Quoted per brief',
        'is_active' => true,
    ]]);
    check('custom basis with notes counts as priced', $custom['score'] === 100, 'score=' . $custom['score']);

    $weights = ProfileCompleteness::weights();
    check('weights sum to 100', array_sum($weights) === 100, 'sum=' . array_sum($weights));

    // -----------------------------------------------------------------------
    // 2. Industry path resolution
    // -----------------------------------------------------------------------
    section('Industry path');

    $industry = $industryRepo->pathFor(9);
    check('industry 9 resolves', $industry !== null, json_encode($industry));
    check('industry path is a string', is_string($industry['path'] ?? ''), json_encode($industry));
    check('missing industry resolves to null', $industryRepo->pathFor(999999) === null);

    // -----------------------------------------------------------------------
    // 3. Offering lifecycle
    // -----------------------------------------------------------------------
    section('Product and service catalogue');

    $create = new CreateProductService($productRepo, $tx);
    $created = $create->execute($companyA, new CreateProductServiceRequest(
        kind: 'product',
        name: 'Beef burger',
        description: 'A 250g beef patty with a bun',
        unitPrice: 45.00,
        priceBasis: 'unit',
    ), 1);
    $offeringId = (int)($created->data->id ?? 0);
    check('offering created', $offeringId > 0, json_encode($created->data));
    check('created offering is active', (bool)($created->data->isActive ?? false));
    check('created offering reports a price', $created->data->hasPrice());

    $second = $create->execute($companyA, new CreateProductServiceRequest(
        kind: 'service',
        name: 'Catering',
        priceBasis: 'custom',
        priceNotes: 'Quoted per event',
    ), 1);
    $secondId = (int)($second->data->id ?? 0);
    check('second offering created', $secondId > 0);
    check('custom offering with notes is created', $secondId > 0);
    // A custom basis with price_notes IS a captured price, even without a
    // unit_price - that is the documented rule.
    check('custom offering with notes counts as priced', $second->data->hasPrice());
    check('custom offering has no unit price', $second->data->unitPrice === null, json_encode($second->data->unitPrice));

    $customNoNotes = expectThrow(fn() => $create->execute($companyA, new CreateProductServiceRequest(
        kind: 'service',
        name: 'Bad custom',
        priceBasis: 'custom',
    ), 1));
    check('custom basis without price notes is refused', $customNoNotes instanceof ProfileValidationException);
    if ($customNoNotes instanceof ProfileValidationException) {
        check(
            'custom refusal names the price_notes field',
            hasFieldError($customNoNotes->errors, 'price_notes'),
            json_encode($customNoNotes->errors)
        );
    }

    $negative = expectThrow(fn() => $create->execute($companyA, new CreateProductServiceRequest(
        kind: 'product',
        name: 'Negative',
        unitPrice: -5.0,
    ), 1));
    check('a negative price is refused', $negative instanceof ProfileValidationException);

    // The database CHECK must also reject a negative price.
    $checkRejected = false;
    try {
        $productRepo->create($companyA, [
            'kind' => 'product',
            'name' => 'DB negative',
            'unit_price' => -1.0,
            'price_basis' => 'unit',
        ], 1);
    } catch (Throwable $e) {
        $checkRejected = true;
    }
    check('the database CHECK rejects a negative price', $checkRejected);

    // -----------------------------------------------------------------------
    // 4. Cross-company access
    // -----------------------------------------------------------------------
    section('Cross-company access');

    check('company B cannot read company A offering', $productRepo->getById($offeringId, $companyB) === null);
    check(
        'company B list excludes company A offerings',
        !in_array($offeringId, array_map('intval', array_column($productRepo->listByCompany($companyB), 'id')), true)
    );

    $update = new UpdateProductService($productRepo, $tx);
    $crossUpdate = expectThrow(fn() => $update->execute($companyB, new UpdateProductServiceRequest(
        productServiceId: $offeringId,
        name: 'Hijacked',
    ), 1));
    check('company B cannot update company A offering', $crossUpdate instanceof InvalidArgumentException);

    $deactivate = new DeactivateProductService($productRepo, $tx);
    $crossDeactivate = expectThrow(fn() => $deactivate->execute($companyB, new DeactivateProductServiceRequest(
        productServiceId: $offeringId,
    ), 1));
    check('company B cannot deactivate company A offering', $crossDeactivate instanceof InvalidArgumentException);

    $stillActive = $productRepo->getById($offeringId, $companyA);
    check('the cross-company attempt did not change the offering', (bool)($stillActive['is_active'] ?? false));

    $reorder = new ReorderProductServices($productRepo, $tx);
    $reorder->execute($companyB, new ReorderProductServicesRequest(orderedIds: [$offeringId]), 1);
    $afterReorder = $productRepo->getById($offeringId, $companyA);
    check(
        'company B cannot reorder company A offering',
        (int)($afterReorder['sort_order'] ?? -1) === (int)($stillActive['sort_order'] ?? -2)
    );

    // -----------------------------------------------------------------------
    // 5. Reorder within a company
    // -----------------------------------------------------------------------
    section('Reorder');

    $reorder->execute($companyA, new ReorderProductServicesRequest(orderedIds: [$secondId, $offeringId]), 1);
    $ordered = $productRepo->listByCompany($companyA);
    $ids = array_map('intval', array_column($ordered, 'id'));
    check('reorder applies the submitted order', $ids === [$secondId, $offeringId], json_encode($ids));

    // -----------------------------------------------------------------------
    // 6. Deactivate is a soft delete
    // -----------------------------------------------------------------------
    section('Deactivate');

    $deactivate->execute($companyA, new DeactivateProductServiceRequest(productServiceId: $secondId), 1);
    $soft = $productRepo->getById($secondId, $companyA);
    check('deactivated offering still exists', $soft !== null);
    check('deactivated offering is inactive', !($soft['is_active'] ?? true));
    check(
        'deactivated offering is excluded from the active list',
        !in_array($secondId, array_map('intval', array_column($productRepo->listByCompany($companyA, false), 'id')), true)
    );

    // -----------------------------------------------------------------------
    // 7. Profile update: validation, PATCH semantics, revisions
    // -----------------------------------------------------------------------
    section('Profile update validation');

    $updateProfile = new UpdateProfile($companyRepo, $tx, $revisionRepo, $productRepo);

    $longDescription = str_repeat('x', 5001);
    $bad = expectThrow(fn() => $updateProfile->execute($companyA, new UpdateProfileRequest(
        name: null, registrationNo: null, tradingName: null, contactPerson: null,
        contactNumber: null, emailAddress: null, city: null, suburb: null, address: null,
        businessLocation: null, serviceOffering: null, bbbeeLevel: null, industryId: null,
        description: $longDescription,
    ), 1));
    check('an over-long description is refused', $bad instanceof ProfileValidationException);
    if ($bad instanceof ProfileValidationException) {
        check('description error is field-keyed', hasFieldError($bad->errors, 'description'), json_encode($bad->errors));
    }

    $badBuyer = expectThrow(fn() => $updateProfile->execute($companyA, new UpdateProfileRequest(
        name: null, registrationNo: null, tradingName: null, contactPerson: null,
        contactNumber: null, emailAddress: null, city: null, suburb: null, address: null,
        businessLocation: null, serviceOffering: null, bbbeeLevel: null, industryId: null,
        buyerType: 'wholesale',
    ), 1));
    check('an invalid buyer type is refused', $badBuyer instanceof ProfileValidationException);

    $badWebsite = expectThrow(fn() => $updateProfile->execute($companyA, new UpdateProfileRequest(
        name: null, registrationNo: null, tradingName: null, contactPerson: null,
        contactNumber: null, emailAddress: null, city: null, suburb: null, address: null,
        businessLocation: null, serviceOffering: null, bbbeeLevel: null, industryId: null,
        website: 'not-a-url',
    ), 1));
    check('an invalid website is refused', $badWebsite instanceof ProfileValidationException);

    $badYear = expectThrow(fn() => $updateProfile->execute($companyA, new UpdateProfileRequest(
        name: null, registrationNo: null, tradingName: null, contactPerson: null,
        contactNumber: null, emailAddress: null, city: null, suburb: null, address: null,
        businessLocation: null, serviceOffering: null, bbbeeLevel: null, industryId: null,
        foundedYear: 3000,
    ), 1));
    check('a future founded year is refused', $badYear instanceof ProfileValidationException);

    $badClear = expectThrow(fn() => $updateProfile->execute($companyA, new UpdateProfileRequest(
        name: null, registrationNo: null, tradingName: null, contactPerson: null,
        contactNumber: null, emailAddress: null, city: null, suburb: null, address: null,
        businessLocation: null, serviceOffering: null, bbbeeLevel: null, industryId: null,
        clearFields: ['name'],
    ), 1));
    check('clearing a non-clearable field is refused', $badClear instanceof ProfileValidationException);

    // -----------------------------------------------------------------------
    // 8. PATCH semantics and revisions
    // -----------------------------------------------------------------------
    section('Profile update: PATCH semantics and revisions');

    $revisionsBefore = count($revisionRepo->listByCompany($companyA, 200));

    // A no-op: the same values that are already stored.
    $noOp = $updateProfile->execute($companyA, new UpdateProfileRequest(
        name: null, registrationNo: null, tradingName: null, contactPerson: null,
        contactNumber: null, emailAddress: null, city: null, suburb: null, address: null,
        businessLocation: null, serviceOffering: 'Fixture', bbbeeLevel: null, industryId: null,
    ), 1);
    check('a no-op update succeeds', $noOp->success);
    check(
        'a no-op update writes no revision',
        count($revisionRepo->listByCompany($companyA, 200)) === $revisionsBefore,
        'before=' . $revisionsBefore . ' after=' . count($revisionRepo->listByCompany($companyA, 200))
    );

    // A real change.
    $changed = $updateProfile->execute($companyA, new UpdateProfileRequest(
        name: null, registrationNo: null, tradingName: null, contactPerson: null,
        contactNumber: null, emailAddress: null, city: null, suburb: null, address: null,
        businessLocation: null, serviceOffering: 'Fast Food', bbbeeLevel: null, industryId: null,
        description: 'A genuine business description that comfortably exceeds the minimum length required.',
        buyerType: 'b2c',
        website: 'https://example.co.za',
        foundedYear: 2019,
    ), 1);
    check('an accepted update succeeds', $changed->success);

    $revisionsAfter = $revisionRepo->listByCompany($companyA, 200);
    check('an accepted update writes exactly one revision', count($revisionsAfter) === $revisionsBefore + 1, 'count=' . count($revisionsAfter));

    $latest = $revisionsAfter[0] ?? null;
    check('the revision number is monotonic', $latest !== null && (int)$latest['revisionNo'] === $revisionsBefore + 1, json_encode($latest['revisionNo'] ?? null));
    check(
        'the revision lists the changed fields',
        $latest !== null && in_array('description', (array)$latest['changedFields'], true),
        json_encode($latest['changedFields'] ?? [])
    );
    check('the revision records the source', ($latest['source'] ?? '') === 'profile_edit', $latest['source'] ?? '');
    check('the revision records the actor', ($latest['changedBy'] ?? null) === 1, json_encode($latest['changedBy'] ?? null));
    check(
        'the snapshot holds the profile after the change',
        ($latest['snapshot']['company']['description'] ?? '') !== '' && ($latest['snapshot']['company']['buyer_type'] ?? '') === 'b2c'
    );
    check('the snapshot holds the offerings', isset($latest['snapshot']['offerings']));

    // An absent field is untouched; an explicit null clears.
    $before = $companyRepo->getById($companyA);
    check('description was written', trim((string)($before['description'] ?? '')) !== '');

    $updateProfile->execute($companyA, new UpdateProfileRequest(
        name: null, registrationNo: null, tradingName: null, contactPerson: null,
        contactNumber: null, emailAddress: null, city: null, suburb: null, address: null,
        businessLocation: null, serviceOffering: null, bbbeeLevel: null, industryId: null,
        clearFields: ['description'],
    ), 1);
    $cleared = $companyRepo->getById($companyA);
    check(
        'an explicit null clears the field',
        array_key_exists('description', $cleared) && $cleared['description'] === null,
        json_encode($cleared['description'] ?? 'MISSING')
    );
    check('an absent field is untouched', ($cleared['service_offering'] ?? '') === 'Fast Food', json_encode($cleared['service_offering'] ?? null));

    // -----------------------------------------------------------------------
    // 9. GetProfile and GetOverview
    // -----------------------------------------------------------------------
    section('Profile query');

    $getProfile = new GetProfile($companyRepo, $productRepo, $industryRepo, $revisionRepo);
    $profile = $getProfile->execute($companyA);
    check('get-profile returns the company', (int)$profile->company['id'] === $companyA);
    check('get-profile returns the offerings', is_array($profile->offerings) && count($profile->offerings) > 0);
    check('get-profile returns a completeness score', isset($profile->completeness['score']));
    check('get-profile returns the latest revision', $profile->latestRevision !== null);

    $profileJson = json_encode($profile);
    check('get-profile serialises', is_string($profileJson) && strlen($profileJson) > 0);

    $getOverview = new GetOverview($companyRepo, new UserRepository($db), $productRepo, $industryRepo);
    $overview = $getOverview->execute($companyA);
    check('overview carries the completeness projection', $overview->profileCompleteness !== null);
    check(
        'overview and profile agree on the score',
        (int)($overview->profileCompleteness['score'] ?? -1) === (int)($profile->completeness['score'] ?? -2)
    );
} finally {
    // -----------------------------------------------------------------------
    // Cleanup - the fixture must never survive the run.
    // -----------------------------------------------------------------------
    $cleanup = $db->prepare("DELETE FROM companies WHERE name IN (?, ?)");
    $cleanup->execute($fixtureNames);
    $left = $db->query("SELECT COUNT(*) FROM companies WHERE name IN ('__cp360_a__','__cp360_b__')")->fetchColumn();
    check('fixture removed', (int)$left === 0, 'rows left=' . $left);
}

echo "\n======================================\n";
echo "  PASS: {$pass}   FAIL: {$fail}\n";
if ($failures) {
    echo "  Failures:\n";
    foreach ($failures as $f) {
        echo "   - {$f}\n";
    }
}
echo "======================================\n";
exit($fail === 0 ? 0 : 1);
