<?php

use App\Domain\Access\Permission;
use App\Domain\Catalog\Models\Product;
use App\Domain\Checkout\Actions\PlaceOrder;
use App\Domain\Checkout\Data\OrderRequest;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\Models\OrderNote;
use App\Domain\OrderSync\OrderSync;
use App\Domain\Shipping\Models\District;
use App\Models\User;
use Database\Seeders\LocationSeeder;
use HelloSquare\Addons\Phone\Drivers\SipPhoneSystem;
use HelloSquare\Addons\Phone\Enums\CallStatus;
use HelloSquare\Addons\Phone\Livewire\Calls as CallsIndex;
use HelloSquare\Addons\Phone\Livewire\PhoneSettings;
use HelloSquare\Addons\Phone\Models\PhoneCall;
use HelloSquare\Addons\Phone\Models\PhoneExtension;
use HelloSquare\Addons\Phone\PhonePermission;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;

beforeEach(function () {
    settings()->set('phone.enabled', true);
    settings()->set('phone.driver', 'demo');
});

/** A staff member with these permissions (core Permission cases or add-on permission names). */
function phoneStaff(string|Permission ...$permissions): User
{
    $user = staff();
    $user->givePermissionTo(array_map(fn ($p) => $p instanceof Permission ? $p->value : $p, $permissions));

    return $user;
}

/** A staff member with the phone permission and their own line. */
function agent(string $extension = '101', string|Permission ...$more): User
{
    $user = phoneStaff(PhonePermission::USE, Permission::ManageOrders, Permission::UpdateOrderStatus, Permission::ManageCustomers, Permission::ViewCustomerPhone, ...$more);
    PhoneExtension::query()->create(['user_id' => $user->id, 'extension' => $extension, 'sip_username' => $extension, 'sip_password' => 'pin-'.$extension]);

    return $user;
}

function phoneOrder(string $phone = '01712345678'): Order
{
    test()->seed(LocationSeeder::class);
    $product = Product::query()->create(['type' => 'simple', 'name' => 'Honey', 'slug' => 'honey-'.Str::random(5), 'price' => 60000, 'status' => 'active', 'published_at' => now()->subDay()]);
    $product->forceFill(['stock' => 20])->save();

    return app(PlaceOrder::class)->handle(new OrderRequest(
        checkoutToken: (string) Str::uuid(),
        items: [['product_id' => $product->id, 'variant_id' => null, 'quantity' => 1]],
        name: 'Phone Customer', phone: $phone, address: 'House 9',
        districtId: District::query()->where('name', 'Dhaka')->value('id'), thanaId: null,
    ));
}

function startCall(User $user, string $direction, string $number, ?int $orderId = null): string
{
    return test()->actingAs($user)->postJson(route('admin.phone.start'), ['direction' => $direction, 'number' => $number, 'order_id' => $orderId])
        ->assertOk()->json('call');
}

it('gives each staff member only their own line, and nothing when the phone is off or they have no line', function () {
    settings()->set('phone.driver', 'sip');
    settings()->set('phone.ws_server', 'wss://pbx.example.com:8089/ws');
    settings()->set('phone.sip_domain', 'pbx.example.com');
    $agent = agent('102');

    $this->actingAs($agent)->getJson(route('admin.phone.config'))->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertJson(['enabled' => true, 'mode' => 'sip', 'extension' => '102', 'wsServer' => 'wss://pbx.example.com:8089/ws', 'sipUri' => 'sip:102@pbx.example.com', 'password' => 'pin-102']);

    // A colleague without a line gets nothing (and never someone else's password).
    $this->actingAs(phoneStaff(PhonePermission::USE))->getJson(route('admin.phone.config'))->assertOk()->assertExactJson(['enabled' => false]);
    // Without the permission the route is closed.
    $this->actingAs(phoneStaff(Permission::ManageOrders))->getJson(route('admin.phone.config'))->assertForbidden();

    settings()->set('phone.enabled', false);
    $this->actingAs($agent)->getJson(route('admin.phone.config'))->assertExactJson(['enabled' => false]);
});

it('keeps the SIP password encrypted in the database', function () {
    $agent = agent('201');

    expect(DB::table('phone_extensions')->where('user_id', $agent->id)->value('sip_password'))->not->toContain('pin-201')
        ->and(PhoneExtension::query()->first()->toArray())->not->toHaveKey('sip_password');
});

