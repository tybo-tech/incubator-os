<?php
declare(strict_types=1);

/**
 * Request to update a product/service offering. A null field is left
 * unchanged; `clearFields` names the fields to set to NULL.
 */
final class UpdateProductServiceRequest
{
    /**
     * @param array<int,string> $clearFields
     */
    public function __construct(
        public readonly ?int $productServiceId = null,
        public readonly ?string $kind = null,
        public readonly ?string $name = null,
        public readonly ?string $description = null,
        public readonly ?float $unitPrice = null,
        public readonly ?string $priceBasis = null,
        public readonly ?string $priceNotes = null,
        public readonly ?string $currency = null,
        public readonly ?string $targetSegment = null,
        public readonly ?int $sortOrder = null,
        public readonly array $clearFields = [],
    ) {}
}
