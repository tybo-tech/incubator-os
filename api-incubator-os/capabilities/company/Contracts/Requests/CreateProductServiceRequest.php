<?php
declare(strict_types=1);

/**
 * Request to create a product/service offering.
 */
final class CreateProductServiceRequest
{
    public function __construct(
        public readonly ?string $kind = null,
        public readonly ?string $name = null,
        public readonly ?string $description = null,
        public readonly ?float $unitPrice = null,
        public readonly ?string $priceBasis = null,
        public readonly ?string $priceNotes = null,
        public readonly ?string $currency = null,
        public readonly ?string $targetSegment = null,
        public readonly ?int $sortOrder = null,
    ) {}
}
