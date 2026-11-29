import { Injectable, inject } from '@angular/core';
import { HttpClient, HttpParams } from '@angular/common/http';
import { Observable } from 'rxjs';
import { Constants } from './service';

export interface FiscalCalendar {
  id: number;
  tenant_id: number;
  name: string;
  start_month: number;
  start_month_name: string;
  label_format: string;
  is_default: boolean;
  year_count: number;
  program_override_count: number;
}

export interface TenantSettings {
  id: number;
  name: string;
  slug: string;
  status: string;
  fiscal_calendar_id: number | null;
  program_durability: 'annual' | 'perpetual' | 'custom';
  visitor_require_host: boolean;
  visitor_require_purpose: boolean;
  application_auto_company: boolean;
  timezone: string;
  currency: string;
  week_start: number;
}

export interface ProgramSettings {
  id: number;
  name: string;
  description: string | null;
  client_id: number | null;
  client_name: string;
  fiscal_calendar_id: number | null;
  durability: 'inherit' | 'annual' | 'perpetual' | 'custom';
  start_date: string | null;
  end_date: string | null;
  default_workflow_id: number | null;
  auto_create_company: boolean | null;
  member_count: number;
}

export interface FinancialYearRow {
  id: number;
  name: string;
  fiscal_calendar_id: number;
  fy_start_year: number;
  fy_end_year: number;
  start_month: number;
  end_month: number;
  is_active: boolean;
}

export interface WorkflowOption {
  id: number;
  name: string;
}

export interface PeriodPreview {
  date: string;
  start_month: number;
  fy_start_year: number;
  fy_end_year: number;
  quarter: number;
  period_start: string;
  period_end: string;
  quarter_start: string;
  quarter_end: string;
  label: string;
  quarter_label: string;
  calendar_id: number;
  calendar_name: string;
  calendar_source: 'program' | 'tenant' | 'system';
  financial_year_id: number | null;
  program_id: number | null;
  program_name: string | null;
}

export interface SettingsPayload {
  tenant: TenantSettings;
  calendars: FiscalCalendar[];
  programs: ProgramSettings[];
  financial_years: FinancialYearRow[];
  workflows: WorkflowOption[];
  current_period: PeriodPreview;
  can_edit: boolean;
}

@Injectable({ providedIn: 'root' })
export class SettingsService {
  private http = inject(HttpClient);
  private base = `${Constants.ApiBase}api/settings`;

  getSettings(): Observable<SettingsPayload> {
    return this.http.get<SettingsPayload>(`${this.base}/get.php`, { withCredentials: true });
  }

  saveTenant(payload: Partial<TenantSettings>): Observable<{ success: boolean; message: string; current_period: PeriodPreview }> {
    return this.http.post<{ success: boolean; message: string; current_period: PeriodPreview }>(
      `${this.base}/save-tenant.php`,
      payload,
      { withCredentials: true }
    );
  }

  saveCalendar(payload: {
    id?: number | null;
    name: string;
    start_month: number;
    label_format: string;
    is_default: boolean;
  }): Observable<{ success: boolean; message: string; warning: string | null; calendar_id: number }> {
    return this.http.post<{ success: boolean; message: string; warning: string | null; calendar_id: number }>(
      `${this.base}/save-calendar.php`,
      payload,
      { withCredentials: true }
    );
  }

  deleteCalendar(id: number): Observable<{ success: boolean; message: string }> {
    return this.http.post<{ success: boolean; message: string }>(
      `${this.base}/delete-calendar.php`,
      { id },
      { withCredentials: true }
    );
  }

  saveProgram(payload: {
    program_id: number;
    fiscal_calendar_id: number | null;
    durability: string;
    start_date: string | null;
    end_date: string | null;
    default_workflow_id: number | null;
    auto_create_company: boolean | null;
  }): Observable<{ success: boolean; message: string }> {
    return this.http.post<{ success: boolean; message: string }>(
      `${this.base}/save-program.php`,
      payload,
      { withCredentials: true }
    );
  }

  previewPeriod(date: string, programId: number | null): Observable<PeriodPreview> {
    let params = new HttpParams().set('date', date);
    if (programId) {
      params = params.set('program_id', String(programId));
    }
    return this.http.get<PeriodPreview>(`${this.base}/preview-period.php`, {
      params,
      withCredentials: true,
    });
  }
}
