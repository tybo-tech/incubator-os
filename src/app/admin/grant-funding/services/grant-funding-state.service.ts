import { Injectable, signal, computed } from '@angular/core';
import { Router } from '@angular/router';
import { GrantApplicationService } from './grant-application.service';
import { WorkflowService } from './workflow.service';
import { GrantApplication, IWorkflowStage } from '../interfaces/grant-application.interfaces';
import { GrantApplicationApiService, ScopeCycle, ScopeProgram } from './grant-application-api.service';
import { ToastService } from '../../../services/toast.service';

const STORAGE_KEY = 'grant-funding-filters';

interface FilterState {
  activeStatusFilter: string;
  hasTurnoverFilter: boolean;
  has12MonthsFilter: boolean;
  under1MFilter: boolean;
  sortField: 'name' | 'turnover';
  sortDir: 'asc' | 'desc';
  searchQuery: string;
  programId: number | null;
  cycleId: number | null;
  quarter: number | null;
}

@Injectable({ providedIn: 'root' })
export class GrantFundingStateService {
  readonly WORKFLOW_ID = 'grant-2026';

  applications = signal<GrantApplication[]>([]);
  filtered = signal<GrantApplication[]>([]);
  isLoading = signal(false);
  error = signal<string | null>(null);
  showCreateModal = signal(false);
  showWorkflowSettings = signal(false);
  isCreating = signal(false);
  activeStatusFilter = signal<string>('');
  hasTurnoverFilter = signal(false);
  has12MonthsFilter = signal(false);
  under1MFilter = signal(false);
  sortField: 'name' | 'turnover' = 'name';
  sortDir: 'asc' | 'desc' = 'asc';
  searchQuery = '';

  /** True once the user has explicitly chosen a scope (including "All programs"). */
  private scopeChosen = false;

  // Program cycle scope. Every list, count and overview reads through here.
  scopePrograms = signal<ScopeProgram[]>([]);
  scopesLoaded = signal(false);
  activeProgramId = signal<number | null>(null);
  activeCycleId = signal<number | null>(null);
  activeQuarter = signal<number | null>(null);

  selectedIds = signal<Set<number>>(new Set());
  showBulkModal = signal(false);
  isBulkProcessing = signal(false);
  bulkTargetStage = '';
  bulkNote = '';

  selectedIdsArray = computed(() => Array.from(this.selectedIds()));

  allSelected = computed(() => {
    const ids = this.selectedIds();
    return this.filtered().length > 0 && this.filtered().every((app) => app.id && ids.has(app.id));
  });

  someSelected = computed(() => {
    const ids = this.selectedIds();
    return this.filtered().some((app) => app.id && ids.has(app.id)) && !this.allSelected();
  });

  constructor(
    private grantService: GrantApplicationService,
    private grantApi: GrantApplicationApiService,
    private router: Router,
    private toastService: ToastService,
    private workflowSvc: WorkflowService,
  ) {}

  private restoreFilters(): void {
    try {
      const raw = localStorage.getItem(STORAGE_KEY);
      if (!raw) return;
      const saved: Partial<FilterState> = JSON.parse(raw);
      if (typeof saved.activeStatusFilter === 'string') this.activeStatusFilter.set(saved.activeStatusFilter);
      if (typeof saved.hasTurnoverFilter === 'boolean') this.hasTurnoverFilter.set(saved.hasTurnoverFilter);
      if (typeof saved.has12MonthsFilter === 'boolean') this.has12MonthsFilter.set(saved.has12MonthsFilter);
      if (typeof saved.under1MFilter === 'boolean') this.under1MFilter.set(saved.under1MFilter);
      if (saved.sortField === 'name' || saved.sortField === 'turnover') this.sortField = saved.sortField;
      if (saved.sortDir === 'asc' || saved.sortDir === 'desc') this.sortDir = saved.sortDir;
      if (typeof saved.searchQuery === 'string') this.searchQuery = saved.searchQuery;
      this.scopeChosen = Object.prototype.hasOwnProperty.call(saved, 'programId');
      if (saved.programId === null || typeof saved.programId === 'number') this.activeProgramId.set(saved.programId);
      if (saved.cycleId === null || typeof saved.cycleId === 'number') this.activeCycleId.set(saved.cycleId);
      if (saved.quarter === null || typeof saved.quarter === 'number') this.activeQuarter.set(saved.quarter);
    } catch {
      localStorage.removeItem(STORAGE_KEY);
    }
  }

