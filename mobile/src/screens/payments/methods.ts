import { cleanNumber } from '@/components/number-input';

/** Same methods as config/payment_methods.php on the web. */
export const METHODS = [
  { value: 'upi', label: 'UPI' },
  { value: 'cash', label: 'Cash' },
  { value: 'neft', label: 'NEFT' },
  { value: 'imps', label: 'IMPS' },
  { value: 'rtgs', label: 'RTGS' },
  { value: 'cheque', label: 'Cheque' },
  { value: 'card', label: 'Card' },
  { value: 'other', label: 'Other' },
];

/** Keeps only what can be an amount while it is typed. */
export const amountText = (t: string) => cleanNumber(t, 2);
