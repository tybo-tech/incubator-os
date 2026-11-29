/**
 * Client-side mirror of the backend period maths, used only for live preview.
 *
 * The backend remains authoritative (`helpers/Period.php`). This helper exists
 * so an administrator can see the effect of a calendar before saving, without
 * a round trip on every keystroke.
 */

export interface PreviewMonth {
  month: number;
  name: string;
  year: number;
  quarter: number;
}

export interface CalendarPreview {
  startMonth: number;
  fyStartYear: number;
  fyEndYear: number;
  quarter: number;
  periodStart: string;
  periodEnd: string;
  quarterStart: string;
  quarterEnd: string;
  label: string;
  months: PreviewMonth[];
}

const MONTH_NAMES = [
  'January', 'February', 'March', 'April', 'May', 'June',
  'July', 'August', 'September', 'October', 'November', 'December',
];

function pad(value: number): string {
  return String(value).padStart(2, '0');
}

function monthStart(year: number, month: number): Date {
  return new Date(Date.UTC(year, month - 1, 1));
}

function addMonths(date: Date, months: number): Date {
  return new Date(Date.UTC(date.getUTCFullYear(), date.getUTCMonth() + months, 1));
}

function lastDayOfPreviousMonth(date: Date): Date {
  return new Date(Date.UTC(date.getUTCFullYear(), date.getUTCMonth(), 0));
}

function iso(date: Date): string {
  return `${date.getUTCFullYear()}-${pad(date.getUTCMonth() + 1)}-${pad(date.getUTCDate())}`;
}

export function formatYearLabel(startYear: number, format: string): string {
  const endYear = startYear + 1;
  return (format || 'FY {start}/{end_short}')
    .replace(/\{start\}/g, String(startYear))
    .replace(/\{end\}/g, String(endYear))
    .replace(/\{end_short\}/g, String(endYear).slice(-2));
}

export function resolveCalendarPreview(
  dateIso: string,
  startMonth: number,
  labelFormat = 'FY {start}/{end_short}',
): CalendarPreview {
  const safeStart = startMonth >= 1 && startMonth <= 12 ? startMonth : 3;
  const parts = (dateIso || new Date().toISOString().slice(0, 10)).split('-').map(Number);
  const year = parts[0];
  const month = parts[1];

  const fyStartYear = month >= safeStart ? year : year - 1;
  const offset = (month - safeStart + 12) % 12;
  const quarter = Math.floor(offset / 3) + 1;

  const periodStart = monthStart(fyStartYear, safeStart);
  const periodEnd = lastDayOfPreviousMonth(addMonths(periodStart, 12));

  const quarterStart = addMonths(periodStart, (quarter - 1) * 3);
  const quarterEnd = lastDayOfPreviousMonth(addMonths(quarterStart, 3));

  const months: PreviewMonth[] = [];
  for (let index = 0; index < 12; index++) {
    const date = addMonths(periodStart, index);
    months.push({
      month: date.getUTCMonth() + 1,
      name: MONTH_NAMES[date.getUTCMonth()],
      year: date.getUTCFullYear(),
      quarter: Math.floor(index / 3) + 1,
    });
  }

  return {
    startMonth: safeStart,
    fyStartYear,
    fyEndYear: fyStartYear + 1,
    quarter,
    periodStart: iso(periodStart),
    periodEnd: iso(periodEnd),
    quarterStart: iso(quarterStart),
    quarterEnd: iso(quarterEnd),
    label: formatYearLabel(fyStartYear, labelFormat),
    months,
  };
}

/** Human month name for a 1-12 index. */
export function monthName(month: number): string {
  return MONTH_NAMES[month - 1] ?? 'Unknown';
}

/** Short display form, for example 1 Mar 2026. */
export function displayDate(isoDate: string): string {
  const parts = (isoDate || '').split('-').map(Number);
  if (parts.length !== 3 || !parts[0] || !parts[1] || !parts[2]) {
    return isoDate;
  }
  const name = MONTH_NAMES[parts[1] - 1] ?? '';
  return `${parts[2]} ${name.slice(0, 3)} ${parts[0]}`;
}

/** The four quarter ranges, as month names, for display. */
export function quarterRanges(
  preview: CalendarPreview,
): Array<{ quarter: number; start: string; end: string }> {
  const ranges: Array<{ quarter: number; start: string; end: string }> = [];

  for (let quarter = 1; quarter <= 4; quarter++) {
    const months = preview.months.filter((month) => month.quarter === quarter);
    if (months.length === 0) {
      continue;
    }
    const first = months[0];
    const last = months[months.length - 1];
    ranges.push({
      quarter,
      start: `${first.name} ${first.year}`,
      end: `${last.name} ${last.year}`,
    });
  }

  return ranges;
}
