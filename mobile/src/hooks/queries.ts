/**
 * Server state lives here, one hook per read. Screens import these — never `fetch`.
 * Mutations invalidate the keys they affect so every screen stays in step.
 */
import { useEffect, useRef } from 'react';

import { useInfiniteQuery, useMutation, useQuery, useQueryClient, type UseQueryResult } from '@tanstack/react-query';

import { ApiError, KeepInfo } from '@/api/client';
import { removeEntry } from '@/offline/outbox';
import {
  customersApi,
  dashboardApi,
  InvoiceFilter,
  invoicesApi,
  InvoiceInput,
  lookupApi,
  productsApi,
  quotationsApi,
} from '@/api/endpoints';
import type { Paginated } from '@/api/types';

export const keys = {
  dashboard: ['dashboard'] as const,
  invoices: ['invoices'] as const,
  invoice: (id: number) => ['invoice', id] as const,
  quotations: ['quotations'] as const,
  quotation: (id: number) => ['quotation', id] as const,
  customers: ['customers'] as const,
  ledger: (id: number) => ['ledger', id] as const,
  products: ['products'] as const,
  states: ['states'] as const,
};

const nextPage = <T,>(last: Paginated<T>) =>
  last.meta.current_page < last.meta.last_page ? last.meta.current_page + 1 : undefined;

export function useDashboard() {
  return useQuery({ queryKey: keys.dashboard, queryFn: async () => (await dashboardApi.get()).data });
}

export function useInvoices(status: InvoiceFilter, search: string) {
  return useInfiniteQuery({
    queryKey: [...keys.invoices, status, search],
    queryFn: ({ pageParam }) => invoicesApi.list({ page: pageParam, status, search }),
    initialPageParam: 1,
    getNextPageParam: nextPage,
  });
}

export function useInvoice(id: number) {
  return useQuery({ queryKey: keys.invoice(id), queryFn: async () => (await invoicesApi.show(id)).data, enabled: id > 0 });
}

/** For an edit form: always asks the server first, so an older copy is never saved over a newer one. */
export function useFreshInvoice(id: number) {
  return useQuery({ queryKey: keys.invoice(id), queryFn: async () => (await invoicesApi.show(id)).data, enabled: id > 0, refetchOnMount: 'always' });
}

/**
 * For any other edit form: `isLoading` stays true until the server has been
 * asked again, so a copy kept on the phone is never saved over a newer one.
 * If the server cannot be reached the kept copy is used.
 */
export function useFresh<T>(q: UseQueryResult<T>) {
  const { data, error, refetch, isFetching, isRefetching, isFetchedAfterMount } = q;
  useEffect(() => {
    void refetch({ cancelRefetch: false });
  }, [refetch]);
  return { data, error, refetch, isFetching, isRefetching, isLoading: !isFetchedAfterMount };
}

export function useQuotations(status: string, search: string) {
  return useInfiniteQuery({
    queryKey: [...keys.quotations, status, search],
    queryFn: ({ pageParam }) => quotationsApi.list({ page: pageParam, status, search }),
    initialPageParam: 1,
    getNextPageParam: nextPage,
  });
}

export function useQuotation(id: number) {
  return useQuery({ queryKey: keys.quotation(id), queryFn: async () => (await quotationsApi.show(id)).data });
}

export function useCustomers(search: string) {
  return useInfiniteQuery({
    queryKey: [...keys.customers, search],
    queryFn: ({ pageParam }) => customersApi.list({ page: pageParam, search }),
    initialPageParam: 1,
    getNextPageParam: nextPage,
  });
}

export function useLedger(id: number) {
  return useQuery({ queryKey: keys.ledger(id), queryFn: () => customersApi.ledger(id), enabled: id > 0 });
}

export function useProductSearch(q: string) {
  return useQuery({ queryKey: [...keys.products, 'search', q], queryFn: () => productsApi.search(q), staleTime: 60_000 });
}