  private persistFilters(): void {
    try {
      const state: FilterState = {
        activeStatusFilter: this.activeStatusFilter(),
        hasTurnoverFilter: this.hasTurnoverFilter(),
        has12MonthsFilter: this.has12MonthsFilter(),
        under1MFilter: this.under1MFilter(),
        sortField: this.sortField,
        sortDir: this.sortDir,
        searchQuery: this.searchQuery,
        programId: this.activeProgramId(),
        cycleId: this.activeCycleId(),
        quarter: this.activeQuarter(),
      };
      localStorage.setItem(STORAGE_KEY, JSON.stringify(state));
    } catch {
      // localStorage full or unavailable — silently ignore
    }
  }

  init(): void {
    this.restoreFilters();
    this.workflowSvc.loadWorkflowFromDB(this.WORKFLOW_ID).subscribe(() => {
      this.loadApplications();
    });
    this.loadScopes();
  }

  /* -----------------------------------------------------------------------
   * Program cycle scope
   * -------------------------------------------------------------------- */

  loadScopes(): void {
    this.grantApi.getScopes().subscribe({
      next: (payload) => {
        this.scopePrograms.set(payload.programs ?? []);
        this.scopesLoaded.set(true);
        this.resolveScope();
      },
      error: () => {
        // The list still works without the selector; every application is
        // shown and the user can retry by reloading.
        this.toastService.show('Could not load programs and cycles.', 'error');
      },
    });
  }

  activeProgram = computed<ScopeProgram | null>(
    () => this.scopePrograms().find((program) => program.id === this.activeProgramId()) ?? null,
  );

  activeCycle = computed<ScopeCycle | null>(
    () => this.activeProgram()?.cycles.find((cycle) => cycle.financial_year_id === this.activeCycleId()) ?? null,
  );

  cyclesForActiveProgram = computed<ScopeCycle[]>(
    () => this.activeProgram()?.cycles ?? [],
  );

  /** "Funder · Program · FY 2026/27 · Q3" for the screen header. */
  scopeLabel = computed<string>(() => {
    const program = this.activeProgram();
    if (!program) {
      const quarter = this.activeQuarter();
      return quarter ? `All programs · Q${quarter}` : 'All programs · All cycles';
    }

    const parts = [program.client_name, program.name].filter(Boolean) as string[];
    const cycle = this.activeCycle();
    if (cycle) {
      parts.push(cycle.label);
    }
    const quarter = this.activeQuarter();
    parts.push(quarter ? `Q${quarter}` : 'Full year');

    return parts.join(' · ');
  });

  /** Applications inside the selected program cycle, before text filters. */
  scopedApplications = computed<GrantApplication[]>(() => {
    const programId = this.activeProgramId();
    const cycleId = this.activeCycleId();
    const quarter = this.activeQuarter();

    return this.applications().filter((application) => {
      if (programId !== null && application.program_id !== programId) return false;
      if (cycleId !== null && application.financial_year_id !== cycleId) return false;
      if (quarter !== null && application.quarter !== quarter) return false;
      return true;
    });
  });

  selectProgram(programId: number | null): void {
    this.scopeChosen = true;
    this.activeProgramId.set(programId);
    this.activeQuarter.set(null);

    const program = this.scopePrograms().find((candidate) => candidate.id === programId) ?? null;
    const cycles = program?.cycles ?? [];
    const currentId = program?.current_period.financial_year_id ?? null;
    const nextCycle =
      cycles.find((cycle) => cycle.financial_year_id === currentId)
      ?? cycles.find((cycle) => cycle.application_count > 0)
      ?? cycles[0]
      ?? null;

    this.activeCycleId.set(nextCycle?.financial_year_id ?? null);
    this.selectedIds.set(new Set());
    this.applyFilter();
  }

  selectCycle(financialYearId: number | null): void {
    this.activeCycleId.set(financialYearId);
    this.activeQuarter.set(null);
    this.selectedIds.set(new Set());
    this.applyFilter();
  }

  selectQuarter(quarter: number | null): void {
    this.activeQuarter.set(quarter);
    this.selectedIds.set(new Set());
    this.applyFilter();
  }

