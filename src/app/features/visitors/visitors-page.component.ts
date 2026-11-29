import {
  ChangeDetectionStrategy,
  Component,
  OnInit,
  computed,
  effect,
  inject,
  signal,
} from '@angular/core';
import { CommonModule } from '@angular/common';
import { FormsModule } from '@angular/forms';
import { AppIconComponent } from '../../shared/components/app-icon/app-icon';
import { ViewStateService } from '../../../services/view-state.service';
import { VisitorsApiService } from './services/visitors-api.service';
import { VisitorsExportService } from './services/visitors-export.service';
import {
  MonthlyArchiveRow,
  Visitor,
  VisitorFilterState,
  VisitorScope,
  VisitorsViewState,
} from './models/visitor.models';
import {
  applyVisitorFilters,
  availableFacilities,
  availableReasons,
  buildMonthlyArchive,
  buildVisitorAnalytics,
  formatChange,
  formatNumber,
  formatPercent,
} from './utils/visitor.analytics';
import {
  formatDate,
  formatDateKey,
  pad2,
  prettyLabel,
  toDateKey,
  toMonthKey,
} from './utils/visitor.transform';

type Tab = VisitorsViewState['tab'];
type SortKey = 'createdAt' | 'name' | 'organisation' | 'reason' | 'facility';

interface KpiCard {
  label: string;
  value: string;
  hint?: string;
  icon: string;
  accent?: boolean;
}

interface TrendPoint {
  key: string;
  x: number;
  y: number;
  visits: number;
  unique: number;
  label: string;
}

interface TrendTick {
  key: string;
  y: number;
  value: string;
}

interface TrendLabel {
  key: string;
  x: number;
  label: string;
  anchor: 'start' | 'middle' | 'end';
}

interface QualityRow {
  key: string;
  label: string;
  pct: number;
  missing: number;
}

const VIEW_KEY = 'visitors-view';
const TREND_WIDTH = 900;
const TREND_HEIGHT = 280;
const TREND_PAD_LEFT = 48;
const TREND_PAD_RIGHT = 30;
const TREND_PAD_TOP = 18;
const TREND_PAD_BOTTOM = 40;

function niceCeiling(value: number): number {
  if (!Number.isFinite(value) || value <= 0) return 1;
  const power = Math.pow(10, Math.floor(Math.log10(value)));
  const unit = value / power;
  const nice = unit <= 1 ? 1 : unit <= 2 ? 2 : unit <= 5 ? 5 : 10;
  return nice * power;
}

