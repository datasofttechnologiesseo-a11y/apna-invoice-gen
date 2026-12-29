/** Speaking a bill, e-way bills, e-invoices, advances, recurring invoices and bank matching. */
import { del, get, post, qs, upload } from './client';
import type { PickedFile } from './purchases';
import type { Customer, LineItem, Paginated } from './types';

/* ── Speak the bill ── */

export type SpokenAs = { amount?: 'each' | 'total'; gst?: 'included' | 'extra' };
export type SpokenReading = {
  heard: string;
  ok: boolean;
  customer: { id: number | null; name: string | null; is_new: boolean; record: Customer | null; suggested: Customer[] };
  lines: { product_id: number | null; description: string; hsn_sac: string | null; unit: string | null; quantity: number; rate: number; gst_rate: number; tax_category: LineItem['tax_category']; cess_rate: number; cess_per_unit: number }[];
  gst: { rate: number | null; said: boolean; included: boolean };
  amount: { said: number | null; is: 'each' | 'total' | null; can_switch: boolean; can_switch_gst: boolean };
  notes: string[];
  summary: { customer: string | null; customer_is_new: boolean; lines: string[]; gst: string | null; missing: string[]; complete: boolean };
};

export const spokenApi = {
  read: (text: string, alternatives: string[] = [], as: SpokenAs = {}) => post<{ data: SpokenReading }>('/invoices/spoken', { text, ...(alternatives.length ? { alternatives } : {}), ...as }),
};

/* ── E-way bill ── */

type Place = { name: string | null; place: string };
export type EwayBill = {
  writable: boolean;
  locked: string | null;
  ready: boolean;
  errors: string[];
  transport_errors: string[];
  warnings: string[];
  modes: string[];
  transport_mode: string;
  transport_distance_km: number | null;
  vehicle_number: string | null;
  transporter_name: string | null;
  transporter_id: string | null;
  transport_doc_number: string | null;
  transport_doc_date: string | null;
  from: Place;
  to: Place;
  eway_bill_number: string | null;
  eway_bill_date: string | null;
  eway_bill_valid_until: string | null;
  file_name: string;
};
export type TransportInput = Pick<EwayBill, 'transport_mode' | 'transport_distance_km' | 'vehicle_number' | 'transporter_name' | 'transporter_id' | 'transport_doc_number' | 'transport_doc_date'>;
type Answer<T> = { data: T; message?: string };

export const ewayApi = {
  show: (id: number) => get<Answer<EwayBill>>(`/invoices/${id}/eway-bill`),
  transport: (id: number, input: TransportInput) => post<Answer<EwayBill>>(`/invoices/${id}/eway-bill/transport`, input),
  number: (id: number, input: { eway_bill_number: string; eway_bill_date: string | null; eway_bill_valid_until: string | null }) => post<Answer<EwayBill>>(`/invoices/${id}/eway-bill`, input),
  filePath: (id: number) => `/invoices/${id}/eway-bill/json`,
};

/* ── E-invoice ── */

export type EInvoice = {
  writable: boolean;
  locked: string | null;
  can_remove: boolean;
  ready: boolean;
  errors: string[];
  warnings: string[];
  supply: string | null;
  irn: string | null;
  irn_ack_number: string | null;
  irn_ack_date: string | null;
  has_signed_qr: boolean;
  file_name: string;
};
export type EInvoiceMonth = {
  month: string;
  label: string;
  pending: number;
  blocked: number;
  done: number;
  file_name: string;
  rows: { id: number; number: string; date: string; customer: string | null; total: number; irn: string | null; errors: string[] }[];
};

export const einvoiceApi = {
  show: (id: number) => get<Answer<EInvoice>>(`/invoices/${id}/e-invoice`),
  save: (id: number, input: { irn?: string; irn_ack_number?: string; irn_signed_qr?: string }) => post<Answer<EInvoice>>(`/invoices/${id}/e-invoice`, input),
  result: (id: number, file: PickedFile) => upload<Answer<EInvoice>>(`/invoices/${id}/e-invoice`, 'result_file', file),
  remove: (id: number) => del<Answer<EInvoice>>(`/invoices/${id}/e-invoice`),
  filePath: (id: number) => `/invoices/${id}/e-invoice/json`,
  month: (month: string) => get<Answer<EInvoiceMonth>>(`/finance/e-invoices${qs({ month })}`),
  monthFilePath: (month: string) => `/finance/e-invoices/json${qs({ month })}`,
  monthResult: (month: string, file: PickedFile) => upload<{ saved: number; message: string }>('/finance/e-invoices/import', 'result_file', file, { month }),
};

/* ── Advances ── */

