<!DOCTYPE html>
<html lang="en-IN">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Unsubscribe · Apna Invoice</title>
    @vite(['resources/css/app.css'])
</head>
<body class="bg-gray-50 font-sans text-gray-900 antialiased">
<main class="mx-auto flex min-h-screen max-w-md flex-col justify-center px-4 py-10">
    <a href="{{ url('/') }}" class="mx-auto mb-6 block"><x-brand-logo class="h-12 w-auto" /></a>
    <div class="rounded-2xl bg-white p-6 shadow-sm ring-1 ring-gray-200 sm:p-8">
        @if ($done)
            <h1 class="font-display text-2xl font-bold">You are unsubscribed</h1>
            <p class="mt-3 leading-relaxed text-gray-700">We will not send news and offers to {{ $email }}. Emails about your account, such as sign-in codes and subscription dates, still reach you.</p>
            <p class="mt-3 text-sm text-gray-600">Changed your mind? Turn them on again under Settings, Data and privacy.</p>
        @else
            <h1 class="font-display text-2xl font-bold">Stop news and offers?</h1>
            <p class="mt-3 leading-relaxed text-gray-700">{{ $email }} will get no more product news and offers from Apna Invoice.</p>
            <form method="POST" action="{{ request()->getRequestUri() }}" class="mt-6">
                <button class="min-h-[48px] w-full rounded-lg bg-brand-700 px-5 font-semibold text-white hover:bg-brand-800 focus:outline-none focus-visible:ring-4 focus-visible:ring-brand-300">Unsubscribe</button>
            </form>
        @endif
    </div>
</main>
</body>
</html>
