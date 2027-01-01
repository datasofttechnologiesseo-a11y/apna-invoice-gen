{{--
    Subscribe, on the public pages. The same rules as the button inside the
    software (layouts/topbar): not while a subscription is running or a payment
    is being checked, not for staff who cannot pay for the account, and not at
    all when there is no way to pay yet. Where it leads: PlanController::subscribe.
--}}
@if (\App\Services\PlanService::offerTo(auth()->user()))
    <a href="{{ route('subscribe') }}" rel="nofollow" data-subscribe {{ $attributes }}>{{ $slot->isEmpty() ? 'Subscribe' : $slot }}</a>
@endif