export type AdvanceRow = {
  id: number;
  voucher_number: string;
  received_on: string;
  customer_id: number;
  customer: string | null;
  supply_kind: 'services' | 'goods';
  kind_label: string;
  method_label: string;
  amount: number;
  tax: number;
  adjusted: number;
  refunded: number;
  remaining: number;
};
export type Advance = AdvanceRow & {
  reference_number: string | null;
  description: string | null;
  notes: string | null;
  gst_rate: number;
  taxable_value: number;
  igst: number;
  cgst: number;
  sgst: number;
  state_tax_label: string;
  place_of_supply: string | null;
  can_refund: boolean;
  can_delete: boolean;
  can_remove_refund: boolean;
  adjustments: { id: number; invoice_id: number; number: string | null; adjusted_on: string; amount: number }[];
  refunds: { id: number; voucher_number: string; refunded_on: string; amount: number; reason: string | null }[];
};
export type AdvanceInput = {
  customer_id: number;
  received_on: string;
  amount: number;
  method: string;
  reference_number?: string;
  supply_kind: 'services' | 'goods';
  gst_rate?: number;
  place_of_supply_state_id?: number;
  description?: string;
  notes?: string;
};
export type RefundInput = { refunded_on: string; amount: number; method: string; reference_number?: string; reason?: string };

export const advancesApi = {
  list: (page: number, customer?: number) => get<Paginated<AdvanceRow> & { open_total: number }>(`/advances${qs({ page, customer })}`),
  show: (id: number) => get<Answer<Advance>>(`/advances/${id}`),
  create: (input: AdvanceInput) => post<Answer<Advance>>('/advances', input),
  remove: (id: number) => del<{ message: string }>(`/advances/${id}`),
  refund: (id: number, input: RefundInput) => post<Answer<Advance>>(`/advances/${id}/refunds`, input),
  removeRefund: (id: number, refund: number) => del<Answer<Advance>>(`/advances/${id}/refunds/${refund}`),
  pdfPath: (id: number) => `/advances/${id}/pdf`,
  refundPdfPath: (id: number, refund: number) => `/advances/${id}/refunds/${refund}/pdf`,
  openFor: (invoice: number) => get<{ data: AdvanceRow[] }>(`/invoices/${invoice}/advances`),
  setAgainst: (invoice: number, advance: number, amount: number) => post<{ message: string }>(`/invoices/${invoice}/adjust-advance`, { customer_advance_id: advance, amount }),
};

/* ── Recurring invoices ── */

export type Frequency = 'weekly' | 'monthly' | 'quarterly' | 'yearly';
export type Recurring = {
  id: number;
  invoice_id: number;
  number: string | null;
  customer: string | null;
  total: number;
  frequency: Frequency;
  frequency_label: string;
  next_on: string;
  ends_on: string | null;
  last_run_on: string | null;
  runs: number;
  active: boolean;
  finished: boolean;
};

export const recurringApi = {
  list: () => get<{ data: Recurring[] }>('/recurring-invoices'),
  save: (invoice: number, input: { frequency: Frequency; next_on: string; ends_on: string | null }) => post<Answer<Recurring>>(`/invoices/${invoice}/recurring`, input),
  toggle: (id: number) => post<Answer<Recurring>>(`/recurring-invoices/${id}/toggle`),
  stop: (id: number) => del<{ message: string }>(`/recurring-invoices/${id}`),
};

/* ── Bank matching ── */

export type BankStatus = 'unmatched' | 'matched' | 'ignored' | 'all';
export type BankEntry = { kind: string; party: string | null; document: string | null; date: string | null; amount: number; ref: string | null };
export type BankLine = {
  id: number;
  date: string;
  description: string | null;
  reference: string | null;
  money_in: boolean;
  amount: number;
  status: Exclude<BankStatus, 'all'>;
  matched: BankEntry | null;
  suggestions: (BankEntry & { key: string })[];
  open_bills: { key: string; number: string; party: string; date: string; balance: number; tds: number | null }[];
  already_entered: string | null;
};
export type BankPage = Paginated<BankLine> & {
  counts: Record<Exclude<BankStatus, 'all'>, number>;
  totals: { unmatched_in: number; unmatched_out: number; matched_in: number; matched_out: number };
  any_sure: boolean;
  accounts: string[];
  statements: { id: number; account_name: string; period_from: string | null; period_to: string | null; lines_count: number }[];
  categories: { value: string; label: string }[];
};
export type BankAction =
  | { type: 'match'; line: number; candidate: string }
  | { type: 'expense'; line: number; category: string; description: string; vendor_name?: string }
  | { type: 'unmatch' | 'ignore'; line: number }
  | { type: 'auto' }
  | { type: 'settle' }
  | { type: 'remove'; statement: number };

export const bankApi = {
  lines: (p: { page: number; status: BankStatus; account?: string }) => get<BankPage>(`/bank${qs(p)}`),
  upload: (account: string, file: PickedFile, password = '') => upload<{ message: string; account: string; left: number }>('/bank', 'file', file, password ? { account_name: account, statement_password: password } : { account_name: account }),
  act: (a: BankAction): Promise<{ message: string }> => {
    switch (a.type) {
      case 'match':
        return post(`/bank/lines/${a.line}/match`, { candidate: a.candidate });
      case 'expense':
        return post(`/bank/lines/${a.line}/match`, { candidate: 'new-expense', category: a.category, description: a.description, vendor_name: a.vendor_name });
      case 'auto':
        return post('/bank/auto-match');
      case 'settle':
        return post('/bank/settle');
      case 'remove':
        return del(`/bank/statements/${a.statement}`);
      default:
        return post(`/bank/lines/${a.line}/${a.type}`);
    }
  },
};
