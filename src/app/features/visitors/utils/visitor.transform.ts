import { RawVisitorNode, Visitor } from '../models/visitor.models';

export const MONTH_NAMES = [
  'January', 'February', 'March', 'April', 'May', 'June',
  'July', 'August', 'September', 'October', 'November', 'December',
] as const;

export const MONTH_SHORT = [
  'Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun',
  'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec',
] as const;

/** Monday-first weekday labels, matching Visitor.dayOfWeek. */
export const WEEKDAY_NAMES = [
  'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday',
] as const;

export const WEEKDAY_SHORT = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'] as const;

const DATE_PATTERN = /^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}):(\d{2})(?::(\d{2}))?)?/;

export function pad2(value: number): string {
  return value < 10 ? `0${value}` : String(value);
}

export function toDateKey(date: Date): string {
  return `${date.getFullYear()}-${pad2(date.getMonth() + 1)}-${pad2(date.getDate())}`;
}

export function toMonthKey(year: number, monthIndex: number): string {
  return `${year}-${pad2(monthIndex + 1)}`;
}

export function monthKeyOf(date: Date): string {
  return toMonthKey(date.getFullYear(), date.getMonth());
}

export function monthLabel(year: number, monthIndex: number): string {
  return `${MONTH_NAMES[monthIndex]} ${year}`;
}

export function monthShortLabel(year: number, monthIndex: number): string {
  return `${MONTH_SHORT[monthIndex]} ${String(year).slice(2)}`;
}

export function monthKeyLabel(key: string): string {
  const [year, month] = key.split('-').map(Number);
  if (!year || !month) return key;
  return monthLabel(year, month - 1);
}

export function parseMonthKey(key: string): { year: number; monthIndex: number } | null {
  const match = /^(\d{4})-(\d{2})$/.exec(key);
  if (!match) return null;
  const year = Number(match[1]);
  const monthIndex = Number(match[2]) - 1;
  if (monthIndex < 0 || monthIndex > 11) return null;
  return { year, monthIndex };
}

export function addMonthKey(key: string, delta: number): string {
  const parsed = parseMonthKey(key);
  if (!parsed) return key;
  const date = new Date(parsed.year, parsed.monthIndex + delta, 1);
  return toMonthKey(date.getFullYear(), date.getMonth());
}

/**
 * Parse the API's `YYYY-MM-DD HH:mm:ss` timestamps as *local* wall-clock time.
 * (`new Date("2026-10-30 22:36:14")` is implementation-dependent, so we build
 * the date from its components instead.)
 */
export function parseVisitDate(value: string | null | undefined): Date | null {
  if (!value) return null;
  const match = DATE_PATTERN.exec(value.trim());
  if (!match) return null;
  const year = Number(match[1]);
  const monthIndex = Number(match[2]) - 1;
  const day = Number(match[3]);
  const hour = match[4] ? Number(match[4]) : 0;
  const minute = match[5] ? Number(match[5]) : 0;
  const second = match[6] ? Number(match[6]) : 0;
  const date = new Date(year, monthIndex, day, hour, minute, second, 0);
  if (
    date.getFullYear() !== year ||
    date.getMonth() !== monthIndex ||
    date.getDate() !== day ||
    date.getHours() !== hour ||
    date.getMinutes() !== minute
  ) {
    return null;
  }
  return date;
}

export function formatDate(date: Date | null): string {
  if (!date) return '—';
  return `${date.getDate()} ${MONTH_SHORT[date.getMonth()]} ${date.getFullYear()}`;
}

export function formatDateKey(key: string): string {
  if (!key) return '—';
  const date = parseVisitDate(`${key} 00:00:00`);
  return date ? formatDate(date) : key;
}

export function normaliseWhitespace(value: string | null | undefined): string {
  return (value ?? '').replace(/\s+/g, ' ').trim();
}

/**
 * Presentation-only title casing. The API stores many names and organisation
 * labels in inconsistent case ("Jabulani dube", "INFORMATION AGENCY"), so we
 * tidy them for display while leaving the raw values untouched for CSV export.
 * Mixed-case words with internal capitals (South32, T/Avebulela, McLaren) and
 * short acronyms (CITNS, CC) are preserved.
 */
