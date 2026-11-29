import { RawVisitorNode, VisitorFilterState } from '../models/visitor.models';
import {
  applyVisitorFilters,
  availableFacilities,
  availableReasons,
  buildMonthlyArchive,
  buildVisitorAnalytics,
} from './visitor.analytics';
import {
  normaliseVisitor,
  normaliseVisitors,
  normaliseOrganisationKey,
  normalisePhoneKey,
  prettyLabel,
} from './visitor.transform';

function rawVisitor(overrides: Partial<RawVisitorNode> = {}): RawVisitorNode {
  return {
    Id: 'visit-1',
    Name: '  Alice   Dlamini ',
    TableName: 'Visitors',
    ShortDescription: 'Acme  Holdings ',
    CreateDate: '2024-04-03 09:15:00',
    Metadata: {
      ReasonForVisit: 'Training',
      Email: 'ALICE@EXAMPLE.COM ',
      Facility: 'Training Room',
      ContactNumber: '084 123 4567',
      Signature: 'https://example.com/sig.png',
    },
    ...overrides,
  };
}

function filters(overrides: Partial<VisitorFilterState> = {}): VisitorFilterState {
  return {
    from: '',
    to: '',
    reasons: [],
    facilities: [],
    search: '',
    scope: 'all',
    ...overrides,
  };
}

describe('visitor transform', () => {
  it('normalises whitespace, casing, phone and organisation keys', () => {
    const visitor = normaliseVisitor(rawVisitor(), 0);

    expect(visitor).not.toBeNull();
    expect(visitor!.name).toBe('Alice Dlamini');
    expect(visitor!.organisation).toBe('Acme Holdings');
    expect(visitor!.organisationKey).toBe('acmeholdings');
    expect(visitor!.email).toBe('alice@example.com');
    expect(visitor!.phone).toBe('084 123 4567');
    expect(visitor!.phoneKey).toBe('0841234567');
    expect(visitor!.dateKey).toBe('2024-04-03');
    expect(visitor!.monthKey).toBe('2024-04');
    expect(visitor!.timeLabel).toBe('09:15');
    expect(visitor!.weekday).toBe('Wednesday');
    expect(visitor!.hasEmail).toBeTrue();
    expect(visitor!.hasPhone).toBeTrue();
    expect(visitor!.hasSignature).toBeTrue();
  });

  it('rejects invalid dates and drops unsafe signature URLs', () => {
    expect(normaliseVisitor(rawVisitor({ CreateDate: 'not-a-date' }), 0)).toBeNull();

    const visitor = normaliseVisitor(
      rawVisitor({ Metadata: { ReasonForVisit: 'Meeting', Signature: 'javascript:alert(1)' } }),
      0,
    );
    expect(visitor).not.toBeNull();
    expect(visitor!.signatureUrl).toBe('');
    expect(visitor!.hasSignature).toBeFalse();
  });

  it('sorts newest first', () => {
    const rows = normaliseVisitors([
      rawVisitor({ Id: 'old', CreateDate: '2024-01-01 08:00:00' }),
      rawVisitor({ Id: 'new', CreateDate: '2024-03-01 08:00:00' }),
    ]);
    expect(rows.map((row) => row.id)).toEqual(['new', 'old']);
  });

  it('merges organisation variants and formats labels for display', () => {
    expect(normaliseOrganisationKey('Acme Holdings (Pty) Ltd')).toBe('acmeholdings');
    expect(normaliseOrganisationKey('ACME  HOLDINGS')).toBe('acmeholdings');
    expect(normalisePhoneKey('+27 (84) 123-4567')).toBe('0841234567');
    expect(prettyLabel('INFORMATION AGENCY')).toBe('Information Agency');
    expect(prettyLabel('Haminah travel smart')).toBe('Haminah Travel Smart');
    expect(prettyLabel('CITNS')).toBe('CITNS');
    expect(prettyLabel('South32')).toBe('South32');
    expect(prettyLabel('Jabulani dube')).toBe('Jabulani Dube');
  });
});

