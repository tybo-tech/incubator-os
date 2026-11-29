import { Injectable } from '@angular/core';
import { MonthlyArchiveRow, Visitor, VisitorsAnalytics } from '../models/visitor.models';
import { MONTH_NAMES, formatDateKey, pad2, toDateKey } from '../utils/visitor.transform';
import { formatChange, formatNumber, formatPercent } from '../utils/visitor.analytics';

const CSV_HEADERS = [
  'Visit Date',
  'Visit Time',
  'Visitor Name',
  'Organisation',
  'Reason for Visit',
  'Facility',
  'Email',
  'Contact Number',
  'Signature URL',
  'Record ID',
];

function csvCell(value: unknown): string {
  return `"${String(value ?? '').replace(/"/g, '""')}"`;
}

function sortChronologically(rows: Visitor[]): Visitor[] {
  return [...rows].sort((a, b) => a.createdAt.getTime() - b.createdAt.getTime());
}

function safeFileName(value: string): string {
  return value.replace(/[\\/:*?"<>|]+/g, '-').replace(/\s+/g, '_');
}

@Injectable({ providedIn: 'root' })
export class VisitorsExportService {
  /** Download the current filtered selection as one CSV. */
  exportFiltered(rows: Visitor[], label = 'Filtered'): void {
    const stamp = toDateKey(new Date());
    this.downloadCsv(rows, `Visitors_${label}_${stamp}.csv`);
  }

  /** Download one calendar month of the unfiltered archive. */
  exportMonth(monthKey: string, allVisitors: Visitor[], fileName?: string): void {
    const [year, month] = monthKey.split('-').map(Number);
    const rows = allVisitors.filter((row) => row.monthKey === monthKey);
    const name = fileName ?? `Visitors_${MONTH_NAMES[month - 1]}_${year}.csv`;
    this.downloadCsv(rows, name);
  }

  /**
   * Trigger one CSV download per month, oldest first. Browsers limit how many
   * automatic downloads they allow, so this is deliberately sequential.
   */
  async exportAllMonths(
    archive: MonthlyArchiveRow[],
    allVisitors: Visitor[],
    onProgress?: (done: number, total: number) => void,
  ): Promise<number> {
    const months = [...archive]
      .filter((row) => row.hasData)
      .sort((a, b) => a.key.localeCompare(b.key));

    for (let index = 0; index < months.length; index += 1) {
      const row = months[index];
      this.exportMonth(row.key, allVisitors, row.csvFileName);
      onProgress?.(index + 1, months.length);
      if (index < months.length - 1) {
        await new Promise((resolve) => setTimeout(resolve, 350));
      }
    }
    return months.length;
  }

  /** Download the complete history as a single CSV (useful fallback to bulk export). */
  exportAll(rows: Visitor[]): void {
    if (rows.length === 0) return;
    const sorted = sortChronologically(rows);
    const first = sorted[0].dateKey;
    const last = sorted[sorted.length - 1].dateKey;
    this.downloadCsv(sorted, `Visitors_All_Visits_${first}_to_${last}.csv`);
  }

  async exportSummaryPdf(analytics: VisitorsAnalytics, filterSummary: string): Promise<void> {
    const pdfMakeModule: any = await import('pdfmake/build/pdfmake');
    const fontsModule: any = await import('pdfmake/build/vfs_fonts');

    const pdfMake: any = pdfMakeModule?.default ?? pdfMakeModule;
    const fontContainer: any = fontsModule?.default ?? fontsModule;
    const vfs =
      fontContainer?.vfs ??
      fontContainer?.pdfMake?.vfs ??
      fontsModule?.vfs ??
      fontContainer;

    if (!pdfMake || typeof pdfMake.createPdf !== 'function') {
      throw new Error('PDF generator could not be loaded.');
    }
    if (!vfs || typeof vfs !== 'object') {
      throw new Error('PDF fonts could not be loaded.');
    }
    pdfMake.vfs = vfs;

    const generated = new Date();
    const doc = this.buildPdfDefinition(analytics, filterSummary, generated);
    pdfMake
      .createPdf(doc)
      .download(`Visitors_Summary_${toDateKey(generated)}.pdf`);
  }

  private downloadCsv(rows: Visitor[], fileName: string): void {
    if (rows.length === 0) return;
    const sorted = sortChronologically(rows);
    const body = sorted.map((row) => [
      row.dateKey,
      row.timeLabel,
      row.name,
      row.organisation,
      row.reason,
      row.facility,
      row.email,
      row.phone,
      row.signatureUrl,
      row.id,
    ]);

    const csv = '\uFEFF' + [CSV_HEADERS, ...body]
      .map((line) => line.map(csvCell).join(','))
      .join('\r\n');

    this.downloadBlob(
      new Blob([csv], { type: 'text/csv;charset=utf-8;' }),
      safeFileName(fileName),
    );
  }

  private downloadBlob(blob: Blob, fileName: string): void {
    if (typeof document === 'undefined') return;
    const url = URL.createObjectURL(blob);
    const anchor = document.createElement('a');
    anchor.href = url;
    anchor.download = fileName;
    anchor.style.display = 'none';
    document.body.appendChild(anchor);
    anchor.click();
    document.body.removeChild(anchor);
    setTimeout(() => URL.revokeObjectURL(url), 2000);
  }

  private buildPdfDefinition(
    analytics: VisitorsAnalytics,
    filterSummary: string,
    generated: Date,
  ): any {
    const generatedLabel =
      `${generated.getDate()} ${MONTH_NAMES[generated.getMonth()]} ${generated.getFullYear()} ` +
      `at ${pad2(generated.getHours())}:${pad2(generated.getMinutes())}`;

    const sectionTitle = (text: string) => ({
      text: text.toUpperCase(),
      fontSize: 9,
      bold: true,
      color: '#41516d',
      characterSpacing: 0.6,
      margin: [0, 16, 0, 7],
    });

    const kpi = (label: string, value: string, hint?: string) => ({
      stack: [
        { text: value, fontSize: 17, bold: true, color: '#0f1a31' },
        { text: label, fontSize: 8, color: '#71809a', margin: [0, 2, 0, 0] },
        ...(hint ? [{ text: hint, fontSize: 7, color: '#94a3b8', margin: [0, 1, 0, 0] }] : []),
      ],
      margin: [8, 7, 8, 7],
    });

    const kpiCell = (label: string, value: string, hint?: string) => ({
      ...kpi(label, value, hint),
      fillColor: '#f8fafc',
      border: [true, true, true, true],
    });

    const monthlyBody: any[] = [
      [
        { text: 'Month', bold: true },
        { text: 'Visits', bold: true, alignment: 'right' },
        { text: 'Unique visitors', bold: true, alignment: 'right' },
        { text: 'Share', bold: true, alignment: 'right' },
      ],
      ...analytics.monthly.map((row) => [
        { text: row.label },
        { text: formatNumber(row.visits), alignment: 'right' },
        { text: formatNumber(row.uniqueVisitors), alignment: 'right' },
        { text: formatPercent(row.share), alignment: 'right' },
      ]),
    ];

    const breakdownTable = (title: string, items: { label: string; count: number; share: number }[]) => ({
      width: '*',
      stack: [
        { text: title, bold: true, fontSize: 9, color: '#41516d', margin: [0, 0, 0, 5] },
        {
          table: {
            widths: ['*', 'auto', 'auto'],
            body: [
              [
                { text: 'Item', bold: true, fontSize: 8 },
                { text: 'Visits', bold: true, fontSize: 8, alignment: 'right' },
                { text: 'Share', bold: true, fontSize: 8, alignment: 'right' },
              ],
              ...items.map((item) => [
                { text: item.label, fontSize: 8 },
                { text: formatNumber(item.count), fontSize: 8, alignment: 'right' },
                { text: formatPercent(item.share), fontSize: 8, alignment: 'right' },
              ]),
            ],
          },
          layout: 'lightHorizontalLines',
        },
      ],
    });

    const weekdayBody: any[] = [
      [
        { text: 'Weekday', bold: true },
        { text: 'Visits', bold: true, alignment: 'right' },
        { text: 'Share', bold: true, alignment: 'right' },
      ],
      ...analytics.weekdays.map((row) => [
        { text: row.label },
        { text: formatNumber(row.count), alignment: 'right' },
        { text: formatPercent(row.share), alignment: 'right' },
      ]),
    ];

    const dataQualityBody: any[] = [
      [
        { text: 'Field', bold: true },
        { text: 'Complete', bold: true, alignment: 'right' },
        { text: 'Missing', bold: true, alignment: 'right' },
      ],
      ...[
        ['Email (valid)', analytics.completeness.email, analytics.completeness.missingEmail],
        ['Phone (valid)', analytics.completeness.phone, analytics.completeness.missingPhone],
        ['Organisation', analytics.completeness.organisation, analytics.completeness.missingOrganisation],
        ['Facility', analytics.completeness.facility, analytics.completeness.missingFacility],
        ['Signature', analytics.completeness.signature, analytics.completeness.missingSignature],
      ].map(([label, complete, missing]) => [
        { text: String(label) },
        { text: formatPercent(Number(complete)), alignment: 'right' },
        { text: formatNumber(Number(missing)), alignment: 'right' },
      ]),
    ];

    const content: any[] = [
      {
        columns: [
          {
            width: '*',
            stack: [
              { text: 'Visitor Summary Report', fontSize: 21, bold: true, color: '#0f1a31' },
              {
                text: 'R-BTT ACESD Incubator — live visitor sign-in analysis',
                fontSize: 10,
                color: '#41516d',
                margin: [0, 4, 0, 0],
              },
            ],
          },
          {
            width: 'auto',
            stack: [
              { text: 'GENERATED', fontSize: 7, bold: true, color: '#71809a', alignment: 'right' },
              { text: generatedLabel, fontSize: 8, color: '#41516d', alignment: 'right' },
            ],
          },
        ],
      },
      {
        canvas: [{ type: 'line', x1: 0, y1: 0, x2: 523, y2: 0, lineWidth: 1.5, lineColor: '#1763ff' }],
        margin: [0, 10, 0, 0],
      },
      {
        text: `Reporting period: ${analytics.periodLabel}`,
        fontSize: 9,
        color: '#41516d',
        margin: [0, 9, 0, 0],
      },
      {
        text: `Scope: ${filterSummary}`,
        fontSize: 8,
        color: '#71809a',
        margin: [0, 2, 0, 0],
      },
      sectionTitle('At a glance'),
      {
        table: {
          widths: ['*', '*', '*', '*'],
          body: [
            [
              kpiCell('Total visits', formatNumber(analytics.total)),
              kpiCell('Unique visitors', formatNumber(analytics.uniqueVisitors)),
              kpiCell('Organisations', formatNumber(analytics.organisations)),
              kpiCell('Active months', formatNumber(analytics.activeMonths)),
            ],
            [
              kpiCell('Average / active month', analytics.avgPerActiveMonth.toFixed(1)),
              kpiCell(
                'Busiest month',
                analytics.busiestMonth ? formatNumber(analytics.busiestMonth.visits) : '—',
                analytics.busiestMonth?.label,
              ),
              kpiCell('Peak day', analytics.peakDay ? formatNumber(analytics.peakDay.visits) : '—', analytics.peakDay?.label),
              kpiCell(
                'Latest month',
                analytics.latestMonth ? formatNumber(analytics.latestMonth.visits) : '—',
                analytics.latestMonth
                  ? `${analytics.latestMonth.label} (${formatChange(analytics.latestMonth.change)})`
                  : undefined,
              ),
            ],
          ],
        },
        layout: {
          defaultBorder: true,
          hLineWidth: () => 1,
          vLineWidth: () => 1,
          hLineColor: () => '#dfe5ee',
          vLineColor: () => '#dfe5ee',
        },
      },
      sectionTitle('Key findings'),
      {
        ul: analytics.insights.map((insight) => ({ text: insight, fontSize: 9, margin: [0, 0, 0, 4] })),
        margin: [0, 0, 0, 0],
      },
      sectionTitle('Monthly trend'),
      {
        table: {
          headerRows: 1,
          widths: ['*', 'auto', 'auto', 'auto'],
          body: monthlyBody,
        },
        layout: 'lightHorizontalLines',
      },
      sectionTitle('Reasons and facilities'),
      {
        columns: [
          breakdownTable('Reason for visit', analytics.reasons.slice(0, 8)),
          { width: 14, text: '' },
          breakdownTable('Facility used', analytics.facilities.slice(0, 8)),
        ],
      },
      sectionTitle('Visitor patterns'),
      {
        columns: [
          {
            width: '*',
            table: { headerRows: 1, widths: ['*', 'auto', 'auto'], body: weekdayBody },
            layout: 'lightHorizontalLines',
          },
          { width: 14, text: '' },
          breakdownTable(
            'Busiest hours',
            analytics.hours
              .filter((row) => row.count > 0)
              .sort((a, b) => b.count - a.count)
              .slice(0, 8)
              .sort((a, b) => a.key.localeCompare(b.key)),
          ),
        ],
      },
      sectionTitle('Most frequent organisations'),
      {
        table: {
          headerRows: 1,
          widths: ['*', 'auto', 'auto'],
          body: [
            [
              { text: 'Organisation', bold: true },
              { text: 'Visits', bold: true, alignment: 'right' },
              { text: 'Share', bold: true, alignment: 'right' },
            ],
            ...analytics.organisationsTop.map((row) => [
              { text: row.label },
              { text: formatNumber(row.count), alignment: 'right' },
              { text: formatPercent(row.share), alignment: 'right' },
            ]),
          ],
        },
        layout: 'lightHorizontalLines',
      },
      sectionTitle('Repeat visitors'),
      analytics.visitorsTop.length > 0
        ? {
            table: {
              headerRows: 1,
              widths: ['*', '*', 'auto', 'auto'],
              body: [
                [
                  { text: 'Visitor', bold: true },
                  { text: 'Organisation', bold: true },
                  { text: 'Visits', bold: true, alignment: 'right' },
                  { text: 'Last visit', bold: true, alignment: 'right' },
                ],
                ...analytics.visitorsTop.slice(0, 8).map((row) => [
                  { text: row.name },
                  { text: row.organisation },
                  { text: formatNumber(row.visits), alignment: 'right' },
                  { text: formatDateKey(row.lastVisit), alignment: 'right' },
                ]),
              ],
            },
            layout: 'lightHorizontalLines',
          }
        : { text: 'No repeat visitors match the current filters.', fontSize: 8, color: '#71809a' },
      sectionTitle('Data quality'),
      {
        columns: [
          {
            width: '*',
            table: { headerRows: 1, widths: ['*', 'auto', 'auto'], body: dataQualityBody },
            layout: 'lightHorizontalLines',
          },
          {
            width: 190,
            stack: [
              { text: 'Overall completeness', fontSize: 8, color: '#71809a' },
              {
                text: formatPercent(analytics.completeness.overallPct),
                fontSize: 22,
                bold: true,
                color: '#079447',
                margin: [0, 2, 0, 4],
              },
              {
                text:
                  'Completeness is the average of the five contact/identity fields. ' +
                  'Missing data reduces the accuracy of unique-visitor and organisation counts.',
                fontSize: 7.5,
                color: '#71809a',
                lineHeight: 1.35,
              },
            ],
            margin: [18, 0, 0, 0],
          },
        ],
      },
      {
        text:
          'Method: visits are grouped by the API CreateDate timestamp. Organisation names are merged for ' +
          'analysis when they differ only by case, spacing, punctuation or legal suffixes. Unique visitors are ' +
          'identified by normalised name plus phone (or email where no phone exists). Monthly CSV files always ' +
          'contain every visit for that month, regardless of screen filters.',
        fontSize: 7,
        color: '#94a3b8',
        margin: [0, 18, 0, 0],
        lineHeight: 1.4,
      },
    ];

    return {
      pageSize: 'A4',
      pageMargins: [36, 42, 36, 44],
      defaultStyle: { fontSize: 9, color: '#15213a', lineHeight: 1.25 },
      info: {
        title: 'Visitor Summary Report',
        author: 'Incubator OS',
        subject: 'Visitor sign-in analysis',
      },
      header: (currentPage: number) =>
        currentPage === 1
          ? undefined
          : {
              columns: [
                { text: 'Visitor Summary Report', fontSize: 8, color: '#71809a' },
                {
                  text: analytics.periodLabel,
                  fontSize: 8,
                  color: '#71809a',
                  alignment: 'right',
                },
              ],
              margin: [36, 20, 36, 0],
            },
      footer: (currentPage: number, pageCount: number) => ({
        columns: [
          {
            text: 'Source: rbttacesd.co.za visitor sign-in API',
            fontSize: 7,
            color: '#94a3b8',
          },
          {
            text: `Page ${currentPage} of ${pageCount}`,
            fontSize: 7,
            color: '#94a3b8',
            alignment: 'right',
          },
        ],
        margin: [36, 0, 36, 0],
      }),
      content,
    };
  }
}
