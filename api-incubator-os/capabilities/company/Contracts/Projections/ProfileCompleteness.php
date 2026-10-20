<?php
declare(strict_types=1);

/**
 * Profile completeness - the ONE implementation of the profile score.
 *
 * The weights, the bands and the gap codes live here and nowhere else. The
 * Angular side never re-implements them; it renders what this projection
 * returns. The same projection is used by the profile tab, the overview card,
 * the portfolio dashboard (Sprint 015) and the reports (Sprint 016), so those
 * surfaces can never disagree.
 *
 * Completeness is DERIVED ON READ and is never stored.
 *
 * Weights sum to 100:
 *   sector 15 | description 15 | buyer type 10 | target market 10
 *   contact 15 | location 10 | offerings 15 | pricing 10
 *
 * Bands: complete >= 90, strong 70-89, partial 40-69, thin < 40.
 */
final class ProfileCompleteness
{
    public const WEIGHT_SECTOR         = 15;
    public const WEIGHT_DESCRIPTION    = 15;
    public const WEIGHT_BUYER_TYPE     = 10;
    public const WEIGHT_TARGET_MARKET  = 10;
    public const WEIGHT_CONTACT        = 15;
    public const WEIGHT_LOCATION       = 10;
    public const WEIGHT_OFFERINGS      = 15;
    public const WEIGHT_PRICING        = 10;

    /** A description shorter than this counts as a tagline, not a description. */
    public const DESCRIPTION_MIN_CHARS = 120;

    /** A target market shorter than this is not yet a target market. */
    public const TARGET_MARKET_MIN_CHARS = 40;

    public const BAND_COMPLETE = 'complete';
    public const BAND_STRONG   = 'strong';
    public const BAND_PARTIAL  = 'partial';
    public const BAND_THIN     = 'thin';

    /** Tab section a gap should focus when the user clicks "Fix". */
    public const ACTION_IDENTITY   = 'identity';
    public const ACTION_POSITIONING = 'positioning';
    public const ACTION_OFFERINGS  = 'offerings';

