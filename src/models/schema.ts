// schema.ts

export interface INode<T = any> {
  id?: number;
  type: string;
  data: T;
  company_id?: number | null;
  /** Program cycle scope, resolved by the server on write. */
  program_id?: number | null;
  fiscal_calendar_id?: number | null;
  financial_year_id?: number | null;
  quarter?: number | null;
  period_date?: string | null;
  parent_id?: number | null;
  created_by?: number | null;
  updated_by?: number | null;
  created_at?: string;
  updated_at?: string;
}
