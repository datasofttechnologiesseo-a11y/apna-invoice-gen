import type { PlanStatus } from '@/api/workspace';

import { date } from './format';

export type PlanLines = { badge: string; title: string; detail: string; stop?: boolean };

/**
 * How the subscription stands, in words. Null when there is nothing to say.
 * No price, link or way to pay: Google Play allows that only through its own
 * billing, so a subscription is bought on the website.
 */
export function planLines(p?: PlanStatus): PlanLines | null {
  switch (p?.state) {
    case 'lifetime':
      return { badge: 'Active', title: 'Lifetime access', detail: 'You earned this by referring a friend.' };
    case 'paid':
      return {
        badge: p.ending_soon ? 'Ends soon' : 'Active',
        title: p.ends_on ? `Active until ${date(p.ends_on)}` : 'Active',
        detail: 'Make as many invoices and quotations as you need.',
      };
    case 'checking':
      return { badge: 'Being checked', title: 'Payment being checked', detail: 'You can issue invoices and make quotations meanwhile. You get an email when it is confirmed.' };
    case 'notice':
      return {
        badge: 'Full access',
        title: p.notice_until ? `Full access until ${date(p.notice_until)}` : 'Full access',
        detail: 'Make as many invoices and quotations as you need. After that a subscription is needed for new ones.',
      };
    case 'included':
      return { badge: 'Included', title: `${p.left} of ${p.included} invoices and ${p.quotes_left} of ${p.quotes_included} quotations left`, detail: 'These come with your account. A subscription is needed for more.' };
    case 'needed':
      return {
        badge: p.ends_on ? 'Ended' : 'Needed',
        title: p.ends_on ? `Your subscription ended on ${date(p.ends_on)}` : 'Subscription needed for new invoices',
        detail: (p.early && p.notice_until && !p.ends_on ? `Your early access ended on ${date(p.notice_until)}. ` : '') + 'Drafts, old invoices, payments and reports stay open.',
        stop: true,
      };
    default:
      return null;
  }
}
