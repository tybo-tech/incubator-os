import { Component, OnInit, inject, signal } from '@angular/core';
import { CommonModule } from '@angular/common';
import { FormsModule } from '@angular/forms';
import { RouterLink } from '@angular/router';
import {
  FiscalCalendar,
  ProgramSettings,
  SettingsPayload,
  SettingsService,
  TenantSettings,
} from '../../../services/settings.service';
import {
  CalendarPreview,
  displayDate,
  quarterRanges,
  resolveCalendarPreview,
} from './calendar-preview';

type TabKey = 'general' | 'calendars' | 'programs' | 'frontdesk';

interface CalendarForm {
  id: number | null;
  name: string;
  start_month: number;
  label_format: string;
  is_default: boolean;
}

interface TenantForm {
  name: string;
  fiscal_calendar_id: number | null;
  program_durability: 'annual' | 'perpetual' | 'custom';
  visitor_require_host: boolean;
  visitor_require_purpose: boolean;
  application_auto_company: boolean;
  timezone: string;
  currency: string;
  week_start: number;
}

const MONTHS = [
  { value: 1, label: 'January' },
  { value: 2, label: 'February' },
  { value: 3, label: 'March' },
  { value: 4, label: 'April' },
  { value: 5, label: 'May' },
  { value: 6, label: 'June' },
  { value: 7, label: 'July' },
  { value: 8, label: 'August' },
  { value: 9, label: 'September' },
  { value: 10, label: 'October' },
  { value: 11, label: 'November' },
  { value: 12, label: 'December' },
];

const WEEK_DAYS = [
  { value: 0, label: 'Sunday' },
  { value: 1, label: 'Monday' },
  { value: 2, label: 'Tuesday' },
  { value: 3, label: 'Wednesday' },
  { value: 4, label: 'Thursday' },
  { value: 5, label: 'Friday' },
  { value: 6, label: 'Saturday' },
];

const DURABILITY_OPTIONS: Array<{
  value: 'perpetual' | 'annual' | 'custom';
  label: string;
  hint: string;
}> = [
  {
    value: 'perpetual',
    label: 'Perpetual',
    hint: 'One program that keeps running. Each financial year starts a new cycle, so last year never mixes with this year.',
  },
  {
    value: 'annual',
    label: 'Annual',
    hint: 'A program belongs to one financial year. Next year becomes a new program row with its own workflow.',
  },
  {
    value: 'custom',
    label: 'Custom',
    hint: 'The program runs between an explicit start and end date, outside the financial-year rhythm.',
  },
];

