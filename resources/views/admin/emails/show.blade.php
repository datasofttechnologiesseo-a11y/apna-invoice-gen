<x-layouts.admin :title="$email->subject" :subtitle="$email->kindLabel()">
    <div class="grid gap-5 lg:grid-cols-[20rem_minmax(0,1fr)] lg:items-start">
        <x-admin.card title="Details">
            <x-slot:more><x-admin.email-status :email="$email" /></x-slot:more>
            <dl class="space-y-4 px-4 py-4 text-sm sm:px-5">
                <div><dt class="text-xs text-gray-500">To</dt><dd class="break-all font-semibold text-gray-900">{{ $email->to_email }}</dd></div>
                @if ($email->copies)<div><dt class="text-xs text-gray-500">Copies to</dt><dd class="break-all text-gray-900">{{ $email->copies }}</dd></div>@endif
                <div>
                    <dt class="text-xs text-gray-500">{{ $email->toCustomer() ? 'Sent by' : 'Account' }}</dt>
                    <dd>@if ($account)<a href="{{ route('admin.users.show', $account) }}" class="font-semibold text-brand-700 hover:underline">{{ $account->name }}</a>@else<span class="text-gray-900">{{ $email->kind === 'code' ? 'No account yet: the sign-up was not finished' : 'No account' }}</span>@endif</dd>
                </div>
                <div><dt class="text-xs text-gray-500">Date and time</dt><dd class="text-gray-900"><x-admin.when :at="$email->created_at" inline /></dd></div>
                @if ($email->attachments)<div><dt class="text-xs text-gray-500">Files</dt><dd class="break-all text-gray-900">{{ $email->attachments }}</dd></div>@endif
                @if ($email->error)<div><dt class="text-xs text-gray-500">Why it was not sent</dt><dd class="break-words text-danger-800">{{ $email->error }}</dd></div>@endif
                @if ($email->status === 'sending')<p class="text-gray-700">The server stopped before the mail server answered. It may or may not have arrived.</p>@endif
                <p class="border-t border-gray-100 pt-4 text-xs text-gray-500">"Sent" means the mail server accepted it. It can still land in spam.</p>
            </dl>
        </x-admin.card>

        <x-admin.card title="The email">
            @if ($note = $email->bodyNote())
                <p class="bg-accent-50 px-4 py-2.5 text-sm text-accent-900 sm:px-5">{{ $note }}@if ($email->kind === 'message') <a href="{{ route('admin.messages.index') }}" class="font-semibold underline">Open Messages</a>@endif</p>
            @endif
            @if ($email->body !== null)
                <iframe srcdoc="{{ '<style>@media (max-width: 640px) { table[width="600"] { width: 100% !important } }</style>' . $email->body }}" sandbox="" title="The email as it was sent" class="h-[40rem] w-full bg-white"></iframe>
            @else
                <p class="px-4 py-16 text-center text-sm text-gray-500">No text to show.</p>
            @endif
        </x-admin.card>
    </div>
</x-layouts.admin>
