/**
 * Every API call the app makes, grouped by module (mirrors routes/api.php).
 * Screens never call fetch directly — they use the hooks in src/hooks/queries.ts.
 */
import { addSavedCustomer, savedCustomers, savedItems } from '@/offline/saved-pages';

import { ApiError, del, get, KeepInfo, post, put, qs } from './client';
import type {
  AuthResponse,
  Customer,
  Dashboard,
  Invoice,
  InvoiceListItem,
  Ledger,
  LineItem,
  Me,
  Paginated,
  Payment,
  Product,
  Quotation,
  QuotationListItem,
  State,
} from './types';

const DEVICE = 'Apna Invoice app';

/** Without internet: the customers and items kept on the phone, if there are any. */
const whenOffline = <T,>(asked: Promise<T>, kept: () => T | null): Promise<T> =>
  asked.catch((e) => {
    const have = e instanceof ApiError && e.status === 0 ? kept() : null;
    if (have) return have;
    throw e;
  });

export const authApi = {
  login: (email: string, password: string) =>
    post<AuthResponse>('/auth/login', { email, password, device_name: DEVICE }),
  register: (input: { name: string; email: string; phone: string; password: string; password_confirmation: string; referral_code?: string; terms_accepted: true }) =>
    post<AuthResponse>('/auth/register', { ...input, device_name: DEVICE }),
  me: () => get<Me>('/me'),
  logout: () => post<unknown>('/auth/logout'),
  deleteAccount: (password: string) => del<{ message: string; mode: string }>('/profile', { password }),
};

export const lookupApi = {
  states: () => get<{ data: State[] }>('/states'),
};

export const dashboardApi = {
  get: () => get<{ data: Dashboard }>('/dashboard'),
};

export type InvoiceFilter = 'all' | 'outstanding' | 'draft' | 'paid' | 'partially_paid' | 'cancelled';

export type InvoiceInput = {
  customer_id: number;
  invoice_date: string;
  /** Left out: the customer's payment terms (new), or as the draft has it (edit). */
  due_date?: string | null;
  items: LineItem[];
  notes?: string | null;
  terms?: string | null;
  transporter_name?: string | null;
  vehicle_number?: string | null;
  eway_bill_number?: string | null;
  reverse_charge?: boolean;
};

export const invoicesApi = {
  list: (p: { page?: number; status?: InvoiceFilter; search?: string }) =>
    get<Paginated<InvoiceListItem>>(
      `/invoices${qs({ page: p.page, per_page: 20, status: p.status === 'all' ? undefined : p.status, search: p.search })}`,
    ),
  show: (id: number) => get<{ data: Invoice }>(`/invoices/${id}`),
  create: (input: InvoiceInput, keep?: Partial<KeepInfo>) => post<{ data: Invoice }>('/invoices', input, { label: 'Invoice', ...keep }),
  update: (id: number, input: InvoiceInput) => put<{ data: Invoice }>(`/invoices/${id}`, input),
  finalize: (id: number) => post<{ data: Invoice }>(`/invoices/${id}/finalize`),
  cancel: (id: number, reason: string) => post<{ data: Invoice }>(`/invoices/${id}/cancel`, { cancellation_reason: reason }),
  remove: (id: number) => del<unknown>(`/invoices/${id}`),
  shareLink: (id: number) => get<{ url: string; whatsapp_link?: string }>(`/invoices/${id}/share-link`),
  remind: (id: number, channel: 'whatsapp' | 'email' | 'sms') => post<{ message?: string; whatsapp_link?: string }>(`/invoices/${id}/remind`, { channel }),
  recordPayment: (id: number, input: { amount: number; method: string; received_at: string; reference_number?: string; confirm_duplicate?: boolean }, party?: string) =>
    post<{ data: Payment }>(`/invoices/${id}/payments`, input, { label: 'Payment received', party, amount: input.amount }),
  /** A draft is only given out as a preview. */
  pdfPath: (id: number, preview = false) => `/invoices/${id}/pdf${preview ? '?preview=1' : ''}`,
};

export const quotationsApi = {
  list: (p: { page?: number; status?: string; search?: string }) =>
    get<Paginated<QuotationListItem>>(`/quotations${qs({ page: p.page, per_page: 20, status: p.status === 'all' ? undefined : p.status, search: p.search })}`),
  show: (id: number) => get<{ data: Quotation }>(`/quotations/${id}`),
  action: (id: number, action: 'send' | 'accept' | 'decline' | 'convert', body: object = {}) =>
    post<{ data: any }>(`/quotations/${id}/${action}`, body),
  remove: (id: number) => del<unknown>(`/quotations/${id}`),
};

export const customersApi = {
  list: (p: { page?: number; search?: string }) =>
    whenOffline(get<Paginated<Customer>>(`/customers${qs({ page: p.page, per_page: 30, search: p.search })}`), () => savedCustomers(p.search)),
  /** From a bill being made: without internet it goes on with the customer under a stand-in id. */
  create: (input: Partial<Customer> & { name: string; state_id: number }, state: Customer['state'] = null) =>
    post<{ data: Customer }>('/customers', input, {
      label: 'New customer',
      party: input.name,
      stub: (id) => {
        const data = { address_line1: null, address_line2: null, city: null, postal_code: null, country: 'India', phone: null, email: null, gstin: null, ...input, id, state, has_gstin: !!input.gstin } as Customer;
        addSavedCustomer(data);
        return { data };
      },
    }),
  ledger: (id: number) => get<Ledger>(`/customers/${id}/ledger`),
};

export const productsApi = {
  list: (p: { page?: number; search?: string }) => get<Paginated<Product>>(`/products${qs({ page: p.page, per_page: 30, search: p.search })}`),
  /** Returns a bare array; numbers arrive as strings ("1500.00"). */
  search: (q: string) =>
    whenOffline(get<{ id: number; name: string; hsn_sac: string | null; unit: string; rate: string; gst_rate: string; stock: number | null; tax_category?: LineItem['tax_category']; cess_rate?: number; cess_per_unit?: number }[]>(
      `/products/search${qs({ q })}`,
    ), () => savedItems(q)),
};