@Component({
  selector: 'app-settings-page',
  standalone: true,
  imports: [CommonModule, FormsModule, RouterLink],
  template: `
    <div class="min-h-full bg-slate-50">
      <div class="mx-auto max-w-7xl px-4 py-6 sm:px-6 lg:px-8">

        <a routerLink="/" class="inline-flex items-center gap-1.5 text-sm text-slate-500 transition-colors hover:text-slate-900">
          <span aria-hidden="true">&larr;</span>
          Back to dashboard
        </a>

        <div class="mt-3 flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
          <div>
            <h1 class="text-3xl font-semibold tracking-tight text-slate-900">Settings</h1>
            <p class="mt-1 text-sm text-slate-500">
              Tenant defaults, financial years, program overrides and front-desk rules.
            </p>
          </div>
          <div *ngIf="data()?.current_period as period"
               class="inline-flex items-center gap-2 rounded-full border border-slate-200 bg-white px-3 py-1.5 text-sm text-slate-700">
            <span class="h-2 w-2 rounded-full bg-emerald-500"></span>
            <span class="font-medium">Now</span>
            <span>{{ period.label }} · {{ period.quarter_label }}</span>
          </div>
        </div>

        <div class="mt-6 border-b border-slate-200">
          <nav class="-mb-px flex gap-1 overflow-x-auto pb-px" role="tablist" aria-label="Settings sections">
            <button
              *ngFor="let tab of tabs"
              type="button"
              role="tab"
              [attr.aria-selected]="activeTab() === tab.key"
              (click)="activeTab.set(tab.key)"
              [ngClass]="activeTab() === tab.key
                ? 'bg-white text-slate-900 shadow-sm ring-1 ring-slate-200'
                : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900'"
              class="whitespace-nowrap rounded-lg px-4 py-2 text-sm font-medium transition-colors">
              {{ tab.label }}
            </button>
          </nav>
        </div>

        <div *ngIf="loading()" class="flex items-center justify-center py-20">
          <div class="h-8 w-8 animate-spin rounded-full border-b-2 border-blue-600"></div>
          <span class="ml-3 text-slate-600">Loading settings...</span>
        </div>

        <div *ngIf="error()" class="mt-6 rounded-lg border border-red-200 bg-red-50 p-4">
          <p class="font-semibold text-red-800">Something went wrong</p>
          <p class="mt-1 text-sm text-red-700">{{ error() }}</p>
          <button (click)="load()" class="mt-3 rounded-md bg-red-600 px-3 py-2 text-sm text-white hover:bg-red-700">
            Try again
          </button>
        </div>

        <div *ngIf="banner()" class="mt-6 rounded-lg border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-800">
          {{ banner() }}
        </div>

        <ng-container *ngIf="data() as payload">

          <!-- ============================== GENERAL ============================== -->
          <div *ngIf="activeTab() === 'general'" class="mt-6 grid grid-cols-1 gap-6 lg:grid-cols-3">
            <section class="rounded-xl border border-slate-200 bg-white lg:col-span-2">
              <div class="flex items-start justify-between gap-4 border-b border-slate-100 px-6 py-5">
                <div>
                  <h2 class="text-base font-semibold text-slate-900">Tenant profile</h2>
                  <p class="mt-1 text-sm text-slate-500">
                    These defaults apply to every program unless a program overrides them.
                  </p>
                </div>
                <button
                  (click)="saveTenant()"
                  [disabled]="!payload.can_edit || savingTenant()"
                  class="shrink-0 rounded-lg bg-blue-600 px-4 py-2 text-sm font-medium text-white transition-colors hover:bg-blue-700 disabled:cursor-not-allowed disabled:bg-slate-300">
                  {{ savingTenant() ? 'Saving...' : 'Save changes' }}
                </button>
              </div>

              <div class="space-y-6 px-6 py-6">
                <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">
                  <label class="block">
                    <span class="mb-1.5 block text-sm font-medium text-slate-700">Tenant name</span>
                    <input [(ngModel)]="tenantForm.name" type="text"
                           class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900 focus:border-blue-500 focus:outline-none focus:ring-1 focus:ring-blue-500" />
                  </label>

                  <label class="block">
                    <span class="mb-1.5 block text-sm font-medium text-slate-700">Default financial calendar</span>
                    <select [(ngModel)]="tenantForm.fiscal_calendar_id"
                            class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900 focus:border-blue-500 focus:outline-none focus:ring-1 focus:ring-blue-500">
                      <option [ngValue]="null">System default: March to February</option>
                      <option *ngFor="let calendar of payload.calendars" [ngValue]="calendar.id">
                        {{ calendar.name }}
                      </option>
                    </select>
                  </label>
                </div>

                <fieldset>
                  <legend class="text-sm font-medium text-slate-700">Program durability</legend>
                  <p class="mt-1 text-sm text-slate-500">How a program behaves when a new year starts.</p>
                  <div class="mt-3 space-y-2">
                    <label
                      *ngFor="let option of durabilityOptions"
                      class="flex cursor-pointer items-start gap-3 rounded-lg border p-3 transition-colors"
                      [class.border-blue-500]="tenantForm.program_durability === option.value"
                      [class.bg-blue-50]="tenantForm.program_durability === option.value"
                      [class.border-slate-200]="tenantForm.program_durability !== option.value">
                      <input type="radio" name="durability" [value]="option.value"
                             [(ngModel)]="tenantForm.program_durability" class="mt-1" />
                      <span class="min-w-0">
                        <span class="block text-sm font-medium text-slate-900">{{ option.label }}</span>
                        <span class="mt-0.5 block text-xs leading-relaxed text-slate-500">{{ option.hint }}</span>
                      </span>
                    </label>
                  </div>
                </fieldset>

                <div class="grid grid-cols-1 gap-5 sm:grid-cols-3">
                  <label class="block">
                    <span class="mb-1.5 block text-sm font-medium text-slate-700">Currency</span>
                    <input [(ngModel)]="tenantForm.currency" type="text" maxlength="3"
                           class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm uppercase text-slate-900 focus:border-blue-500 focus:outline-none focus:ring-1 focus:ring-blue-500" />
                  </label>
                  <label class="block">
                    <span class="mb-1.5 block text-sm font-medium text-slate-700">Timezone</span>
                    <input [(ngModel)]="tenantForm.timezone" type="text"
                           class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900 focus:border-blue-500 focus:outline-none focus:ring-1 focus:ring-blue-500" />
                  </label>
                  <label class="block">
                    <span class="mb-1.5 block text-sm font-medium text-slate-700">Week starts on</span>
                    <select [(ngModel)]="tenantForm.week_start"
                            class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900 focus:border-blue-500 focus:outline-none focus:ring-1 focus:ring-blue-500">
                      <option *ngFor="let day of weekDays" [ngValue]="day.value">{{ day.label }}</option>
                    </select>
                  </label>
                </div>

                <div class="rounded-lg border border-slate-200 bg-slate-50 px-4 py-3">
                  <p class="text-sm text-slate-700">
                    Applications in this tenant create the company record on approval.
                  </p>
                  <label class="mt-3 inline-flex cursor-pointer items-center gap-3">
                    <input type="checkbox" class="peer sr-only" [(ngModel)]="tenantForm.application_auto_company" />
                    <span class="relative h-5 w-9 rounded-full bg-slate-300 transition-colors peer-checked:bg-blue-600 after:absolute after:left-0.5 after:top-0.5 after:h-4 after:w-4 after:rounded-full after:bg-white after:transition-transform peer-checked:after:translate-x-4"></span>
                    <span class="text-sm text-slate-700">
                      {{ tenantForm.application_auto_company ? 'Create automatically' : 'Create manually' }}
                    </span>
                  </label>
                </div>
              </div>
            </section>

            <aside class="space-y-4">
              <div class="rounded-xl border border-slate-200 bg-white p-5">
                <p class="text-xs font-semibold uppercase tracking-wide text-slate-400">Live preview</p>
                <p class="mt-3 text-sm text-slate-500">Today for {{ tenantForm.name || 'this tenant' }}</p>
                <p class="mt-1 text-2xl font-semibold tracking-tight text-slate-900">{{ tenantPreview().label }}</p>
                <p class="text-sm text-slate-600">
                  Quarter {{ tenantPreview().quarter }} · {{ displayDate(tenantPreview().quarterStart) }} to {{ displayDate(tenantPreview().quarterEnd) }}
                </p>

                <dl class="mt-4 space-y-3 text-sm">
                  <div class="flex items-start justify-between gap-3">
                    <dt class="text-slate-500">Calendar</dt>
                    <dd class="text-right font-medium text-slate-900">{{ tenantCalendarName() }}</dd>
                  </div>
                  <div class="flex items-start justify-between gap-3">
                    <dt class="text-slate-500">Year runs</dt>
                    <dd class="text-right text-slate-900">{{ displayDate(tenantPreview().periodStart) }} to {{ displayDate(tenantPreview().periodEnd) }}</dd>
                  </div>
                  <div class="flex items-start justify-between gap-3">
                    <dt class="text-slate-500">Durability</dt>
                    <dd class="text-right text-slate-900">{{ durabilityLabel(tenantForm.program_durability) }}</dd>
                  </div>
                  <div class="flex items-start justify-between gap-3">
                    <dt class="text-slate-500">Operating currency</dt>
                    <dd class="text-right text-slate-900">{{ tenantForm.currency || 'ZAR' }}</dd>
                  </div>
                </dl>
              </div>

              <div class="rounded-xl border border-slate-200 bg-white p-5">
                <p class="text-sm font-medium text-slate-900">What this controls</p>
                <p class="mt-2 text-sm leading-relaxed text-slate-600">
                  Every record written from now on is stamped with this tenant, a program and a resolved year and quarter.
                  Changing the calendar here changes how new dates are labelled, not the dates themselves.
                </p>
              </div>
            </aside>
          </div>

          <!-- ============================ CALENDARS ============================ -->
          <div *ngIf="activeTab() === 'calendars'" class="mt-6 grid grid-cols-1 gap-6 lg:grid-cols-3">
            <div class="space-y-4 lg:col-span-2">
              <section class="rounded-xl border border-slate-200 bg-white">
                <div class="flex items-start justify-between gap-4 border-b border-slate-100 px-6 py-5">
                  <div>
                    <h2 class="text-base font-semibold text-slate-900">Financial calendars</h2>
                    <p class="mt-1 text-sm text-slate-500">
                      A calendar is a twelve-month window. The tenant default is used unless a program points at another one.
                    </p>
                  </div>
                  <button
                    (click)="startNewCalendar()"
                    [disabled]="!payload.can_edit"
                    class="shrink-0 rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-medium text-slate-700 transition-colors hover:bg-slate-50 disabled:cursor-not-allowed disabled:text-slate-400">
                    Add calendar
                  </button>
                </div>

                <div class="divide-y divide-slate-100">
                  <div *ngFor="let calendar of payload.calendars"
                       class="flex flex-col gap-3 px-6 py-4 sm:flex-row sm:items-center sm:justify-between">
                    <div class="min-w-0">
                      <div class="flex flex-wrap items-center gap-2">
                        <span class="font-medium text-slate-900">{{ calendar.name }}</span>
                        <span *ngIf="calendar.is_default"
                              class="rounded-full bg-slate-100 px-2 py-0.5 text-xs font-medium text-slate-700">
                          Tenant default
                        </span>
                      </div>
                      <p class="mt-1 text-sm text-slate-500">
                        Starts in {{ calendar.start_month_name }} · {{ calendar.year_count }} years ·
                        {{ calendar.program_override_count }} program overrides
                      </p>
                    </div>
                    <div class="flex shrink-0 items-center gap-2">
                      <button (click)="editCalendar(calendar)" [disabled]="!payload.can_edit"
                              class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm text-slate-700 hover:bg-slate-50 disabled:text-slate-400">
                        Edit
                      </button>
                      <button (click)="makeDefault(calendar)" [disabled]="!payload.can_edit || calendar.is_default"
                              class="rounded-lg border border-slate-300 px-3 py-1.5 text-sm text-slate-700 hover:bg-slate-50 disabled:text-slate-400">
                        Set default
                      </button>
                      <button (click)="deleteCalendar(calendar)" [disabled]="!payload.can_edit || payload.calendars.length === 1"
                              class="rounded-lg border border-red-200 px-3 py-1.5 text-sm text-red-600 hover:bg-red-50 disabled:text-slate-400">
                        Delete
                      </button>
                    </div>
                  </div>
                </div>
              </section>

              <section *ngIf="calendarFormOpen()" class="rounded-xl border border-slate-200 bg-white">
                <div class="flex items-center justify-between border-b border-slate-100 px-6 py-4">
                  <h3 class="text-base font-semibold text-slate-900">
                    {{ calendarForm.id ? 'Edit calendar' : 'New calendar' }}
                  </h3>
                  <button (click)="cancelCalendarForm()" class="text-sm text-slate-500 hover:text-slate-900">
                    Cancel
                  </button>
                </div>

                <div class="grid grid-cols-1 gap-5 px-6 py-5 sm:grid-cols-2">
                  <label class="block">
                    <span class="mb-1.5 block text-sm font-medium text-slate-700">Name</span>
                    <input [(ngModel)]="calendarForm.name" type="text" placeholder="For example, July to June"
                           class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900 focus:border-blue-500 focus:outline-none focus:ring-1 focus:ring-blue-500" />
                  </label>

                  <label class="block">
                    <span class="mb-1.5 block text-sm font-medium text-slate-700">Year starts in</span>
                    <select [(ngModel)]="calendarForm.start_month"
                            class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900 focus:border-blue-500 focus:outline-none focus:ring-1 focus:ring-blue-500">
                      <option *ngFor="let month of months" [ngValue]="month.value">{{ month.label }}</option>
                    </select>
                  </label>

                  <label class="block sm:col-span-2">
                    <span class="mb-1.5 block text-sm font-medium text-slate-700">Year label format</span>
                    <input [(ngModel)]="calendarForm.label_format" type="text"
                           class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900 focus:border-blue-500 focus:outline-none focus:ring-1 focus:ring-blue-500" />
                    <span class="mt-1 block text-xs text-slate-500">
                      Tokens: start, end and end_short. The default produces a label like FY 2026/27.
                    </span>
                  </label>

                  <label class="flex items-start gap-2 text-sm text-slate-700 sm:col-span-2">
                    <input type="checkbox" [(ngModel)]="calendarForm.is_default" class="mt-0.5" />
                    <span>Make this the tenant default calendar.</span>
                  </label>

                  <p *ngIf="calendarError()" class="rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700 sm:col-span-2">
                    {{ calendarError() }}
                  </p>
                </div>

                <div class="flex items-center justify-end gap-2 border-t border-slate-100 px-6 py-4">
                  <button (click)="cancelCalendarForm()"
                          class="rounded-lg border border-slate-300 px-4 py-2 text-sm text-slate-700 hover:bg-slate-50">
                    Cancel
                  </button>
                  <button (click)="saveCalendar()" [disabled]="savingCalendar()"
                          class="rounded-lg bg-blue-600 px-4 py-2 text-sm font-medium text-white hover:bg-blue-700 disabled:bg-slate-300">
                    {{ savingCalendar() ? 'Saving...' : 'Save calendar' }}
                  </button>
                </div>
              </section>
            </div>

            <aside class="space-y-4">
              <div class="rounded-xl border border-slate-200 bg-white p-5">
                <div class="flex items-center justify-between">
                  <p class="text-xs font-semibold uppercase tracking-wide text-slate-400">Preview</p>
                  <span class="text-xs text-slate-500">{{ previewCalendarName() }}</span>
                </div>

                <label class="mt-3 block">
                  <span class="mb-1 block text-xs text-slate-500">Show a date in this calendar</span>
                  <input id="preview-date" type="date" [ngModel]="previewDate()" (ngModelChange)="previewDate.set($event)"
                         class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900 focus:border-blue-500 focus:outline-none focus:ring-1 focus:ring-blue-500" />
                </label>

                <p class="mt-4 text-2xl font-semibold tracking-tight text-slate-900">{{ calendarPreview().label }}</p>
                <p class="text-sm text-slate-600">
                  {{ displayDate(calendarPreview().periodStart) }} to {{ displayDate(calendarPreview().periodEnd) }}
                </p>

                <div class="mt-4 overflow-hidden rounded-lg border border-slate-200">
                  <div *ngFor="let row of quarterRows(calendarPreview())"
                       class="flex items-center justify-between gap-3 px-3 py-2 text-sm"
                       [class.bg-blue-50]="row.quarter === calendarPreview().quarter"
                       [class.text-blue-900]="row.quarter === calendarPreview().quarter"
                       [class.text-slate-700]="row.quarter !== calendarPreview().quarter">
                    <span class="font-medium">Q{{ row.quarter }}</span>
                    <span class="text-xs">{{ row.start }} to {{ row.end }}</span>
                  </div>
                </div>

                <div class="mt-4">
                  <p class="text-xs text-slate-500">Months in this year</p>
                  <div class="mt-2 grid grid-cols-3 gap-1">
                    <span *ngFor="let month of calendarPreview().months"
                          class="rounded px-1.5 py-1 text-center text-xs"
                          [ngClass]="quarterClass(month.quarter)">
                      {{ month.name.slice(0, 3) }}
                    </span>
                  </div>
                </div>
              </div>

              <div class="rounded-xl border border-slate-200 bg-white p-5">
                <p class="text-sm font-medium text-slate-900">How this is used</p>
                <p class="mt-2 text-sm leading-relaxed text-slate-600">
                  When a record is saved, the backend looks up the calendar for its program, falls back to the tenant
                  default, and stamps the financial year and quarter. The preview above uses the same rule.
                </p>
              </div>
            </aside>
          </div>

          <!-- ============================= PROGRAMS ============================= -->
          <div *ngIf="activeTab() === 'programs'" class="mt-6 grid grid-cols-1 gap-6 lg:grid-cols-3">
            <div class="space-y-4 lg:col-span-2">
              <section class="rounded-xl border border-slate-200 bg-white">
                <div class="border-b border-slate-100 px-6 py-5">
                  <h2 class="text-base font-semibold text-slate-900">Programs</h2>
                  <p class="mt-1 text-sm text-slate-500">
                    Choose a program, then override only what is different from the tenant.
                  </p>
                </div>

                <div class="flex flex-wrap gap-1 border-b border-slate-100 px-3 py-2">
                  <button
                    *ngFor="let program of payload.programs"
                    type="button"
                    (click)="selectProgram(program.id)"
                    [ngClass]="selectedProgramId() === program.id
                      ? 'bg-slate-900 text-white'
                      : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900'"
                    class="whitespace-nowrap rounded-lg px-3 py-1.5 text-sm transition-colors">
                    {{ program.name }}
                  </button>
                </div>

                <div *ngIf="selectedProgram() as program" class="space-y-5 px-6 py-6">
                  <div class="flex flex-col gap-1 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                      <p class="text-sm font-medium text-slate-900">{{ program.client_name }}</p>
                      <p class="text-xs text-slate-500">{{ program.member_count }} member companies</p>
                    </div>
                    <button
                      (click)="saveProgram(program)"
                      [disabled]="!payload.can_edit || savingProgramId() === program.id"
                      class="rounded-lg bg-blue-600 px-4 py-2 text-sm font-medium text-white hover:bg-blue-700 disabled:bg-slate-300">
                      {{ savingProgramId() === program.id ? 'Saving...' : 'Save program' }}
                    </button>
                  </div>

                  <div class="grid grid-cols-1 gap-5 sm:grid-cols-2">
                    <label class="block">
                      <span class="mb-1.5 block text-sm font-medium text-slate-700">Financial calendar</span>
                      <select [id]="'program-calendar-' + program.id" [(ngModel)]="program.fiscal_calendar_id"
                              class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900 focus:border-blue-500 focus:outline-none focus:ring-1 focus:ring-blue-500">
                        <option [ngValue]="null">Inherit from tenant</option>
                        <option *ngFor="let calendar of payload.calendars" [ngValue]="calendar.id">
                          {{ calendar.name }}
                        </option>
                      </select>
                    </label>

                    <label class="block">
                      <span class="mb-1.5 block text-sm font-medium text-slate-700">Durability</span>
                      <select [id]="'program-durability-' + program.id" [(ngModel)]="program.durability"
                              class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900 focus:border-blue-500 focus:outline-none focus:ring-1 focus:ring-blue-500">
                        <option value="inherit">Inherit from tenant</option>
                        <option value="perpetual">Perpetual</option>
                        <option value="annual">Annual</option>
                        <option value="custom">Custom</option>
                      </select>
                    </label>

                    <label class="block">
                      <span class="mb-1.5 block text-sm font-medium text-slate-700">Default workflow</span>
                      <select [(ngModel)]="program.default_workflow_id"
                              class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900 focus:border-blue-500 focus:outline-none focus:ring-1 focus:ring-blue-500">
                        <option [ngValue]="null">No workflow bound</option>
                        <option *ngFor="let workflow of payload.workflows" [ngValue]="workflow.id">
                          {{ workflow.name }}
                        </option>
                      </select>
                    </label>

                    <label class="block">
                      <span class="mb-1.5 block text-sm font-medium text-slate-700">Company on approval</span>
                      <select [(ngModel)]="program.auto_create_company"
                              class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900 focus:border-blue-500 focus:outline-none focus:ring-1 focus:ring-blue-500">
                        <option [ngValue]="null">Inherit from tenant</option>
                        <option [ngValue]="true">Create automatically</option>
                        <option [ngValue]="false">Do not create</option>
                      </select>
                    </label>

                    <label class="block">
                      <span class="mb-1.5 block text-sm font-medium text-slate-700">Start date</span>
                      <input [(ngModel)]="program.start_date" type="date"
                             class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900 focus:border-blue-500 focus:outline-none focus:ring-1 focus:ring-blue-500" />
                    </label>

                    <label class="block">
                      <span class="mb-1.5 block text-sm font-medium text-slate-700">End date</span>
                      <input [(ngModel)]="program.end_date" type="date"
                             class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900 focus:border-blue-500 focus:outline-none focus:ring-1 focus:ring-blue-500" />
                    </label>
                  </div>
                </div>
              </section>
            </div>

            <aside class="space-y-4">
              <div class="rounded-xl border border-slate-200 bg-white p-5">
                <p class="text-xs font-semibold uppercase tracking-wide text-slate-400">Resolution preview</p>

                <label class="mt-3 block">
                  <span class="mb-1 block text-xs text-slate-500">Show a date for this program</span>
                  <input type="date" [ngModel]="previewDate()" (ngModelChange)="previewDate.set($event)"
                         class="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm text-slate-900 focus:border-blue-500 focus:outline-none focus:ring-1 focus:ring-blue-500" />
                </label>

                <div *ngIf="selectedProgram() as program" class="mt-4 space-y-3 text-sm">
                  <div class="rounded-lg border border-slate-200 p-3">
                    <p class="text-xs uppercase tracking-wide text-slate-400">Tenant default</p>
                    <p class="mt-1 font-medium text-slate-900">{{ tenantCalendarName() }}</p>
                  </div>
                  <div class="flex justify-center text-slate-400" aria-hidden="true">&darr;</div>
                  <div class="rounded-lg border p-3"
                       [class.border-blue-300]="program.fiscal_calendar_id"
                       [class.bg-blue-50]="program.fiscal_calendar_id">
                    <p class="text-xs uppercase tracking-wide text-slate-400">Program override</p>
                    <p class="mt-1 font-medium text-slate-900">{{ calendarName(program.fiscal_calendar_id) }}</p>
                  </div>
                  <div class="flex justify-center text-slate-400" aria-hidden="true">&darr;</div>
                  <div class="rounded-lg bg-slate-900 p-3 text-white">
                    <p class="text-xs uppercase tracking-wide text-slate-300">Effective period</p>
                    <p class="mt-1 text-lg font-semibold">{{ programPreview().label }}</p>
                    <p class="text-sm text-slate-300">
                      Q{{ programPreview().quarter }} · {{ displayDate(programPreview().quarterStart) }} to {{ displayDate(programPreview().quarterEnd) }}
                    </p>
                  </div>
                </div>

                <p class="mt-4 text-xs leading-relaxed text-slate-500">
                  A program only stores what differs from the tenant. Clearing an override returns it to the tenant default.
                </p>
              </div>
            </aside>
          </div>

          <!-- ============================ FRONT DESK ============================ -->
          <div *ngIf="activeTab() === 'frontdesk'" class="mt-6 grid grid-cols-1 gap-6 lg:grid-cols-3">
            <section class="rounded-xl border border-slate-200 bg-white lg:col-span-2">
              <div class="flex items-start justify-between gap-4 border-b border-slate-100 px-6 py-5">
                <div>
                  <h2 class="text-base font-semibold text-slate-900">Front desk</h2>
                  <p class="mt-1 text-sm text-slate-500">
                    What the receptionist must capture when a visitor checks in.
                  </p>
                </div>
                <button
                  (click)="saveTenant()"
                  [disabled]="!payload.can_edit || savingTenant()"
                  class="shrink-0 rounded-lg bg-blue-600 px-4 py-2 text-sm font-medium text-white hover:bg-blue-700 disabled:bg-slate-300">
                  {{ savingTenant() ? 'Saving...' : 'Save changes' }}
                </button>
              </div>

              <div class="divide-y divide-slate-100">
                <div class="flex items-center justify-between gap-6 px-6 py-5">
                  <div>
                    <p class="text-sm font-medium text-slate-900">Require a host</p>
                    <p class="mt-1 text-sm text-slate-500">A visitor must say who they are here to see.</p>
                  </div>
                  <label class="inline-flex shrink-0 cursor-pointer items-center">
                    <input type="checkbox" class="peer sr-only" [(ngModel)]="tenantForm.visitor_require_host" />
                    <span class="relative h-6 w-11 rounded-full bg-slate-300 transition-colors peer-checked:bg-blue-600 after:absolute after:left-0.5 after:top-0.5 after:h-5 after:w-5 after:rounded-full after:bg-white after:transition-transform peer-checked:after:translate-x-5"></span>
                  </label>
                </div>

                <div class="flex items-center justify-between gap-6 px-6 py-5">
                  <div>
                    <p class="text-sm font-medium text-slate-900">Require a purpose</p>
                    <p class="mt-1 text-sm text-slate-500">
                      Meeting, training, interview, appointment, program, delivery, work or other.
                    </p>
                  </div>
                  <label class="inline-flex shrink-0 cursor-pointer items-center">
                    <input type="checkbox" class="peer sr-only" [(ngModel)]="tenantForm.visitor_require_purpose" />
                    <span class="relative h-6 w-11 rounded-full bg-slate-300 transition-colors peer-checked:bg-blue-600 after:absolute after:left-0.5 after:top-0.5 after:h-5 after:w-5 after:rounded-full after:bg-white after:transition-transform peer-checked:after:translate-x-5"></span>
                  </label>
                </div>

                <div class="px-6 py-5">
                  <p class="text-sm font-medium text-slate-900">What the receptionist will see</p>
                  <p class="mt-1 text-sm text-slate-500">
                    The check-in form only exists in the new visitors module. This preview shows its required fields.
                  </p>
                </div>
              </div>
            </section>

            <aside>
              <div class="rounded-xl border border-slate-200 bg-white p-5">
                <p class="text-xs font-semibold uppercase tracking-wide text-slate-400">Reception view</p>

                <div class="mt-4 space-y-3">
                  <div>
                    <p class="text-xs font-medium text-slate-600">Visitor name</p>
                    <div class="mt-1 rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 text-sm text-slate-400">
                      Full name
                    </div>
                  </div>
                  <div>
                    <p class="text-xs font-medium text-slate-600">Organisation</p>
                    <div class="mt-1 rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 text-sm text-slate-400">
                      Company or visitor
                    </div>
                  </div>
                  <div>
                    <p class="text-xs font-medium text-slate-600">
                      Purpose
                      <span *ngIf="tenantForm.visitor_require_purpose" class="text-red-500">*</span>
                      <span *ngIf="!tenantForm.visitor_require_purpose" class="text-slate-400">(optional)</span>
                    </p>
                    <div class="mt-1 rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 text-sm text-slate-400">
                      {{ tenantForm.visitor_require_purpose ? 'Choose a purpose' : 'No purpose needed' }}
                    </div>
                  </div>
                  <div>
                    <p class="text-xs font-medium text-slate-600">
                      Host
                      <span *ngIf="tenantForm.visitor_require_host" class="text-red-500">*</span>
                      <span *ngIf="!tenantForm.visitor_require_host" class="text-slate-400">(optional)</span>
                    </p>
                    <div class="mt-1 rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 text-sm text-slate-400">
                      {{ tenantForm.visitor_require_host ? 'Who are they visiting?' : 'No host needed' }}
                    </div>
                  </div>

                  <button type="button" disabled
                          class="mt-2 w-full rounded-lg bg-slate-300 px-4 py-2 text-sm font-medium text-white">
                    Check in
                  </button>
                </div>

                <p class="mt-4 text-xs leading-relaxed text-slate-500">
                  Unplanned visitors are still visitors. They simply check in without an appointment.
                </p>
              </div>
            </aside>
          </div>

        </ng-container>
      </div>
    </div>
  `,
})
export class SettingsPageComponent implements OnInit {
  private settingsService = inject(SettingsService);