it('counts an unanswered office phone call as a confirmation attempt and marks a pending order "call not received"', function () {
    $order = phoneOrder();
    expect($order->status)->toBe(OrderStatus::Pending);
    $agent = agent();

    $uuid = startCall($agent, 'out', '+8801712345678', $order->id);
    $this->travel(20)->seconds();
    $this->postJson(route('admin.phone.ended', $uuid), ['reason' => 'no_answer'])->assertOk()->assertJson(['status' => 'no_answer']);

    $order->refresh();
    expect($order->confirmation_attempts)->toBe(1)
        ->and($order->status)->toBe(OrderStatus::NoAnswer)
        ->and(OrderNote::query()->where('order_id', $order->id)->where('type', 'call')->value('body'))->toBe('No answer (attempt 1, office phone)');

    $call = PhoneCall::query()->firstOrFail();
    expect($call->phone)->toBe('01712345678')->and($call->order_id)->toBe($order->id)->and($call->customer_id)->toBe($order->customer_id)->and($call->extension)->toBe('101');
});

it('times the talk on the server, not in the browser', function () {
    $order = phoneOrder();
    $agent = agent();
    $uuid = startCall($agent, 'out', '01712345678', $order->id);

    $this->travel(5)->seconds();
    $this->postJson(route('admin.phone.answered', $uuid))->assertOk();
    $this->travel(65)->seconds();
    $this->postJson(route('admin.phone.ended', $uuid), ['reason' => 'hangup'])->assertJson(['status' => 'answered', 'talk' => '1m 05s']);
    // Ending twice changes nothing and does not count a second attempt.
    $this->travel(30)->seconds();
    $this->postJson(route('admin.phone.ended', $uuid), ['reason' => 'hangup'])->assertJson(['talk' => '1m 05s']);

    expect($order->refresh()->confirmation_attempts)->toBe(1)
        ->and($order->status)->toBe(OrderStatus::Pending)
        ->and(OrderNote::query()->where('order_id', $order->id)->value('body'))->toBe('Call answered · 1m 05s (attempt 1, office phone)');
});

it('does not count a call the agent stopped straight away', function () {
    $order = phoneOrder();
    $uuid = startCall(agent(), 'out', '01712345678', $order->id);
    $this->travel(3)->seconds();
    $this->postJson(route('admin.phone.ended', $uuid), ['reason' => 'cancelled'])->assertJson(['status' => 'cancelled']);

    expect($order->refresh()->confirmation_attempts)->toBe(0)->and(OrderNote::query()->count())->toBe(0);
});

it('leaves the status of an order EcomDrive manages alone, but still counts the call', function () {
    $order = phoneOrder();
    $this->mock(OrderSync::class, fn ($m) => $m->shouldReceive('manages')->andReturnTrue());
    $uuid = startCall(agent(), 'out', '01712345678', $order->id);
    $this->travel(30)->seconds();
    $this->postJson(route('admin.phone.ended', $uuid), ['reason' => 'busy'])->assertJson(['status' => 'busy']);

    expect($order->refresh()->status)->toBe(OrderStatus::Pending)->and($order->confirmation_attempts)->toBe(1);
});

it('treats an incoming call ringing on several phones as one call, owned by whoever answers', function () {
    $order = phoneOrder('01812345678');
    $a = agent('101');
    $b = agent('102');

    $legA = startCall($a, 'in', '01812345678');
    $legB = startCall($b, 'in', '01812345678');
    expect($legA)->toBe($legB)->and(PhoneCall::query()->count())->toBe(1);

    // A's phone stops ringing first (the PBX gave the call to B): reported as missed…
    $this->actingAs($a)->postJson(route('admin.phone.ended', $legA), ['reason' => 'missed'])->assertJson(['status' => 'missed']);
    // …but B answers, which wins.
    $this->actingAs($b)->postJson(route('admin.phone.answered', $legB))->assertOk();
    // A can no longer end B's call.
    $this->actingAs($a)->postJson(route('admin.phone.ended', $legA), ['reason' => 'missed'])->assertForbidden();
    $this->travel(40)->seconds();
    $this->actingAs($b)->postJson(route('admin.phone.ended', $legB), ['reason' => 'hangup'])->assertJson(['status' => 'answered']);

    $call = PhoneCall::query()->firstOrFail();
    expect($call->user_id)->toBe($b->id)->and($call->extension)->toBe('102')->and($call->talk_seconds)->toBe(40)
        ->and($call->order_id)->toBe($order->id); // linked to the caller's open order
});

it('lists missed calls until someone calls the number back', function () {
    $agent = agent();
    $uuid = startCall($agent, 'in', '01912345678');
    $this->travel(25)->seconds();
    $this->postJson(route('admin.phone.ended', $uuid), ['reason' => 'missed']);
    expect(PhoneCall::query()->awaitingCallback()->count())->toBe(1);

    Livewire::actingAs($agent)->test(CallsIndex::class)->call('setTab', 'callback')->assertSee('01912345678')->assertSee('Call back');

    startCall($agent, 'out', '01912345678');
    expect(PhoneCall::query()->awaitingCallback()->count())->toBe(0);
});

