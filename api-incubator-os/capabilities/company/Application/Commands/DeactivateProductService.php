<?php
declare(strict_types=1);

/**
 * Deactivates a product/service offering.
 *
 * A SOFT delete: the row stays readable so revisions, reports and future
 * submissions never point at a vanished row. It is also removed from the
 * completeness projection, because a deactivated offering is not an offering.
 */
final class DeactivateProductService
{
    public function __construct(
        private CompanyProductRepository $repo,
        private TransactionManager $tx,
    ) {}

    /**
     * @param int|null $actorId
     */
    public function execute(int $companyId, DeactivateProductServiceRequest $input, ?int $actorId = null): CommandResult
    {
        $id = (int)($input->productServiceId ?? 0);
        if ($id <= 0) {
            throw ProfileValidationException::of(['product_service_id' => 'The offering id is required.']);
        }

        return $this->tx->execute(function () use ($companyId, $id, $actorId) {
            $existing = $this->repo->getById($id, $companyId);
            if (!$existing) {
                throw new InvalidArgumentException("Offering not found: $id");
            }
            if (!(bool)$existing['is_active']) {
                // Already deactivated: a success no-op, so a double click is safe.
                return new CommandResult(
                    success: true,
                    message: 'Product or service already deactivated',
                    data: ProductServiceSummary::fromRow($existing),
                );
            }

            $this->repo->deactivate($id, $companyId, $actorId);
            $row = $this->repo->getById($id, $companyId);

            return new CommandResult(
                success: true,
                message: 'Product or service deactivated',
                data: $row ? ProductServiceSummary::fromRow($row) : null,
            );
        });
    }
}