  readonly tabs: Array<{ key: TabKey; label: string }> = [
    { key: 'general', label: 'General' },
    { key: 'calendars', label: 'Financial year' },
    { key: 'programs', label: 'Programs' },
    { key: 'frontdesk', label: 'Front desk' },
  ];

  readonly months = MONTHS;
  readonly weekDays = WEEK_DAYS;
  readonly durabilityOptions = DURABILITY_OPTIONS;

  readonly activeTab = signal<TabKey>('general');
  readonly loading = signal(true);
  readonly error = signal<string | null>(null);
  readonly banner = signal<string | null>(null);
  readonly data = signal<SettingsPayload | null>(null);

  readonly savingTenant = signal(false);
  readonly savingProgramId = signal<number | null>(null);
  readonly savingCalendar = signal(false);
  readonly calendarFormOpen = signal(false);
  readonly calendarError = signal<string | null>(null);

  readonly previewDate = signal(new Date().toISOString().slice(0, 10));
  readonly selectedProgramId = signal<number | null>(null);
  readonly selectedProgram = signal<ProgramSettings | null>(null);

  tenantForm: TenantForm = {
    name: '',
    fiscal_calendar_id: null,
    program_durability: 'perpetual',
    visitor_require_host: true,
    visitor_require_purpose: true,
    application_auto_company: true,
    timezone: 'Africa/Johannesburg',
    currency: 'ZAR',
    week_start: 1,
  };

