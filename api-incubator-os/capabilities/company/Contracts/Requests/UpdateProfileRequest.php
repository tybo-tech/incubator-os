<?php
declare(strict_types=1);

/**
 * The company profile update request.
 *
 * PATCH semantics: a field is only written when it is supplied. `null` means
 * "leave unchanged" for most fields, which is why the CLEARABLE fields are
 * listed separately in `clearFields` - an explicit `null` in the body must
 * CLEAR the column, not be treated as "not supplied".
 *
 * `name` is never clearable.
 */
final class UpdateProfileRequest
{
    /**
     * @param array<int,string> $clearFields  field keys to explicitly set to NULL
     */
    public function __construct(
        public readonly ?string $name,
        public readonly ?string $registrationNo,
        public readonly ?string $tradingName,
        public readonly ?string $contactPerson,
        public readonly ?string $contactNumber,
        public readonly ?string $emailAddress,
        public readonly ?string $city,
        public readonly ?string $suburb,
        public readonly ?string $address,
        public readonly ?string $businessLocation,
        public readonly ?string $serviceOffering,
        public readonly ?string $bbbeeLevel,
        public readonly ?string $industryId,
        public readonly ?bool $hasValidBbbee = null,
        public readonly ?bool $hasTaxClearance = null,
        public readonly ?bool $isSarsRegistered = null,
        public readonly ?bool $hasCipcRegistration = null,
        public readonly ?string $cipcStatus = null,
        public readonly ?string $description = null,
        public readonly ?string $buyerType = null,
        public readonly ?string $targetMarket = null,
        public readonly ?string $website = null,
        public readonly ?int $foundedYear = null,
        public readonly array $clearFields = [],
    ) {}

    /**
     * The fields whose value may be explicitly cleared to NULL.
     *
     * `name` is deliberately absent: a company always has a name.
     *
     * @return array<int,string>
     */
    public static function clearableFields(): array
    {
        return ['description', 'target_market', 'website', 'founded_year'];
    }
}
