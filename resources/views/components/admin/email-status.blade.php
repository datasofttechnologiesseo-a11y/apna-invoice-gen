@props(['email'])
<x-admin.badge :tone="['sent' => 'money', 'failed' => 'danger'][$email->status] ?? 'accent'" dot>{{ \App\Models\EmailLog::STATUSES[$email->status] ?? $email->status }}</x-admin.badge>
