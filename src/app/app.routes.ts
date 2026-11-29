import { Routes } from '@angular/router';
import { authGuard } from './auth/auth.guard';
import { adminGuard, migrationAdminGuard } from './auth/admin.guard';
import { CompaniesComponent } from './components/companies/companies.component';
import { CompanyDetailComponent } from './components/companies/company-detail/company-detail.component';
import { DynamicCompanyDetailComponent } from './components/dynamic-company-detail/dynamic-company-detail.component';
import { AppShellComponent } from './components/app-shell/app-shell.component';
import { CompanyShellComponent } from './components/company-shell/company-shell.component';
import { CompanyOverviewComponent } from './components/company-shell/company-overview/company-overview.component';
import { TasksListComponent } from './components/tasks/tasks-list.component';
import { FinancialTabComponent } from './components/companies/company-detail/financial-tab/financial-tab.component';
import { FinancialShellComponent } from './components/company-shell/financial-shell/financial-shell.component';
// New Page Components
import { AssessmentComponent } from './components/company-shell/pages/assessment/assessment.component';
import { FundingTrackerShellComponent } from './components/company-shell/funding-tracker-shell/funding-tracker-shell.component';
import { SwotComponent } from './components/company-shell/pages/swot/swot.component';
import { GpsTargetsComponent } from './components/company-shell/pages/gps-targets/gps-targets.component';
import {
  MonthlyRevenueComponent,
  BankStatementsComponent,
  RevenueComponent,
  ProfitsComponent,
  CostStructureComponent,
  // BalanceSheetComponent, // Temporarily disabled for pie chart testing
  RatiosComponent,
  FundsReceivedComponent,
  EmployeeCountComponent
} from './components/company-shell/financial-shell/components';
import { ExecutiveReportComponent } from './components/companies/company-detail/executive-report/executive-report.component';
import { ActionPlanExportComponent } from './components/action-plan-export/action-plan-export.component';
import { groupingRoutes } from './admin/grouping/grouping.routes';
import { OverviewPageComponent } from './admin/overview/overview-page.component';
import { ClientsListComponent } from './admin/clients/clients-list.component';
import { GrantFundingShellComponent } from './admin/grant-funding/grant-funding-shell.component';
import { GrantFundingApplicationsComponent } from './admin/grant-funding/grant-funding-applications.component';
import { ApplicantShellComponent } from './admin/grant-funding/applicant-shell/applicant-shell.component';
import { ProgramsListComponent } from './admin/programs/programs-list.component';
import { CohortsListComponent } from './admin/cohorts/cohorts-list.component';
import { CompaniesListComponent } from './components/companies/companies-list.component';
import { IndustriesListComponent } from './admin/industries/industries-list.component';
import { UsersListComponent } from './admin/users/users-list.component';
import { ReportsOverviewComponent } from './admin/reports/reports-overview.component';
import { BalanceSheetComponent } from './components/company-shell/financial-shell/components/balance-sheet.component';
import { ImportComponent } from './components/import/import.component';
import { CostStructureDemoComponent } from './components/company-shell/financial-shell/components/cost-structure-demo.component';
import { QuarterlyCostSummaryComponent } from './components/company-shell/financial-shell/components/quarterly-cost-summary';
import { SwotTabComponent } from './components/companies/company-detail/swot-tab/swot-tab.component';
import { GpsTargetsTabComponent } from './components/companies/company-detail/gps-targets-tab/gps-targets-tab.component';
import { FormTemplatesListComponent } from './admin/form-templates/form-templates-list.component';
import { FormTemplateBuilderComponent } from './admin/form-templates/form-template-builder.component';
import { FormTemplateResponsesComponent } from './admin/form-templates/form-template-responses.component';
import { FormTemplateSettingsComponent } from './admin/form-templates/form-template-settings.component';
import { AssessmentTabComponent } from './components/companies/company-detail/assessment-tab/assessment-tab.component';
import { ComplianceShellComponent } from './components/compliance/compliance-shell.component';
import { CoachingGuideShellComponent } from './components/coaching-guide/coaching-guide-shell.component';
import { FinancialIndicatorsPageComponent } from './components/company-shell/financial-indicators/pages/financial-indicators-page.component';
import { DashboardRecentActivitiesComponent } from './dashboard/dashboard-recent-activities/dashboard-recent-activities.component';
import { ProjectsListComponent } from './admin/projects/projects-list.component';
import { ProjectDetailComponent } from './admin/projects/project-detail.component';