  calendarForm: CalendarForm = this.emptyCalendarForm();

  ngOnInit(): void {
    this.load();
  }

  load(): void {
    this.loading.set(true);
    this.error.set(null);

    this.settingsService.getSettings().subscribe({
      next: (payload) => {
        this.data.set(payload);
        this.hydrateTenant(payload.tenant);
        if (!this.selectedProgramId() && payload.programs.length > 0) {
          this.selectProgram(payload.programs[0].id);
        } else if (this.selectedProgramId()) {
          this.selectProgram(this.selectedProgramId() as number);
        }
        this.loading.set(false);
      },
      error: (err) => {
        this.error.set(this.messageFrom(err, 'The settings endpoint did not respond.'));
        this.loading.set(false);
      },
    });
  }

  /* ------------------------------- general ------------------------------- */

  saveTenant(): void {
    this.savingTenant.set(true);
    this.banner.set(null);

    this.settingsService.saveTenant({
      ...this.tenantForm,
      currency: (this.tenantForm.currency || 'ZAR').toUpperCase(),
    }).subscribe({
      next: (response) => {
        this.savingTenant.set(false);
        this.banner.set(response.message);
        this.load();
      },
      error: (err) => {
        this.savingTenant.set(false);
        this.error.set(this.messageFrom(err, 'Could not save the tenant settings.'));
      },
    });
  }