export function useStates() {
  return useQuery({ queryKey: keys.states, queryFn: async () => (await lookupApi.states()).data, staleTime: Infinity });
}

/**
 * Save, then issue (or mark sent). If the second step is refused the document
 * is already saved: say so, and use the same one on the next try instead of
 * leaving a second draft behind.
 */
export async function saveThen<T extends { id: number }>(save: () => Promise<T>, next: ((saved: T) => Promise<T>) | null, remember: (id: number) => void, savedAs: string): Promise<T> {
  const saved = await save();
  remember(saved.id);
  if (!next) return saved;
  try {
    return await next(saved);
  } catch (e) {
    if (e instanceof ApiError) throw new ApiError(e.status, `${savedAs} ${e.message}`, e.fieldErrors);
    throw e;
  }
}

/** After anything that changes money, refresh every view that shows money. */
function useInvalidateMoney() {
  const qc = useQueryClient();
  return (invoiceId?: number) => {
    qc.invalidateQueries({ queryKey: keys.dashboard });
    qc.invalidateQueries({ queryKey: keys.invoices });
    qc.invalidateQueries({ queryKey: keys.customers });
    qc.invalidateQueries({ queryKey: ['ledger'] });
    qc.invalidateQueries({ queryKey: ['plan'] });
    if (invoiceId) qc.invalidateQueries({ queryKey: keys.invoice(invoiceId) });
  };
}

export function useSaveInvoice() {
  const refresh = useInvalidateMoney();
  const savedId = useRef<number | undefined>(undefined);
  return useMutation({
    mutationFn: ({ id, input, issue, keep }: { id?: number; input: InvoiceInput; issue: boolean; keep?: Partial<KeepInfo> }) => {
      const draft = id ?? savedId.current;
      return saveThen(
        async () => (draft ? await invoicesApi.update(draft, input) : await invoicesApi.create(input, { ...keep, then: issue ? 'finalize' : undefined })).data,
        issue ? async (inv) => (await invoicesApi.finalize(inv.id)).data : null,
        (n) => {
          savedId.current = n;
          // The corrected entry is on the server now, issued or not.
          if (keep?.replaces) void removeEntry(keep.replaces);
        },
        'Saved as a draft, not issued yet.',
      );
    },
    onSettled: () => refresh(savedId.current),
  });
}

export function useInvoiceAction(id: number) {
  const refresh = useInvalidateMoney();
  return useMutation({
    mutationFn: async (a: { type: 'finalize' } | { type: 'cancel'; reason: string } | { type: 'delete' }) => {
      if (a.type === 'finalize') return invoicesApi.finalize(id);
      if (a.type === 'cancel') return invoicesApi.cancel(id, a.reason);
      return invoicesApi.remove(id);
    },
    onSuccess: () => refresh(id),
  });
}

export function useRecordPayment(id: number, party?: string) {
  const refresh = useInvalidateMoney();
  return useMutation({
    mutationFn: (input: { amount: number; method: string; received_at: string; reference_number?: string; confirm_duplicate?: boolean }) =>
      invoicesApi.recordPayment(id, input, party),
    onSuccess: () => refresh(id),
  });
}

export function useQuotationAction(id: number) {
  const qc = useQueryClient();
  const refresh = useInvalidateMoney();
  return useMutation({
    mutationFn: (a: { type: 'send' | 'accept' | 'convert' } | { type: 'decline'; reason: string }) =>
      quotationsApi.action(id, a.type, a.type === 'decline' ? { decline_reason: a.reason } : {}),
    onSuccess: () => {
      qc.invalidateQueries({ queryKey: keys.quotations });
      qc.invalidateQueries({ queryKey: keys.quotation(id) });
      refresh();
    },
  });
}

export function useCreateCustomer() {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: ({ state, ...input }: Parameters<typeof customersApi.create>[0]) => customersApi.create(input as Parameters<typeof customersApi.create>[0], state),
    onSuccess: () => qc.invalidateQueries({ queryKey: keys.customers }),
  });
}
