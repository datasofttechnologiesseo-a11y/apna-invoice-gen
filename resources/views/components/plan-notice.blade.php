{{-- One line about the plan, only when there is something to do, and only on
     the dashboard and the invoice and quotation screens. --}}
@php
    $line = null;
    if (request()->routeIs('dashboard', 'invoices.index', 'invoices.create', 'invoices.edit', 'invoices.show', 'quotations.index', 'quotations.create', 'quotations.edit', 'quotations.show') && auth()->check()) {
        $plan = app(\App\Services\PlanService::class)->status(auth()->user());
        $canPay = \App\Support\Team::can('plan.index');
        // Invoices and quotations are counted separately. The dashboard speaks of the one that runs out first.
        $quotes = request()->routeIs('quotations.*') || (request()->routeIs('dashboard') && $plan['quotes_left'] < $plan['left']);
        $limited = in_array($plan['state'], ['included', 'needed'], true);
        $left = $plan[$quotes ? 'quotes_left' : 'left'];
        $word = $quotes ? 'quotation' : 'invoice';
        $line = match (true) {
            $limited && $quotes && ! $plan['can_quote'] => [
                $plan['ends_on'] ? 'Your plan ended on ' . $plan['ends_on']->format('d M Y') . '. Renew it to make new quotations.' : "You have made the {$plan['quotes_included']} quotations that come with your account.",
                $canPay ? 'You can still open, send and convert the ones you have.' : 'Ask the owner of the business for the plan.', 'See the plan'],
            $limited && $quotes && $left <= 2 => ["{$left} included " . \Illuminate\Support\Str::plural($word, $left) . ' left.', 'After that the plan is ₹' . config('billing.price') . ' a month, GST included.', 'See the plan'],
            $limited && $quotes => null,
            $plan['state'] === 'needed' => [
                $plan['ends_on'] ? 'Your plan ended on ' . $plan['ends_on']->format('d M Y') . '. Renew it to issue invoices.' : "You have issued the {$plan['included']} invoices that come with your account.",
                $canPay ? 'You can still save drafts.' : 'You can still save drafts. Ask the owner of the business for the plan.', 'See the plan'],
            $plan['state'] === 'included' && $plan['left'] <= 2 => [
                $plan['left'] === 1 ? '1 included invoice left.' : "{$plan['left']} included invoices left.", 'After that the plan is ₹' . config('billing.price') . ' a month, GST included.', 'See the plan'],
            $plan['state'] === 'notice' && now()->diffInDays($plan['notice_until']) <= (int) config('billing.notice_days') && ($plan['issued'] >= $plan['included'] || $plan['quotes'] >= $plan['quotes_included']) => [
                'From ' . $plan['notice_until']->copy()->addDay()->format('d M Y') . ' a monthly plan is needed for new invoices and quotations.', 'It is ₹' . config('billing.price') . ' a month, GST included.', 'See the plan'],
            $plan['ending_soon'] => ['Your plan ends on ' . $plan['ends_on']->format('d M Y') . '.', 'Renew now and you lose no days.', 'Renew'],
            default => null,
        };
    }
@endphp
@if ($line)
    <div class="bg-accent-50 border-b border-accent-200 text-accent-900 print:hidden" role="status" data-plan-notice>
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-2.5 flex flex-wrap items-center justify-between gap-x-6 gap-y-1 text-sm">
            <p><strong class="font-semibold">{{ $line[0] }}</strong> {{ $line[1] }}</p>
            @if ($canPay)<a href="{{ route('plan.index') }}" class="font-semibold underline underline-offset-2 hover:no-underline py-1">{{ $line[2] }}</a>@endif
        </div>
    </div>
@endif