  /* ------------------------------ calendars ------------------------------ */

  startNewCalendar(): void {
    this.calendarForm = this.emptyCalendarForm();
    this.calendarError.set(null);
    this.calendarFormOpen.set(true);
  }

  editCalendar(calendar: FiscalCalendar): void {
    this.calendarForm = {
      id: calendar.id,
      name: calendar.name,
      start_month: calendar.start_month,
      label_format: calendar.label_format,
      is_default: calendar.is_default,
    };
    this.calendarError.set(null);
    this.calendarFormOpen.set(true);
  }

  cancelCalendarForm(): void {
    this.calendarFormOpen.set(false);
    this.calendarError.set(null);
    this.calendarForm = this.emptyCalendarForm();
  }

  saveCalendar(): void {
    this.savingCalendar.set(true);
    this.calendarError.set(null);

    this.settingsService.saveCalendar(this.calendarForm).subscribe({
      next: (response) => {
        this.savingCalendar.set(false);
        this.calendarFormOpen.set(false);
        this.banner.set(response.warning ? `${response.message} ${response.warning}` : response.message);
        this.load();
      },
      error: (err) => {
        this.savingCalendar.set(false);
        this.calendarError.set(this.messageFrom(err, 'Could not save the calendar.'));
      },
    });
  }