export function prettyLabel(value: string | null | undefined): string {
  const trimmed = normaliseWhitespace(value);
  if (!trimmed) return trimmed;

  return trimmed.split(' ').map((word) => {
    if (!word) return word;
    const hasLower = /[a-z]/.test(word);
    const hasUpperAfterFirst = /[A-Z]/.test(word.slice(1));

    // Already mixed case with an internal capital: South32, T/Avebulela, McDonald.
    if (hasLower && hasUpperAfterFirst) return word;
    // Short all-caps words are usually acronyms (CITNS, CC, PTY).
    if (!hasLower && word.length <= 5) return word;
    // Long all-caps words are shouted labels ("INFORMATION") — tidy them.
    if (!hasLower) return word.charAt(0) + word.slice(1).toLowerCase();
    // All-lowercase word — capitalise it.
    if (!hasUpperAfterFirst) {
      if (word === 'cc') return 'CC';
      return word.charAt(0).toUpperCase() + word.slice(1);
    }
    return word;
  }).join(' ');
}

function nameKey(value: string): string {
  return normaliseWhitespace(value).toLowerCase().replace(/[^a-z0-9 ]/g, '');
}

/**
 * Merge organisation spelling variants: case, spacing, punctuation and legal
 * suffixes such as "Pty Ltd" / "CC" are ignored for grouping only — the display
 * label still uses the original text.
 */
export function normaliseOrganisationKey(value: string): string {
  return normaliseWhitespace(value)
    .toLowerCase()
    .replace(/\b(pty|pvt|ltd|limited|cc|inc|incorporated|t\/a|ta)\b/g, ' ')
    .replace(/[^a-z0-9]/g, '');
}

export function normalisePhoneKey(value: string): string {
  let digits = (value ?? '').replace(/\D/g, '');
  if (digits.startsWith('0027')) digits = digits.slice(4);
  if (digits.startsWith('27') && digits.length > 10) digits = digits.slice(2);
  if (digits.length === 9 && !digits.startsWith('0')) digits = `0${digits}`;
  return digits;
}

export function isValidHttpUrl(value: string): boolean {
  return /^https?:\/\//i.test(value.trim());
}

export function normaliseVisitor(raw: RawVisitorNode, index: number): Visitor | null {
  const createdAt = parseVisitDate(raw.CreateDate);
  if (!createdAt) return null;

  const meta = raw.Metadata ?? {};
  const name = normaliseWhitespace(raw.Name) || 'Unnamed visitor';
  const organisation = normaliseWhitespace(raw.ShortDescription);
  const organisationKey = normaliseOrganisationKey(organisation);
  const reason = normaliseWhitespace(meta.ReasonForVisit) || 'Not recorded';
  const facility = normaliseWhitespace(meta.Facility) || 'Not recorded';
  const email = normaliseWhitespace(meta.Email).toLowerCase();
  const phone = normaliseWhitespace(meta.ContactNumber);
  const phoneKey = normalisePhoneKey(phone);
  const signatureRaw = normaliseWhitespace(meta.Signature);
  const signatureUrl = isValidHttpUrl(signatureRaw) ? signatureRaw : '';

  const emailKey = email.includes('@') ? email : '';
  const visitorKey = `${nameKey(name)}|${phoneKey || emailKey || 'no-contact'}`;

  const dayOfWeek = (createdAt.getDay() + 6) % 7;

  return {
    id: normaliseWhitespace(raw.Id) || `visitor-${index}`,
    name,
    organisation: organisation || 'Not recorded',
    organisationKey: organisationKey || 'not-recorded',
    reason,
    facility,
    email,
    phone,
    phoneKey,
    signatureUrl,
    visitorKey,
    createdAt,
    dateKey: toDateKey(createdAt),
    monthKey: monthKeyOf(createdAt),
    year: createdAt.getFullYear(),
    monthIndex: createdAt.getMonth(),
    monthLabel: monthLabel(createdAt.getFullYear(), createdAt.getMonth()),
    dayOfWeek,
    weekday: WEEKDAY_NAMES[dayOfWeek],
    hour: createdAt.getHours(),
    timeLabel: `${pad2(createdAt.getHours())}:${pad2(createdAt.getMinutes())}`,
    hasEmail: email.includes('@'),
    hasPhone: phoneKey.length >= 9,
    hasOrganisation: organisation.length > 0,
    hasFacility: normaliseWhitespace(meta.Facility).length > 0,
    hasSignature: signatureUrl.length > 0,
  };
}

export function normaliseVisitors(raw: RawVisitorNode[]): Visitor[] {
  const out: Visitor[] = [];
  raw.forEach((row, index) => {
    const visitor = normaliseVisitor(row, index);
    if (visitor) out.push(visitor);
  });
  return out.sort((a, b) => b.createdAt.getTime() - a.createdAt.getTime());
}

export function uniqueSorted(values: string[]): string[] {
  return Array.from(new Set(values.filter(Boolean))).sort((a, b) => a.localeCompare(b));
}
