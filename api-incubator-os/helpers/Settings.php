<?php
/**
 * Configuration resolution: program -> tenant -> system default.
 *
 * The backend never asks the browser for a financial year or quarter. It
 * resolves the calendar for the tenant (or the program override) and computes
 * the period from the date being written.
 */

declare(strict_types=1);

require_once __DIR__ . '/Period.php';

final class Settings
{
    /** @var array<int, array<string, mixed>> */
    private static array $calendarCache = [];

    private static ?int $tenantId = null;

    /**
     * The tenant every request currently belongs to.
     *
     * Tenancy is not carried by the session yet, so the first active tenant is
     * the default. When sign-in starts returning a tenant, only this method
     * changes: every calendar and period lookup already goes through it.
     */
    public static function tenantId(PDO $db): int
    {
        if (self::$tenantId !== null) {
            return self::$tenantId;
        }

        $id = $db->query("SELECT id FROM tenants WHERE status = 'active' ORDER BY id LIMIT 1")
            ->fetchColumn();

        self::$tenantId = $id === false ? 1 : (int) $id;

        return self::$tenantId;
    }

    /**
     * The effective fiscal calendar for a tenant, optionally overridden by a
     * program. Returns the Default calendar when nothing is configured.
     *
     * @return array{id:int, tenant_id:int, name:string, start_month:int, label_format:string, source:string}
     */
    public static function calendarFor(PDO $db, int $tenantId, ?int $programId = null): array
    {
        if ($programId !== null) {
            $stmt = $db->prepare(
                'SELECT fc.id, fc.tenant_id, fc.name, fc.start_month, fc.label_format
                   FROM program_settings ps
                   JOIN fiscal_calendars fc ON fc.id = ps.fiscal_calendar_id
                  WHERE ps.program_id = :program_id
                    AND fc.tenant_id = :tenant_id
                  LIMIT 1'
            );
            $stmt->execute([':program_id' => $programId, ':tenant_id' => $tenantId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($row) {
                $row['start_month'] = (int) $row['start_month'];
                $row['source'] = 'program';
                return $row;
            }
        }

        $cacheKey = $tenantId;
        if (isset(self::$calendarCache[$cacheKey])) {
            return self::$calendarCache[$cacheKey];
        }

        $stmt = $db->prepare(
            'SELECT fc.id, fc.tenant_id, fc.name, fc.start_month, fc.label_format
               FROM tenant_settings ts
               JOIN fiscal_calendars fc ON fc.id = ts.fiscal_calendar_id
              WHERE ts.tenant_id = :tenant_id
              LIMIT 1'
        );
        $stmt->execute([':tenant_id' => $tenantId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$row) {
            $stmt = $db->prepare(
                'SELECT id, tenant_id, name, start_month, label_format
                   FROM fiscal_calendars
                  WHERE tenant_id = :tenant_id
                  ORDER BY is_default DESC, id ASC
                  LIMIT 1'
            );
            $stmt->execute([':tenant_id' => $tenantId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
        }

        if (!$row) {
            return [
                'id' => 0,
                'tenant_id' => $tenantId,
                'name' => 'System default',
                'start_month' => Period::DEFAULT_START_MONTH,
                'label_format' => 'FY {start}/{end_short}',
                'source' => 'system',
            ];
        }

        $row['start_month'] = (int) $row['start_month'];
        $row['source'] = 'tenant';
        self::$calendarCache[$cacheKey] = $row;

        return $row;
    }

    /**
     * Resolve a date for a tenant/program and attach the matching
     * `financial_years` row when one exists.
     *
     * @return array<string, mixed>
     */
    public static function periodFor(PDO $db, string $date, int $tenantId, ?int $programId = null): array
    {
        $calendar = self::calendarFor($db, $tenantId, $programId);
        $period = Period::resolve($date, $calendar['start_month']);
        $period['label'] = Period::label(
            $period['fy_start_year'],
            $period['fy_end_year'],
            [],
            $calendar['label_format']
        );
        $period['calendar_id'] = (int) $calendar['id'];
        $period['calendar_name'] = $calendar['name'];
        $period['calendar_source'] = $calendar['source'];
        $period['financial_year_id'] = self::financialYearId($db, (int) $calendar['id'], $period['fy_start_year']);

        return $period;
    }

    /** Look up (or create) the financial_years row for a calendar + start year. */
    public static function financialYearId(PDO $db, int $calendarId, int $fyStartYear): ?int
    {
        $stmt = $db->prepare(
            'SELECT id FROM financial_years
              WHERE fiscal_calendar_id = :calendar_id AND fy_start_year = :year
              LIMIT 1'
        );
        $stmt->execute([':calendar_id' => $calendarId, ':year' => $fyStartYear]);
        $id = $stmt->fetchColumn();

        return $id === false ? null : (int) $id;
    }

    /**
     * Make sure a calendar has financial-year rows for a range of start years.
     * Existing rows are left untouched, so this is safe to call on every save.
     *
     * @return int number of rows created
     */
    public static function ensureFinancialYears(PDO $db, int $calendarId, int $startMonth, int $fromYear, int $toYear): int
    {
        $startMonth = Period::normaliseStartMonth($startMonth);
        $endMonth = (($startMonth - 2 + 12) % 12) + 1;

        $stmt = $db->prepare(
            'INSERT IGNORE INTO financial_years
                (fiscal_calendar_id, name, start_month, end_month, fy_start_year, fy_end_year, is_active)
             VALUES
                (:calendar, :name, :start_month, :end_month, :start_year, :end_year, 0)'
        );

        $created = 0;
        for ($year = $fromYear; $year <= $toYear; $year++) {
            $stmt->execute([
                ':calendar' => $calendarId,
                ':name' => Period::label($year, $year + 1),
                ':start_month' => $startMonth,
                ':end_month' => $endMonth,
                ':start_year' => $year,
                ':end_year' => $year + 1,
            ]);
            $created += $stmt->rowCount();
        }

        return $created;
    }

    /** Tenant settings row, with defaults applied when the row is missing. */
    public static function tenant(PDO $db, int $tenantId): array
    {
        $stmt = $db->prepare('SELECT * FROM tenant_settings WHERE tenant_id = :tenant_id LIMIT 1');
        $stmt->execute([':tenant_id' => $tenantId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$row) {
            return [
                'tenant_id' => $tenantId,
                'fiscal_calendar_id' => null,
                'program_durability' => 'perpetual',
                'visitor_require_host' => 1,
                'visitor_require_purpose' => 1,
                'application_auto_company' => 1,
                'timezone' => 'Africa/Johannesburg',
                'currency' => 'ZAR',
                'week_start' => 1,
            ];
        }

        return $row;
    }
}