describe('visitor analytics', () => {
  const alice = rawVisitor({ Id: 'a1' });
  const aliceAgain = rawVisitor({
    Id: 'a2',
    CreateDate: '2024-04-10 10:00:00',
    Metadata: {
      ReasonForVisit: 'Meeting',
      Email: 'alice@example.com',
      Facility: 'Board Room',
      ContactNumber: '0841234567',
      Signature: 'https://example.com/sig.png',
    },
  });
  const bob = rawVisitor({
    Id: 'b1',
    Name: 'Bob Ndlovu',
    ShortDescription: 'Other Org',
    CreateDate: '2024-05-02 11:00:00',
    Metadata: {
      ReasonForVisit: 'Training',
      ContactNumber: '071 000 0000',
      Signature: 'https://example.com/sig2.png',
    },
  });

  it('filters by date, reason, facility, search and scope', () => {
    const rows = normaliseVisitors([alice, aliceAgain, bob]);

    expect(applyVisitorFilters(rows, filters()).length).toBe(3);
    expect(applyVisitorFilters(rows, filters({ reasons: ['Training'] })).length).toBe(2);
    expect(applyVisitorFilters(rows, filters({ facilities: ['Board Room'] })).length).toBe(1);
    expect(applyVisitorFilters(rows, filters({ search: 'bob' })).length).toBe(1);
    expect(applyVisitorFilters(rows, filters({ from: '2024-04-05' })).length).toBe(2);
    expect(applyVisitorFilters(rows, filters({ to: '2024-04-30' })).length).toBe(2);
    expect(applyVisitorFilters(rows, filters({ scope: 'repeat' })).length).toBe(2);
    expect(applyVisitorFilters(rows, filters({ scope: 'incomplete' })).length).toBe(1);
  });

  it('builds monthly, organisation, reason and completeness figures', () => {
    const rows = normaliseVisitors([alice, aliceAgain, bob]);
    const analytics = buildVisitorAnalytics(rows, '2024-01-01', '2024-06-30', new Date(2024, 5, 15));

    expect(analytics.total).toBe(3);
    expect(analytics.uniqueVisitors).toBe(2);
    expect(analytics.organisations).toBe(2);
    expect(analytics.activeMonths).toBe(2);
    expect(analytics.busiestMonth?.key).toBe('2024-04');
    expect(analytics.busiestMonth?.visits).toBe(2);
    expect(analytics.latestMonth?.key).toBe('2024-05');
    expect(analytics.monthly.length).toBe(6);
    expect(analytics.reasons[0].label).toBe('Training');
    expect(analytics.reasons[0].count).toBe(2);
    expect(analytics.organisationsTop[0].label).toBe('Acme Holdings');
    expect(analytics.organisationsTop[0].count).toBe(2);
    expect(analytics.repeatVisitors).toBe(1);
    expect(analytics.completeness.missingEmail).toBe(1);
    expect(analytics.completeness.missingFacility).toBe(1);
    expect(analytics.insights.length).toBeGreaterThan(3);
    expect(availableReasons(rows)).toEqual(['Meeting', 'Training']);
    expect(availableFacilities(rows)).toEqual(['Board Room', 'Not recorded', 'Training Room']);
  });

  it('builds an unfiltered newest-first monthly archive with stable file names', () => {
    const rows = normaliseVisitors([alice, aliceAgain, bob]);
    const archive = buildMonthlyArchive(rows, new Date(2024, 5, 15));

    expect(archive.map((row) => row.key)).toEqual(['2024-06', '2024-05', '2024-04']);
    expect(archive[0].hasData).toBeFalse();
    expect(archive[1].visits).toBe(1);
    expect(archive[2].visits).toBe(2);
    expect(archive[2].csvFileName).toBe('Visitors_April_2024.csv');
  });
});
