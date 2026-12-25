{{-- For accounts registered before the plan starts. Goes away by itself after that day. --}}
@if ($offer = \App\Services\PlanService::earlyOffer())
    <p {{ $attributes->merge(['class' => 'rounded-lg bg-accent-50 px-4 py-3 text-sm font-medium leading-relaxed text-accent-900 ring-1 ring-accent-200']) }} data-early-offer>{{ $offer }}</p>
@endif
