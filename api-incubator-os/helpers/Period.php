<?php
/**
 * Financial period maths - the single source of truth for year and quarter.
 *
 * A financial year starts on `start_month` and runs for twelve months. The
 * start month is configuration, not code: a tenant can run January-December,
 * March-February or April-March, and an individual program can follow a
 * funder's year (for example July-June) without changing the tenant default.
 *
 * The quarter is always expressed inside the financial year, so Q1 is the
 * first three months after the start month. All other definitions are wrong.
 */

declare(strict_types=1);

final class Period
{
    public const DEFAULT_START_MONTH = 3;

    /** Human month names used by labels and reports. */
    private const MONTH_NAMES = [
        1 => 'January',
        2 => 'February',
        3 => 'March',
        4 => 'April',
        5 => 'May',
        6 => 'June',
        7 => 'July',
        8 => 'August',
        9 => 'September',
        10 => 'October',
        11 => 'November',
        12 => 'December',
    ];

    /**
     * Resolve a date into its financial period.
     *
     * @return array{
     *   start_month:int, fy_start_year:int, fy_end_year:int, quarter:int,
     *   period_start:string, period_end:string, quarter_start:string,
     *   quarter_end:string, label:string, quarter_label:string
     * }
     */
    public static function resolve(DateTimeImmutable|string $date, int $startMonth = self::DEFAULT_START_MONTH): array
    {
        $startMonth = self::normaliseStartMonth($startMonth);
        $d = $date instanceof DateTimeImmutable ? $date : new DateTimeImmutable($date);

        $month = (int) $d->format('n');
        $year = (int) $d->format('Y');

        $fyStartYear = $month >= $startMonth ? $year : $year - 1;
        $fyEndYear = $fyStartYear + 1;

        $monthsFromStart = ($month - $startMonth + 12) % 12;
        $quarter = intdiv($monthsFromStart, 3) + 1;

        $periodStart = self::monthStart($fyStartYear, $startMonth);
        $periodEnd = $periodStart->modify('+1 year')->modify('-1 day');

        $quarterStart = $periodStart->modify('+' . (($quarter - 1) * 3) . ' months');
        $quarterEnd = $quarterStart->modify('+3 months')->modify('-1 day');

        return [
            'start_month' => $startMonth,
            'fy_start_year' => $fyStartYear,
            'fy_end_year' => $fyEndYear,
            'quarter' => $quarter,
            'period_start' => $periodStart->format('Y-m-d'),
            'period_end' => $periodEnd->format('Y-m-d'),
            'quarter_start' => $quarterStart->format('Y-m-d'),
            'quarter_end' => $quarterEnd->format('Y-m-d'),
            'label' => self::label($fyStartYear, $fyEndYear, [
                self::MONTH_NAMES[$startMonth],
                self::MONTH_NAMES[(($startMonth - 2 + 12) % 12) + 1],
            ]),
            'quarter_label' => 'Q' . $quarter,
        ];
    }

    /**
     * Build the display label for a financial year.
     *
     * Default: "FY 2026/27". A tenant that uses calendar years can configure
     * "FY {start}" or any other format, because the label is data.
     */
    public static function label(int $fyStartYear, int $fyEndYear, array $months = [], string $format = 'FY {start}/{end_short}'): string
    {
        $replacements = [
            '{start}' => (string) $fyStartYear,
            '{end}' => (string) $fyEndYear,
            '{end_short}' => substr((string) $fyEndYear, -2),
            '{start_month}' => $months[0] ?? '',
            '{end_month}' => $months[1] ?? '',
        ];

        return strtr($format, $replacements);
    }

    /** First day of a given month, at midnight. */
    public static function monthStart(int $year, int $month): DateTimeImmutable
    {
        return new DateTimeImmutable(sprintf('%04d-%02d-01 00:00:00', $year, $month));
    }

    /** Clamp a configured start month into 1..12. */
    public static function normaliseStartMonth(int $startMonth): int
    {
        return ($startMonth >= 1 && $startMonth <= 12) ? $startMonth : self::DEFAULT_START_MONTH;
    }

    /**
     * The four quarter boundaries for a financial year, as date strings.
     *
     * @return array<int, array{quarter:int, start:string, end:string}>
     */
    public static function quarters(int $fyStartYear, int $startMonth = self::DEFAULT_START_MONTH): array
    {
        $startMonth = self::normaliseStartMonth($startMonth);
        $periodStart = self::monthStart($fyStartYear, $startMonth);

        $quarters = [];
        for ($q = 1; $q <= 4; $q++) {
            $start = $periodStart->modify('+' . (($q - 1) * 3) . ' months');
            $quarters[] = [
                'quarter' => $q,
                'start' => $start->format('Y-m-d'),
                'end' => $start->modify('+3 months')->modify('-1 day')->format('Y-m-d'),
            ];
        }

        return $quarters;
    }
}
