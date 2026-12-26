<?php

use App\Domain\Access\Role;
use App\Domain\OrderSync\OrderSync;
use App\Livewire\Admin\Settings\OrderGeneral;
use App\Livewire\Admin\Settings\OrderManagement;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

it('gives every page that saves the same page head with one main button', function (string $path, string $button) {
    $html = $this->actingAs(staff(Role::SuperAdmin))->get(adminUrl($path))->assertOk()->getContent();

    expect(substr_count($html, 'data-page-head'))->toBe(1)
        ->and($html)->toContain('class="sticky-head"')->toContain('aria-label="Breadcrumb"')->not->toContain('save-bar');

    $head = substr($html, strpos($html, 'data-page-head'), 6000);
    expect($head)->toContain('>'.$button.'</span>');

    // A button that submits a form from the head must point at a form that is really on the page.
    if (preg_match('/type="submit"\s+form="([a-z-]+)"/', $head, $m)) {
        expect(preg_match('/<form[^>]*\sid="'.$m[1].'"/', $html))->toBe(1);
    }
})->with([
    ['products/create', 'Publish product'],
    ['orders/create', 'Create order'],
    ['employees/create', 'Save employee'],
    ['profile', 'Save changes'],
    ['settings/business', 'Save changes'],
    ['settings/storefront', 'Save changes'],
    ['settings/delivery', 'Save changes'],
    ['settings/payments', 'Save changes'],
    ['settings/couriers', 'Save changes'],
    ['settings/courier-records', 'Save changes'],
    ['settings/customer-sign-in', 'Save changes'],
    ['settings/sms', 'Save changes'],
    ['settings/email', 'Save changes'],
    ['settings/telegram', 'Save changes'],
    ['settings/tracking', 'Save changes'],
    ['settings/website', 'Save changes'],
    ['settings/fraud', 'Save changes'],
    ['settings/printing', 'Save changes'],
    ['settings/ai', 'Save changes'],
    ['updates', 'Save changes'],
    ['resources', 'Save hosting plan'],
    ['settings/order-management', 'Save changes'],
]);

it('saves the connection and the general order settings with the one button', function () {
    Livewire::actingAs(staff(Role::SuperAdmin))->test(OrderManagement::class)
        ->set('sendIncomplete', false)->call('saveAll')->assertHasNoErrors()
        ->assertDispatched('order-settings-save', quiet: false)->assertNotDispatched('hs-toast');
    expect(settings('order_sync.send_incomplete'))->toBeFalse();

    Livewire::actingAs(staff(Role::SuperAdmin))->test(OrderGeneral::class)
        ->set('orderPrefix', 'ds')->dispatch('order-settings-save', quiet: false)->assertHasNoErrors()->assertDispatched('hs-toast');
    expect(settings('orders.number_prefix'))->toBe('DS');
});

it('says so when the connection fails, and still keeps the general settings', function () {
    Http::fake(['*' => Http::response(['code' => 'INVALID_API_KEY'], 401)]);

    Livewire::actingAs(staff(Role::SuperAdmin))->test(OrderManagement::class)
        ->set('enabled', true)->set('businessId', 'biz-1')->call('saveAll')
        ->assertDispatched('hs-toast', fn ($name, $params) => $params['error'] === true && str_contains($params['message'], 'Not connected'))
        ->assertDispatched('order-settings-save', quiet: true);
    expect(app(OrderSync::class)->enabled())->toBeFalse();
});

it('does not let staff without the settings permission save the general order settings', function () {
    $component = Livewire::actingAs(staff(Role::SuperAdmin))->test(OrderGeneral::class)->set('orderPrefix', 'ZZ');
    $this->actingAs(staff(Role::Sales));
    $component->dispatch('order-settings-save')->assertForbidden();
    expect(settings('orders.number_prefix', 'HS'))->not->toBe('ZZ');
});
