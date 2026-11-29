import { Injectable } from '@angular/core';
import { HttpClient } from '@angular/common/http';
import { Observable } from 'rxjs';
import { Constants } from '../../../../services/service';
import { ApplicantOverview } from '../interfaces/applicant-overview.interface';

export interface Cohort {
  id: number;
  name: string;
}

export interface ImportResult {
  summary: {
    total: number;
    inserted: number;
    updated: number;
    attached_to_cohort: number;
    errors: number;
  };
  error_details: { node_id: number; company_name: string; message: string }[];
}

export interface UndoResult {
  summary: {
    total_in_cohort: number;
    detached_from_cohort: number;
    company_id_cleared: number;
    companies_deleted: number;
    errors: number;
  };
  error_details: { company_id: number; company_name: string; message: string }[];
}

/** A financial year inside a program's fiscal calendar - the "cycle". */
export interface ScopeCycle {
  financial_year_id: number;
  name: string;
  label: string;
  fy_start_year: number;
  fy_end_year: number;
  is_active: boolean;
  application_count: number;
  quarter_counts: Record<string, number>;
}

export interface ScopeProgram {
  id: number;
  name: string;
  client_id: number | null;
  client_name: string | null;
  calendar_id: number | null;
  calendar_name: string | null;
  durability: string;
  current_period: {
    financial_year_id: number | null;
    label: string;
    quarter: number;
    quarter_label: string;
    date: string;
  };
  cycles: ScopeCycle[];
}

export interface GrantScopes {
  tenant: {
    id: number;
    name: string;
    calendar_id: number | null;
    calendar_name: string | null;
  };
  today: string;
  programs: ScopeProgram[];
}

/** The program cycle, stage and membership of one application. */
export interface ApplicationScope {
  application_id: number;
  program: {
    id: number;
    name: string;
    client_id: number | null;
    client_name: string | null;
  } | null;
  cycle: {
    financial_year_id: number | null;
    name: string | null;
    label: string;
    quarter: number | null;
    quarter_label: string | null;
    period_date: string | null;
    calendar_id: number | null;
    calendar_name: string | null;
  };
  stage: {
    key: string;
    label: string;
    color: string;
    type: string;
    outcome: 'success' | 'failure' | 'neutral' | null;
  } | null;
  membership: {
    id: number;
    status: 'applied' | 'active' | 'completed' | 'withdrawn' | 'declined';
    cohort_id: number | null;
    cohort_name: string | null;
    joined_at: string | null;
    left_at: string | null;
  } | null;
}

@Injectable({ providedIn: 'root' })
export class GrantApplicationApiService {
  private baseUrl = `${Constants.ApiBase}/api/grant-applications`;

  constructor(private http: HttpClient) {}

  getOverview(applicantId: number): Observable<ApplicantOverview> {
    return this.http.get<ApplicantOverview>(
      `${this.baseUrl}/queries/get-overview.php?applicantId=${applicantId}`
    );
  }

  /** Programs, cycles and per-cycle application counts for the scope selector. */
  getScopes(): Observable<GrantScopes> {
    return this.http.get<GrantScopes>(`${this.baseUrl}/queries/list-scopes.php`);
  }

  /** Program, cycle, stage/outcome and membership for one applicant. */
  getApplicationScope(applicantId: number): Observable<ApplicationScope> {
    return this.http.get<ApplicationScope>(
      `${this.baseUrl}/queries/get-application-scope.php?applicantId=${applicantId}`
    );
  }

  updateApplication(
    applicantId: number,
    data: Record<string, any>
  ): Observable<any> {
    return this.http.put(
      `${this.baseUrl}/commands/update-application.php`,
      { applicantId, data }
    );
  }

  getCohorts(): Observable<Cohort[]> {
    return this.http.get<Cohort[]>(
      `${Constants.ApiBase}/api-nodes/category/list-categories.php?type=cohort`
    );
  }

  executeImport(applicantIds: number[], cohortId: number, status?: string): Observable<ImportResult> {
    return this.http.post<ImportResult>(
      `${this.baseUrl}/commands/execute-import-companies.php`,
      { cohort_id: cohortId, status: status || null }
    );
  }

  undoImport(cohortId: number): Observable<UndoResult> {
    return this.http.post<UndoResult>(
      `${this.baseUrl}/commands/undo-import-companies.php`,
      { cohort_id: cohortId }
    );
  }

  /** Legacy fallback — used by standalone components not yet migrated. */
  getBankStatements(applicantId: number): Observable<any[]> {
    return this.http.get<any[]>(
      `${Constants.ApiBase}/api-nodes/node/get-nodes.php?type=grant_bank_statement&parentId=${applicantId}`
    );
  }
}
