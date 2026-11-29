import {
  BreakdownItem,
  CompletenessStat,
  MonthlyArchiveRow,
  MonthlyStat,
  PeakDay,
  TopVisitor,
  Visitor,
  VisitorFilterState,
  VisitorsAnalytics,
  YearlyStat,
} from '../models/visitor.models';
import {
  MONTH_NAMES,
  WEEKDAY_NAMES,
  addMonthKey,
  formatDate,
  formatDateKey,
  monthKeyOf,
  monthLabel,
  monthShortLabel,
  parseMonthKey,
  prettyLabel,
  toDateKey,
  toMonthKey,
  uniqueSorted,
} from './visitor.transform';

const numberFormatter = new Intl.NumberFormat('en-ZA');

export function formatNumber(value: number | null | undefined): string {
  return numberFormatter.format(value ?? 0);
}

export function formatPercent(value: number, digits = 1): string {
  return `${(Number.isFinite(value) ? value : 0).toFixed(digits)}%`;
}

export function formatChange(value: number | null): string {
  if (value === null || !Number.isFinite(value)) return '—';
  if (value === 0) return '0.0%';
  const prefix = value > 0 ? '+' : '';
  return `${prefix}${value.toFixed(1)}%`;
}

function share(count: number, total: number): number {
  return total > 0 ? (count / total) * 100 : 0;
}

function relativeBar(count: number, max: number): number {
  return max > 0 ? (count / max) * 100 : 0;
}

function countBy<T>(rows: T[], pick: (row: T) => string): Map<string, number> {
  const map = new Map<string, number>();
  for (const row of rows) {
    const key = pick(row);
    map.set(key, (map.get(key) ?? 0) + 1);
  }
  return map;
}

function topKey(map: Map<string, number>, fallback = 'Not recorded'): string {
  let best = fallback;
  let bestCount = -1;
  for (const [key, count] of map) {
    if (count > bestCount || (count === bestCount && key.localeCompare(best) < 0)) {
      best = key;
      bestCount = count;
    }
  }
  return best;
}

function toBreakdown(map: Map<string, number>, total: number, fallbackLabel?: string): BreakdownItem[] {
  const max = Math.max(0, ...map.values());
  return Array.from(map.entries())
    .map(([key, count]) => ({
      key,
      label: fallbackLabel && key === '__missing__' ? fallbackLabel : key,
      count,
      share: share(count, total),
      barPct: relativeBar(count, max),
    }))
    .sort((a, b) => b.count - a.count || a.label.localeCompare(b.label));
}

export function applyVisitorFilters(visitors: Visitor[], filters: VisitorFilterState): Visitor[] {
  const search = filters.search.trim().toLowerCase();
  const reasons = new Set(filters.reasons);
  const facilities = new Set(filters.facilities);

  let rows = visitors.filter((visitor) => {
    if (filters.from && visitor.dateKey < filters.from) return false;
    if (filters.to && visitor.dateKey > filters.to) return false;
    if (reasons.size > 0 && !reasons.has(visitor.reason)) return false;
    if (facilities.size > 0 && !facilities.has(visitor.facility)) return false;
    if (search) {
      const haystack = [
        visitor.name,
        visitor.organisation,
        visitor.email,
        visitor.phone,
        visitor.reason,
        visitor.facility,
        visitor.dateKey,
      ].join(' ').toLowerCase();
      if (!haystack.includes(search)) return false;
    }
    return true;
  });

  if (filters.scope === 'repeat') {
    const counts = countBy(rows, (row) => row.visitorKey);
    rows = rows.filter((row) => (counts.get(row.visitorKey) ?? 0) > 1);
  } else if (filters.scope === 'incomplete') {
    rows = rows.filter((row) => !row.hasEmail || !row.hasPhone || !row.hasOrganisation);
  }

  return rows.sort((a, b) => b.createdAt.getTime() - a.createdAt.getTime());
}

