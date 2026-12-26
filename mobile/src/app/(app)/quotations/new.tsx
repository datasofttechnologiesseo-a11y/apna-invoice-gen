import { Href, router, useLocalSearchParams } from 'expo-router';

import { QuoteForm } from '@/screens/quotations/quote-form';

/** New quotation (from the + sheet or the Quotations empty state). */
export default function NewQuotation() {
  const { waiting } = useLocalSearchParams<{ waiting?: string }>();
  return <QuoteForm waiting={waiting} onSaved={(q) => router.replace(`/quotations/${q.id}` as Href)} />;
}
