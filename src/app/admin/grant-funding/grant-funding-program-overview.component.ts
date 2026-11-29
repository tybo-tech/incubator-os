import { Component, inject } from '@angular/core';
import { CommonModule } from '@angular/common';
import { GrantFundingStateService } from './services/grant-funding-state.service';

/**
 * Outcome summary for the selected program cycle.
 *
 * Counts by stage are the status chips below; this strip answers the funding
 * question - of everything that entered this cycle, how many are still open,
 * how many succeeded and how many were declined.
 */
@Component({
  selector: 'app-grant-funding-program-overview',
  standalone: true,
  imports: [CommonModule],
  template: `
    <div class="mb-5">
      <div class="flex flex-wrap items-center justify-between gap-2 mb-2">
        <h3 class="text-sm font-semibold text-gray-700">Program overview</h3>
        <span class="text-xs text-gray-500">{{ state.scopeLabel() }}</span>
      </div>

      <div class="grid grid-cols-2 sm:grid-cols-5 gap-2">
        <div class="rounded-xl border border-gray-200 bg-white px-4 py-3">
          <p class="text-[10px] font-bold uppercase tracking-widest text-gray-400">Total</p>
          <p class="text-2xl font-semibold text-gray-900 tabular-nums">
            {{ state.scopedApplications().length }}
          </p>
          <p class="text-xs text-gray-500">applications</p>
        </div>

        <div class="rounded-xl border border-blue-200 bg-blue-50 px-4 py-3">
          <p class="text-[10px] font-bold uppercase tracking-widest text-blue-500">In progress</p>
          <p class="text-2xl font-semibold text-blue-700 tabular-nums">{{ state.openCount() }}</p>
          <p class="text-xs text-blue-600">not at a final stage</p>
        </div>

        <div class="rounded-xl border border-green-200 bg-green-50 px-4 py-3">
          <p class="text-[10px] font-bold uppercase tracking-widest text-green-600">Approved</p>
          <p class="text-2xl font-semibold text-green-700 tabular-nums">
            {{ state.outcomeCount('success') }}
          </p>
          <p class="text-xs text-green-600">success outcome</p>
        </div>

        <div class="rounded-xl border border-red-200 bg-red-50 px-4 py-3">
          <p class="text-[10px] font-bold uppercase tracking-widest text-red-500">Declined</p>
          <p class="text-2xl font-semibold text-red-700 tabular-nums">
            {{ state.outcomeCount('failure') }}
          </p>
          <p class="text-xs text-red-600">failure outcome</p>
        </div>

        <div class="rounded-xl border border-gray-200 bg-gray-50 px-4 py-3">
          <p class="text-[10px] font-bold uppercase tracking-widest text-gray-500">Closed other</p>
          <p class="text-2xl font-semibold text-gray-700 tabular-nums">
            {{ state.outcomeCount('neutral') }}
          </p>
          <p class="text-xs text-gray-500">neutral outcome</p>
        </div>
      </div>
    </div>
  `,
})
export class GrantFundingProgramOverviewComponent {
  state = inject(GrantFundingStateService);
}
