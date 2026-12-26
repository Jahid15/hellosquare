<x-layouts.store :title="__('Payment')" noindex>
    @php $payOrder = \App\Domain\Orders\OrderPageAccess::order($orderNumber, $key); @endphp
    @if ($payOrder && empty($payOrder->tracking_context['tracking_off']))
        @if (\App\Domain\Tracking\Tracking::active() && \App\Domain\Tracking\ServerMode::usesZaraz())<script>window.HS_ZARAZ_USER = @json(\App\Domain\Tracking\Tracking::zarazUser($payOrder));</script>@endif
        <x-tracking.event name="AddPaymentInfo" :data="\App\Domain\Tracking\Tracking::orderData($payOrder)" />
    @endif
    <livewire:storefront.order-payment :order-number="$orderNumber" :secret="$key" />
</x-layouts.store>
