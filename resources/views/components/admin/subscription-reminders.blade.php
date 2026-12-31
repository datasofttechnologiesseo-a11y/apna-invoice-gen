{{-- Last and next reminder of an account. --}}
@props(['u', 's'])
<p class="text-gray-900">@if ($r = $s['last_reminder']){{ $r->sent ? 'Sent' : 'Failed' }} <x-admin.when :at="$r->created_at" inline /><span class="block text-xs text-gray-500">{{ $r->label() }}</span>@else<span class="text-gray-500">None sent yet</span>@endif</p>
<p class="mt-1 text-xs text-gray-600">@if ($s['next_reminder'])Next: <x-admin.when :at="$s['next_reminder']" inline />@elseif (! $u->email_verified_at)Email not verified, so no reminders @endif</p>
