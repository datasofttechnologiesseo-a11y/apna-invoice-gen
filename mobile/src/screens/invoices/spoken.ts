import type { SpokenReading } from '@/api/compliance';
import type { Customer, LineItem } from '@/api/types';
import type { HeardParty } from '@/components/party-picker';

/** A spoken bill as the invoice form starts with it. */
export type SpokenDraft = { heard: string; notes: string[]; customer: Customer | null; party: HeardParty | null; items: LineItem[] };

/** Handed from the speaking screen to the form it opens; too much for the address. */
const kept = new Map<string, SpokenDraft>();

export function keepSpoken(r: SpokenReading): string {
  const key = String(Date.now());
  kept.clear();
  kept.set(key, {
    heard: r.heard,
    // The form's own customer box says who was heard.
    notes: r.notes.filter((n) => !n.startsWith('No customer name was heard')),
    customer: r.customer.record,
    party: !r.customer.record && r.customer.name ? { name: r.customer.name, suggested: r.customer.suggested } : null,
    items: r.lines.map((l) => ({
      product_id: l.product_id,
      description: l.description,
      hsn_sac: l.hsn_sac,
      quantity: Number(l.quantity),
      unit: l.unit ?? 'NOS',
      rate: Number(l.rate),
      discount: 0,
      gst_rate: Number(l.gst_rate),
      ...(l.product_id ? { tax_category: l.tax_category, cess_rate: l.cess_rate, cess_per_unit: l.cess_per_unit } : {}),
    })),
  });
  return key;
}

export const spokenBill = (key?: string) => (key ? kept.get(key) : undefined);
