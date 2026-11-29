import { Injectable } from '@angular/core';
import { HttpClient } from '@angular/common/http';
import { Observable } from 'rxjs';
import { Constants } from './service';

export interface CompanyOverviewResponse {
  company: any;
  directors: DirectorSummary[];
  financialSummary?: FinancialSummary;
  ownership?: OwnershipSummary;
  /** The same projection the Profile tab uses, so the two never disagree. */
  profileCompleteness?: ProfileCompleteness;
  /**
   * Legacy SWOT/GPS rows that still live in the legacy workspace. A zero in
   * the normalized cards means "not migrated", not "no data", when this is > 0.
   */
  legacyStrategy?: { swot: number; gps: number; total: number };
}

/** One profile gap or satisfied component, with the section a "Fix" should focus. */
export interface ProfileCompletenessItem {
  code: string;
  message: string;
  action: 'identity' | 'positioning' | 'offerings';
  weight: number;
}

export interface ProfileCompleteness {
  score: number;
  band: 'complete' | 'strong' | 'partial' | 'thin';
  missing: ProfileCompletenessItem[];
  met: ProfileCompletenessItem[];
  weights: Record<string, number>;
}

export interface IndustryPath {
  id: number;
  name: string;
  /** Full ancestor path, e.g. "Food > Restaurant > Fast Food". */
  path: string;
  isActive: boolean;
}

export interface ProductService {
  id: number;
  companyId: number;
  kind: 'product' | 'service';
  name: string;
  description: string | null;
  /** null means the price was never captured - NOT zero. */
  unitPrice: number | null;
  priceBasis: 'unit' | 'hour' | 'day' | 'month' | 'project' | 'custom';
  priceNotes: string | null;
  currency: string;
  targetSegment: string | null;
  isActive: boolean;
  sortOrder: number;
  hasPrice: boolean;
}

export interface ProfileRevision {
  id: number;
  companyId: number;
  revisionNo: number;
  snapshot: any;
  changedFields: string[];
  source: 'profile_edit' | 'submission_apply' | 'migration';
  changedBy: number | null;
  createdAt: string;
}

export interface CompanyProfileResponse {
  company: any;
  industry: IndustryPath | null;
  offerings: ProductService[];
  completeness: ProfileCompleteness;
  latestRevision: ProfileRevision | null;
}

export interface ProductServiceRequest {
  product_service_id?: number;
  kind?: 'product' | 'service';
  name?: string;
  description?: string | null;
  unit_price?: number | null;
  price_basis?: 'unit' | 'hour' | 'day' | 'month' | 'project' | 'custom';
  price_notes?: string | null;
  currency?: string;
  target_segment?: string | null;
  sort_order?: number;
  /** Fields to set to NULL. */
  clear_fields?: string[];
}

export interface DirectorSummary {
  directorId: number;
  fullName: string;
  email: string | null;
  phone: string | null;
  role: string;
  gender: string | null;
  race: string | null;
  idNumber: string | null;
  dateOfBirth: string | null;
  age: number | null;
  /** True when idNumber parses as a valid 13-digit SA ID. */
  idValid: boolean;
  isBlack: boolean;
  isBlackWoman: boolean;
  isYouth: boolean;
}

export interface OwnershipSummary {
  blackOwnership: boolean;
  blackWomenOwnership: boolean;
  youthOwned: boolean;
  blackReason: string;
  blackWomenReason: string;
  youthReason: string;
  blackDirectorIds: number[];
  blackWomenDirectorIds: number[];
  youthDirectorIds: number[];
  unknownYouthDirectorIds: number[];
}

export interface DirectorsResponse {
  directors: DirectorSummary[];
  ownership: OwnershipSummary;
}

export interface FinancialSummary {
  totalRevenue: number;
  fyCount: number;
  latestFy: string | null;
  activeMonths: number;
  capturedMonths: number;
}

export interface CommandResult {
  success: boolean;
  message: string;
  data?: any;
  auditId?: string;
  warnings?: string[];
}

export interface RegisterDirectorRequest {
  full_name: string;
  email?: string;
  phone?: string;
  gender?: string;
  race?: string;
  id_number?: string;
}