@Component({
  selector: 'app-visitors-page',
  standalone: true,
  imports: [CommonModule, FormsModule, AppIconComponent],
  changeDetection: ChangeDetectionStrategy.OnPush,
  styles: [`
    :host {
      --ios-navy:#0f1a31; --ios-blue:#1763ff; --ios-purple:#7c3aed; --ios-green:#079447;
      --ios-orange:#e95a0c; --ios-red:#d92d20; --ios-ink:#15213a; --ios-copy:#41516d;
      --ios-muted:#71809a; --ios-line:#dfe5ee; --ios-canvas:#f6f8fb; --ios-white:#fff;
      --ios-blue-soft:#edf4ff; --ios-green-soft:#ecfdf3; --ios-red-soft:#fff1f0;
      --ios-orange-soft:#fff7ed; --ios-purple-soft:#f5f3ff;
      display:block; background:var(--ios-canvas); min-height:100%;
    }
  `],
  template: `
  <div class="sw-wrap v-wrap">
    <div class="sw-heading">
      <div>
        <div class="v-eyebrow"><span class="v-live-dot"></span> Live sign-in data · rbttacesd.co.za</div>
        <h2 class="sw-title">Visitors</h2>
        <p class="sw-subtitle">
          Every visitor sign-in at the centre, analysed by month, reason, facility and organisation —
          and ready to export.
        </p>
      </div>
      <div class="v-actions">
        <span class="v-updated">
          @if (lastLoaded(); as loaded) {
            Updated {{ formatDate(loaded) }} at {{ pad2(loaded.getHours()) }}:{{ pad2(loaded.getMinutes()) }}
          } @else {
            Not loaded yet
          }
        </span>
        <button class="sw-btn" type="button" (click)="load(true)" [disabled]="refreshing()">
          <app-icon name="arrow-path"></app-icon>
          {{ refreshing() ? 'Refreshing…' : 'Refresh' }}
        </button>
        <button
          class="sw-btn primary"
          type="button"
          (click)="exportPdf()"
          [disabled]="pdfBusy() || loading() || analytics().total === 0"
          title="Download a summary PDF of the current view">
          <app-icon name="document-text"></app-icon>
          {{ pdfBusy() ? 'Building PDF…' : 'Summary PDF' }}
        </button>
      </div>
    </div>

    @if (error()) { <div class="sw-alert error">{{ error() }}</div> }
    @if (notice()) { <div class="sw-alert success">{{ notice() }}</div> }

    @if (loading()) {
      <div class="v-skeleton">
        <div class="v-skeleton-kpis">
          @for (n of [1,2,3,4,5,6]; track n) { <div class="v-skeleton-card"></div> }
        </div>
        <div class="v-skeleton-panel"></div>
        <div class="v-skeleton-panel short"></div>
        <p class="sw-footnote">Loading visitor records from the live API…</p>
      </div>
    } @else if (raw().length === 0) {
      <div class="sw-group-empty">
        <p>No visitor records were returned by the API.</p>
        <button class="sw-btn" type="button" (click)="load(true)"><app-icon name="arrow-path"></app-icon> Try again</button>
      </div>
    } @else {
      <div class="v-kpis">
        @for (k of kpis(); track k.label) {
          <div class="v-kpi" [class.v-kpi-accent]="k.accent">
            <div class="v-kpi-icon"><app-icon [name]="k.icon"></app-icon></div>
            <div class="v-kpi-body">
              <div class="v-kpi-value">{{ k.value }}</div>
              <div class="v-kpi-label">{{ k.label }}</div>
              @if (k.hint) { <div class="v-kpi-hint" [title]="k.hint">{{ k.hint }}</div> }
            </div>
          </div>
        }
      </div>

      <div class="sw-toolbar v-toolbar">
        <div class="sw-seg" role="tablist" aria-label="Visitors views">
          <button type="button" role="tab" [class.active]="tab() === 'overview'"
                  [attr.aria-selected]="tab() === 'overview'" (click)="setTab('overview')">
            <app-icon name="chart-bar"></app-icon> Overview
          </button>
          <button type="button" role="tab" [class.active]="tab() === 'monthly'"
                  [attr.aria-selected]="tab() === 'monthly'" (click)="setTab('monthly')">
            <app-icon name="calendar-days"></app-icon> Monthly archive
          </button>
          <button type="button" role="tab" [class.active]="tab() === 'visits'"
                  [attr.aria-selected]="tab() === 'visits'" (click)="setTab('visits')">
            <app-icon name="table-cells"></app-icon> All visits
          </button>
        </div>

        <span class="sw-spacer"></span>

        @if (activeFilterCount() > 0) {
          <span class="v-filter-note">{{ activeFilterCount() }} filter{{ activeFilterCount() === 1 ? '' : 's' }} active</span>
        }
        <button class="sw-btn sm" type="button" (click)="clearFilters()" [disabled]="!hasActiveFilters()">
          <app-icon name="x-circle"></app-icon> Clear filters
        </button>
      </div>

      <div class="v-filterbar">
        <label class="v-search">
          <app-icon name="magnifying-glass"></app-icon>
          <input type="search" placeholder="Search name, organisation, email, phone…"
                 [ngModel]="search()" (ngModelChange)="onSearch($event)" aria-label="Search visitors">
          @if (search()) {
            <button class="v-search-clear" type="button" aria-label="Clear search" (click)="onSearch('')">
              <app-icon name="x-mark"></app-icon>
            </button>
          }
        </label>

        <label class="v-date">
          <span>From</span>
          <input type="date" [ngModel]="from()" (ngModelChange)="onFromChange($event)" aria-label="From date">
        </label>
        <label class="v-date">
          <span>To</span>
          <input type="date" [ngModel]="to()" (ngModelChange)="onToChange($event)" aria-label="To date">
        </label>

        <label class="v-scope">
          <span>Show</span>
          <select [ngModel]="scope()" (ngModelChange)="onScopeChange($event)" aria-label="Visitor scope">
            <option value="all">All visits</option>
            <option value="repeat">Repeat visitors</option>
            <option value="incomplete">Incomplete records</option>
          </select>
        </label>

        <button class="sw-btn" type="button" [class.active]="filtersOpen() || activeFilterCount() > 0"
                (click)="filtersOpen.set(!filtersOpen())">
          <app-icon name="funnel"></app-icon> Filter
          @if (activeFilterCount() > 0) { <span class="sw-filter-count">{{ activeFilterCount() }}</span> }
        </button>
      </div>

      @if (filtersOpen()) {
        <div class="sw-filters v-filters">
          <div class="sw-filter-row">
            <span class="sw-filter-label">Reason</span>
            <div class="sw-chipgroup">
              @for (reason of reasonOptions(); track reason) {
                <button class="sw-chip" type="button" [class.on]="reasonFilter().has(reason)"
                        (click)="toggleReason(reason)">{{ reason }}</button>
              }
            </div>
          </div>
          <div class="sw-filter-row">
            <span class="sw-filter-label">Facility</span>
            <div class="sw-chipgroup">
              @for (facility of facilityOptions(); track facility) {
                <button class="sw-chip" type="button" [class.on]="facilityFilter().has(facility)"
                        (click)="toggleFacility(facility)">{{ facility }}</button>
              }
            </div>
          </div>
          <div class="sw-filter-row">
            <span class="sw-filter-label">Applied</span>
            <div class="v-filter-summary">{{ filterSummary() }}</div>
          </div>
        </div>
      }

      @if (tab() === 'overview') {
        <section class="v-insights">
          <div class="v-insights-head">
            <app-icon name="information-circle"></app-icon>
            <div>
              <h3>What the data says</h3>
              <p>Automatically generated from {{ formatNumber(analytics().total) }} matching visits.</p>
            </div>
          </div>
          <ul>
            @for (insight of analytics().insights; track $index) { <li>{{ insight }}</li> }
          </ul>
        </section>

        <section class="v-card v-trend-card">
          <header class="v-card-head">
            <div>
              <h3>Visits by month</h3>
              <p>{{ analytics().periodLabel }} · {{ formatNumber(analytics().activeMonths) }} active months</p>
            </div>
            <div class="v-legend">
              <span class="v-legend-key"><i class="v-line-key"></i> Visits</span>
              <span class="v-legend-key"><i class="v-dot-key"></i> Monthly total</span>
            </div>
          </header>

          <div class="v-trend-wrap">
            <svg class="v-trend-svg" viewBox="0 0 900 280" role="img"
                 [attr.aria-label]="'Monthly visitor trend from ' + analytics().periodLabel">
              @for (tick of trendTicks(); track tick.key) {
                <line [attr.x1]="trendPadLeft" [attr.x2]="900 - trendPadRight"
                      [attr.y1]="tick.y" [attr.y2]="tick.y" class="v-grid"></line>
                <text [attr.x]="trendPadLeft - 9" [attr.y]="tick.y + 3"
                      text-anchor="end" class="v-axis">{{ tick.value }}</text>
              }
              <path [attr.d]="trendAreaPath()" class="v-area"></path>
              <path [attr.d]="trendLinePath()" class="v-line"></path>
              @for (point of trendPoints(); track point.key) {
                <circle [attr.cx]="point.x" [attr.cy]="point.y" r="3.4" class="v-point">
                  <title>{{ point.label }}: {{ formatNumber(point.visits) }} visits · {{ formatNumber(point.unique) }} unique</title>
                </circle>
              }
              @for (label of trendLabels(); track label.key) {
                <text [attr.x]="label.x" [attr.y]="264" [attr.text-anchor]="label.anchor"
                      class="v-axis v-axis-x">{{ label.label }}</text>
              }
            </svg>
          </div>
          <p class="v-trend-hint">Swipe the chart sideways to see every month.</p>

          <footer class="v-card-foot">
            <span><strong>{{ formatNumber(analytics().total) }}</strong> visits</span>
            <span><strong>{{ formatNumber(analytics().uniqueVisitors) }}</strong> unique visitors</span>
            <span>Busiest: <strong>{{ analytics().busiestMonth?.label || '—' }}</strong></span>
            <span>Peak day: <strong>{{ analytics().peakDay?.label || '—' }}</strong>
              @if (analytics().peakDay; as peak) { ({{ formatNumber(peak.visits) }}) }</span>
          </footer>
        </section>

        <div class="v-grid-2">
          <section class="v-card">
            <header class="v-card-head">
              <div><h3>Why visitors come</h3><p>Reason for visit</p></div>
            </header>
            <div class="v-bars">
              @for (item of analytics().reasons; track item.key) {
                <div class="v-bar-row">
                  <div class="v-bar-label"><span>{{ item.label }}</span><strong>{{ formatNumber(item.count) }}</strong></div>
                  <div class="v-bar-track"><span [style.width.%]="item.barPct"></span></div>
                  <div class="v-bar-share">{{ formatPercent(item.share) }}</div>
                </div>
              }
            </div>
          </section>

          <section class="v-card">
            <header class="v-card-head">
              <div><h3>Where visits happen</h3><p>Facility used</p></div>
            </header>
            <div class="v-bars v-bars-facility">
              @for (item of analytics().facilities; track item.key) {
                <div class="v-bar-row">
                  <div class="v-bar-label"><span>{{ item.label }}</span><strong>{{ formatNumber(item.count) }}</strong></div>
                  <div class="v-bar-track"><span [style.width.%]="item.barPct"></span></div>
                  <div class="v-bar-share">{{ formatPercent(item.share) }}</div>
                </div>
              }
            </div>
          </section>
        </div>

        <div class="v-grid-2">
          <section class="v-card">
            <header class="v-card-head">
              <div><h3>When visitors arrive</h3><p>Day of week</p></div>
            </header>
            <div class="v-weekdays">
              @for (day of analytics().weekdays; track day.key) {
                <div class="v-weekday">
                  <div class="v-weekday-track"><span [style.height.%]="day.barPct"></span></div>
                  <div class="v-weekday-value">{{ formatNumber(day.count) }}</div>
                  <div class="v-weekday-label">{{ day.label.slice(0, 3) }}</div>
                </div>
              }
            </div>
          </section>

          <section class="v-card">
            <header class="v-card-head">
              <div><h3>Arrival times</h3><p>Hour of day</p></div>
            </header>
            <div class="v-hours">
              @for (hour of analytics().hours; track hour.key; let i = $index) {
                <div class="v-hour" [title]="hour.key + ' — ' + formatNumber(hour.count) + ' visits'">
                  <div class="v-hour-track"><span [style.height.%]="hour.barPct"></span></div>
                  @if (i % 3 === 0) { <div class="v-hour-label">{{ hour.key.slice(0, 2) }}</div> }
                </div>
              }
            </div>
          </section>
        </div>

        <div class="v-grid-2">
          <section class="v-card">
            <header class="v-card-head">
              <div><h3>Top organisations</h3><p>Spelling variants merged for analysis</p></div>
            </header>
            <div class="v-org-list">
              @for (org of analytics().organisationsTop; track org.key; let i = $index) {
                <div class="v-org-row">
                  <div class="v-org-rank">{{ i + 1 }}</div>
                  <div class="v-org-main">
                    <div class="v-org-name">{{ org.label }}</div>
                    <div class="v-org-track"><span [style.width.%]="org.barPct"></span></div>
                  </div>
                  <div class="v-org-count">{{ formatNumber(org.count) }}</div>
                </div>
              }
            </div>
          </section>

          <section class="v-card">
            <header class="v-card-head">
              <div>
                <h3>Repeat visitors</h3>
                <p>{{ formatNumber(analytics().repeatVisitors) }} people with more than one visit</p>
              </div>
            </header>
            @if (analytics().visitorsTop.length > 0) {
              <div class="v-table-wrap">
                <table class="sw-table v-table">
                  <thead>
                    <tr><th>Visitor</th><th>Organisation</th><th class="num">Visits</th><th class="num">Last visit</th></tr>
                  </thead>
                  <tbody>
                    @for (row of analytics().visitorsTop; track row.key) {
                      <tr>
                        <td><div class="v-cell-strong">{{ row.name }}</div></td>
                        <td><div class="v-cell-sub">{{ row.organisation }}</div></td>
                        <td class="num"><span class="sw-count">{{ formatNumber(row.visits) }}</span></td>
                        <td class="num v-nowrap">{{ formatDateKey(row.lastVisit) }}</td>
                      </tr>
                    }
                  </tbody>
                </table>
              </div>
            } @else {
              <div class="v-empty-note">No repeat visitors match the current filters.</div>
            }
          </section>
        </div>

        <section class="v-card">
          <header class="v-card-head">
            <div>
              <h3>Data quality</h3>
              <p>Completeness of the captured sign-in fields</p>
            </div>
            <div class="v-quality-score">
              <strong>{{ formatPercent(analytics().completeness.overallPct) }}</strong>
              <span>overall</span>
            </div>
          </header>
          <div class="v-quality-list">
            @for (row of qualityRows(); track row.key) {
              <div class="v-quality-row">
                <div class="v-quality-label">{{ row.label }}</div>
                <div class="v-quality-track"><span [style.width.%]="row.pct"></span></div>
                <div class="v-quality-value">{{ formatPercent(row.pct) }}</div>
                <div class="v-quality-missing">{{ formatNumber(row.missing) }} missing</div>
              </div>
            }
          </div>
        </section>
      }

      @if (tab() === 'monthly') {
        <section class="v-card">
          <header class="v-card-head v-card-head-wrap">
            <div>
              <h3>Monthly CSV archive</h3>
              <p>
                One file per month, named by month and year. Every visit in the month is included —
                these archive files are not affected by the screen filters.
              </p>
            </div>
            <div class="v-actions">
              <button class="sw-btn" type="button" (click)="exportAllHistory()">
                <app-icon name="arrow-down-tray"></app-icon> Full history (1 file)
              </button>
              <button class="sw-btn primary" type="button" (click)="exportAllMonths()" [disabled]="bulkExporting()">
                <app-icon name="arrow-down-tray"></app-icon>
                {{ bulkExporting() ? 'Downloading ' + bulkProgress().done + ' / ' + bulkProgress().total : 'Download all months' }}
              </button>
            </div>
          </header>

          @if (bulkExporting()) {
            <div class="v-progress">
              <div class="v-progress-track">
                <span [style.width.%]="archiveProgressPct()"></span>
              </div>
              <p>If your browser blocks multiple downloads, allow them for this site — or use “Full history”.</p>
            </div>
          }

          <div class="v-archive-summary">
            <div><strong>{{ formatNumber(archive().length) }}</strong><span>months covered</span></div>
            <div><strong>{{ formatNumber(archiveVisitTotal()) }}</strong><span>archived visits</span></div>
            <div><strong>{{ formatNumber(archiveYearCount()) }}</strong><span>calendar years</span></div>
            <div><strong>{{ formatDateKey(firstDateKey()) }}</strong><span>first visit</span></div>
          </div>

          <div class="v-table-wrap">
            <table class="sw-table v-table v-archive-table">
              <thead>
                <tr>
                  <th>Month</th>
                  <th class="num">Visits</th>
                  <th class="num">Unique</th>
                  <th class="num">Organisations</th>
                  <th>Top reason</th>
                  <th>Top facility</th>
                  <th class="num">Share</th>
                  <th class="num">CSV</th>
                </tr>
              </thead>
              <tbody>
                @for (row of archive(); track row.key) {
                  <tr [class.v-empty-row]="!row.hasData">
                    <td>
                      <div class="v-cell-strong">{{ row.label }}</div>
                      @if (row.change !== null && row.visits > 0) {
                        <div class="v-cell-sub" [class.v-up]="row.change >= 0" [class.v-down]="row.change < 0">
                          {{ formatChange(row.change) }} vs previous
                        </div>
                      }
                    </td>
                    <td class="num">
                      <div class="v-mini-bar"><span [style.width.%]="row.barPct"></span></div>
                      <strong>{{ formatNumber(row.visits) }}</strong>
                    </td>
                    <td class="num">{{ formatNumber(row.uniqueVisitors) }}</td>
                    <td class="num">{{ formatNumber(row.organisations) }}</td>
                    <td class="v-nowrap">{{ row.topReason }}</td>
                    <td class="v-nowrap">{{ row.topFacility }}</td>
                    <td class="num">{{ formatPercent(row.share) }}</td>
                    <td class="num">
                      <button class="sw-icon-btn" type="button" (click)="exportMonth(row)"
                              [disabled]="!row.hasData" [title]="'Download ' + row.csvFileName"
                              [attr.aria-label]="'Download ' + row.csvFileName">
                        <app-icon name="arrow-down-tray"></app-icon>
                      </button>
                    </td>
                  </tr>
                }
              </tbody>
            </table>
          </div>
        </section>
      }

      @if (tab() === 'visits') {
        <section class="v-card">
          <header class="v-card-head v-card-head-wrap">
            <div>
              <h3>All visits</h3>
              <p>{{ formatNumber(filtered().length) }} of {{ formatNumber(raw().length) }} records match the current filters.</p>
            </div>
            <div class="v-actions">
              <label class="v-page-size">
                <span>Rows</span>
                <select [ngModel]="pageSize()" (ngModelChange)="onPageSizeChange($event)">
                  <option [ngValue]="10">10</option>
                  <option [ngValue]="25">25</option>
                  <option [ngValue]="50">50</option>
                  <option [ngValue]="100">100</option>
                </select>
              </label>
              <button class="sw-btn" type="button" (click)="exportFiltered()" [disabled]="filtered().length === 0">
                <app-icon name="arrow-down-tray"></app-icon> Download filtered CSV
              </button>
            </div>
          </header>

          @if (filtered().length === 0) {
            <div class="v-empty-note">
              No visits match the current filters.
              <button class="sw-link" type="button" (click)="clearFilters()">Clear filters</button>
            </div>
          } @else {
            <div class="v-table-wrap">
              <table class="sw-table v-table v-visits-table">
                <thead>
                  <tr>
                    <th class="sortable" (click)="toggleSort('createdAt')">Date / time <app-icon [name]="sortIcon('createdAt')"></app-icon></th>
                    <th class="sortable" (click)="toggleSort('name')">Visitor <app-icon [name]="sortIcon('name')"></app-icon></th>
                    <th class="sortable" (click)="toggleSort('organisation')">Organisation <app-icon [name]="sortIcon('organisation')"></app-icon></th>
                    <th class="sortable" (click)="toggleSort('reason')">Reason <app-icon [name]="sortIcon('reason')"></app-icon></th>
                    <th class="sortable" (click)="toggleSort('facility')">Facility <app-icon [name]="sortIcon('facility')"></app-icon></th>
                    <th>Contact</th>
                    <th class="num">Signature</th>
                  </tr>
                </thead>
                <tbody>
                  @for (row of pagedVisits(); track row.id) {
                    <tr>
                      <td>
                        <div class="v-cell-strong v-nowrap">{{ formatDateKey(row.dateKey) }}</div>
                        <div class="v-cell-sub">{{ row.timeLabel }}</div>
                      </td>
                      <td>
                        <div class="v-cell-strong">{{ prettyLabel(row.name) }}</div>
                        @if ((visitorVisitCounts().get(row.visitorKey) ?? 0) > 1) {
                          <span class="v-chip v-chip-repeat">{{ formatNumber(visitorVisitCounts().get(row.visitorKey) ?? 0) }} visits</span>
                        }
                      </td>
                      <td>{{ prettyLabel(row.organisation) }}</td>
                      <td><span class="v-chip" [class.v-chip-alt]="row.reason === 'Training'">{{ row.reason }}</span></td>
                      <td>{{ row.facility }}</td>
                      <td>
                        <div>{{ row.phone || '—' }}</div>
                        @if (row.email) { <div class="v-cell-sub v-cell-email">{{ row.email }}</div> }
                      </td>
                      <td class="num">
                        @if (row.signatureUrl) {
                          <a class="sw-icon-btn" [href]="row.signatureUrl" target="_blank" rel="noopener noreferrer"
                             title="Open signature" aria-label="Open signature">
                            <app-icon name="arrow-top-right-on-square"></app-icon>
                          </a>
                        } @else {
                          <span class="v-cell-sub">—</span>
                        }
                      </td>
                    </tr>
                  }
                </tbody>
              </table>
            </div>

            <footer class="v-pager">
              <span>
                Showing {{ formatNumber(pageStart()) }}–{{ formatNumber(pageEnd()) }}
                of {{ formatNumber(filtered().length) }}
              </span>
              <div class="v-pager-controls">
                <button class="sw-btn sm" type="button" (click)="prevPage()" [disabled]="visiblePage() <= 1">
                  <app-icon name="chevron-left"></app-icon> Previous
                </button>
                <span>Page {{ formatNumber(visiblePage()) }} of {{ formatNumber(pageCount()) }}</span>
                <button class="sw-btn sm" type="button" (click)="nextPage()" [disabled]="visiblePage() >= pageCount()">
                  Next <app-icon name="chevron-right"></app-icon>
                </button>
              </div>
            </footer>
          }
        </section>
      }

      <p class="sw-footnote v-footnote">
        Source: <a href="https://rbttacesd.co.za" target="_blank" rel="noopener noreferrer">rbttacesd.co.za</a>
        data-item API · {{ formatNumber(raw().length) }} records loaded in this session.
        Unique visitors are matched on normalised name plus phone or email.
      </p>
    }
  </div>
  `,
})
export class VisitorsPageComponent implements OnInit {
  private readonly api = inject(VisitorsApiService);
  private readonly exporter = inject(VisitorsExportService);
  private readonly viewState = inject(ViewStateService);