function buildMonthlyRows(visitors: Visitor[], startKey: string, endKey: string): MonthlyStat[] {
  const buckets = new Map<string, Visitor[]>();
  for (const visitor of visitors) {
    const list = buckets.get(visitor.monthKey);
    if (list) list.push(visitor);
    else buckets.set(visitor.monthKey, [visitor]);
  }

  const rows: MonthlyStat[] = [];
  let cursor = startKey;
  let previousVisits = 0;
  let guard = 0;

  while (cursor <= endKey && guard < 360) {
    guard += 1;
    const parsed = parseMonthKey(cursor);
    if (!parsed) break;
    const bucket = buckets.get(cursor) ?? [];
    const unique = new Set(bucket.map((row) => row.visitorKey));
    const orgs = new Set(
      bucket.filter((row) => row.hasOrganisation).map((row) => row.organisationKey),
    );
    const reasons = countBy(bucket, (row) => row.reason);
    const facilities = countBy(bucket, (row) => row.facility);
    const change = previousVisits > 0
      ? ((bucket.length - previousVisits) / previousVisits) * 100
      : null;

    rows.push({
      key: cursor,
      year: parsed.year,
      monthIndex: parsed.monthIndex,
      label: monthLabel(parsed.year, parsed.monthIndex),
      shortLabel: monthShortLabel(parsed.year, parsed.monthIndex),
      visits: bucket.length,
      uniqueVisitors: unique.size,
      organisations: orgs.size,
      topReason: bucket.length > 0 ? topKey(reasons) : '—',
      topFacility: bucket.length > 0 ? topKey(facilities) : '—',
      change,
      share: 0,
      barPct: 0,
    });

    previousVisits = bucket.length;
    cursor = addMonthKey(cursor, 1);
  }

  const total = rows.reduce((sum, row) => sum + row.visits, 0);
  const max = Math.max(0, ...rows.map((row) => row.visits));
  for (const row of rows) {
    row.share = share(row.visits, total);
    row.barPct = relativeBar(row.visits, max);
  }
  return rows;
}

function buildCompleteness(visitors: Visitor[]): CompletenessStat {
  const total = visitors.length;
  const missingEmail = visitors.filter((row) => !row.hasEmail).length;
  const missingPhone = visitors.filter((row) => !row.hasPhone).length;
  const missingOrganisation = visitors.filter((row) => !row.hasOrganisation).length;
  const missingFacility = visitors.filter((row) => !row.hasFacility).length;
  const missingSignature = visitors.filter((row) => !row.hasSignature).length;

  const pct = (missing: number) => (total > 0 ? ((total - missing) / total) * 100 : 100);
  const values = [
    pct(missingEmail),
    pct(missingPhone),
    pct(missingOrganisation),
    pct(missingFacility),
    pct(missingSignature),
  ];

  return {
    email: pct(missingEmail),
    phone: pct(missingPhone),
    organisation: pct(missingOrganisation),
    facility: pct(missingFacility),
    signature: pct(missingSignature),
    missingEmail,
    missingPhone,
    missingOrganisation,
    missingFacility,
    missingSignature,
    overallPct: values.reduce((sum, value) => sum + value, 0) / values.length,
  };
}

function buildOrganisationBreakdown(visitors: Visitor[], total: number): BreakdownItem[] {
  const groups = new Map<string, { count: number; labels: Map<string, number> }>();
  for (const visitor of visitors) {
    if (!visitor.hasOrganisation) continue;
    const existing = groups.get(visitor.organisationKey);
    if (existing) {
      existing.count += 1;
      existing.labels.set(visitor.organisation, (existing.labels.get(visitor.organisation) ?? 0) + 1);
    } else {
      groups.set(visitor.organisationKey, {
        count: 1,
        labels: new Map([[visitor.organisation, 1]]),
      });
    }
  }

  const items = Array.from(groups.entries()).map(([key, group]) => {
    const label = prettyLabel(topKey(group.labels, key));
    return {
      key,
      label,
      count: group.count,
      share: share(group.count, total),
      barPct: 0,
    };
  });

  const max = Math.max(0, ...items.map((item) => item.count));
  for (const item of items) item.barPct = relativeBar(item.count, max);
  return items.sort((a, b) => b.count - a.count || a.label.localeCompare(b.label));
}

