<?php
declare(strict_types=1);

/**
 * Read model for one product/service offering.
 *
 * `hasPrice` is derived, not stored: an offering carries a price when
 * `unitPrice` is set, or when the basis is 'custom' and `priceNotes` explains
 * the price. The completeness projection uses the same rule, so the UI and the
 * score can never disagree about whether a price was captured.
 */
final class ProductServiceSummary implements JsonSerializable
{
    public function __construct(
        public readonly int $id,
        public readonly int $companyId,
        public readonly string $kind,
        public readonly string $name,
        public readonly ?string $description,
        public readonly ?float $unitPrice,
        public readonly string $priceBasis,
        public readonly ?string $priceNotes,
        public readonly string $currency,
        public readonly ?string $targetSegment,
        public readonly bool $isActive,
        public readonly int $sortOrder,
    ) {}

    /**
     * @param array<string,mixed> $row
     */
    public static function fromRow(array $row): self
    {
        return new self(
            id: (int)($row['id'] ?? 0),
            companyId: (int)($row['company_id'] ?? 0),
            kind: (string)($row['kind'] ?? 'product'),
            name: (string)($row['name'] ?? ''),
            description: self::nullableString($row['description'] ?? null),
            unitPrice: isset($row['unit_price']) && $row['unit_price'] !== null ? (float)$row['unit_price'] : null,
            priceBasis: (string)($row['price_basis'] ?? 'unit'),
            priceNotes: self::nullableString($row['price_notes'] ?? null),
            currency: (string)($row['currency'] ?? 'ZAR'),
            targetSegment: self::nullableString($row['target_segment'] ?? null),
            isActive: (bool)($row['is_active'] ?? false),
            sortOrder: (int)($row['sort_order'] ?? 0),
        );
    }

    /**
     * The array shape the completeness projection consumes.
     *
     * @return array<string,mixed>
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'company_id' => $this->companyId,
            'kind' => $this->kind,
            'name' => $this->name,
            'description' => $this->description,
            'unit_price' => $this->unitPrice,
            'price_basis' => $this->priceBasis,
            'price_notes' => $this->priceNotes,
            'currency' => $this->currency,
            'target_segment' => $this->targetSegment,
            'is_active' => $this->isActive,
            'sort_order' => $this->sortOrder,
            'has_price' => $this->hasPrice(),
        ];
    }

    public function hasPrice(): bool
    {
        if ($this->unitPrice !== null) {
            return true;
        }
        return $this->priceBasis === 'custom' && trim((string)$this->priceNotes) !== '';
    }

    public function jsonSerialize(): mixed
    {
        return [
            'id' => $this->id,
            'companyId' => $this->companyId,
            'kind' => $this->kind,
            'name' => $this->name,
            'description' => $this->description,
            'unitPrice' => $this->unitPrice,
            'priceBasis' => $this->priceBasis,
            'priceNotes' => $this->priceNotes,
            'currency' => $this->currency,
            'targetSegment' => $this->targetSegment,
            'isActive' => $this->isActive,
            'sortOrder' => $this->sortOrder,
            'hasPrice' => $this->hasPrice(),
        ];
    }

    private static function nullableString(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $str = (string)$value;
        return $str === '' ? null : $str;
    }
}