  readonly raw = signal<Visitor[]>([]);
  readonly loading = signal(true);
  readonly refreshing = signal(false);
  readonly error = signal<string | null>(null);
  readonly notice = signal<string | null>(null);
  readonly lastLoaded = signal<Date | null>(null);

  readonly tab = signal<Tab>('overview');
  readonly from = signal('');
  readonly to = signal('');
  readonly reasonFilter = signal<Set<string>>(new Set());
  readonly facilityFilter = signal<Set<string>>(new Set());
  readonly search = signal('');
  readonly scope = signal<VisitorScope>('all');
  readonly filtersOpen = signal(false);
  readonly pageSize = signal(25);
  readonly page = signal(1);
  readonly sortKey = signal<SortKey>('createdAt');
  readonly sortDir = signal<'asc' | 'desc'>('desc');

  readonly bulkExporting = signal(false);
  readonly bulkProgress = signal({ done: 0, total: 0 });
  readonly pdfBusy = signal(false);

  private readonly stateReady = signal(false);
  private noticeTimer: ReturnType<typeof setTimeout> | null = null;

  readonly formatNumber = formatNumber;
  readonly formatPercent = formatPercent;
  readonly formatChange = formatChange;
  readonly formatDate = formatDate;
  readonly formatDateKey = formatDateKey;
  readonly prettyLabel = prettyLabel;
  readonly pad2 = pad2;