function buildTopVisitors(visitors: Visitor[]): { top: TopVisitor[]; repeatVisitors: number } {
  const groups = new Map<string, {
    count: number;
    names: Map<string, number>;
    organisations: Map<string, number>;
    lastVisit: number;
  }>();

  for (const visitor of visitors) {
    const existing = groups.get(visitor.visitorKey);
    if (existing) {
      existing.count += 1;
      existing.names.set(visitor.name, (existing.names.get(visitor.name) ?? 0) + 1);
      existing.organisations.set(
        visitor.organisation,
        (existing.organisations.get(visitor.organisation) ?? 0) + 1,
      );
      existing.lastVisit = Math.max(existing.lastVisit, visitor.createdAt.getTime());
    } else {
      groups.set(visitor.visitorKey, {
        count: 1,
        names: new Map([[visitor.name, 1]]),
        organisations: new Map([[visitor.organisation, 1]]),
        lastVisit: visitor.createdAt.getTime(),
      });
    }
  }

  const top: TopVisitor[] = Array.from(groups.entries())
    .filter(([, group]) => group.count > 1)
    .map(([key, group]) => ({
      key,
      name: prettyLabel(topKey(group.names)),
      organisation: prettyLabel(topKey(group.organisations)),
      visits: group.count,
      lastVisit: toDateKey(new Date(group.lastVisit)),
    }))
    .sort((a, b) => b.visits - a.visits || a.name.localeCompare(b.name))
    .slice(0, 12);

  const repeatVisitors = Array.from(groups.values()).filter((group) => group.count > 1).length;
  return { top, repeatVisitors };
}

function buildInsights(
  visitors: Visitor[],
  total: number,
  uniqueVisitors: number,
  organisations: number,
  monthly: MonthlyStat[],
  reasons: BreakdownItem[],
  weekdays: BreakdownItem[],
  hours: BreakdownItem[],
  organisationsTop: BreakdownItem[],
  completeness: CompletenessStat,
  repeatVisitors: number,
  currentMonthKey: string,
  currentMonthVisits: number,
  periodLabel: string,
): string[] {
  const insights: string[] = [];
  if (total === 0) {
    return ['No visits match the current filters. Clear the filters or widen the date range.'];
  }

  insights.push(
    `${formatNumber(total)} visits from ${formatNumber(uniqueVisitors)} unique visitors across ` +
    `${formatNumber(organisations)} organisations were recorded from ${periodLabel}.`,
  );

  const withData = monthly.filter((row) => row.visits > 0);
  if (withData.length > 0) {
    const busiest = withData.reduce((best, row) => (row.visits > best.visits ? row : best), withData[0]);
    insights.push(
      `${busiest.label} was the busiest month with ${formatNumber(busiest.visits)} visits ` +
      `(${formatPercent(busiest.share)} of the period).`,
    );

    const latest = withData[withData.length - 1];
    const beforeLatest = withData.filter((row) => row.key < latest.key).slice(-1)[0];
    if (beforeLatest && beforeLatest.visits > 0 && latest.key !== currentMonthKey) {
      const change = ((latest.visits - beforeLatest.visits) / beforeLatest.visits) * 100;
      const direction = change >= 0 ? 'up' : 'down';
      insights.push(
        `${latest.label} recorded ${formatNumber(latest.visits)} visits — ${direction} ` +
        `${formatPercent(Math.abs(change))} on ${beforeLatest.label} (${formatNumber(beforeLatest.visits)}).`,
      );
    }
  }

  if (reasons.length > 0) {
    const first = reasons[0];
    const second = reasons[1];
    insights.push(
      second
        ? `${first.label} is the most common reason (${formatPercent(first.share)}), followed by ` +
          `${second.label} (${formatPercent(second.share)}).`
        : `${first.label} is the most common reason (${formatPercent(first.share)}).`,
    );
  }

  const busiestDay = weekdays.reduce((best, row) => (row.count > best.count ? row : best), weekdays[0]);
  const busiestHour = hours.reduce((best, row) => (row.count > best.count ? row : best), hours[0]);
  if (busiestDay && busiestDay.count > 0) {
    insights.push(
      `${busiestDay.label} is the busiest weekday (${formatNumber(busiestDay.count)} visits, ` +
      `${formatPercent(busiestDay.share)}); arrivals peak around ${busiestHour.label} ` +
      `(${formatNumber(busiestHour.count)} visits).`,
    );
  }

  if (organisationsTop.length > 0) {
    const top = organisationsTop[0];
    insights.push(
      `${top.label} is the most frequent organisation with ${formatNumber(top.count)} visits ` +
      `(${formatPercent(top.share)}).`,
    );
  }

  if (repeatVisitors > 0) {
    insights.push(
      `${formatNumber(repeatVisitors)} visitors (${formatPercent(share(repeatVisitors, uniqueVisitors))} of unique visitors) ` +
      `have visited more than once.`,
    );
  }

  insights.push(
    `Contact data is ${formatPercent(completeness.overallPct)} complete; email is missing or invalid on ` +
    `${formatNumber(completeness.missingEmail)} records and facility is missing on ` +
    `${formatNumber(completeness.missingFacility)}.`,
  );

  if (currentMonthVisits > 0) {
    const [year, month] = currentMonthKey.split('-').map(Number);
    insights.push(
      `${monthLabel(year, month - 1)} has recorded ${formatNumber(currentMonthVisits)} visits so far.`,
    );
  }

  return insights;
}

