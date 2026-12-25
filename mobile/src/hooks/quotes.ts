import { useRef } from 'react';

import { useMutation, useQueryClient } from '@tanstack/react-query';

import type { KeepInfo } from '@/api/client';
import { removeEntry } from '@/offline/outbox';
import { QuotationInput, quotesApi } from '@/api/quotes';
import { keys, saveThen } from '@/hooks/queries';

/** Create or edit a draft quotation; `send` also marks it sent (which gives it a number). */
export function useSaveQuotation() {
  const qc = useQueryClient();
  const savedId = useRef<number | undefined>(undefined);
  return useMutation({
    mutationFn: ({ id, input, send, keep }: { id?: number; input: QuotationInput; send: boolean; keep?: Partial<KeepInfo> }) => {
      const draft = id ?? savedId.current;
      return saveThen(
        async () => (draft ? await quotesApi.update(draft, input) : await quotesApi.create(input, { ...keep, then: send ? 'send' : undefined })).data,
        send ? async (qt) => (await quotesApi.send(qt.id)).data : null,
        (n) => {
          savedId.current = n;
          if (keep?.replaces) void removeEntry(keep.replaces);
        },
        'Saved as a draft, not marked sent yet.',
      );
    },
    onSettled: () => {
      qc.invalidateQueries({ queryKey: keys.quotations });
      qc.invalidateQueries({ queryKey: keys.quotation(savedId.current ?? 0) });
      qc.invalidateQueries({ queryKey: keys.dashboard });
      qc.invalidateQueries({ queryKey: ['plan'] });
    },
  });
}
