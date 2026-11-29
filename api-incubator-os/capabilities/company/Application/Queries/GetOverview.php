<?php
declare(strict_types=1);

final class GetOverview
{
    public function __construct(
        private CompanyRepository $companyRepo,
        private UserRepository $userRepo,
        private ?CompanyProductRepository $productRepo = null,
        private ?IndustryRepository $industryRepo = null,
    ) {}

    public function execute(int $companyId): CompanyOverviewResponse
    {
        $company = $this->companyRepo->getById($companyId);
        if (!$company) {
            throw new InvalidArgumentException("Company not found: $companyId");
        }

        $directors = array_map(
            fn(array $u) => DirectorSummary::fromUser($u),
            $this->userRepo->listDirectorsByCompany($companyId)
        );

        $financialSummary = $this->companyRepo->getFinancialSummary($companyId);

        return new CompanyOverviewResponse(
            company: $company,
            directors: $directors,
            financialSummary: $financialSummary,
            ownership: OwnershipSummary::fromDirectors($directors),
            profileCompleteness: $this->profileCompleteness($company),
            legacyStrategy: $this->companyRepo->getLegacyStrategyCounts($companyId),
        );
    }

    /**
     * The same projection the Profile tab uses, so the Overview card can
     * never disagree with it. Derived on read, never stored.
     *
     * @param array<string,mixed> $company
     * @return array<string,mixed>|null
     */
    private function profileCompleteness(array $company): ?array
    {
        if (!$this->productRepo || !$this->industryRepo) {
            return null;
        }

        $industry = null;
        if (!empty($company['industry_id'])) {
            $industry = $this->industryRepo->pathFor((int)$company['industry_id']);
        }

        $offerings = array_map(
            static fn(array $row): array => ProductServiceSummary::fromRow($row)->toArray(),
            $this->productRepo->listByCompany((int)$company['id'])
        );

        $companyForProjection = $company;
        $companyForProjection['industry'] = $industry;

        return ProfileCompleteness::for($companyForProjection, $offerings);
    }
}