  /** Pick a valid saved scope, otherwise the program that actually has data. */
  private resolveScope(): void {
    const programs = this.scopePrograms();
    if (programs.length === 0) {
      this.activeProgramId.set(null);
      this.activeCycleId.set(null);
      return;
    }

    // An explicit "All programs" choice must survive a reload; only an absent
    // choice falls back to the program with data.
    if (this.scopeChosen && this.activeProgramId() === null) {
      this.activeCycleId.set(null);
      this.applyFilter();
      return;
    }

    const savedProgram = programs.find((program) => program.id === this.activeProgramId()) ?? null;
    const program = savedProgram ?? [...programs].sort(
      (a, b) => this.applicationTotal(b) - this.applicationTotal(a),
    )[0];

    this.activeProgramId.set(program.id);

    const cycles = program.cycles;
    const savedCycle = cycles.find((cycle) => cycle.financial_year_id === this.activeCycleId()) ?? null;
    const currentId = program.current_period.financial_year_id;
    const cycle =
      savedCycle
      ?? cycles.find((candidate) => candidate.financial_year_id === currentId)
      ?? cycles.find((candidate) => candidate.application_count > 0)
      ?? cycles[0]
      ?? null;

    this.activeCycleId.set(cycle?.financial_year_id ?? null);
    this.applyFilter();
  }

  private applicationTotal(program: ScopeProgram): number {
    return program.cycles.reduce((total, cycle) => total + cycle.application_count, 0);
  }

  loadApplications(): void {
    this.isLoading.set(true);
    this.error.set(null);

    this.grantService.getAllApplications().subscribe({
      next: (apps) => {
        this.applications.set(apps);
        this.applyFilter();
        this.isLoading.set(false);
      },
      error: () => {
        this.error.set('Failed to load applications. Please try again.');
        this.isLoading.set(false);
      },
    });
  }

  applyFilter(): void {
    this.persistFilters();

    let list = this.scopedApplications();

    if (this.searchQuery.trim()) {
      const q = this.searchQuery.toLowerCase();
      list = list.filter(
        (a) =>
          a.data.company_name?.toLowerCase().includes(q) ||
          a.data.registration_number?.toLowerCase().includes(q),
      );
    }

    const status = this.activeStatusFilter();
    if (status) {
      list = list.filter((a) => a.data.status === status);
    }

    if (this.hasTurnoverFilter()) {
      list = list.filter((a) => (a.data.bank_statement_grand_total ?? 0) > 0);
    }

    if (this.has12MonthsFilter()) {
      list = list.filter((a) => (a.data.bank_statement_months ?? 0) >= 12);
    }

    if (this.under1MFilter()) {
      list = list.filter((a) => {
        const total = a.data.bank_statement_grand_total ?? 0;
        return total > 0 && total <= 1_000_000;
      });
    }

    list = [...list].sort((a, b) => {
      let cmp = 0;
      if (this.sortField === 'name') {
        cmp = (a.data.company_name ?? '').localeCompare(b.data.company_name ?? '');
      } else {
        cmp = (a.data.bank_statement_grand_total ?? 0) - (b.data.bank_statement_grand_total ?? 0);
      }
      return this.sortDir === 'asc' ? cmp : -cmp;
    });

    this.filtered.set(list);
  }

  setStatusFilter(key: string): void {
    this.activeStatusFilter.set(key);
    this.applyFilter();
  }

  toggleHasTurnover(): void {
    this.hasTurnoverFilter.update((v) => !v);
    this.applyFilter();
  }

  toggleHas12Months(): void {
    this.has12MonthsFilter.update((v) => !v);
    this.applyFilter();
  }

  toggleUnder1M(): void {
    this.under1MFilter.update((v) => !v);
    this.applyFilter();
  }

  toggleSortDir(): void {
    this.sortDir = this.sortDir === 'asc' ? 'desc' : 'asc';
    this.applyFilter();
  }

  countHasTurnover(): number {
    return this.scopedApplications().filter((a) => (a.data.bank_statement_grand_total ?? 0) > 0).length;
  }

  countHas12Months(): number {
    return this.scopedApplications().filter((a) => (a.data.bank_statement_months ?? 0) >= 12).length;
  }

  countUnder1M(): number {
    return this.scopedApplications().filter((a) => {
      const total = a.data.bank_statement_grand_total ?? 0;
      return total > 0 && total <= 1_000_000;
    }).length;
  }

  workflowStages() {
    return this.workflowSvc.getWorkflow(this.WORKFLOW_ID).stages;
  }

  stageCount(key: string): number {
    return this.scopedApplications().filter((a) => a.data.status === key).length;
  }

  /* -----------------------------------------------------------------------
   * Outcome overview for the selected cycle
   * -------------------------------------------------------------------- */

  stageOf(application: GrantApplication): IWorkflowStage | null {
    const workflow = this.workflowSvc.getWorkflow(application.data.workflow_id ?? this.WORKFLOW_ID);
    return workflow.stages.find((stage) => stage.key === application.data.status) ?? null;
  }