  constructor() {
    this.restoreViewState();
    effect(() => {
      if (!this.stateReady()) return;
      const state: VisitorsViewState = {
        tab: this.tab(),
        from: this.from(),
        to: this.to(),
        reasons: [...this.reasonFilter()],
        facilities: [...this.facilityFilter()],
        search: this.search(),
        scope: this.scope(),
        pageSize: this.pageSize(),
        sortKey: this.sortKey(),
        sortDir: this.sortDir(),
      };
      this.viewState.save(VIEW_KEY, state);
    });
  }

  ngOnInit(): void {
    this.load();
  }

  readonly filters = computed<VisitorFilterState>(() => ({
    from: this.from(),
    to: this.to(),
    reasons: [...this.reasonFilter()],
    facilities: [...this.facilityFilter()],
    search: this.search(),
    scope: this.scope(),
  }));

  readonly filtered = computed(() => applyVisitorFilters(this.raw(), this.filters()));
  readonly analytics = computed(() =>
    buildVisitorAnalytics(this.filtered(), this.from(), this.to()),
  );
  readonly archive = computed(() => buildMonthlyArchive(this.raw()));
  readonly reasonOptions = computed(() => availableReasons(this.raw()));
  readonly facilityOptions = computed(() => availableFacilities(this.raw()));

