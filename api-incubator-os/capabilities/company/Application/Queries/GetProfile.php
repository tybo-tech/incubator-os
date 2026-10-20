<?php
declare(strict_types=1);

/**
 * Returns the complete company profile in ONE call: identity + positioning,
 * the resolved sector path, the offerings, the completeness projection and the
 * latest revision.
 *
 * One query, so the Profile tab never needs a second round trip to draw its
 * completeness card, and every surface reads the same facts.
 */
final class GetProfile
{
    public function __construct(
        private CompanyRepository $companyRepo,
        private CompanyProductRepository $productRepo,
        private IndustryRepository $industryRepo,
        private ?ProfileRevisionRepository $revisionRepo = null,
    ) {}

    public function execute(int $companyId): CompanyProfileResponse
    {
        $company = $this->companyRepo->getById($companyId);
        if (!$company) {
            throw new InvalidArgumentException("Company not found: $companyId");
        }

        $industry = null;
        if (!empty($company['industry_id'])) {
            $industry = $this->industryRepo->pathFor((int)$company['industry_id']);
        }

        $offeringRows = $this->productRepo->listByCompany($companyId);
        $offerings = array_map(
            static fn(array $row): ProductServiceSummary => ProductServiceSummary::fromRow($row),
            $offeringRows
        );

        // The projection needs the resolved industry to decide whether the
        // sector is set, and the offerings to decide pricing.
        $companyForProjection = $company;
        $companyForProjection['industry'] = $industry;

        $completeness = ProfileCompleteness::for(
            $companyForProjection,
            array_map(static fn(ProductServiceSummary $o): array => $o->toArray(), $offerings)
        );

        $latestRevision = $this->revisionRepo ? $this->revisionRepo->latest($companyId) : null;

        return new CompanyProfileResponse(
            company: $company,
            industry: $industry,
            offerings: $offerings,
            completeness: $completeness,
            latestRevision: $latestRevision,
        );
    }
}