it('shows staff only their own calls unless they may see everyone\'s', function () {
    $a = agent('101');
    $b = agent('102');
    PhoneCall::query()->create(['uuid' => (string) Str::uuid(), 'direction' => 'out', 'status' => 'answered', 'phone' => '01711111111', 'user_id' => $a->id, 'started_at' => now(), 'ended_at' => now(), 'talk_seconds' => 10]);
    PhoneCall::query()->create(['uuid' => (string) Str::uuid(), 'direction' => 'out', 'status' => 'answered', 'phone' => '01722222222', 'user_id' => $b->id, 'started_at' => now(), 'ended_at' => now(), 'talk_seconds' => 10]);

    Livewire::actingAs($a)->test(CallsIndex::class)->assertSee('01711111111')->assertDontSee('01722222222');
    Livewire::actingAs(phoneStaff(PhonePermission::VIEW_ALL, Permission::ViewCustomerPhone))->test(CallsIndex::class)->assertSee('01711111111')->assertSee('01722222222');
    $this->actingAs(phoneStaff(Permission::ManageOrders))->get(route('admin.calls.index'))->assertForbidden();
});

it('tells the ringing screen who is calling, hiding the number from staff who may not see it', function () {
    $order = phoneOrder('01612345678');
    $agent = agent();
    $this->actingAs($agent)->getJson(route('admin.phone.lookup', ['number' => '01612345678']))->assertOk()
        ->assertJson(['known' => true, 'name' => 'Phone Customer', 'number' => '01612345678', 'ordersCount' => 1, 'orders' => [['number' => $order->order_number]]]);

    $quiet = phoneStaff(PhonePermission::USE, Permission::ManageOrders);
    PhoneExtension::query()->create(['user_id' => $quiet->id, 'extension' => '150', 'sip_username' => '150', 'sip_password' => 'x']);
    $this->actingAs($quiet)->getJson(route('admin.phone.lookup', ['number' => '01612345678']))->assertJson(['number' => '016•••••678']);
});

it('takes call records from the PBX with the secret address, matching the browser call and keeping the recording', function () {
    settings()->set('phone.webhook_token', $token = Str::random(48), secret: true);
    $agent = agent('101');
    $uuid = startCall($agent, 'out', '01712345678');
    $this->postJson(route('admin.phone.answered', $uuid));
    $this->travel(30)->seconds();
    $this->postJson(route('admin.phone.ended', $uuid), ['reason' => 'hangup']);

    $record = ['call_id' => '1734170000.42', 'hs_call_id' => $uuid, 'direction' => 'outbound', 'number' => '8801712345678', 'extension' => '101', 'status' => 'ANSWERED', 'started_at' => now()->subSeconds(30)->toIso8601String(), 'answered_at' => now()->subSeconds(29)->toIso8601String(), 'ended_at' => now()->toIso8601String(), 'talk_seconds' => 29, 'recording_url' => 'https://pbx.example.com/rec/1734170000.42.wav'];
    $this->postJson(route('webhooks.phone', Str::random(48)), $record)->assertNotFound();
    $this->postJson(route('webhooks.phone', $token), $record)->assertOk();
    $this->postJson(route('webhooks.phone', $token), $record)->assertOk(); // the PBX may retry

    expect(PhoneCall::query()->count())->toBe(1);
    $call = PhoneCall::query()->firstOrFail();
    expect($call->pbx_call_id)->toBe('1734170000.42')->and($call->recording_url)->toBe('https://pbx.example.com/rec/1734170000.42.wav')->and($call->talk_seconds)->toBe(29);

    // A call from a desk phone (not the browser) is added on its own, given to the extension's owner.
    $this->postJson(route('webhooks.phone', $token), ['call_id' => '1734170099.7', 'direction' => 'inbound', 'number' => '01555555555', 'extension' => '101', 'status' => 'NO ANSWER', 'started_at' => now()->toIso8601String()])->assertOk();
    $desk = PhoneCall::query()->where('pbx_call_id', '1734170099.7')->firstOrFail();
    expect($desk->source)->toBe('pbx')->and($desk->status)->toBe(CallStatus::NoAnswer)->and($desk->user_id)->toBe($agent->id);
});

it('opens a recording only for the staff member on the call or someone who sees all calls', function () {
    $a = agent('101');
    $b = agent('102');
    $call = PhoneCall::query()->create(['uuid' => (string) Str::uuid(), 'direction' => 'out', 'status' => 'answered', 'phone' => '01711111111', 'user_id' => $a->id, 'started_at' => now(), 'answered_at' => now(), 'ended_at' => now(), 'talk_seconds' => 10, 'recording_url' => 'https://pbx.example.com/rec/1.wav']);

    $this->actingAs($a)->get(route('admin.calls.recording', $call))->assertRedirect('https://pbx.example.com/rec/1.wav');
    $this->actingAs($b)->get(route('admin.calls.recording', $call))->assertForbidden();
    $this->actingAs(phoneStaff(PhonePermission::VIEW_ALL))->get(route('admin.calls.recording', $call))->assertRedirect('https://pbx.example.com/rec/1.wav');
});