    /**
     * @param array<string,mixed> $company  the company row, optionally carrying
     *        an 'industry' key: the resolved industry (id, name, path, isActive)
     * @param array<int,array<string,mixed>> $offerings  offering rows
     * @return array{score:int, band:string, missing:array<int,array<string,mixed>>, met:array<int,array<string,mixed>>, weights:array<string,int>}
     */
    public static function for(array $company, array $offerings): array
    {
        $met = [];
        $missing = [];

        // --- Sector (15): industry_id must resolve to an ACTIVE industry.
        $industry = $company['industry'] ?? null;
        if (is_array($industry) && (int)($industry['id'] ?? 0) > 0 && !empty($industry['isActive'])) {
            $met[] = self::item('profile_sector_set', 'Sector is set', self::ACTION_IDENTITY, self::WEIGHT_SECTOR);
        } else {
            $missing[] = self::item('profile_sector_missing', 'Sector is not set', self::ACTION_IDENTITY, self::WEIGHT_SECTOR);
        }

        // --- Description (15): present and long enough to be a real description.
        $description = trim((string)($company['description'] ?? ''));
        if ($description !== '' && mb_strlen($description) >= self::DESCRIPTION_MIN_CHARS) {
            $met[] = self::item('profile_description_complete', 'Business description is complete', self::ACTION_POSITIONING, self::WEIGHT_DESCRIPTION);
        } else {
            $missing[] = self::item('profile_description_short', 'Business description is missing or too short', self::ACTION_POSITIONING, self::WEIGHT_DESCRIPTION);
        }

        // --- Buyer type (10): a typed fact, never inferred.
        $buyerType = trim((string)($company['buyer_type'] ?? ''));
        if ($buyerType !== '' && $buyerType !== 'unknown') {
            $met[] = self::item('profile_buyer_type_set', 'Buyer type is set', self::ACTION_POSITIONING, self::WEIGHT_BUYER_TYPE);
        } else {
            $missing[] = self::item('profile_buyer_type_missing', 'Buyer type is not set', self::ACTION_POSITIONING, self::WEIGHT_BUYER_TYPE);
        }

        // --- Target market (10).
        $targetMarket = trim((string)($company['target_market'] ?? ''));
        if ($targetMarket !== '' && mb_strlen($targetMarket) >= self::TARGET_MARKET_MIN_CHARS) {
            $met[] = self::item('profile_target_market_set', 'Target market is described', self::ACTION_POSITIONING, self::WEIGHT_TARGET_MARKET);
        } else {
            $missing[] = self::item('profile_target_market_missing', 'Target market is missing or too short', self::ACTION_POSITIONING, self::WEIGHT_TARGET_MARKET);
        }

        // --- Contact block (15): all three parts present.
        $contactPerson   = trim((string)($company['contact_person'] ?? ''));
        $contactNumber   = trim((string)($company['contact_number'] ?? ''));
        $emailAddress    = trim((string)($company['email_address'] ?? ''));
        if ($contactPerson !== '' && $contactNumber !== '' && $emailAddress !== '') {
            $met[] = self::item('profile_contact_complete', 'Contact details are complete', self::ACTION_IDENTITY, self::WEIGHT_CONTACT);
        } else {
            $missing[] = self::item('profile_contact_incomplete', 'Contact person, number or email is missing', self::ACTION_IDENTITY, self::WEIGHT_CONTACT);
        }

        // --- Location (10): city AND business location.
        $city             = trim((string)($company['city'] ?? ''));
        $businessLocation = trim((string)($company['business_location'] ?? ''));
        if ($city !== '' && $businessLocation !== '') {
            $met[] = self::item('profile_location_set', 'Location is complete', self::ACTION_IDENTITY, self::WEIGHT_LOCATION);
        } else {
            $missing[] = self::item('profile_location_missing', 'City or business location is missing', self::ACTION_IDENTITY, self::WEIGHT_LOCATION);
        }

        // --- Offerings (15): at least one ACTIVE offering. Deactivated rows
        //     are excluded, so deactivating the last offering opens a gap.
        $active = [];
        foreach ($offerings as $offering) {
            if (!empty($offering['is_active'])) {
                $active[] = $offering;
            }
        }
        if ($active) {
            $met[] = self::item('profile_offerings_listed', 'Products or services are listed', self::ACTION_OFFERINGS, self::WEIGHT_OFFERINGS);
        } else {
            $missing[] = self::item('profile_no_offerings', 'No active products or services are listed', self::ACTION_OFFERINGS, self::WEIGHT_OFFERINGS);
        }

        // --- Pricing (10): EVERY active offering must carry a price.
        //     A price is captured when unit_price is set, or when the basis is
        //     'custom' and price_notes explains the price.
        $unpriced = [];
        foreach ($active as $offering) {
            if (!self::isPriced($offering)) {
                $unpriced[] = (string)($offering['name'] ?? 'unnamed offering');
            }
        }
        if ($active && !$unpriced) {
            $met[] = self::item('profile_offerings_priced', 'Every listed offering has a price', self::ACTION_OFFERINGS, self::WEIGHT_PRICING);
        } elseif ($active) {
            $missing[] = self::item('profile_unpriced_offerings', 'Price not captured for: ' . implode(', ', $unpriced), self::ACTION_OFFERINGS, self::WEIGHT_PRICING);
        } else {
            // No active offerings: the pricing component cannot be earned, and
            // the offerings gap already explains why.
            $missing[] = self::item('profile_unpriced_offerings', 'No price captured (no active offerings to price)', self::ACTION_OFFERINGS, self::WEIGHT_PRICING);
        }

        $score = 0;
        foreach ($met as $item) {
            $score += (int)$item['weight'];
        }

        return [
            'score' => $score,
            'band' => self::band($score),
            'missing' => $missing,
            'met' => $met,
            'weights' => self::weights(),
        ];
    }

    /**
     * An offering carries a price when unit_price is set, or when the basis is
     * 'custom' and price_notes explains the price.
     *
     * @param array<string,mixed> $offering
     */
    private static function isPriced(array $offering): bool
    {
        if (isset($offering['unit_price']) && $offering['unit_price'] !== null) {
            return true;
        }
        $basis = (string)($offering['price_basis'] ?? '');
        $notes = trim((string)($offering['price_notes'] ?? ''));
        return $basis === 'custom' && $notes !== '';
    }

    public static function band(int $score): string
    {
        if ($score >= 90) return self::BAND_COMPLETE;
        if ($score >= 70) return self::BAND_STRONG;
        if ($score >= 40) return self::BAND_PARTIAL;
        return self::BAND_THIN;
    }

    /**
     * @return array<string,int>
     */
    public static function weights(): array
    {
        return [
            'sector' => self::WEIGHT_SECTOR,
            'description' => self::WEIGHT_DESCRIPTION,
            'buyer_type' => self::WEIGHT_BUYER_TYPE,
            'target_market' => self::WEIGHT_TARGET_MARKET,
            'contact' => self::WEIGHT_CONTACT,
            'location' => self::WEIGHT_LOCATION,
            'offerings' => self::WEIGHT_OFFERINGS,
            'pricing' => self::WEIGHT_PRICING,
        ];
    }

    /**
     * @return array{code:string, message:string, action:string, weight:int}
     */
    private static function item(string $code, string $message, string $action, int $weight): array
    {
        return [
            'code' => $code,
            'message' => $message,
            'action' => $action,
            'weight' => $weight,
        ];
    }
}
