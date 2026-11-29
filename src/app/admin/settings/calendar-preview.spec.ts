import { displayDate, quarterRanges, resolveCalendarPreview } from './calendar-preview';

describe('calendar preview', () => {
  it('resolves a March financial year', () => {
    const preview = resolveCalendarPreview('2026-09-15', 3);
    expect(preview.label).toBe('FY 2026/27');
    expect(preview.quarter).toBe(3);
    expect(preview.periodStart).toBe('2026-03-01');
    expect(preview.periodEnd).toBe('2027-02-28');
    expect(preview.quarterStart).toBe('2026-09-01');
    expect(preview.quarterEnd).toBe('2026-11-30');
  });

  it('resolves the same date differently for an April calendar', () => {
    const preview = resolveCalendarPreview('2026-09-15', 4);
    expect(preview.quarter).toBe(2);
    expect(preview.periodStart).toBe('2026-04-01');
    expect(preview.periodEnd).toBe('2027-03-31');
  });

  it('resolves the same date differently for a July calendar', () => {
    const preview = resolveCalendarPreview('2026-09-15', 7);
    expect(preview.quarter).toBe(1);
    expect(preview.periodStart).toBe('2026-07-01');
    expect(preview.periodEnd).toBe('2027-06-30');
  });

  it('treats January as a calendar year', () => {
    expect(resolveCalendarPreview('2026-11-29', 1).quarter).toBe(4);
    expect(resolveCalendarPreview('2026-01-01', 1).quarter).toBe(1);
  });

  it('keeps a leap day in the previous financial year', () => {
    const preview = resolveCalendarPreview('2028-02-29', 3);
    expect(preview.label).toBe('FY 2027/28');
    expect(preview.quarter).toBe(4);
    expect(preview.periodEnd).toBe('2028-02-29');
  });

  it('builds four quarter ranges and a twelve-month ribbon', () => {
    const preview = resolveCalendarPreview('2026-09-15', 3);
    const ranges = quarterRanges(preview);
    expect(ranges.length).toBe(4);
    expect(ranges[0].start).toBe('March 2026');
    expect(ranges[0].end).toBe('May 2026');
    expect(ranges[3].end).toBe('February 2027');
    expect(preview.months.length).toBe(12);
    expect(preview.months[0].name).toBe('March');
    expect(preview.months[11].name).toBe('February');
  });

  it('honours a custom label format', () => {
    expect(resolveCalendarPreview('2026-09-15', 3, '{start} to {end}').label).toBe('2026 to 2027');
  });

  it('formats a display date without shifting time zones', () => {
    expect(displayDate('2026-09-15')).toBe('15 Sep 2026');
  });
});
