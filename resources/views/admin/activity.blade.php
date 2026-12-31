<x-layouts.admin title="Activity log" subtitle="What was done in this panel, by whom and from where">
    @php
        $names = [
            'admin.opened' => 'Panel opened', 'admin.locked' => 'Panel locked', 'admin.code_wrong' => 'Wrong code',
            'admin.impersonate.start' => 'Opened a customer account', 'admin.impersonate.stop' => 'Left a customer account', 'admin.user.password_reset' => 'Password reset',
            'plan.payment_approved' => 'Payment confirmed', 'plan.payment_rejected' => 'Payment not found', 'plan.payment_refunded' => 'Refund recorded', 'plan.months_added' => 'Months added', 'plan.reminder_sent' => 'Reminder sent',
            'admin.users.exported' => 'Users downloaded', 'admin.subscriptions.exported' => 'Subscriptions downloaded',
            'admin.message.sent' => 'Message sent', 'admin.message.stopped' => 'Message stopped',
            'blog.post.created' => 'Post created', 'blog.post.updated' => 'Post changed', 'blog.post.deleted' => 'Post deleted', 'blog.post.toggled' => 'Post published or hidden',
            'admin.breach.logged' => 'Data breach logged', 'admin.breach.updated' => 'Data breach updated', 'admin.breach.notified' => 'Data breach notice recorded',
        ];
    @endphp

    <x-admin.filters route="admin.activity" placeholder="Words or internet address" :selects="['kind' => ['Everything', collect($kinds)->map(fn ($k) => $k[0])->all()]]" />

    <div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm">
        <ul class="divide-y divide-gray-100">
            @forelse ($entries as $e)
                <li class="flex flex-col gap-x-6 gap-y-1 px-4 py-3 text-sm sm:flex-row sm:items-start sm:justify-between sm:px-5">
                    <div class="min-w-0">
                        <p class="font-semibold {{ $e->action === 'admin.code_wrong' ? 'text-danger-700' : 'text-gray-900' }}">{{ $names[$e->action] ?? $e->action }}</p>
                        @if ($e->summary)<p class="break-words text-gray-700">{{ $e->summary }}</p>@endif
                        <p class="mt-0.5 break-all text-xs text-gray-500">{{ $e->user?->email ?? 'Unknown account' }}@if ($e->ip_address) · {{ $e->ip_address }}@endif</p>
                    </div>
                    <x-admin.when :at="$e->created_at" inline class="shrink-0 text-gray-600 tabular-nums" />
                </li>
            @empty
                <li class="px-4 py-12 text-center text-gray-500">Nothing here yet.</li>
            @endforelse
        </ul>
    </div>

    <div class="mt-4 max-sm:[&_a]:min-h-[40px] max-sm:[&_span]:min-h-[40px]">{{ $entries->links() }}</div>
</x-layouts.admin>
