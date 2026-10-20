<?php
declare(strict_types=1);

/**
 * Validation rules for product/service offerings.
 *
 * One implementation, used by both create and update, so the two can never
 * disagree about what a valid offering is. The database enforces the two
 * rules that are cheapest to enforce there (a non-negative price, and
 * price_notes when the basis is 'custom'); everything else is checked here so
 * the error can name the field.
 */
final class ProductServiceValidator
{
    public const KINDS = ['product', 'service'];

    public const PRICE_BASES = ['unit', 'hour', 'day', 'month', 'project', 'custom'];

    public const NAME_MAX = 200;
    public const DESCRIPTION_MAX = 2000;
    public const PRICE_NOTES_MAX = 255;
    public const TARGET_SEGMENT_MAX = 255;
    public const CURRENCY_MAX = 3;

    /**
     * Validates a create payload.
     *
     * @param array<string,mixed> $data
     * @throws ProfileValidationException
     */
    public static function validateCreate(array $data): void
    {
        $errors = [];

        $name = trim((string)($data['name'] ?? ''));
        if ($name === '') {
            $errors['name'] = 'Offering name is required.';
        } elseif (mb_strlen($name) > self::NAME_MAX) {
            $errors['name'] = 'Offering name must be ' . self::NAME_MAX . ' characters or fewer.';
        }

        $kind = (string)($data['kind'] ?? 'product');
        if (!in_array($kind, self::KINDS, true)) {
            $errors['kind'] = 'Kind must be one of: ' . implode(', ', self::KINDS) . '.';
        }

        $basis = (string)($data['price_basis'] ?? 'unit');
        if (!in_array($basis, self::PRICE_BASES, true)) {
            $errors['price_basis'] = 'Price basis must be one of: ' . implode(', ', self::PRICE_BASES) . '.';
        }

        $price = $data['unit_price'] ?? null;
        if ($price !== null && $price !== '') {
            if (!is_numeric($price)) {
                $errors['unit_price'] = 'Price must be a number.';
            } elseif ((float)$price < 0) {
                $errors['unit_price'] = 'Price cannot be negative. Leave it empty if the price is not known yet.';
            }
        }

        $notes = trim((string)($data['price_notes'] ?? ''));
        if ($basis === 'custom' && $notes === '') {
            $errors['price_notes'] = 'Price notes are required when the price basis is "custom".';
        }
        if ($notes !== '' && mb_strlen($notes) > self::PRICE_NOTES_MAX) {
            $errors['price_notes'] = 'Price notes must be ' . self::PRICE_NOTES_MAX . ' characters or fewer.';
        }

        $description = (string)($data['description'] ?? '');
        if (mb_strlen($description) > self::DESCRIPTION_MAX) {
            $errors['description'] = 'Description must be ' . self::DESCRIPTION_MAX . ' characters or fewer.';
        }

        $segment = (string)($data['target_segment'] ?? '');
        if (mb_strlen($segment) > self::TARGET_SEGMENT_MAX) {
            $errors['target_segment'] = 'Target segment must be ' . self::TARGET_SEGMENT_MAX . ' characters or fewer.';
        }

        $currency = trim((string)($data['currency'] ?? 'ZAR'));
        if ($currency !== '' && strlen($currency) > self::CURRENCY_MAX) {
            $errors['currency'] = 'Currency must be a ' . self::CURRENCY_MAX . '-character code.';
        }

        if ($errors) {
            throw ProfileValidationException::of($errors);
        }
    }

    /**
     * Validates an update payload. Only the supplied fields are checked.
     *
     * @param array<string,mixed> $data
     * @throws ProfileValidationException
     */
    public static function validateUpdate(array $data): void
    {
        $errors = [];

        if (array_key_exists('name', $data) && $data['name'] !== null) {
            $name = trim((string)$data['name']);
            if ($name === '') {
                $errors['name'] = 'Offering name cannot be empty.';
            } elseif (mb_strlen($name) > self::NAME_MAX) {
                $errors['name'] = 'Offering name must be ' . self::NAME_MAX . ' characters or fewer.';
            }
        }

        if (array_key_exists('kind', $data) && $data['kind'] !== null
            && !in_array((string)$data['kind'], self::KINDS, true)) {
            $errors['kind'] = 'Kind must be one of: ' . implode(', ', self::KINDS) . '.';
        }

        if (array_key_exists('price_basis', $data) && $data['price_basis'] !== null
            && !in_array((string)$data['price_basis'], self::PRICE_BASES, true)) {
            $errors['price_basis'] = 'Price basis must be one of: ' . implode(', ', self::PRICE_BASES) . '.';
        }

        if (array_key_exists('unit_price', $data) && $data['unit_price'] !== null && $data['unit_price'] !== '') {
            if (!is_numeric($data['unit_price'])) {
                $errors['unit_price'] = 'Price must be a number.';
            } elseif ((float)$data['unit_price'] < 0) {
                $errors['unit_price'] = 'Price cannot be negative. Leave it empty if the price is not known yet.';
            }
        }

        if (array_key_exists('description', $data) && $data['description'] !== null
            && mb_strlen((string)$data['description']) > self::DESCRIPTION_MAX) {
            $errors['description'] = 'Description must be ' . self::DESCRIPTION_MAX . ' characters or fewer.';
        }

        if (array_key_exists('target_segment', $data) && $data['target_segment'] !== null
            && mb_strlen((string)$data['target_segment']) > self::TARGET_SEGMENT_MAX) {
            $errors['target_segment'] = 'Target segment must be ' . self::TARGET_SEGMENT_MAX . ' characters or fewer.';
        }

        if (array_key_exists('price_notes', $data) && $data['price_notes'] !== null
            && mb_strlen((string)$data['price_notes']) > self::PRICE_NOTES_MAX) {
            $errors['price_notes'] = 'Price notes must be ' . self::PRICE_NOTES_MAX . ' characters or fewer.';
        }

        if ($errors) {
            throw ProfileValidationException::of($errors);
        }
    }

    /**
     * The fields an update may clear to NULL.
     *
     * @return array<int,string>
     */
    public static function clearableFields(): array
    {
        return ['description', 'unit_price', 'price_notes', 'target_segment'];
    }
}
