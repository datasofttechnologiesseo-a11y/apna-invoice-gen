<x-admin.badge :tone="['sending' => 'brand', 'paused' => 'danger', 'stopped' => 'accent', 'done' => 'money'][$message->status] ?? 'gray'" dot>{{ $message->statusLabel() }}</x-admin.badge>
