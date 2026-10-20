<?php
declare(strict_types=1);

/**
 * Updates a product/service offering.
 *
 * PATCH semantics: only the supplied fields are written. A field named in
 * `clearFields` is set to NULL; an absent field is left untouched.
 */
final class UpdateProductService
{
    public function __construct(
        private CompanyProductRepository $repo,
        private TransactionManager $tx,
    ) {}

    /**
     * @param int|null $actorId
     */
    public function execute(int $companyId, UpdateProductServiceRequest $input, ?int $actorId = null): CommandResult
    {
        $id = (int)($input->productServiceId ?? 0);
        if ($id <= 0) {
            throw ProfileValidationException::of(['product_service_id' => 'The offering id is required.']);
        }

        $data = [];
        $map = [
            'kind' => $input->kind,
            'name' => $input->name,
            'description' => $input->description,
            'unit_price' => $input->unitPrice,
            'price_basis' => $input->priceBasis,
            'price_notes' => $input->priceNotes,
            'currency' => $input->currency,
            'target_segment' => $input->targetSegment,
            'sort_order' => $input->sortOrder,
        ];
        foreach ($map as $column => $value) {
            if ($value !== null) {
                $data[$column] = $value;
            }
        }

        // A supplied value must still satisfy the combination rules, so an
        // update cannot leave an offering with basis 'custom' and no notes.
        $errors = [];
        foreach ($input->clearFields as $column) {
            if (!in_array($column, ProductServiceValidator::clearableFields(), true)) {
                $errors['clear_fields'] = 'Field "' . $column . '" cannot be cleared. Clearable fields: '
                    . implode(', ', ProductServiceValidator::clearableFields()) . '.';
            }
        }
        if ($errors) {
            throw ProfileValidationException::of($errors);
        }

        ProductServiceValidator::validateUpdate($data);

        return $this->tx->execute(function () use ($companyId, $id, $data, $input, $actorId) {
            $existing = $this->repo->getById($id, $companyId);
            if (!$existing) {
                throw new InvalidArgumentException("Offering not found: $id");
            }

            foreach ($input->clearFields as $column) {
                $data[$column] = null;
            }

            // price_basis 'custom' requires price_notes, and the database
            // enforces it too - check the COMBINED result, not just the patch.
            $effectiveBasis = (string)($data['price_basis'] ?? $existing['price_basis'] ?? 'unit');
            $effectiveNotes = array_key_exists('price_notes', $data)
                ? (string)($data['price_notes'] ?? '')
                : (string)($existing['price_notes'] ?? '');
            if ($effectiveBasis === 'custom' && trim($effectiveNotes) === '') {
                throw ProfileValidationException::of([
                    'price_notes' => 'Price notes are required when the price basis is "custom".',
                ]);
            }

            if (!$data) {
                return new CommandResult(
                    success: true,
                    message: 'Product or service unchanged',
                    data: ProductServiceSummary::fromRow($existing),
                );
            }

            $this->repo->update($id, $companyId, $data, $actorId);
            $row = $this->repo->getById($id, $companyId);

            return new CommandResult(
                success: true,
                message: 'Product or service updated',
                data: $row ? ProductServiceSummary::fromRow($row) : null,
            );
        });
    }
}
