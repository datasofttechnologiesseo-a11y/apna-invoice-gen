{{-- Without a way to pay nobody is asked to and no Subscribe button shows. --}}
@if (! \App\Services\PlanService::canBePaid())
    <div role="alert" class="mb-3 rounded-xl border border-danger-200 bg-danger-50 px-4 py-3 text-sm text-danger-800">
        <span class="font-semibold">Subscriptions are switched off.</span>
        Customers see no Subscribe button and no limit. Set <code class="font-mono">RAZORPAY_KEY_ID</code> and <code class="font-mono">RAZORPAY_KEY_SECRET</code> in the server's .env file, then run <code class="font-mono">php artisan config:cache</code>.
    </div>
@endif
@if (\App\Services\OnlinePayments::problem())
    <div role="alert" class="mb-3 rounded-xl border border-danger-200 bg-danger-50 px-4 py-3 text-sm text-danger-800">
        <span class="font-semibold">Customers may not be able to pay online.</span>
        Razorpay did not accept our last request. <a href="{{ route('admin.plan-payments.index') }}" class="font-semibold underline">See why</a>
    </div>
@endif
{{-- The nightly database copy. Red when the last good one is over a day old. --}}
@php
    $lastBackup = \App\Services\DatabaseBackup::latest();
    $backupLate = \App\Services\DatabaseBackup::overdue();
@endphp
<div role="{{ $backupLate ? 'alert' : 'status' }}" class="rounded-xl border px-4 py-3 text-sm {{ $backupLate ? 'border-danger-200 bg-danger-50 text-danger-800' : 'border-gray-200 bg-white text-gray-700' }}">
    <span class="font-semibold">Database backup:</span>
    {{ $lastBackup ? 'last made on ' . $lastBackup->format('d M Y, g:i a') . '.' : 'none has been made yet.' }}
    @if ($backupLate) It should run every night at 1:30 am. Check that the server's scheduler is on, or run <code class="font-mono">php artisan backup:database</code> on the server to see the reason. @endif
</div>
