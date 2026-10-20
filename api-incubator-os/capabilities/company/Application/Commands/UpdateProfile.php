<?php
declare(strict_types=1);

/**
 * Updates the company profile.
 *
 * This is the ONLY writer of profile columns (Sprint 013 invariant 10).
 * Sprint 014's ApplySubmission writes through this command too, so there is
 * one place that decides what a profile change means.
 *
 * Semantics:
 *   * PATCH - only supplied fields are written.
 *   * An explicit `null` CLEARS a clearable field; an absent field is left
 *     untouched. The two are distinguished by `clearFields`.
 *   * A no-op update (nothing actually changed) writes NO revision row.
 *   * Every accepted change writes EXACTLY ONE revision row, in the same
 *     transaction as the update, so a failed update leaves no history.
 */
final class UpdateProfile
{
    /** Longest accepted description. */
    public const DESCRIPTION_MAX = 5000;

    /** Longest accepted target market statement. */
    public const TARGET_MARKET_MAX = 1000;

    public const BUYER_TYPES = ['b2b', 'b2c', 'both', 'unknown'];

    /** The profile columns captured in a revision snapshot. */
    private const SNAPSHOT_FIELDS = [
        'name', 'registration_no', 'trading_name', 'contact_person', 'contact_number',
        'email_address', 'city', 'suburb', 'address', 'postal_code', 'business_location',
        'service_offering', 'description', 'buyer_type', 'target_market', 'website',
        'founded_year', 'industry_id', 'bbbee_level', 'cipc_status',
        'has_valid_bbbbee', 'has_tax_clearance', 'is_sars_registered', 'has_cipc_registration',
        'bbbee_valid_status', 'bbbee_expiry_date', 'tax_valid_status', 'tax_pin_expiry_date',
    ];

    public function __construct(
        private CompanyRepository $companyRepo,
        private TransactionManager $tx,
        private ?ProfileRevisionRepository $revisionRepo = null,
        private ?CompanyProductRepository $productRepo = null,
    ) {}

    /**
     * @param int|null $actorId  the authenticated user, for the revision's changed_by
     */
    public function execute(int $companyId, UpdateProfileRequest $input, ?int $actorId = null): CommandResult
    {
        $this->validate($input);

        return $this->tx->execute(function () use ($companyId, $input, $actorId) {
            $existing = $this->companyRepo->getById($companyId);
            if (!$existing) {
                throw new InvalidArgumentException("Company not found: $companyId");
            }

            $patch = $this->buildPatch($existing, $input);

            if (!$patch) {
                // Nothing actually changed: write no revision.
                return new CommandResult(
                    success: true,
                    message: 'Company profile unchanged',
                    data: $existing,
                );
            }

            $updated = $this->companyRepo->update($companyId, $patch);

            // One revision per accepted change, in the same transaction.
            if ($this->revisionRepo) {
                $revisionNo = $this->revisionRepo->nextRevisionNo($companyId);
                $this->revisionRepo->record(
                    $companyId,
                    $revisionNo,
                    $this->snapshot($updated),
                    array_keys($patch),
                    ProfileRevisionRepository::SOURCE_PROFILE_EDIT,
                    $actorId
                );
            }

            return new CommandResult(
                success: true,
                message: 'Company profile updated',
                data: $updated,
            );
        });
    }

