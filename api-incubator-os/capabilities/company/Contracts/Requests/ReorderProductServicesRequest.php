<?php
declare(strict_types=1);

/**
 * Request to reorder a company's offerings. The array order defines the new
 * display order (sort_order 0..n-1). Ids that belong to another company are
 * ignored, never written.
 */
final class ReorderProductServicesRequest
{
    /**
     * @param array<int,int> $orderedIds
     */
    public function __construct(
        public readonly array $orderedIds = [],
    ) {}
}
