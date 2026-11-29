import { Component, effect, inject } from '@angular/core';
import { CommonModule } from '@angular/common';
import { FormsModule } from '@angular/forms';
import { GrantFundingStateService } from './services/grant-funding-state.service';
import { CreateModalComponent, CreateModalConfig } from '../../shared/components';

@Component({
  selector: 'app-grant-funding-header',
  standalone: true,
  imports: [CommonModule, FormsModule, CreateModalComponent],
  template: `
    <div class="flex flex-col sm:flex-row sm:items-start sm:justify-between gap-3 mb-4">
      <div>
        <h2 class="text-xl font-semibold text-gray-900">Applications</h2>
        <p class="text-sm text-gray-500 mt-1">
          Applications inside their program cycle, from intake to decision.
        </p>
      </div>

      <button
        (click)="addApplication()"
        class="flex-1 sm:flex-none px-4 py-2 bg-blue-600 text-white rounded-lg hover:bg-blue-700
               transition-colors flex items-center justify-center text-sm font-medium"
      >
        <i class="fas fa-plus mr-2 text-xs"></i>
        Add Application
      </button>
    </div>

    <!-- Program cycle selector -->
    <div class="flex flex-wrap items-end gap-3 mb-5">
      <div class="flex flex-col gap-1">
        <label class="text-[10px] font-bold uppercase tracking-widest text-gray-400">Program</label>
        <select
          [ngModel]="state.activeProgramId()"
          (ngModelChange)="state.selectProgram($event)"
          class="min-w-[220px] px-3 py-2 border border-gray-300 rounded-lg text-sm bg-white text-gray-800
                 focus:ring-2 focus:ring-blue-500 focus:border-transparent"
        >
          <option [ngValue]="null">All programs</option>
          <option *ngFor="let program of state.scopePrograms()" [ngValue]="program.id">
            {{ program.client_name ? program.client_name + ' — ' : '' }}{{ program.name }}
          </option>
        </select>
      </div>

      <div class="flex flex-col gap-1">
        <label class="text-[10px] font-bold uppercase tracking-widest text-gray-400">Cycle</label>
        <select
          [ngModel]="state.activeCycleId()"
          (ngModelChange)="state.selectCycle($event)"
          [disabled]="!!state.activeProgramId() && state.cyclesForActiveProgram().length === 0"
          class="min-w-[150px] px-3 py-2 border border-gray-300 rounded-lg text-sm bg-white text-gray-800
                 disabled:bg-gray-50 disabled:text-gray-400
                 focus:ring-2 focus:ring-blue-500 focus:border-transparent"
        >
          <option *ngIf="!state.activeProgramId()" [ngValue]="null">All cycles</option>
          <option *ngIf="state.activeProgramId() && state.cyclesForActiveProgram().length === 0" [ngValue]="null">
            No cycles yet
          </option>
          <option *ngFor="let cycle of state.cyclesForActiveProgram()" [ngValue]="cycle.financial_year_id">
            {{ cycle.label }} ({{ cycle.application_count }})
          </option>
        </select>
      </div>

      <div class="flex flex-col gap-1">
        <label class="text-[10px] font-bold uppercase tracking-widest text-gray-400">Quarter</label>
        <select
          [ngModel]="state.activeQuarter()"
          (ngModelChange)="state.selectQuarter($event)"
          class="px-3 py-2 border border-gray-300 rounded-lg text-sm bg-white text-gray-800
                 focus:ring-2 focus:ring-blue-500 focus:border-transparent"
        >
          <option [ngValue]="null">Full year</option>
          <option [ngValue]="1">Q1</option>
          <option [ngValue]="2">Q2</option>
          <option [ngValue]="3">Q3</option>
          <option [ngValue]="4">Q4</option>
        </select>
      </div>

      <div class="flex items-center gap-2 pb-2 text-xs text-gray-500">
        <i class="fas fa-layer-group text-gray-400"></i>
        <span>{{ state.scopeLabel() }}</span>
      </div>
    </div>

    <app-create-modal
      [show]="state.showCreateModal()"
      [config]="createModalConfig"
      [isSubmitting]="state.isCreating"
      (cancel)="state.closeCreateModal()"
      (submit)="state.onCreateSubmit($event)"
    >
    </app-create-modal>
  `,
})
export class GrantFundingHeaderComponent {
  state = inject(GrantFundingStateService);

  /**
   * Kept as one object and mutated when programs arrive. Replacing it on every
   * change detection would make the modal reset the form while the user types.
   */
  createModalConfig: CreateModalConfig = {
    title: 'New Grant Application',
    submitLabel: 'Create & Open',
    fields: [
      {
        key: 'program_id',
        label: 'Program',
        type: 'select',
        placeholder: 'Select the program',
        required: true,
        options: [],
      },
      {
        key: 'company_name',
        label: 'Company Name',
        type: 'text',
        placeholder: 'Enter company name',
        required: true,
      },
      {
        key: 'registration_number',
        label: 'Registration Number (optional)',
        type: 'text',
        placeholder: 'e.g. 2023/123456/07',
      },
    ],
  };

  constructor() {
    // The scope endpoint already returns every program, so the modal reuses it.
    effect(() => {
      const options = this.state.scopePrograms().map((program) => ({
        value: String(program.id),
        label: program.client_name ? `${program.client_name} — ${program.name}` : program.name,
      }));
      this.createModalConfig.fields[0].options = options;
    });
  }

  /** New applications default to the program currently in scope. */
  addApplication(): void {
    const activeProgramId = this.state.activeProgramId();
    this.createModalConfig.initialData = activeProgramId
      ? { program_id: String(activeProgramId) }
      : {};
    this.state.openCreateModal();
  }
}
