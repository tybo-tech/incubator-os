<?php
declare(strict_types=1);

/**
 * The overview response.
 *
 * `profileCompleteness` is the same projection the Profile tab uses, so the
 * Overview card can never disagree with the Profile tab.
 */
final class CompanyOverviewResponse
{
    /**
     * @param array<string,mixed> $company
     * @param array<int,array<string,mixed>> $directors
     * @param array<string,mixed>|null $profileCompleteness
     * @param array{swot:int,gps:int,total:int} $legacyStrategy
     */
    public function __construct(
        public readonly array $company,
        public readonly array $directors,
        public readonly ?FinancialSummary $financialSummary = null,
        public readonly ?OwnershipSummary $ownership = null,
        public readonly ?array $profileCompleteness = null,
        public readonly array $legacyStrategy = ['swot' => 0, 'gps' => 0, 'total' => 0],
    ) {}
}