export interface UpdateDirectorRequest {
  full_name: string;
  email?: string | null;
  phone?: string | null;
  gender?: string | null;
  race?: string | null;
  id_number?: string;
}

export interface UpdateProfileRequest {
  name?: string;
  registration_no?: string;
  trading_name?: string;
  contact_person?: string;
  contact_number?: string;
  email_address?: string;
  city?: string;
  suburb?: string;
  address?: string;
  business_location?: string;
  service_offering?: string;
  bbbee_level?: string;
  industry_id?: number;
  has_valid_bbbbee?: boolean;
  has_tax_clearance?: boolean;
  is_sars_registered?: boolean;
  has_cipc_registration?: boolean;
  cipc_status?: string;
  /** Long description (TEXT). Max 5000 characters. */
  description?: string;
  buyer_type?: 'b2b' | 'b2c' | 'both' | 'unknown';
  target_market?: string;
  website?: string;
  founded_year?: number;
  /**
   * Fields to CLEAR (set to NULL). An absent field is left untouched, so
   * clearing needs to be explicit.
   */
  clear_fields?: string[];
}

@Injectable({ providedIn: 'root' })
export class CompanyCapabilityService {
  private baseUrl = `${Constants.ApiBase}/api/company`;

  constructor(private http: HttpClient) {}

  getOverview(companyId: number): Observable<CompanyOverviewResponse> {
    return this.http.get<CompanyOverviewResponse>(
      `${this.baseUrl}/queries/get-overview.php?id=${companyId}`,
      { withCredentials: true }
    );
  }

  updateProfile(companyId: number, data: UpdateProfileRequest): Observable<CommandResult> {
    return this.http.post<CommandResult>(
      `${this.baseUrl}/commands/update-profile.php?id=${companyId}`, data,
      { withCredentials: true }
    );
  }

  getProfile(companyId: number): Observable<CompanyProfileResponse> {
    return this.http.get<CompanyProfileResponse>(
      `${this.baseUrl}/queries/get-profile.php?id=${companyId}`,
      { withCredentials: true }
    );
  }

  getDirectors(companyId: number): Observable<DirectorsResponse> {
    return this.http.get<DirectorsResponse>(
      `${this.baseUrl}/queries/get-directors.php?id=${companyId}`,
      { withCredentials: true }
    );
  }

  updateDirector(companyId: number, directorId: number, data: UpdateDirectorRequest): Observable<CommandResult> {
    return this.http.post<CommandResult>(
      `${this.baseUrl}/commands/update-director.php?id=${companyId}`,
      { directorId, ...data },
      { withCredentials: true }
    );
  }

  registerDirector(companyId: number, data: RegisterDirectorRequest): Observable<CommandResult> {
    return this.http.post<CommandResult>(
      `${this.baseUrl}/commands/register-director.php?id=${companyId}`, data,
      { withCredentials: true }
    );
  }

  deactivateDirector(companyId: number, directorId: number): Observable<CommandResult> {
    return this.http.post<CommandResult>(
      `${this.baseUrl}/commands/deactivate-director.php?id=${companyId}`,
      { directorId },
      { withCredentials: true }
    );
  }

  createProductService(companyId: number, data: ProductServiceRequest): Observable<CommandResult> {
    return this.http.post<CommandResult>(
      `${this.baseUrl}/commands/create-product-service.php?id=${companyId}`, data,
      { withCredentials: true }
    );
  }

  updateProductService(companyId: number, data: ProductServiceRequest): Observable<CommandResult> {
    return this.http.post<CommandResult>(
      `${this.baseUrl}/commands/update-product-service.php?id=${companyId}`, data,
      { withCredentials: true }
    );
  }

  deactivateProductService(companyId: number, productServiceId: number): Observable<CommandResult> {
    return this.http.post<CommandResult>(
      `${this.baseUrl}/commands/deactivate-product-service.php?id=${companyId}`,
      { product_service_id: productServiceId },
      { withCredentials: true }
    );
  }

  reorderProductServices(companyId: number, orderedIds: number[]): Observable<CommandResult> {
    return this.http.post<CommandResult>(
      `${this.baseUrl}/commands/reorder-product-services.php?id=${companyId}`,
      { ordered_ids: orderedIds },
      { withCredentials: true }
    );
  }
}