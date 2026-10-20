<?php
declare(strict_types=1);

/**
 * The full company profile: identity + positioning + sector + offerings +
 * completeness + the latest revision.
 *
 * One query, so the Profile tab never has to make a second call to draw its
 * completeness card.
 */
final class CompanyProfileResponse implements JsonSerializable
{
    /**
     * @param array<string,mixed> $company
     * @param array<string,mixed>|null $industry  resolved industry (id, name, path, isActive)
     * @param array<int,ProductServiceSummary> $offerings
     * @param array<string,mixed> $completeness
     * @param array<string,mixed>|null $latestRevision
     */
    public function __construct(
        public readonly array $company,
        public readonly ?array $industry,
        public readonly array $offerings,
        public readonly array $completeness,
        public readonly ?array $latestRevision = null,
    ) {}

    public function jsonSerialize(): mixed
    {
        return [
            'company' => $this->company,
            'industry' => $this->industry,
            'offerings' => array_map(
                static fn(ProductServiceSummary $o): array => $o->jsonSerialize(),
                array_values($this->offerings)
            ),
            'completeness' => $this->completeness,
            'latestRevision' => $this->latestRevision,
        ];
    }
}