  /** Success / failure / neutral, with the legacy approved/declined fallback. */
  outcomeOf(application: GrantApplication): 'success' | 'failure' | 'neutral' | null {
    const stage = this.stageOf(application);
    if (!stage) return null;
    if (stage.outcome) return stage.outcome;

    if (stage.key === 'approved') return 'success';
    if (stage.key === 'declined') return 'failure';

    return null;
  }

  outcomeCount(outcome: 'success' | 'failure' | 'neutral'): number {
    return this.scopedApplications().filter((a) => this.outcomeOf(a) === outcome).length;
  }

  openCount(): number {
    return this.scopedApplications().filter((a) => {
      const stage = this.stageOf(a);
      return stage ? stage.type !== 'final' : true;
    }).length;
  }

  statusLabel(status?: string): string {
    return this.workflowSvc.getStatusLabel(this.workflowSvc.getWorkflow(this.WORKFLOW_ID), status);
  }

  statusClass(status?: string): string {
    return this.workflowSvc.getStatusBadgeClass(this.workflowSvc.getWorkflow(this.WORKFLOW_ID), status);
  }

  formatAmount(value?: number): string {
    if (!value) return 'R0';
    if (value >= 1_000_000) return `R${+(value / 1_000_000).toFixed(1)}M`;
    if (value >= 1_000) return `R${+(value / 1_000).toFixed(1)}K`;
    return `R${value}`;
  }

  pillClass(color: string, isActive: boolean): string {
    const base = 'inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full text-xs font-medium border transition-colors cursor-pointer select-none ';
    const map: Record<string, { off: string; on: string }> = {
      blue: { off: 'bg-blue-50 text-blue-700 border-blue-200 hover:bg-blue-100', on: 'bg-blue-100 text-blue-800 border-blue-400 ring-1 ring-blue-400' },
      orange: { off: 'bg-orange-50 text-orange-700 border-orange-200 hover:bg-orange-100', on: 'bg-orange-100 text-orange-800 border-orange-400 ring-1 ring-orange-400' },
      purple: { off: 'bg-purple-50 text-purple-700 border-purple-200 hover:bg-purple-100', on: 'bg-purple-100 text-purple-800 border-purple-400 ring-1 ring-purple-400' },
      indigo: { off: 'bg-indigo-50 text-indigo-700 border-indigo-200 hover:bg-indigo-100', on: 'bg-indigo-100 text-indigo-800 border-indigo-400 ring-1 ring-indigo-400' },
      green: { off: 'bg-green-50 text-green-700 border-green-200 hover:bg-green-100', on: 'bg-green-100 text-green-800 border-green-400 ring-1 ring-green-400' },
      red: { off: 'bg-red-50 text-red-700 border-red-200 hover:bg-red-100', on: 'bg-red-100 text-red-800 border-red-400 ring-1 ring-red-400' },
      teal: { off: 'bg-teal-50 text-teal-700 border-teal-200 hover:bg-teal-100', on: 'bg-teal-100 text-teal-800 border-teal-400 ring-1 ring-teal-400' },
      pink: { off: 'bg-pink-50 text-pink-700 border-pink-200 hover:bg-pink-100', on: 'bg-pink-100 text-pink-800 border-pink-400 ring-1 ring-pink-400' },
      yellow: { off: 'bg-yellow-50 text-yellow-700 border-yellow-200 hover:bg-yellow-100', on: 'bg-yellow-100 text-yellow-800 border-yellow-400 ring-1 ring-yellow-400' },
      gray: { off: 'bg-gray-50 text-gray-600 border-gray-200 hover:bg-gray-100', on: 'bg-gray-100 text-gray-800 border-gray-400 ring-1 ring-gray-400' },
    };
    const c = map[color] ?? map['gray'];
    return base + (isActive ? c.on : c.off);
  }

  turnoverToggleClass(active: boolean): string {
    const base = 'inline-flex items-center gap-1.5 px-3 py-2 rounded-lg text-xs font-medium border transition-colors cursor-pointer select-none ';
    return base + (active ? 'bg-teal-600 text-white border-teal-600 shadow-sm' : 'bg-white text-gray-600 border-gray-300 hover:border-teal-400 hover:text-teal-600');
  }

  openCreateModal(): void {
    this.showCreateModal.set(true);
  }

  closeCreateModal(): void {
    this.showCreateModal.set(false);
  }

  goToReports(): void {
    this.router.navigate(['/admin/grant-funding/reports']);
  }