it('lets the owner connect a PBX and give staff lines, checking the addresses', function () {
    $owner = phoneStaff(PhonePermission::MANAGE);
    $seller = staff();
    $this->actingAs(phoneStaff(Permission::ManageOrders))->get(route('admin.settings.phone'))->assertForbidden();
    settings()->set('phone.driver', 'sip');
    $this->actingAs($owner)->get(route('admin.settings.phone'))->assertOk()->assertSee('EcomDrive');

    Livewire::actingAs($owner)->test(PhoneSettings::class)
        ->set('practice', false)->set('enabled', true)
        ->set('wsServer', 'http://pbx.example.com')->set('sipDomain', 'pbx.example.com')
        ->call('save')->assertHasErrors('wsServer')
        ->set('wsServer', 'wss://pbx2.example.com:8089/ws')->set('sipDomain', 'sip:pbx2.example.com')
        ->call('save')->assertHasNoErrors()
        ->call('editLine')->assertSet('lineConnection', 'pbx')->set('lineUser', (string) $seller->id)->set('lineExtension', '102')->set('linePassword', 'secret-pin')
        ->call('saveLine')->assertHasNoErrors()
        ->call('editLine')->set('lineUser', (string) $owner->id)->set('lineExtension', '102')->set('linePassword', 'x')
        ->call('saveLine')->assertHasErrors('lineExtension');

    expect(settings('phone.sip_domain'))->toBe('pbx2.example.com')
        ->and(PhoneExtension::query()->where('user_id', $seller->id)->first()->sip_password)->toBe('secret-pin')
        ->and(PhoneExtension::query()->first()->sip_username)->toBe('102');
});

it('turns the order Call button into an office phone call only for staff with a line', function () {
    $order = phoneOrder();
    $this->actingAs(agent())->get(adminUrl('orders/'.$order->order_number))->assertOk()
        ->assertSee('data-hs-phone', false)->assertSee('data-order="'.$order->id.'"', false);

    $this->actingAs(phoneStaff(Permission::ManageOrders, Permission::ViewCustomerPhone))->get(adminUrl('orders/'.$order->order_number))->assertOk()
        ->assertDontSee('data-hs-phone', false);
});

it('opens the microphone only on admin pages, for staff with a line', function () {
    $agent = agent();
    $this->actingAs($agent)->get(route('admin.calls.index'))->assertOk()
        ->assertHeader('Permissions-Policy', 'camera=(), microphone=(self), geolocation=(), payment=()');
    expect($this->get('/')->headers->get('Permissions-Policy'))->toContain('microphone=()');

    $this->actingAs(phoneStaff(PhonePermission::VIEW_ALL))->get(route('admin.calls.index'))->assertOk();
    expect($this->get(route('admin.calls.index'))->headers->get('Permissions-Policy'))->toContain('microphone=()');

    settings()->set('phone.enabled', false);
    $this->actingAs($agent);
    expect($this->get(route('admin.calls.index'))->headers->get('Permissions-Policy'))->toContain('microphone=()');
});

it('accepts an unencrypted phone bridge address only on this computer while trying locally', function () {
    expect(SipPhoneSystem::validWsUrl('ws://127.0.0.1:8089'))->toBeTrue()
        ->and(SipPhoneSystem::validWsUrl('ws://pbx.example.com:8089'))->toBeFalse()
        ->and(SipPhoneSystem::validWsUrl('ws://127.0.0.1.example.com:8089'))->toBeFalse();

    app()->detectEnvironment(fn () => 'production');
    expect(SipPhoneSystem::validWsUrl('ws://127.0.0.1:8089'))->toBeFalse()
        ->and(SipPhoneSystem::validWsUrl('wss://shop.example.com/phone-bridge'))->toBeTrue();
});

it('shows Ready on the settings page only once a way to call is filled in', function () {
    Livewire::actingAs(phoneStaff(PhonePermission::MANAGE))->test(PhoneSettings::class)
        ->set('practice', false)->set('wsServer', '')->set('sipDomain', '')
        ->assertSee('Needs an IP number or a PBX')->assertDontSee('>Ready<', false)
        ->set('wsServer', 'wss://pbx2.example.com:8089/ws')->set('sipDomain', 'pbx2.example.com')
        ->assertSee('Ready')->assertDontSee('Needs an IP number or a PBX');
});
