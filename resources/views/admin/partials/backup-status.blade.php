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
