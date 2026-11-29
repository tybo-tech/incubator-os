<?php
/**
 * Write-time scoping for nodes.
 *
 * Every record that belongs to a program cycle must arrive with a program and
 * leave with the period resolved by the server. The browser may show a program
 * picker, but it never decides the financial year or the quarter.
 *
 * Resolution order is program -> tenant -> system default, through
 * Settings::periodFor(). A missing program on a program-scoped type is a hard
 * error: an application without a program can never be counted, filtered or
 * promoted, so accepting it silently is worse than rejecting it.
 */

declare(strict_types=1);

require_once __DIR__ . '/Period.php';
require_once __DIR__ . '/Settings.php';

final class Scope
{
    /**
     * Node types that cannot exist outside a program.
     *
     * An application is the entrance to a program cycle. Everything created
     * from it (compliance, bank statements, stages) inherits the application's
     * scope through its parent, so only the root type is listed here.
     */
    public const PROGRAM_SCOPED_TYPES = ['grant_application'];

    /** Node columns written when a scope is resolved. */
    private const COLUMNS = [
        'program_id',
        'fiscal_calendar_id',
        'financial_year_id',
        'quarter',
        'period_date',
    ];

    /**
     * Resolve the scope for an incoming node write.
     *
     * @param PDO    $db      Database connection.
     * @param string $type    The node type being written.
     * @param array  $payload The decoded request body (`data`, `program_id`, ...).
     *
     * @return array{columns: array<string, mixed>, program: ?array, period: ?array}
     *
     * @throws InvalidArgumentException When a program is required but missing or unknown.
     */
    public static function forWrite(PDO $db, string $type, array $payload): array
    {
        $data = is_array($payload['data'] ?? null) ? $payload['data'] : [];
        $programId = self::programId($payload, $data);

        if ($programId === null) {
            if (in_array($type, self::PROGRAM_SCOPED_TYPES, true)) {
                throw new InvalidArgumentException(
                    'A program is required to create a ' . $type . '. Choose the program this record belongs to.'
                );
            }

            return ['columns' => [], 'program' => null, 'period' => null];
        }

        $tenantId = Settings::tenantId($db);
        $program = self::program($db, $programId, $tenantId);

        $periodDate = self::periodDate($payload, $data);
        $period = Settings::periodFor($db, $periodDate, $tenantId, $programId);

        // A calendar created after the financial-year rows were generated would
        // otherwise stamp NULL. Create the one year we need, then re-read it.
        if ($period['financial_year_id'] === null) {
            Settings::ensureFinancialYears(
                $db,
                (int) $period['calendar_id'],
                (int) $period['start_month'],
                (int) $period['fy_start_year'],
                (int) $period['fy_start_year']
            );
            $period['financial_year_id'] = Settings::financialYearId(
                $db,
                (int) $period['calendar_id'],
                (int) $period['fy_start_year']
            );
        }

        if ($period['financial_year_id'] === null) {
            throw new RuntimeException(
                'No financial year exists for ' . $period['label'] . ' in calendar #'
                . $period['calendar_id'] . '.'
            );
        }

        return [
            'columns' => [
                'program_id' => (int) $program['id'],
                'fiscal_calendar_id' => (int) $period['calendar_id'],
                'financial_year_id' => (int) $period['financial_year_id'],
                'quarter' => (int) $period['quarter'],
                'period_date' => $periodDate,
            ],
            'program' => $program,
            'period' => $period,
        ];
    }

    /** The node columns this helper can write, in insert order. */
    public static function columns(): array
    {
        return self::COLUMNS;
    }

    /** Read the program id from the request body or the node data. */
    private static function programId(array $payload, array $data): ?int
    {
        $candidate = $payload['program_id'] ?? $data['program_id'] ?? null;

        if ($candidate === null || $candidate === '' || $candidate === 0 || $candidate === '0') {
            return null;
        }

        if (!is_numeric($candidate)) {
            throw new InvalidArgumentException('program_id must be a number.');
        }

        return (int) $candidate;
    }

    /** The date the period is computed from. Defaults to today in tenant time. */
    private static function periodDate(array $payload, array $data): string
    {
        $candidate = $payload['period_date'] ?? $data['period_date'] ?? $data['intake_date'] ?? null;

        if ($candidate === null || $candidate === '') {
            return (new DateTimeImmutable('now', new DateTimeZone('Africa/Johannesburg')))->format('Y-m-d');
        }

        try {
            return (new DateTimeImmutable((string) $candidate))->format('Y-m-d');
        } catch (Throwable) {
            throw new InvalidArgumentException(
                'period_date is not a valid date: ' . (string) $candidate
            );
        }
    }

    /** Load and validate a program for the tenant. */
    private static function program(PDO $db, int $programId, int $tenantId): array
    {
        $stmt = $db->prepare(
            "SELECT id, name, parent_id, tenant_id
               FROM categories
              WHERE id = :id AND type = 'program'
              LIMIT 1"
        );
        $stmt->execute([':id' => $programId]);
        $program = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$program) {
            throw new InvalidArgumentException('Program ' . $programId . ' does not exist.');
        }

        if (isset($program['tenant_id']) && (int) $program['tenant_id'] !== $tenantId) {
            throw new InvalidArgumentException(
                'Program ' . $programId . ' belongs to another tenant.'
            );
        }

        return $program;
    }
}