export const routes: Routes = [
  // ── Auth routes ───────────────────────────────────────────────────────────
  {
    path: 'login',
    loadComponent: () =>
      import('./auth/login/login.component').then(m => m.LoginComponent),
  },
  {
    path: 'set-password',
    loadComponent: () =>
      import('./auth/set-password/set-password.component').then(m => m.SetPasswordComponent),
  },

  // ── Public routes (no AppShell / no auth) ─────────────────────────────────
  {
    path: 'f/:id',
    loadComponent: () =>
      import('./public/public-form/public-form.component').then(
        m => m.PublicFormComponent
      ),
  },
  {
    path: 'financial/:token',
    loadComponent: () =>
      import('./public/public-financial-submission/public-financial-submission.component').then(
        m => m.PublicFinancialSubmissionComponent
      ),
  },

  // ── Authenticated shell ────────────────────────────────────────────────────
  {
    path: '',
    component: AppShellComponent,
    canActivate: [authGuard],
    canActivateChild: [authGuard],
    children: [
      {
        path: '',
        component: ReportsOverviewComponent,
      },
      {
        path: 'overview',
        component: ReportsOverviewComponent, // Placeholder for now
      },
      {
        path: 'companies',
        component: CompaniesComponent,
      },
      {
        path: 'companies/:id',
        component: CompanyDetailComponent,
      },
      {
        path: 'company/:id',
        component: CompanyShellComponent,
        children: [
          {
            path: '',
            redirectTo: 'overview',
            pathMatch: 'full'
          },
          {
            path: 'overview',
            component: CompanyOverviewComponent,
          },
          {
            path: 'assessment',
            component: AssessmentTabComponent,
          },
          {
            path: 'directors',
            loadComponent: () => import('./components/company-shell/pages/directors/directors-page.component').then(m => m.DirectorsPageComponent),
          },
          {
            path: 'funding-tracker',
            component: FundingTrackerShellComponent,
            children: [
              { path: '', redirectTo: 'process-tracker', pathMatch: 'full' },
              { path: 'process-tracker', loadComponent: () => import('./components/company-shell/pages/process-tracker/process-tracker-page.component').then(m => m.ProcessTrackerPageComponent) },
              { path: 'purchases', loadComponent: () => import('./components/company-shell/pages/purchases/purchase-page.component').then(m => m.PurchasePageComponent) },
              { path: 'seed-funding', loadComponent: () => import('./components/company-shell/pages/seed-funding/seed-funding-page.component').then(m => m.SeedFundingPageComponent) },
            ]
          },
          {
            path: 'swot-v2',
            loadComponent: () => import('./features/normalized/swot-hierarchy/swot-hierarchy.page').then(m => m.SwotHierarchyPage),
            canActivate: [authGuard],
          },
          {
            path: 'gps-targets-v2',
            loadComponent: () => import('./features/normalized/gps-hierarchy/gps-hierarchy.page').then(m => m.GpsHierarchyPage),
            canActivate: [authGuard],
          },
          {
            path: 'results',
            loadComponent: () => import('./features/normalized/results/results.page').then(m => m.ResultsPage),
            canActivate: [authGuard],
          },
          {
            path: 'calendar',
            loadComponent: () => import('./features/calendar/calendar-page.component').then(m => m.CalendarPageComponent),
            canActivate: [authGuard],
          },
          {
            path: 'sessions',
            loadComponent: () => import('./features/sessions/sessions-page.component').then(m => m.SessionsPageComponent),
            canActivate: [authGuard],
          },
          {
            path: 'swot',
            // component: SwotComponent,
            component: SwotTabComponent,
          },
          {
            path: 'gps-targets',
            // component: GpsTargetsComponent,
            component: GpsTargetsTabComponent,
          },
          {
            path: 'compliance',
            component: ComplianceShellComponent,
            children: [
              {
                path: '',
                redirectTo: 'annual-returns',
                pathMatch: 'full'
              },
              {
                path: 'annual-returns',
                loadComponent: () => import('./components/compliance/annual-returns.component').then(m => m.AnnualReturnsComponent),
              },
              {
                path: 'beneficial-ownership',
                loadComponent: () => import('./components/compliance/beneficial-ownership.component').then(m => m.BeneficialOwnershipComponent),
              },
              {
                path: 'tax-registrations',
                loadComponent: () => import('./components/compliance/tax-registrations.component').then(m => m.TaxRegistrationsComponent),
              },
              {
                path: 'bbbee-compliance',
                loadComponent: () => import('./components/compliance/bbbee-compliance.component').then(m => m.BBBEEComplianceComponent),
              },
              {
                path: 'other-statutory-tasks',
                loadComponent: () => import('./components/compliance/other-statutory-tasks.component').then(m => m.OtherStatutoryTasksComponent),
              },
              {
                path: 'log-book',
                loadComponent: () => import('./components/company-shell/mentorship-session/pages/mentorship-session-page.component').then(m => m.MentorshipSessionPageComponent),
              }
            ]
          },
          {
            path: 'coaching',
            component: CoachingGuideShellComponent,
            children: [
              {
                path: '',
                redirectTo: 'products-services',
                pathMatch: 'full'
              },
              {
                path: 'products-services',
                loadComponent: () => import('./components/coaching-guide/products-services.component').then(m => m.ProductsServicesComponent),
              },
              {
                path: 'marketing',
                loadComponent: () => import('./components/coaching-guide/marketing.component').then(m => m.MarketingComponent),
              },
              {
                path: 'sales',
                loadComponent: () => import('./components/coaching-guide/sales.component').then(m => m.SalesComponent),
              },
              {
                path: 'coaching-notes',
                loadComponent: () => import('./components/coaching-guide/coaching-notes.component').then(m => m.CoachingNotesComponent),
              }
            ]
          },
          {
            path: 'financials',
            component: FinancialShellComponent,
            children: [
              {
                path: '',
                redirectTo: 'revenue-capture',
                pathMatch: 'full'
              },
              {
                path: 'revenue-capture',
                loadComponent: () => import('./components/company-shell/financial-shell/components/company-revenue-capture.component').then(m => m.CompanyRevenueCaptureComponent),
              },
              {
                path: 'monthly-revenue',
                component: MonthlyRevenueComponent,
              },
              {
                path: 'cost-capture',
                component: CostStructureDemoComponent,
              },
              {
                path: 'bank-statements',
                component: BankStatementsComponent,
              },
              {
                path: 'revenue',
                component: RevenueComponent,
              },
              {
                path: 'profits',
                component: ProfitsComponent,
              },
              {
                path: 'cost-structure',
                component: QuarterlyCostSummaryComponent,
              },
              {
                path: 'balance-sheet',
                component: BalanceSheetComponent,
              },
              {
                path: 'ratios',
                component: RatiosComponent,
              },
              {
                path: 'funds-received',
                component: FundsReceivedComponent,
              },
              {
                path: 'employee-count',
                component: EmployeeCountComponent,
              },
              {
                path: 'statement',
                redirectTo: 'bank-statements',
                pathMatch: 'full'
              },
              {
                path: 'analytics',
                redirectTo: 'revenue',
                pathMatch: 'full'
              },
              {
                path: 'budgets',
                redirectTo: 'cost-structure',
                pathMatch: 'full'
              }
            ]
          },
          {
            path: 'financial-indicators',
            component: FinancialIndicatorsPageComponent,
          },
        ]
      },
      {
        path: 'legacy-company/:id',
        component: DynamicCompanyDetailComponent,
      },
      {
        path: 'companies/:id/executive-report',
        component: ExecutiveReportComponent,
      },
      {
        path: 'action-plan-export',
        component: ActionPlanExportComponent,
      },
      {
        path: 'tasks',
        component: TasksListComponent,
      },
      {
        path: 'calendar',
        loadComponent: () => import('./features/calendar/calendar-page.component').then(m => m.CalendarPageComponent),
        canActivate: [authGuard],
      },
      {
        path: 'visitors',
        loadComponent: () => import('./features/visitors/visitors-page.component').then(m => m.VisitorsPageComponent),
        canActivate: [authGuard],
      },
      {
        path: 'data',
        component: CompaniesComponent, // Placeholder for now
      },
      {
        path: 'analytics',
        component: ReportsOverviewComponent,
      },
      {
        path: 'team',
        component: CompaniesComponent, // Placeholder for now
      },

      {
        path: 'admin/system-tools/data-migration',
        loadComponent: () => import('./features/admin/data-migration/data-migration.page').then(m => m.DataMigrationPage),
        canActivate: [authGuard, migrationAdminGuard],
      },
      {
        path: 'admin/tools',
        loadComponent: () => import('./features/admin/tools/tools-dashboard.page').then(m => m.ToolsDashboardPage),
        canActivate: [authGuard, adminGuard],
      },
      {
        path: 'admin/settings',
        loadComponent: () => import('./admin/settings/settings-page.component').then(m => m.SettingsPageComponent),
        canActivate: [authGuard, adminGuard],
      },
      {
        path: 'admin/grouping',
        children: groupingRoutes,
      },
      {
        path: 'admin/clients',
        component: ClientsListComponent,
      },
      {
        path: 'admin/grant-funding',
        component: GrantFundingShellComponent,
        children: [
          {
            path: '',
            redirectTo: 'clients',
            pathMatch: 'full'
          },
          {
            path: 'clients',
            component: ClientsListComponent,
          },
          {
            path: 'applications',
            component: GrantFundingApplicationsComponent,
          },
          {
            path: 'reports',
            loadComponent: () => import('./admin/grant-funding/grant-funding-reports.component')
              .then(m => m.GrantFundingReportsComponent),
          },
          {
            path: 'process-tracker',
            loadComponent: () => import('./admin/grant-funding/pages/grant-process-tracker.component')
              .then(m => m.GrantProcessTrackerComponent),
          },
          {
            path: 'purchases',
            loadComponent: () => import('./admin/grant-funding/pages/grant-purchases.component')
              .then(m => m.GrantPurchasesComponent),
          },
          {
            path: 'seed-funding',
            loadComponent: () => import('./admin/grant-funding/pages/grant-seed-funding.component')
              .then(m => m.GrantSeedFundingComponent),
          }
        ]
      },
      {
        path: 'admin/grant-funding/applications/:id',
        component: ApplicantShellComponent,
        children: [
          {
            path: '',
            redirectTo: 'overview',
            pathMatch: 'full'
          },
          {
            path: 'overview',
            loadComponent: () => import('./admin/grant-funding/applicant-shell/pages/applicant-overview.component')
              .then(m => m.ApplicantOverviewComponent),
          },
          {
            path: 'compliance',
            loadComponent: () => import('./admin/grant-funding/applicant-shell/pages/applicant-compliance.component')
              .then(m => m.ApplicantComplianceComponent),
          },
          {
            path: 'bank-statements',
            loadComponent: () => import('./admin/grant-funding/applicant-shell/pages/applicant-bank-statements.component')
              .then(m => m.ApplicantBankStatementsComponent),
          }
        ]
      },
      {
        path: 'admin/clients/:clientId/programs',
        component: ProgramsListComponent,
      },
      {
        path: 'admin/form-templates',
        component: FormTemplatesListComponent,
      },
      {
        path: 'admin/form-templates/:id',
        component: FormTemplateBuilderComponent,
      },
      {
        path: 'admin/form-templates/:id/responses',
        component: FormTemplateResponsesComponent,
      },
      {
        path: 'admin/form-templates/:id/settings',
        component: FormTemplateSettingsComponent,
      },
      {
        path: 'admin/clients/:clientId/programs/:programId/cohorts',
        component: CohortsListComponent,
      },
      {
        path: 'industries',
        component: IndustriesListComponent,
      },
      {
        path: 'users',
        component: UsersListComponent,
      },
      {
        path: 'companies',
        component: CompaniesListComponent,
      },
      {
        path: 'dashboard/recent-activities',
        component: DashboardRecentActivitiesComponent,
      },
      {
        path: 'activity-log',
        loadComponent: () =>
          import('./admin/activity-log/activity-log-viewer.component').then(m => m.ActivityLogViewerComponent),
      },
      {
        path: 'import',
        component: ImportComponent,
      },
      {
        path: 'projects',
        component: ProjectsListComponent,
      },
      {
        path: 'projects/:id',
        component: ProjectDetailComponent,
      },
    ],
  },
];