export function buildVisitorAnalytics(
  visitors: Visitor[],
  from = '',
  to = '',
  now = new Date(),
): VisitorsAnalytics {
  const total = visitors.length;
  const uniqueVisitorKeys = new Set(visitors.map((row) => row.visitorKey));
  const organisationKeys = new Set(
    visitors.filter((row) => row.hasOrganisation).map((row) => row.organisationKey),
  );

  const dates = visitors.map((row) => row.createdAt.getTime());
  const firstDate = dates.length > 0 ? new Date(Math.min(...dates)) : null;
  const lastDate = dates.length > 0 ? new Date(Math.max(...dates)) : null;

  const currentMonthKey = toMonthKey(now.getFullYear(), now.getMonth());
  const previousMonthKey = addMonthKey(currentMonthKey, -1);

  const startKey = from
    ? from.slice(0, 7)
    : firstDate
      ? monthKeyOf(firstDate)
      : currentMonthKey;
  const endKey = to
    ? to.slice(0, 7)
    : currentMonthKey;

  const monthly = startKey <= endKey
    ? buildMonthlyRows(visitors, startKey, endKey)
    : buildMonthlyRows(visitors, endKey, startKey);

  const activeMonths = monthly.filter((row) => row.visits > 0).length;
  const avgPerActiveMonth = activeMonths > 0 ? total / activeMonths : 0;

  const withData = monthly.filter((row) => row.visits > 0);
  const busiestMonth = withData.length > 0
    ? withData.reduce((best, row) => (row.visits > best.visits ? row : best), withData[0])
    : null;
  const latestMonth = withData.length > 0 ? withData[withData.length - 1] : null;

  const currentMonthVisits = visitors.filter((row) => row.monthKey === currentMonthKey).length;
  const previousMonthVisits = visitors.filter((row) => row.monthKey === previousMonthKey).length;
  const currentMonthChange = previousMonthVisits > 0
    ? ((currentMonthVisits - previousMonthVisits) / previousMonthVisits) * 100
    : null;

  const reasonsMap = countBy(visitors, (row) => row.reason);
  const facilitiesMap = countBy(visitors, (row) => row.facility);
  const reasons = toBreakdown(reasonsMap, total);
  const facilities = toBreakdown(facilitiesMap, total);

  const weekdayMap = new Map<string, number>(WEEKDAY_NAMES.map((day) => [day, 0]));
  for (const visitor of visitors) {
    weekdayMap.set(visitor.weekday, (weekdayMap.get(visitor.weekday) ?? 0) + 1);
  }
  const weekdays = toBreakdown(weekdayMap, total).sort(
    (a, b) => WEEKDAY_NAMES.indexOf(a.label as typeof WEEKDAY_NAMES[number]) -
      WEEKDAY_NAMES.indexOf(b.label as typeof WEEKDAY_NAMES[number]),
  );

  const hourMap = new Map<string, number>();
  for (let hour = 0; hour < 24; hour += 1) hourMap.set(`${String(hour).padStart(2, '0')}:00`, 0);
  for (const visitor of visitors) {
    const key = `${String(visitor.hour).padStart(2, '0')}:00`;
    hourMap.set(key, (hourMap.get(key) ?? 0) + 1);
  }
  const hours = toBreakdown(hourMap, total).sort((a, b) => a.key.localeCompare(b.key));

  const organisationsBreakdown = buildOrganisationBreakdown(visitors, total);
  const organisationsTop = organisationsBreakdown.slice(0, 12);
  const { top: visitorsTop, repeatVisitors } = buildTopVisitors(visitors);

  const dayMap = countBy(visitors, (row) => row.dateKey);
  let peakDay: PeakDay | null = null;
  for (const [dateKey, count] of dayMap) {
    if (!peakDay || count > peakDay.visits) {
      peakDay = { dateKey, label: formatDateKey(dateKey), visits: count };
    }
  }

  const completeness = buildCompleteness(visitors);

  const yearlyMap = new Map<number, Visitor[]>();
  for (const visitor of visitors) {
    const list = yearlyMap.get(visitor.year);
    if (list) list.push(visitor);
    else yearlyMap.set(visitor.year, [visitor]);
  }
  const yearly: YearlyStat[] = Array.from(yearlyMap.entries())
    .map(([year, rows]) => {
      const months = new Set(rows.map((row) => row.monthKey));
      const orgs = new Set(rows.filter((row) => row.hasOrganisation).map((row) => row.organisationKey));
      return {
        year,
        visits: rows.length,
        uniqueVisitors: new Set(rows.map((row) => row.visitorKey)).size,
        organisations: orgs.size,
        avgPerActiveMonth: months.size > 0 ? rows.length / months.size : 0,
      };
    })
    .sort((a, b) => a.year - b.year);

  const periodLabel = firstDate && lastDate
    ? `${formatDate(firstDate)} to ${formatDate(lastDate)}`
    : 'the selected period';

  const insights = buildInsights(
    visitors,
    total,
    uniqueVisitorKeys.size,
    organisationKeys.size,
    monthly,
    reasons,
    weekdays,
    hours,
    organisationsTop,
    completeness,
    repeatVisitors,
    currentMonthKey,
    currentMonthVisits,
    periodLabel,
  );

  return {
    total,
    uniqueVisitors: uniqueVisitorKeys.size,
    organisations: organisationKeys.size,
    activeMonths,
    avgPerActiveMonth,
    busiestMonth,
    latestMonth,
    currentMonthVisits,
    previousMonthVisits,
    currentMonthChange,
    peakDay,
    monthly,
    yearly,
    reasons,
    facilities,
    weekdays,
    hours,
    organisationsTop,
    visitorsTop,
    repeatVisitors,
    completeness,
    insights,
    firstDate,
    lastDate,
    periodLabel,
  };
}

/**
 * Every month from the first recorded visit to the current month, newest first.
 * This archive is deliberately unfiltered so the monthly downloads are a
 * complete, stable record of each month.
 */
export function buildMonthlyArchive(all: Visitor[], now = new Date()): MonthlyArchiveRow[] {
  if (all.length === 0) return [];
  const sorted = [...all].sort((a, b) => a.createdAt.getTime() - b.createdAt.getTime());
  const firstKey = sorted[0].monthKey;
  const currentKey = toMonthKey(now.getFullYear(), now.getMonth());
  const lastKey = sorted[sorted.length - 1].monthKey;
  const endKey = lastKey > currentKey ? lastKey : currentKey;

  return buildMonthlyRows(all, firstKey, endKey)
    .slice()
    .reverse()
    .map((row) => ({
      ...row,
      hasData: row.visits > 0,
      csvFileName: `Visitors_${MONTH_NAMES[row.monthIndex]}_${row.year}.csv`,
    }));
}

export function availableReasons(visitors: Visitor[]): string[] {
  return uniqueSorted(visitors.map((row) => row.reason));
}

export function availableFacilities(visitors: Visitor[]): string[] {
  return uniqueSorted(visitors.map((row) => row.facility));
}

export { formatDate };
