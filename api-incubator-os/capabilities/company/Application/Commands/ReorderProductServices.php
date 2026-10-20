<?php
declare(strict_types=1);

/**
 * Reorders a company's product/service offerings.
 *
 * The submitted array order becomes sort_order 0..n-1. Ids that belong to
 * another company are IGNORED, never written - the repository filters by
 * company_id, so a hostile id list cannot reorder another company's rows.
 */
final class ReorderProductServices
{
    public function __construct(
        private CompanyProductRepository $repo,
        private TransactionManager $tx,
    ) {}

    /**
     * @param int|null $actorId
     */
    public function execute(int $companyId, ReorderProductServicesRequest $input, ?int $actorId = null): CommandResult
    {
        $ids = array_values(array_filter(
            array_map('intval', $input->orderedIds),
            static fn(int $id): bool => $id > 0
        ));
        if (!$ids) {
            throw ProfileValidationException::of(['ordered_ids' => 'An ordered list of offering ids is required.']);
        }

        return $this->tx->execute(function () use ($companyId, $ids, $actorId) {
            $moved = $this->repo->reorder($companyId, $ids, $actorId);
            $rows = $this->repo->listByCompany($companyId);

            return new CommandResult(
                success: true,
                message: 'Product and service order updated',
                data: [
                    'moved' => $moved,
                    'offerings' => array_map(
                        static fn(array $r): array => ProductServiceSummary::fromRow($r)->jsonSerialize(),
                        $rows
                    ),
                ],
            );
        });
    }
}
