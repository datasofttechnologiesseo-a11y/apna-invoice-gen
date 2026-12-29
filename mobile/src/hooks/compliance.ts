import { useInfiniteQuery, useMutation, useQuery, useQueryClient } from '@tanstack/react-query';

import { AdvanceInput, advancesApi, BankAction, bankApi, BankStatus, einvoiceApi, ewayApi, Frequency, RefundInput, recurringApi, SpokenAs, spokenApi, TransportInput } from '@/api/compliance';
import type { PickedFile } from '@/api/purchases';

export function useReadSpoken() {
  return useMutation({ mutationFn: async (a: { text: string; guesses?: string[]; as?: SpokenAs }) => (await spokenApi.read(a.text, a.guesses, a.as)).data });
}

/** These touch payments, bills, returns and reports at once: whatever is on screen is asked for again. */
function useRefreshAll() {
  const qc = useQueryClient();
  return () => void qc.invalidateQueries();
}

/* ── E-way bill and e-invoice ── */

export function useEwayBill(id: number) {
  return useQuery({ queryKey: ['eway', id], queryFn: async () => (await ewayApi.show(id)).data });
}

export function useSaveEwayBill(id: number) {
  const refresh = useRefreshAll();
  return useMutation({
    mutationFn: (a: { type: 'transport'; input: TransportInput } | { type: 'number'; input: Parameters<typeof ewayApi.number>[1] }) => (a.type === 'transport' ? ewayApi.transport(id, a.input) : ewayApi.number(id, a.input)),
    onSuccess: refresh,
  });
}

export function useEInvoice(id: number) {
  return useQuery({ queryKey: ['einvoice', id], queryFn: async () => (await einvoiceApi.show(id)).data });
}

export function useSaveEInvoice(id: number) {
  const refresh = useRefreshAll();
  return useMutation({
    mutationFn: (a: { type: 'save'; input: Parameters<typeof einvoiceApi.save>[1] } | { type: 'file'; file: PickedFile } | { type: 'remove' }) =>
      a.type === 'save' ? einvoiceApi.save(id, a.input) : a.type === 'file' ? einvoiceApi.result(id, a.file) : einvoiceApi.remove(id),
    onSuccess: refresh,
  });
}

export function useEInvoiceMonth(month: string) {
  return useQuery({ queryKey: ['einvoice', 'month', month], queryFn: async () => (await einvoiceApi.month(month)).data });
}

export function useEInvoiceResults() {
  const refresh = useRefreshAll();
  return useMutation({ mutationFn: (a: { month: string; file: PickedFile }) => einvoiceApi.monthResult(a.month, a.file), onSuccess: refresh });
}

/* ── Advances ── */

export function useAdvances(customer?: number) {
  return useInfiniteQuery({
    queryKey: ['advances', 'list', customer ?? 0],
    queryFn: ({ pageParam }) => advancesApi.list(pageParam, customer),
    initialPageParam: 1,
    getNextPageParam: (last) => (last.meta.current_page < last.meta.last_page ? last.meta.current_page + 1 : undefined),
  });
}

export function useAdvance(id: number) {
  return useQuery({ queryKey: ['advances', id], queryFn: async () => (await advancesApi.show(id)).data, enabled: id > 0 });
}

export function useSaveAdvance() {
  const refresh = useRefreshAll();
  return useMutation({ mutationFn: (input: AdvanceInput) => advancesApi.create(input), onSuccess: refresh });
}

export function useAdvanceAction(id: number) {
  const qc = useQueryClient();
  return useMutation({
    mutationFn: async (a: { type: 'refund'; input: RefundInput } | { type: 'remove-refund'; refund: number } | { type: 'delete' }) => {
      if (a.type === 'refund') return (await advancesApi.refund(id, a.input)).message ?? '';
      if (a.type === 'remove-refund') return (await advancesApi.removeRefund(id, a.refund)).message ?? '';
      return (await advancesApi.remove(id)).message;
    },
    // A deleted advance is not asked for again.
    onSuccess: (_, a) => void qc.invalidateQueries(a.type === 'delete' ? { predicate: (q) => !(q.queryKey[0] === 'advances' && q.queryKey[1] === id) } : undefined),
  });
}

export function useOpenAdvances(invoice: number, enabled: boolean) {
  return useQuery({ queryKey: ['advances', 'open', invoice], queryFn: async () => (await advancesApi.openFor(invoice)).data, enabled, retry: false });
}

export function useSetAgainst(invoice: number) {
  const refresh = useRefreshAll();
  return useMutation({ mutationFn: (a: { advance: number; amount: number }) => advancesApi.setAgainst(invoice, a.advance, a.amount), onSuccess: refresh });
}

/* ── Recurring invoices ── */

export function useRecurring() {
  return useQuery({ queryKey: ['recurring'], queryFn: async () => (await recurringApi.list()).data });
}

export function useSaveRecurring(invoice: number) {
  const refresh = useRefreshAll();
  return useMutation({ mutationFn: (input: { frequency: Frequency; next_on: string; ends_on: string | null }) => recurringApi.save(invoice, input), onSuccess: refresh });
}

export function useRecurringAction() {
  const refresh = useRefreshAll();
  return useMutation({
    mutationFn: async (a: { type: 'toggle' | 'stop'; id: number }) => (a.type === 'toggle' ? ((await recurringApi.toggle(a.id)).message ?? '') : (await recurringApi.stop(a.id)).message),
    onSuccess: refresh,
  });
}

/* ── Bank ── */

export function useBankLines(status: BankStatus, account: string) {
  return useInfiniteQuery({
    queryKey: ['bank', status, account],
    queryFn: ({ pageParam }) => bankApi.lines({ page: pageParam, status, account }),
    initialPageParam: 1,
    getNextPageParam: (last) => (last.meta.current_page < last.meta.last_page ? last.meta.current_page + 1 : undefined),
  });
}

export function useBankUpload() {
  const refresh = useRefreshAll();
  return useMutation({ mutationFn: (a: { account: string; file: PickedFile; password?: string }) => bankApi.upload(a.account, a.file, a.password), onSuccess: refresh });
}

export function useBankAction() {
  const refresh = useRefreshAll();
  return useMutation({ mutationFn: (a: BankAction) => bankApi.act(a), onSuccess: refresh });
}