  /** Visit count per visitor across the whole dataset (used for repeat badges). */
  readonly visitorVisitCounts = computed(() => {
    const counts = new Map<string, number>();
    for (const row of this.raw()) {
      counts.set(row.visitorKey, (counts.get(row.visitorKey) ?? 0) + 1);
    }
    return counts;
  });

  readonly firstDateKey = computed(() => {
    const rows = this.raw();
    if (rows.length === 0) return '';
    return rows.reduce((min, row) => (row.dateKey < min ? row.dateKey : min), rows[0].dateKey);
  });
  readonly lastDateKey = computed(() => {
    const rows = this.raw();
    if (rows.length === 0) return '';
    return rows.reduce((max, row) => (row.dateKey > max ? row.dateKey : max), rows[0].dateKey);
  });

  readonly activeFilterCount = computed(() => {
    let count = 0;
    if (this.from() && this.from() !== this.firstDateKey()) count += 1;
    if (this.to() && this.to() !== toDateKey(new Date())) count += 1;
    count += this.reasonFilter().size;
    count += this.facilityFilter().size;
    if (this.search().trim()) count += 1;
    if (this.scope() !== 'all') count += 1;
    return count;
  });

  readonly hasActiveFilters = computed(() => this.activeFilterCount() > 0);

  readonly filterSummary = computed(() => {
    const parts: string[] = [];
    const from = this.from() || this.firstDateKey();
    const to = this.to() || toDateKey(new Date());
    parts.push(`${formatDateKey(from)} to ${formatDateKey(to)}`);
    parts.push(this.reasonFilter().size > 0
      ? `reasons: ${[...this.reasonFilter()].join(', ')}`
      : 'all reasons');
    parts.push(this.facilityFilter().size > 0
      ? `facilities: ${[...this.facilityFilter()].join(', ')}`
      : 'all facilities');
    if (this.search().trim()) parts.push(`search: “${this.search().trim()}”`);
    if (this.scope() !== 'all') parts.push(`view: ${this.scopeLabel(this.scope())}`);
    return parts.join(' · ');
  });