  openApplicant(app: GrantApplication): void {
    this.router.navigate(['/admin/grant-funding/applications', app.id, 'overview']);
  }

  onCreateSubmit(formData: any): void {
    if (!formData.company_name?.trim()) return;

    const programId = Number(formData.program_id) || this.activeProgramId() || 0;
    if (!programId) {
      this.toastService.show('Choose the program this application belongs to.', 'error');
      return;
    }

    this.isCreating.set(true);

    const wf = this.workflowSvc.getWorkflow(this.WORKFLOW_ID);
    const initialStatus = wf.stages[0]?.key ?? 'applied';

    this.grantService.createApplication({
      company_name: formData.company_name.trim(),
      registration_number: formData.registration_number?.trim() || undefined,
      status: initialStatus,
      workflow_id: this.WORKFLOW_ID,
    }, programId).subscribe({
      next: (created) => {
        this.isCreating.set(false);
        this.closeCreateModal();
        this.loadApplications();
        this.router.navigate(['/admin/grant-funding/applications', created.id, 'overview']);
      },
      error: (err) => {
        this.isCreating.set(false);
        this.toastService.show(
          err?.error?.error ?? 'Failed to create application.',
          'error',
        );
      },
    });
  }

  deleteApplication(app: GrantApplication): void {
    if (!app.id) return;
    this.grantService.deleteApplication(app.id).subscribe({
      next: () => {
        this.applications.update((list) => list.filter((a) => a.id !== app.id));
        this.applyFilter();
      },
      error: () => this.toastService.show('Failed to delete application.', 'error'),
    });
  }

  toggleSelect(id: number | undefined): void {
    if (!id) return;
    const ids = new Set(this.selectedIds());
    if (ids.has(id)) { ids.delete(id); } else { ids.add(id); }
    this.selectedIds.set(ids);
  }

  toggleSelectAll(): void {
    if (this.allSelected()) {
      this.selectedIds.set(new Set());
    } else {
      const ids = new Set<number>();
      this.filtered().forEach((app) => app.id && ids.add(app.id));
      this.selectedIds.set(ids);
    }
  }

  isSelected(id: number | undefined): boolean {
    return id ? this.selectedIds().has(id) : false;
  }

  clearSelection(): void {
    this.selectedIds.set(new Set());
  }

  openBulkModal(): void {
    this.bulkTargetStage = '';
    this.bulkNote = '';
    this.showBulkModal.set(true);
  }

  closeBulkModal(): void {
    this.showBulkModal.set(false);
  }

  executeBulkStageChange(): void {
    if (!this.bulkTargetStage) return;
    const ids = Array.from(this.selectedIds());
    if (ids.length === 0) return;

    this.isBulkProcessing.set(true);
    const now = new Date().toISOString();

    const updates$ = ids.map((id) => {
      const app = this.applications().find((a) => a.id === id);
      if (!app) return null;
      const previousStatus = app.data.status ?? 'applied';
      const historyEntry = {
        status: this.bulkTargetStage,
        timestamp: now,
        note: this.bulkNote.trim() || 'Bulk stage change',
        reviewed_by: 'Admin',
      };
      const updatedHistory = [...(app.data.status_history ?? []), historyEntry];
      return this.grantService.updateApplication(id, {
        status: this.bulkTargetStage,
        status_history: updatedHistory,
        previous_status: previousStatus,
      });
    }).filter((obs) => obs !== null);

    if (updates$.length === 0) {
      this.isBulkProcessing.set(false);
      return;
    }

    let completed = 0;
    let failed = 0;

    updates$.forEach((update$) => {
      update$!.subscribe({
        next: (updatedApp) => {
          completed++;
          this.applications.update((list) => list.map((app) => (app.id === updatedApp.id ? updatedApp : app)));
          if (completed + failed === updates$.length) {
            this.finalizeBulkUpdate(completed, failed);
          }
        },
        error: () => {
          failed++;
          if (completed + failed === updates$.length) {
            this.finalizeBulkUpdate(completed, failed);
          }
        },
      });
    });
  }

  private finalizeBulkUpdate(completed: number, failed: number): void {
    this.isBulkProcessing.set(false);
    this.applyFilter();
    this.selectedIds.set(new Set());
    this.closeBulkModal();

    if (failed === 0) {
      this.toastService.show(`${completed} application(s) moved successfully.`, 'success');
    } else {
      this.toastService.show(`${completed} succeeded, ${failed} failed.`, 'warning');
    }
  }
}
