<?php
declare(strict_types=1);

/**
 * Request to deactivate (soft-delete) a product/service offering.
 */
final class DeactivateProductServiceRequest
{
    public function __construct(
        public readonly ?int $productServiceId = null,
    ) {}
}