  makeDefault(calendar: FiscalCalendar): void {
    if (!confirm(`Make ${calendar.name} the tenant default calendar?`)) {
      return;
    }

    this.settingsService.saveCalendar({
      id: calendar.id,
      name: calendar.name,
      start_month: calendar.start_month,
      label_format: calendar.label_format,
      is_default: true,
    }).subscribe({
      next: (response) => {
        this.banner.set(response.message);
        this.load();
      },
      error: (err) => this.error.set(this.messageFrom(err, 'Could not change the default calendar.')),
    });
  }

  deleteCalendar(calendar: FiscalCalendar): void {
    if (!confirm(`Delete ${calendar.name}? A calendar in use cannot be deleted.`)) {
      return;
    }

    this.settingsService.deleteCalendar(calendar.id).subscribe({
      next: (response) => {
        this.banner.set(response.message);
        this.load();
      },
      error: (err) => this.error.set(this.messageFrom(err, 'Could not delete the calendar.')),
    });
  }

  /* ------------------------------- programs ------------------------------ */

  selectProgram(id: number): void {
    const payload = this.data();
    const program = payload?.programs.find((item) => item.id === id) ?? null;
    this.selectedProgramId.set(id);
    this.selectedProgram.set(program);
  }

  saveProgram(program: ProgramSettings): void {
    this.savingProgramId.set(program.id);
    this.banner.set(null);

    this.settingsService.saveProgram({
      program_id: program.id,
      fiscal_calendar_id: program.fiscal_calendar_id ?? null,
      durability: program.durability,
      start_date: program.start_date || null,
      end_date: program.end_date || null,
      default_workflow_id: program.default_workflow_id ?? null,
      auto_create_company: program.auto_create_company ?? null,
    }).subscribe({
      next: (response) => {
        this.savingProgramId.set(null);
        this.banner.set(response.message);
        this.load();
      },
      error: (err) => {
        this.savingProgramId.set(null);
        this.error.set(this.messageFrom(err, 'Could not save the program settings.'));
      },
    });
  }

