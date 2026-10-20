<?php
declare(strict_types=1);

/**
 * Creates a product/service offering for a company.
 */
final class CreateProductService
{
    public function __construct(
        private CompanyProductRepository $repo,
        private TransactionManager $tx,
    ) {}

    /**
     * @param int|null $actorId
     */
    public function execute(int $companyId, CreateProductServiceRequest $input, ?int $actorId = null): CommandResult
    {
        $data = [
            'kind' => $input->kind ?? 'product',
            'name' => trim((string)($input->name ?? '')),
            'description' => $input->description,
            'unit_price' => $input->unitPrice,
            'price_basis' => $input->priceBasis ?? 'unit',
            'price_notes' => $input->priceNotes,
            'currency' => $input->currency ?? 'ZAR',
            'target_segment' => $input->targetSegment,
            'is_active' => 1,
            'sort_order' => $input->sortOrder ?? 0,
        ];

        ProductServiceValidator::validateCreate($data);

        return $this->tx->execute(function () use ($companyId, $data, $actorId, $input) {
            if ($input->sortOrder === null) {
                $data['sort_order'] = $this->repo->nextSortOrder($companyId);
            }
            $id = $this->repo->create($companyId, $data, $actorId);
            $row = $this->repo->getById($id, $companyId);

            return new CommandResult(
                success: true,
                message: 'Product or service added',
                data: $row ? ProductServiceSummary::fromRow($row) : null,
            );
        });
    }
}
