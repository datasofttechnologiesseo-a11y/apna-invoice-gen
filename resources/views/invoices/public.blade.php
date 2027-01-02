@php
    $c = $invoice->seller();
    // The customer as issued (snapshot), like the PDF: later edits to the
    // customer must not rewrite an issued invoice.
    $cust = $invoice->billedCustomer();
    $number = $invoice->invoice_number ?: ('#' . $invoice->id);
    $docTitle = $invoice->documentTitle();
    $symbol = ($invoice->currency ?: 'INR') === 'INR' ? '₹' : e($invoice->currency) . ' ';
    $grand = $symbol . inr((float) $invoice->grand_total);
    $balance = (float) $invoice->balance;
    $isPaid = $balance <= 0.005;
    $upi = trim((string) ($c?->upi_id ?? ''));
    // UPI intent deep-link - only meaningful when money is still owed and the
    // seller published a UPI ID. am/tn are URL-encoded per the UPI spec.
    $upiLink = ($upi && ! $isPaid)
        ? 'upi://pay?pa=' . str_replace('%40', '@', rawurlencode($upi))
            . '&pn=' . rawurlencode($c?->name ?? '')
            . '&am=' . number_format($balance, 2, '.', '')
            . '&cu=INR&tn=' . rawurlencode(($docTitle) . ' ' . $number)
        : null;
    $ogTitle = $docTitle . ' ' . $number . ' from ' . ($c?->name ?: 'a business') . ' · ' . $grand;
@endphp
<!DOCTYPE html>
<html lang="en-IN">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    {{-- Private document: never index, but DO let link unfurlers read OG tags. --}}
    <x-seo
        :title="$docTitle . ' ' . $number"
        :description="$docTitle . ' ' . $number . ' from ' . ($c?->name ?: 'a business') . ' for ' . $grand . '. View or download the PDF, and pay by UPI.'"
        :og-title="$ogTitle"
        {{-- og:url keeps the signature: Facebook and LinkedIn fetch it again. --}}
        :url="rtrim(config('app.url'), '/') . '/' . request()->path() . (request()->getQueryString() ? '?' . request()->getQueryString() : '')"
        :noindex="true" />
    @vite(['resources/css/app.css'])
</head>
<body class="font-sans antialiased bg-gray-50 text-gray-900 min-h-screen flex flex-col">

<main class="flex-1 w-full max-w-lg mx-auto px-4 py-8 sm:py-12">
    {{-- Seller identity --}}
    <div class="text-center mb-6">
        <div class="text-sm text-gray-500">{{ $docTitle }} from</div>
        <h1 class="text-2xl font-extrabold text-gray-900 mt-1">{{ $c?->name ?: 'Business' }}</h1>
    </div>

    <div class="bg-white rounded-2xl shadow-sm ring-1 ring-gray-200 overflow-hidden">
        <div class="px-6 py-5 border-b border-gray-100 flex items-center justify-between">
            <div>
                <div class="text-xs uppercase tracking-wide text-gray-500 font-semibold">{{ $docTitle }} no.</div>
                <div class="text-lg font-bold text-gray-900">{{ $number }}</div>
            </div>
            @if ($isPaid)
                <span class="inline-flex items-center px-3 py-1 rounded-full text-sm font-bold bg-money-100 text-money-800 ring-1 ring-money-200">Paid</span>
            @else
                <span class="inline-flex items-center px-3 py-1 rounded-full text-sm font-bold bg-accent-100 text-accent-800 ring-1 ring-accent-200">Due</span>
            @endif
        </div>

        <div class="px-6 py-6 space-y-4">
            @if ($cust?->name)
                <div class="flex justify-between text-sm">
                    <span class="text-gray-500">Billed to</span>
                    <span class="font-semibold text-gray-900 text-right">{{ $cust->name }}</span>
                </div>
            @endif
            @if ($invoice->invoice_date)
                <div class="flex justify-between text-sm">
                    <span class="text-gray-500">Date</span>
                    <span class="font-medium text-gray-900">{{ $invoice->invoice_date->format('d M Y') }}</span>
                </div>
            @endif
            @if ($invoice->due_date && ! $isPaid)
                <div class="flex justify-between text-sm">
                    <span class="text-gray-500">Due date</span>
                    <span class="font-medium text-gray-900">{{ $invoice->due_date->format('d M Y') }}</span>
                </div>
            @endif

            @if ((float) $invoice->credited_amount > 0)
                {{-- A credit note lowers what is owed; the customer pays the rest. --}}
                <div class="flex justify-between text-sm">
                    <span class="text-gray-500">Invoice total</span>
                    <span class="font-medium text-gray-900">{{ $grand }}</span>
                </div>
                <div class="flex justify-between text-sm">
                    <span class="text-gray-500">Less credit notes</span>
                    <span class="font-medium text-gray-900">{{ $symbol . inr($invoice->credited_amount) }}</span>
                </div>
            @endif
            <div class="pt-4 border-t border-gray-100 flex justify-between items-baseline">
                @if ($isPaid && (float) $invoice->paid_amount < 0.005)
                    <span class="text-gray-500 text-sm">Settled</span>
                    <span class="text-xl font-bold text-gray-900">By credit note</span>
                @else
                    <span class="text-gray-500 text-sm">{{ $isPaid ? 'Total paid' : 'Amount due' }}</span>
                    <span class="text-3xl font-extrabold text-gray-900">{{ $isPaid ? $symbol . inr($invoice->paid_amount) : $symbol . inr($balance) }}</span>
                @endif
            </div>
        </div>

        {{-- One primary action: paying while something is owed, else the PDF. --}}
        <div class="px-6 pb-6 space-y-3">
            @if ($upiLink)
                <a href="{{ $upiLink }}"
                   class="flex items-center justify-center gap-2 w-full min-h-[48px] px-5 py-3 rounded-xl bg-brand-700 hover:bg-brand-800 text-white font-semibold shadow-sm transition">
                    Pay {{ $symbol . inr($balance) }} by UPI
                </a>
                <p class="text-center text-xs text-gray-500">Opens your UPI app (GPay, PhonePe, Paytm…)</p>
            @endif
            <a href="{{ $pdfUrl }}"
               class="flex items-center justify-center gap-2 w-full min-h-[48px] px-5 py-3 rounded-xl {{ $upiLink ? 'bg-white ring-1 ring-gray-300 text-gray-800 hover:bg-gray-50' : 'bg-brand-700 hover:bg-brand-800 text-white shadow-sm' }} font-semibold transition">
                Download PDF
            </a>
        </div>
    </div>

    {{-- The viral loop: the recipient is another business owner. Invite them in. --}}
    <div class="mt-8 text-center">
        <a href="{{ route('register') }}?utm_source=public_invoice&utm_medium=web&utm_campaign=recipient_cta"
           class="inline-flex items-center gap-2 text-brand-700 hover:text-brand-800 font-semibold">
            Make your own GST invoices →
        </a>
        <p class="mt-1 text-xs text-gray-500">Powered by Apna Invoice · GST billing software for Indian businesses</p>
    </div>
</main>

</body>
</html>