  readonly kpis = computed<KpiCard[]>(() => {
    const data = this.analytics();
    const now = new Date();
    const currentMonthKey = toMonthKey(now.getFullYear(), now.getMonth());
    const latest = data.latestMonth;
    return [
      {
        label: 'Total visits',
        value: formatNumber(data.total),
        hint: `${formatNumber(data.activeMonths)} active months`,
        icon: 'users',
      },
      {
        label: 'Unique visitors',
        value: formatNumber(data.uniqueVisitors),
        hint: `${formatNumber(data.repeatVisitors)} repeat visitors`,
        icon: 'user-group',
      },
      {
        label: 'Organisations',
        value: formatNumber(data.organisations),
        hint: 'variants merged',
        icon: 'building-office',
      },
      {
        label: 'Avg / active month',
        value: data.avgPerActiveMonth.toFixed(1),
        hint: data.peakDay ? `peak day ${data.peakDay.label}` : 'visits per month',
        icon: 'chart-bar',
      },
      {
        label: 'Busiest month',
        value: data.busiestMonth ? formatNumber(data.busiestMonth.visits) : '—',
        hint: data.busiestMonth?.label ?? 'no visits',
        icon: 'calendar-days',
        accent: true,
      },
      {
        label: latest?.key === currentMonthKey ? 'This month' : 'Latest month',
        value: latest ? formatNumber(latest.visits) : '—',
        hint: latest
          ? `${latest.shortLabel} · ${formatChange(latest.change)}`
          : 'no visits yet',
        icon: 'clock',
      },
    ];
  });

  readonly qualityRows = computed<QualityRow[]>(() => {
    const c = this.analytics().completeness;
    return [
      { key: 'email', label: 'Email (valid)', pct: c.email, missing: c.missingEmail },
      { key: 'phone', label: 'Phone (valid)', pct: c.phone, missing: c.missingPhone },
      { key: 'organisation', label: 'Organisation', pct: c.organisation, missing: c.missingOrganisation },
      { key: 'facility', label: 'Facility', pct: c.facility, missing: c.missingFacility },
      { key: 'signature', label: 'Signature', pct: c.signature, missing: c.missingSignature },
    ];
  });

  readonly archiveVisitTotal = computed(() =>
    this.archive().reduce((sum, row) => sum + row.visits, 0),
  );

  readonly archiveYearCount = computed(() =>
    new Set(this.archive().map((row) => row.year)).size,
  );

  readonly archiveProgressPct = computed(() => {
    const progress = this.bulkProgress();
    return progress.total > 0 ? (progress.done / progress.total) * 100 : 0;
  });

  // ---------- visits table ----------
  readonly sortedVisits = computed(() => {
    const key = this.sortKey();
    const direction = this.sortDir() === 'asc' ? 1 : -1;
    return [...this.filtered()].sort((a, b) => {
      const left = this.sortValue(a, key);
      const right = this.sortValue(b, key);
      if (left < right) return -1 * direction;
      if (left > right) return 1 * direction;
      return 0;
    });
  });

  readonly pageCount = computed(() =>
    Math.max(1, Math.ceil(this.sortedVisits().length / this.pageSize())),
  );
  readonly visiblePage = computed(() => Math.min(this.page(), this.pageCount()));
  readonly pagedVisits = computed(() => {
    const start = (this.visiblePage() - 1) * this.pageSize();
    return this.sortedVisits().slice(start, start + this.pageSize());
  });
  readonly pageStart = computed(() =>
    this.sortedVisits().length === 0 ? 0 : (this.visiblePage() - 1) * this.pageSize() + 1,
  );
  readonly pageEnd = computed(() =>
    Math.min(this.visiblePage() * this.pageSize(), this.sortedVisits().length),
  );