  /* ------------------------------- previews ------------------------------ */

  tenantPreview(): CalendarPreview {
    return this.previewFor(this.tenantForm.fiscal_calendar_id);
  }

  calendarPreview(): CalendarPreview {
    return resolveCalendarPreview(
      this.previewDate(),
      this.calendarForm.start_month,
      this.calendarForm.label_format,
    );
  }

  programPreview(): CalendarPreview {
    const program = this.selectedProgram();
    return this.previewFor(program?.fiscal_calendar_id ?? null);
  }

  previewCalendarName(): string {
    if (this.calendarFormOpen()) {
      return this.calendarForm.id ? 'Editing calendar' : 'New calendar';
    }
    return 'Tenant default';
  }

  quarterRows(preview: CalendarPreview): Array<{ quarter: number; start: string; end: string }> {
    return quarterRanges(preview);
  }

  quarterClass(quarter: number): string {
    const classes = [
      'bg-blue-50 text-blue-700',
      'bg-emerald-50 text-emerald-700',
      'bg-amber-50 text-amber-700',
      'bg-violet-50 text-violet-700',
    ];
    return classes[quarter - 1] ?? classes[0];
  }

  calendarName(id: number | null): string {
    if (!id) {
      return 'Inherit from tenant';
    }
    const calendar = this.data()?.calendars.find((item) => item.id === id);
    return calendar?.name ?? 'Unknown calendar';
  }