    /**
     * Builds the patch, keeping only fields whose value ACTUALLY changes.
     *
     * @param array<string,mixed> $existing
     * @return array<string,mixed>
     */
    private function buildPatch(array $existing, UpdateProfileRequest $input): array
    {
        $patch = [];

        // Simple pass-through fields: a supplied non-null value is a write.
        $simple = [
            'name' => $input->name,
            'registration_no' => $input->registrationNo,
            'trading_name' => $input->tradingName,
            'contact_person' => $input->contactPerson,
            'contact_number' => $input->contactNumber,
            'email_address' => $input->emailAddress,
            'city' => $input->city,
            'suburb' => $input->suburb,
            'address' => $input->address,
            'business_location' => $input->businessLocation,
            'service_offering' => $input->serviceOffering,
            'bbbee_level' => $input->bbbeeLevel,
            'cipc_status' => $input->cipcStatus,
            'description' => $input->description,
            'buyer_type' => $input->buyerType,
            'target_market' => $input->targetMarket,
            'website' => $input->website,
        ];
        foreach ($simple as $column => $value) {
            if ($value === null) {
                continue; // absent -> leave untouched
            }
            if ($this->differs($existing[$column] ?? null, $value)) {
                $patch[$column] = $value;
            }
        }

        // industry_id is an int column.
        if ($input->industryId !== null) {
            $newIndustry = (int)$input->industryId;
            $oldIndustry = isset($existing['industry_id']) ? (int)$existing['industry_id'] : 0;
            if ($newIndustry !== $oldIndustry) {
                $patch['industry_id'] = $newIndustry;
            }
        }

        // founded_year is an int column.
        if ($input->foundedYear !== null) {
            $newYear = (int)$input->foundedYear;
            $oldYear = isset($existing['founded_year']) ? (int)$existing['founded_year'] : 0;
            if ($newYear !== $oldYear) {
                $patch['founded_year'] = $newYear;
            }
        }

        // Compliance flags are booleans.
        $flags = [
            'has_valid_bbbbee' => $input->hasValidBbbee,
            'has_tax_clearance' => $input->hasTaxClearance,
            'is_sars_registered' => $input->isSarsRegistered,
            'has_cipc_registration' => $input->hasCipcRegistration,
        ];
        foreach ($flags as $column => $value) {
            if ($value === null) {
                continue;
            }
            $old = !empty($existing[$column]);
            if ($old !== (bool)$value) {
                $patch[$column] = $value ? 1 : 0;
            }
        }

        // Explicit clears. A field listed in clearFields is set to NULL even
        // when the value supplied was null.
        foreach ($input->clearFields as $column) {
            if (!in_array($column, UpdateProfileRequest::clearableFields(), true)) {
                continue; // rejected during validation
            }
            if (($existing[$column] ?? null) !== null) {
                $patch[$column] = null;
            }
        }

        return $patch;
    }

    /**
     * Validates the request, collecting EVERY error so the UI can highlight
     * all offending fields at once.
     */
    private function validate(UpdateProfileRequest $input): void
    {
        $errors = [];

        if ($input->description !== null && mb_strlen($input->description) > self::DESCRIPTION_MAX) {
            $errors['description'] = 'Description must be ' . self::DESCRIPTION_MAX . ' characters or fewer.';
        }
        if ($input->targetMarket !== null && mb_strlen($input->targetMarket) > self::TARGET_MARKET_MAX) {
            $errors['target_market'] = 'Target market must be ' . self::TARGET_MARKET_MAX . ' characters or fewer.';
        }
        if ($input->buyerType !== null && !in_array($input->buyerType, self::BUYER_TYPES, true)) {
            $errors['buyer_type'] = 'Buyer type must be one of: ' . implode(', ', self::BUYER_TYPES) . '.';
        }
        if ($input->website !== null && trim($input->website) !== '') {
            $website = trim($input->website);
            if (!preg_match('#^https?://#i', $website) || !filter_var($website, FILTER_VALIDATE_URL)) {
                $errors['website'] = 'Website must be a valid http(s) URL.';
            }
        }
        if ($input->foundedYear !== null) {
            $year = (int)$input->foundedYear;
            if ($year < 1900 || $year > (int)date('Y')) {
                $errors['founded_year'] = 'Founded year must be between 1900 and ' . date('Y') . '.';
            }
        }

        $clearable = UpdateProfileRequest::clearableFields();
        foreach ($input->clearFields as $column) {
            if (!in_array($column, $clearable, true)) {
                $errors['clear_fields'] = 'Field "' . $column . '" cannot be cleared. Clearable fields: ' . implode(', ', $clearable) . '.';
            }
        }

        if ($errors) {
            throw ProfileValidationException::of($errors);
        }
    }

    /**
     * The profile state captured in a revision.
     *
     * @param array<string,mixed> $company
     * @return array<string,mixed>
     */
    private function snapshot(array $company): array
    {
        $snapshot = [];
        foreach (self::SNAPSHOT_FIELDS as $field) {
            $snapshot[$field] = $company[$field] ?? null;
        }

        $offerings = [];
        if ($this->productRepo) {
            foreach ($this->productRepo->listByCompany((int)$company['id']) as $row) {
                $offerings[] = ProductServiceSummary::fromRow($row)->toArray();
            }
        }

        return [
            'company' => $snapshot,
            'offerings' => $offerings,
        ];
    }

    /**
     * True when the stored value and the new value differ.
     */
    private function differs(mixed $old, mixed $new): bool
    {
        if ($old === null && $new === null) {
            return false;
        }
        if ($old === null || $new === null) {
            return true;
        }
        if (is_bool($old) || is_bool($new)) {
            return (bool)$old !== (bool)$new;
        }
        if (is_numeric($old) && is_numeric($new)) {
            return (float)$old !== (float)$new;
        }
        return (string)$old !== (string)$new;
    }
}