  // ---------- trend chart ----------
  readonly trendPadLeft = TREND_PAD_LEFT;
  readonly trendPadRight = TREND_PAD_RIGHT;

  private readonly trendMax = computed(() => {
    const visits = this.analytics().monthly.map((row) => row.visits);
    return niceCeiling(Math.max(1, ...visits));
  });

  readonly trendPoints = computed<TrendPoint[]>(() => {
    const rows = this.analytics().monthly;
    if (rows.length === 0) return [];
    const max = this.trendMax();
    const usableWidth = TREND_WIDTH - TREND_PAD_LEFT - TREND_PAD_RIGHT;
    const usableHeight = TREND_HEIGHT - TREND_PAD_TOP - TREND_PAD_BOTTOM;
    return rows.map((row, index) => {
      const x = rows.length === 1
        ? TREND_PAD_LEFT + usableWidth / 2
        : TREND_PAD_LEFT + (index * usableWidth) / (rows.length - 1);
      const y = TREND_HEIGHT - TREND_PAD_BOTTOM - (row.visits / max) * usableHeight;
      return {
        key: row.key,
        x: Number(x.toFixed(2)),
        y: Number(y.toFixed(2)),
        visits: row.visits,
        unique: row.uniqueVisitors,
        label: row.label,
      };
    });
  });

  readonly trendLinePath = computed(() => {
    const points = this.trendPoints();
    if (points.length === 0) return '';
    return points.map((point, index) => `${index === 0 ? 'M' : 'L'} ${point.x} ${point.y}`).join(' ');
  });

  readonly trendAreaPath = computed(() => {
    const points = this.trendPoints();
    if (points.length === 0) return '';
    const baseline = TREND_HEIGHT - TREND_PAD_BOTTOM;
    const first = points[0];
    const last = points[points.length - 1];
    const line = points.map((point, index) => `${index === 0 ? 'M' : 'L'} ${point.x} ${point.y}`).join(' ');
    return `${line} L ${last.x} ${baseline} L ${first.x} ${baseline} Z`;
  });

  readonly trendTicks = computed<TrendTick[]>(() => {
    const max = this.trendMax();
    const usableHeight = TREND_HEIGHT - TREND_PAD_TOP - TREND_PAD_BOTTOM;
    return Array.from({ length: 5 }, (_, index) => {
      const value = (max / 4) * index;
      const y = TREND_HEIGHT - TREND_PAD_BOTTOM - (value / max) * usableHeight;
      return {
        key: `tick-${index}`,
        y: Number(y.toFixed(2)),
        value: formatNumber(value),
      };
    });
  });

  readonly trendLabels = computed<TrendLabel[]>(() => {
    const rows = this.analytics().monthly;
    if (rows.length === 0) return [];

    const labelCount = Math.min(12, rows.length);
    const indices = labelCount === 1
      ? [0]
      : Array.from({ length: labelCount }, (_, index) =>
          Math.round((index * (rows.length - 1)) / (labelCount - 1)),
        );
    const uniqueIndices = [...new Set(indices)];

    const usableWidth = TREND_WIDTH - TREND_PAD_LEFT - TREND_PAD_RIGHT;
    return uniqueIndices.map((index, position) => {
      const x = rows.length === 1
        ? TREND_PAD_LEFT + usableWidth / 2
        : TREND_PAD_LEFT + (index * usableWidth) / (rows.length - 1);
      return {
        key: rows[index].key,
        x: Number(x.toFixed(2)),
        label: rows[index].shortLabel,
        anchor: position === 0 ? 'start' : position === uniqueIndices.length - 1 ? 'end' : 'middle',
      };
    });
  });

  // ---------- data ----------
  load(force = false): void {
    if (force) this.refreshing.set(true);
    else this.loading.set(true);
    this.error.set(null);

    this.api.load(force).subscribe({
      next: (rows) => {
        this.raw.set(rows);
        if (!this.from()) this.from.set(this.firstDateKeyOf(rows));
        if (!this.to()) this.to.set(toDateKey(new Date()));
        this.lastLoaded.set(new Date());
        this.loading.set(false);
        this.refreshing.set(false);
      },
      error: (error: unknown) => {
        this.error.set(this.errorMessage(error));
        this.loading.set(false);
        this.refreshing.set(false);
      },
    });
  }

  private firstDateKeyOf(rows: Visitor[]): string {
    if (rows.length === 0) return '';
    return rows.reduce((min, row) => (row.dateKey < min ? row.dateKey : min), rows[0].dateKey);
  }

  private errorMessage(error: unknown): string {
    const err = error as { name?: string; status?: number; message?: string; error?: { message?: string } };
    if (err?.name === 'TimeoutError') {
      return 'The visitor service took too long to respond. Check the connection and try Refresh.';
    }
    if (err?.status === 0) {
      return 'Could not reach the visitor API. Check the internet connection or CORS configuration.';
    }
    if (err?.status === 404) return 'The visitor API endpoint could not be found (404).';
    if (err?.status && err.status >= 500) return `The visitor API returned a server error (${err.status}).`;
    return err?.error?.message || err?.message || 'Could not load visitor records.';
  }

  private flash(message: string): void {
    this.notice.set(message);
    if (this.noticeTimer) clearTimeout(this.noticeTimer);
    this.noticeTimer = setTimeout(() => this.notice.set(null), 6000);
  }

  // ---------- filters ----------
  setTab(tab: Tab): void {
    this.tab.set(tab);
  }

  onSearch(value: string): void {
    this.search.set(value ?? '');
    this.page.set(1);
  }

  onFromChange(value: string): void {
    this.from.set(value ?? '');
    this.page.set(1);
  }

  onToChange(value: string): void {
    this.to.set(value ?? '');
    this.page.set(1);
  }

  onScopeChange(value: VisitorScope): void {
    this.scope.set(value);
    this.page.set(1);
  }