  tenantCalendarName(): string {
    return this.calendarName(this.tenantForm.fiscal_calendar_id);
  }

  durabilityLabel(value: string): string {
    return this.durabilityOptions.find((option) => option.value === value)?.label ?? value;
  }

  displayDate = displayDate;

  /* ------------------------------- helpers ------------------------------- */

  private previewFor(calendarId: number | null): CalendarPreview {
    const calendar = calendarId
      ? this.data()?.calendars.find((item) => item.id === calendarId)
      : null;
    return resolveCalendarPreview(
      this.previewDate(),
      calendar?.start_month ?? 3,
      calendar?.label_format ?? 'FY {start}/{end_short}',
    );
  }

  private emptyCalendarForm(): CalendarForm {
    return {
      id: null,
      name: '',
      start_month: 3,
      label_format: 'FY {start}/{end_short}',
      is_default: false,
    };
  }

  private hydrateTenant(tenant: TenantSettings): void {
    this.tenantForm = {
      name: tenant.name,
      fiscal_calendar_id: tenant.fiscal_calendar_id,
      program_durability: tenant.program_durability,
      visitor_require_host: tenant.visitor_require_host,
      visitor_require_purpose: tenant.visitor_require_purpose,
      application_auto_company: tenant.application_auto_company,
      timezone: tenant.timezone,
      currency: tenant.currency,
      week_start: tenant.week_start,
    };
  }

  private messageFrom(err: unknown, fallback: string): string {
    const error = err as { error?: { error?: string; detail?: string } };
    return error?.error?.error || error?.error?.detail || fallback;
  }
}
