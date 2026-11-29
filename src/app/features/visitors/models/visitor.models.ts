/**
 * Visitor records come from the live R-BTT ACESD data-item API
 * (`/data-item/list.php?TableName=Visitors`). The API shape is a "node" record:
 * a small set of fixed fields plus a free-form Metadata object.
 *
 * Nothing in this feature is persisted to the Incubator OS database — the page
 * reads the live endpoint and analyses the payload in the browser.
 */

export interface RawVisitorMetadata {
  ReasonForVisit?: string | null;
  Email?: string | null;
  Facility?: string | null;
  ContactNumber?: string | null;
  Signature?: string | null;
  [key: string]: unknown;
}

export interface RawVisitorNode {
  Id?: string | null;
  Name?: string | null;
  TableName?: string | null;
  ShortDescription?: string | null;
  LongDescription?: string | null;
  Metadata?: RawVisitorMetadata | null;
  StatusText?: string | null;
  CreateUserId?: string | null;
  ModifyUserId?: string | null;
  CreateDate?: string | null;
  ModifyDate?: string | null;
  ParentId?: string | null;
  ItemType?: string | null;
  Data?: unknown;
}

/** A cleaned, analysis-ready visitor visit. */
export interface Visitor {
  id: string;
  name: string;
  /** Display label for the organisation, preserving the most common spelling. */
  organisation: string;
  /** Normalised key used to merge spelling/case variants of the same organisation. */
  organisationKey: string;
  reason: string;
  facility: string;
  email: string;
  phone: string;
  phoneKey: string;
  signatureUrl: string;
  /** Stable identity key used for unique-visitor counts (name + phone/email). */
  visitorKey: string;
  createdAt: Date;
  /** YYYY-MM-DD */
  dateKey: string;
  /** YYYY-MM */
  monthKey: string;
  year: number;
  /** 0-based month index. */
  monthIndex: number;
  /** e.g. "April 2024" */
  monthLabel: string;
  /** 0 = Monday … 6 = Sunday */
  dayOfWeek: number;
  weekday: string;
  hour: number;
  /** HH:mm */
  timeLabel: string;
  hasEmail: boolean;
  hasPhone: boolean;
  hasOrganisation: boolean;
  hasFacility: boolean;
  hasSignature: boolean;
}

export type VisitorScope = 'all' | 'repeat' | 'incomplete';

export interface VisitorFilterState {
  /** YYYY-MM-DD, inclusive. Empty string means unbounded. */
  from: string;
  /** YYYY-MM-DD, inclusive. Empty string means unbounded. */
  to: string;
  reasons: string[];
  facilities: string[];
  search: string;
  scope: VisitorScope;
}

export interface BreakdownItem {
  key: string;
  label: string;
  count: number;
  /** Share of the filtered total, 0–100. */
  share: number;
  /** Share of the largest item in this breakdown, 0–100 (drives bar widths). */
  barPct: number;
}

export interface MonthlyStat {
  key: string;
  year: number;
  monthIndex: number;
  /** e.g. "April 2024" */
  label: string;
  /** e.g. "Apr 24" */
  shortLabel: string;
  visits: number;
  uniqueVisitors: number;
  organisations: number;
  topReason: string;
  topFacility: string;
  /** Percentage change in visits vs the previous month, null when not comparable. */
  change: number | null;
  /** Share of the filtered total, 0–100. */
  share: number;
  /** Share of the busiest month, 0–100 (drives bar widths). */
  barPct: number;
}

export interface YearlyStat {
  year: number;
  visits: number;
  uniqueVisitors: number;
  organisations: number;
  /** Average visits per active month in the year. */
  avgPerActiveMonth: number;
}

export interface TopVisitor {
  key: string;
  name: string;
  organisation: string;
  visits: number;
  lastVisit: string;
}

export interface CompletenessStat {
  email: number;
  phone: number;
  organisation: number;
  facility: number;
  signature: number;
  missingEmail: number;
  missingPhone: number;
  missingOrganisation: number;
  missingFacility: number;
  missingSignature: number;
  overallPct: number;
}

export interface PeakDay {
  dateKey: string;
  label: string;
  visits: number;
}

export interface VisitorsAnalytics {
  total: number;
  uniqueVisitors: number;
  organisations: number;
  activeMonths: number;
  avgPerActiveMonth: number;
  busiestMonth: MonthlyStat | null;
  latestMonth: MonthlyStat | null;
  currentMonthVisits: number;
  previousMonthVisits: number;
  currentMonthChange: number | null;
  peakDay: PeakDay | null;
  monthly: MonthlyStat[];
  yearly: YearlyStat[];
  reasons: BreakdownItem[];
  facilities: BreakdownItem[];
  weekdays: BreakdownItem[];
  hours: BreakdownItem[];
  organisationsTop: BreakdownItem[];
  visitorsTop: TopVisitor[];
  repeatVisitors: number;
  completeness: CompletenessStat;
  insights: string[];
  firstDate: Date | null;
  lastDate: Date | null;
  periodLabel: string;
}

export interface MonthlyArchiveRow extends MonthlyStat {
  hasData: boolean;
  csvFileName: string;
}

export interface VisitorsViewState {
  tab: 'overview' | 'monthly' | 'visits';
  from: string;
  to: string;
  reasons: string[];
  facilities: string[];
  search: string;
  scope: VisitorScope;
  pageSize: number;
  sortKey: string;
  sortDir: 'asc' | 'desc';
}