  toggleReason(reason: string): void {
    const next = new Set(this.reasonFilter());
    if (next.has(reason)) next.delete(reason);
    else next.add(reason);
    this.reasonFilter.set(next);
    this.page.set(1);
  }

  toggleFacility(facility: string): void {
    const next = new Set(this.facilityFilter());
    if (next.has(facility)) next.delete(facility);
    else next.add(facility);
    this.facilityFilter.set(next);
    this.page.set(1);
  }

  clearFilters(): void {
    this.from.set(this.firstDateKey());
    this.to.set(toDateKey(new Date()));
    this.reasonFilter.set(new Set());
    this.facilityFilter.set(new Set());
    this.search.set('');
    this.scope.set('all');
    this.page.set(1);
  }

  scopeLabel(scope: VisitorScope): string {
    if (scope === 'repeat') return 'Repeat visitors';
    if (scope === 'incomplete') return 'Incomplete records';
    return 'All visits';
  }

  // ---------- sorting / paging ----------
  toggleSort(key: SortKey): void {
    if (this.sortKey() === key) {
      this.sortDir.set(this.sortDir() === 'asc' ? 'desc' : 'asc');
    } else {
      this.sortKey.set(key);
      this.sortDir.set('asc');
    }
    this.page.set(1);
  }

  sortIcon(key: SortKey): string {
    if (this.sortKey() !== key) return 'chevron-up-down';
    return this.sortDir() === 'asc' ? 'arrow-up' : 'arrow-down';
  }

  private sortValue(row: Visitor, key: SortKey): string | number {
    switch (key) {
      case 'createdAt': return row.createdAt.getTime();
      case 'name': return row.name.toLowerCase();
      case 'organisation': return row.organisation.toLowerCase();
      case 'reason': return row.reason.toLowerCase();
      case 'facility': return row.facility.toLowerCase();
      default: return row.createdAt.getTime();
    }
  }

  onPageSizeChange(value: number | string): void {
    const size = Number(value);
    this.pageSize.set([10, 25, 50, 100].includes(size) ? size : 25);
    this.page.set(1);
  }

  prevPage(): void {
    this.page.set(Math.max(1, this.visiblePage() - 1));
  }

  nextPage(): void {
    this.page.set(Math.min(this.pageCount(), this.visiblePage() + 1));
  }

  // ---------- exports ----------
  exportMonth(row: MonthlyArchiveRow): void {
    if (!row.hasData) return;
    this.exporter.exportMonth(row.key, this.raw(), row.csvFileName);
    this.flash(`Downloaded ${row.csvFileName}.`);
  }

  exportAllHistory(): void {
    this.exporter.exportAll(this.raw());
    this.flash('Downloaded the full visitor history as one CSV.');
  }

  async exportAllMonths(): Promise<void> {
    if (this.bulkExporting()) return;
    const months = this.archive().filter((row) => row.hasData).length;
    if (months === 0) {
      this.error.set('There are no months with visitor data to download.');
      return;
    }
    if (!confirm(`Download ${months} monthly CSV files? Your browser may ask you to allow multiple downloads.`)) {
      return;
    }

    this.bulkExporting.set(true);
    this.bulkProgress.set({ done: 0, total: months });
    this.error.set(null);
    try {
      const count = await this.exporter.exportAllMonths(
        this.archive(),
        this.raw(),
        (done, total) => this.bulkProgress.set({ done, total }),
      );
      this.flash(`Downloaded ${count} monthly CSV files.`);
    } catch (error) {
      this.error.set(error instanceof Error ? error.message : 'Could not download the monthly files.');
    } finally {
      this.bulkExporting.set(false);
    }
  }

  exportFiltered(): void {
    if (this.filtered().length === 0) return;
    this.exporter.exportFiltered(this.filtered(), 'Filtered');
    this.flash(`Downloaded ${formatNumber(this.filtered().length)} filtered visits.`);
  }

  async exportPdf(): Promise<void> {
    if (this.pdfBusy()) return;
    this.pdfBusy.set(true);
    this.error.set(null);
    try {
      await this.exporter.exportSummaryPdf(this.analytics(), this.filterSummary());
      this.flash('Summary PDF downloaded.');
    } catch (error) {
      this.error.set(error instanceof Error ? error.message : 'Could not build the summary PDF.');
    } finally {
      this.pdfBusy.set(false);
    }
  }

  // ---------- view persistence ----------
  private restoreViewState(): void {
    const defaults: VisitorsViewState = {
      tab: 'overview',
      from: '',
      to: '',
      reasons: [],
      facilities: [],
      search: '',
      scope: 'all',
      pageSize: 25,
      sortKey: 'createdAt',
      sortDir: 'desc',
    };
    const saved = this.viewState.load<VisitorsViewState>(VIEW_KEY, defaults);

    this.tab.set(['overview', 'monthly', 'visits'].includes(saved.tab) ? saved.tab : 'overview');
    this.from.set(typeof saved.from === 'string' ? saved.from : '');
    this.to.set(typeof saved.to === 'string' ? saved.to : '');
    this.reasonFilter.set(new Set(this.viewState.array<string>(saved.reasons)));
    this.facilityFilter.set(new Set(this.viewState.array<string>(saved.facilities)));
    this.search.set(typeof saved.search === 'string' ? saved.search : '');
    this.scope.set(
      saved.scope === 'repeat' || saved.scope === 'incomplete' ? saved.scope : 'all',
    );
    this.pageSize.set([10, 25, 50, 100].includes(saved.pageSize) ? saved.pageSize : 25);
    this.sortKey.set(
      ['createdAt', 'name', 'organisation', 'reason', 'facility'].includes(saved.sortKey)
        ? (saved.sortKey as SortKey)
        : 'createdAt',
    );
    this.sortDir.set(saved.sortDir === 'asc' ? 'asc' : 'desc');
    this.stateReady.set(true);
  }
}
