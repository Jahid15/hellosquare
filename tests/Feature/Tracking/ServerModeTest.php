<?php

use App\Domain\Access\Role;
use App\Domain\Catalog\Models\Product;
use App\Domain\Checkout\Actions\PlaceOrder;
use App\Domain\Checkout\Data\OrderRequest;
use App\Domain\Orders\Enums\OrderStatus;
use App\Domain\Orders\Models\Order;
use App\Domain\Orders\OrderSource;
use App\Domain\Orders\OrderStatusService;
use App\Domain\Shipping\Models\District;
use App\Domain\Tracking\Ga4Session;
use App\Domain\Tracking\Models\TrackingEvent;
use App\Domain\Tracking\ServerMode;
use App\Domain\Tracking\ServerTracker;
use App\Domain\Tracking\Tracking;
use App\Livewire\Admin\Settings\TrackingSettings;
use Database\Seeders\LocationSeeder;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(LocationSeeder::class);
    $this->product = Product::query()->create(['type' => 'simple', 'name' => 'Honey', 'slug' => 'honey', 'sku' => 'HNY-1', 'price' => 50000, 'status' => 'active', 'published_at' => now()->subDay()]);
    $this->product->forceFill(['stock' => 20])->save();
    config(['hellosquare.mode' => 'production']);

    $s = settings();
    $s->set('tracking.meta_pixel_id', '123456789012');
    $s->set('tracking.meta_capi_token', 'meta-token', secret: true);
    $s->set('tracking.meta_enabled', true);
    $s->set('tracking.ga4_measurement_id', 'G-ABC1234');
    $s->set('tracking.ga4_api_secret', 'ga-secret', secret: true);
    $s->set('tracking.ga4_enabled', true);
    $s->set('tracking.tiktok_pixel_id', 'CABCDEFGHIJ123');
    $s->set('tracking.tiktok_access_token', 'tt-token', secret: true);
    $s->set('tracking.tiktok_enabled', true);

    Http::fake([
        'graph.facebook.com/*' => Http::response(['events_received' => 1]),
        'www.google-analytics.com/*' => Http::response('', 204),
        'business-api.tiktok.com/*' => Http::response(['code' => 0, 'message' => 'OK']),
    ]);
});

function modeOrder(array $context = []): Order
{
    return app(PlaceOrder::class)->handle(new OrderRequest(
        checkoutToken: (string) Str::uuid(),
        items: [['product_id' => test()->product->id, 'variant_id' => null, 'quantity' => 1]],
        name: 'Rahim Uddin', phone: '01712345678', address: 'House 1, Road 1',
        districtId: District::query()->where('name', 'Dhaka')->value('id'), thanaId: null,
        trackingContext: $context,
    ));
}

it('reads the GA4 session id from both cookie formats', function () {
    expect(Ga4Session::id('GS1.1.1700000000.3.1.1700000900.0.0.0'))->toBe('1700000000')
        ->and(Ga4Session::id('GS2.1.s1765000000$o3$g1$t1765000900$j60$l0$h0'))->toBe('1765000000')
        ->and(Ga4Session::id('nonsense'))->toBeNull()
        ->and(Ga4Session::cookieName('G-ABC1234'))->toBe('_ga_ABC1234');

    $this->withHeader('Cookie', '_ga_ABC1234=GS2.1.s1765000000$o3$g1; other=1')->get('/');
    expect(Ga4Session::current())->toBe('1765000000');
});

it('sends the GA4 purchase with the visitor session, IP and browser', function () {
    modeOrder(['ga' => 'GA1.1.987654.1700000000', 'ga_session' => '1765000000', 'ip' => '203.0.113.5', 'user_agent' => 'Mozilla/5.0 Test']);

    Http::assertSent(fn (Request $r) => str_contains($r->url(), 'google-analytics.com/mp/collect')
        && $r['client_id'] === '987654.1700000000'
        && $r['ip_override'] === '203.0.113.5'
        && $r['user_agent'] === 'Mozilla/5.0 Test'
        && isset($r['timestamp_micros'])
        && $r['events'][0]['params']['session_id'] === '1765000000');
});

it('sends nothing from the shop server when a server GTM container does the sending, or when it is off', function (string $mode) {
    settings()->set('tracking.server_mode', $mode);
    settings()->set('tracking.sgtm_url', 'https://ss.myshop.com');

    expect(ServerMode::sendsDirect())->toBeFalse()->and(Tracking::serverEnabled('meta'))->toBeFalse();
    modeOrder();
    $this->get('/products/honey')->assertOk();

    expect(TrackingEvent::query()->count())->toBe(0);
    Http::assertNothingSent();
})->with(['sgtm', 'off']);

it('loads Google scripts from the server container and fills the dataLayer in server GTM mode', function () {
    settings()->set('tracking.server_mode', 'sgtm');
    settings()->set('tracking.sgtm_url', 'https://ss.myshop.com');
    settings()->set('tracking.gtm_id', 'GTM-ABCD123');
    settings()->set('tracking.gtm_enabled', true);

    $this->get('/')->assertOk()
        ->assertSee("j.src='https://ss.myshop.com/gtm.js?id='", false)
        ->assertSee('https://ss.myshop.com/gtag/js?id=G-ABC1234', false)
        ->assertSee("server_container_url:'https://ss.myshop.com'", false)
        ->assertSee('"ga4Purchase":true', false)
        ->assertDontSee('www.googletagmanager.com', false);
});

it('gives a server container the shopper details hashed the way Meta wants them (TRK-080)', function () {
    settings()->set('tracking.gtm_id', 'GTM-ABCD123');
    settings()->set('tracking.gtm_enabled', true);
    $known = ['hs_match' => ['phone' => '01712345678', 'name' => 'Karim Mia']];

    // Built-in sending: nothing extra in the page.
    $this->withSession($known)->get('/')->assertOk()->assertDontSee('meta_user_data', false);

    settings()->set('tracking.server_mode', 'sgtm');
    settings()->set('tracking.sgtm_url', 'https://ss.myshop.com');
    $this->withSession($known)->get('/')->assertOk()
        ->assertSee('meta_user_data', false)
        ->assertSee('"ph":"'.hash('sha256', '8801712345678').'"', false)                     // Meta: no "+"
        ->assertSee('"sha256_phone_number":"'.hash('sha256', '+8801712345678').'"', false)   // Google: with "+"
        ->assertDontSee('01712345678', false);
});

it('loads Google scripts through the Cloudflare gateway path, and still sends from the shop server', function () {
    settings()->set('tracking.server_mode', 'cloudflare');
    settings()->set('tracking.gateway_path', '/metrics');
    settings()->set('tracking.gtm_id', 'GTM-ABCD123');
    settings()->set('tracking.gtm_enabled', true);

    $this->get('/')->assertOk()
        ->assertSee("j.src='/metrics/?id='", false)
        ->assertSee('<script async src="/metrics/"></script>', false)
        ->assertSee('"ga4Purchase":false', false);
    expect(Tracking::serverEnabled('meta'))->toBeTrue();

    settings()->set('tracking.gateway_path', null); // Cloudflare changes the scripts itself
    $this->get('/')->assertSee('https://www.googletagmanager.com/gtag/js?id=G-ABC1234', false);
});

it('copies shop events to TikTok from the server with the browser event id', function () {
    $this->withHeader('User-Agent', 'Mozilla/5.0 (Linux; Android 14) Chrome/130')->withUnencryptedCookie('_ttp', 'ttp123')->get('/products/honey')->assertOk();

    Http::assertSent(fn (Request $r) => str_contains($r->url(), 'tiktok.com/open_api/v1.3/event/track')
        && $r->header('Access-Token') === ['tt-token']
        && $r['event_source_id'] === 'CABCDEFGHIJ123'
        && $r['data'][0]['event'] === 'ViewContent'
        && str_starts_with($r['data'][0]['event_id'], 'viewcontent.')
        && $r['data'][0]['user']['ttp'] === 'ttp123'
        && $r['data'][0]['properties']['contents'][0]['content_id'] === 'HNY-1');
});

it('sends no TikTok copies when the switch is off', function () {
    settings()->set('tracking.tiktok_events_all', false);
    $this->withHeader('User-Agent', 'Mozilla/5.0 (Linux; Android 14) Chrome/130')->get('/products/honey')->assertOk();
    Http::assertNotSent(fn (Request $r) => str_contains($r->url(), 'tiktok.com'));
});

it('gives Google only hashed shopper details', function () {
    $this->withSession(['hs_match' => ['phone' => '01712345678', 'email' => 'Rahim@Example.com', 'name' => 'Md. Rahim Uddin']])->get('/')
        ->assertOk()
        ->assertSee(hash('sha256', '+8801712345678'), false)
        ->assertSee(hash('sha256', 'rahim@example.com'), false)
        ->assertDontSee('01712345678', false)->assertDontSee('ahim@', false);
});

it('labels an order placed in an AI agent browser', function () {
    $this->withHeader('User-Agent', 'Mozilla/5.0 Chrome/130 Claude-Agent/1.0')->get('/');
    $order = modeOrder(Tracking::context());

    expect(OrderSource::of($order)['label'])->toBe('AI agent · Claude');
    expect(OrderSource::of(modeOrder(['utm' => []]))['key'])->toBe('web');
});

it('lets permitted staff choose the server mode and checks the addresses', function () {
    $page = Livewire::actingAs(staff(Role::Admin))->test(TrackingSettings::class);

    $page->set('serverMode', 'sgtm')->set('sgtmUrl', 'javascript:alert(1)')->call('save')->assertHasErrors('sgtmUrl');
    $page->set('sgtmUrl', 'ss.myshop.com/')->set('tiktokAll', false)->call('save')->assertHasNoErrors();
    expect(settings('tracking.server_mode'))->toBe('sgtm')->and(settings('tracking.sgtm_url'))->toBe('https://ss.myshop.com')
        ->and(settings('tracking.tiktok_events_all'))->toBeFalse();

    $page->set('serverMode', 'cloudflare')->set('gatewayPath', '/bad path"')->call('save')->assertHasErrors('gatewayPath');
    $page->set('gatewayPath', 'metrics')->call('save')->assertHasNoErrors();
    expect(settings('tracking.gateway_path'))->toBe('/metrics')->and(ServerMode::current())->toBe('cloudflare');

    $page->set('serverMode', 'nonsense')->call('save')->assertHasErrors('serverMode');
    Livewire::actingAs(staff(Role::Sales))->test(TrackingSettings::class)->assertForbidden();
});

it('hands every event to Cloudflare Zaraz and loads or sends nothing itself in Zaraz mode (TRK-079)', function () {
    settings()->set('tracking.server_mode', 'zaraz');
    $order = modeOrder();

    $page = $this->get('/products/honey')->assertOk()->getContent();
    expect($page)->toContain('"zaraz":{')->toContain('"Purchase":"Order Completed"')->toContain('"ViewContent"')
        ->not->toContain('fbevents.js')->not->toContain('googletagmanager.com')->not->toContain('analytics.tiktok.com')
        ->not->toContain('HS_ZARAZ_USER');

    // Phone and name stay in the shop unless the owner allows it (a Google tool in Zaraz gets them as plain text).
    $this->get(route('orders.thanks', ['order' => $order->order_number, 'key' => $order->tracking_key]))->assertOk()
        ->assertDontSee('"ph":"8801712345678"', false)->assertSee('purchase.'.$order->order_number, false);
    settings()->set('tracking.zaraz_details', true);
    $this->get(route('orders.thanks', ['order' => $order->order_number, 'key' => $order->tracking_key]))->assertOk()
        ->assertSee('"ph":"8801712345678"', false)->assertSee('purchase.'.$order->order_number, false);

    expect(TrackingEvent::query()->count())->toBe(0)->and(array_diff(array_keys(Tracking::ZARAZ_EVENTS), array_keys(Tracking::EVENTS)))->toBe([]);
    Http::assertNothingSent();

    Livewire::actingAs(staff(Role::Admin))->test(TrackingSettings::class)->assertSee('Cloudflare Zaraz')->call('save')->assertHasNoErrors();
    expect(ServerMode::usesZaraz())->toBeTrue();
});

it('sends every shop event to every method: the ones GTM needs have a name there too (TRK-081)', function () {
    foreach (Tracking::EVENTS as $name => [, $ga]) {
        expect($name === 'PageView' || filled($ga))->toBeTrue($name.' would never reach a server container');
    }

    settings()->set('tracking.server_mode', 'sgtm');
    settings()->set('tracking.sgtm_url', 'https://ss.myshop.com');
    settings()->set('tracking.gtm_id', 'GTM-ABCD123');
    settings()->set('tracking.gtm_enabled', true);
    $this->get('/')->assertDontSee('hs_page_view', false); // one more request per page: only when asked for
    settings()->set('tracking.meta_capi_pageview', true);
    $this->get('/')->assertSee("event:'hs_page_view'", false)->assertSee("meta_event:'PageView'", false);
});

it('gives an event the shopper details typed a moment ago, in the form each method needs (TRK-082)', function () {
    settings()->set('tracking.gtm_id', 'GTM-ABCD123');
    settings()->set('tracking.gtm_enabled', true);
    expect(Tracking::shopEvent('Lead', []))->not->toHaveKey('user'); // nothing known yet

    request()->setLaravelSession(session()->driver());
    session(['hs_match' => ['phone' => '01712345678', 'name' => 'Karim Mia', 'district_id' => District::query()->where('name', 'Dhaka')->value('id')]]);
    settings()->set('tracking.server_mode', 'sgtm');
    settings()->set('tracking.sgtm_url', 'https://ss.myshop.com');
    $user = Tracking::shopEvent('Lead', [])['user'];
    expect($user['meta']['ph'])->toBe(hash('sha256', '8801712345678'))
        ->and($user['google']['sha256_phone_number'])->toBe(hash('sha256', '+8801712345678'))
        ->and(json_encode($user))->not->toContain('1712345678');

    settings()->set('tracking.server_mode', 'zaraz');
    expect(Tracking::shopEvent('Lead', []))->not->toHaveKey('user'); // Zaraz would give them to Google as plain text
    settings()->set('tracking.zaraz_details', true);
    expect(Tracking::shopEvent('Lead', [])['user'])->toBe(['zaraz' => ['ph' => '8801712345678', 'fn' => 'karim', 'ln' => 'mia', 'ct' => 'dhaka', 'st' => 'dhaka', 'country' => 'bd']]);
});

it('reports refunds and sales approved later from the shop server when the browser cannot (TRK-083)', function (string $mode) {
    settings()->set('tracking.server_mode', $mode);
    settings()->set('tracking.sgtm_url', 'https://ss.myshop.com');
    settings()->set('tracking.purchase_trigger', 'confirmed');
    $order = modeOrder();
    expect(TrackingEvent::query()->count())->toBe(0);

    app(OrderStatusService::class)->transition($order, OrderStatus::Confirmed);
    expect(TrackingEvent::query()->where('event_name', 'Purchase')->pluck('platform')->sort()->values()->all())->toBe(['ga4', 'meta', 'tiktok'])
        ->and(TrackingEvent::query()->where('platform', 'meta')->value('event_id'))->toBe('purchase.'.$order->order_number);

    // The thank-you page opened again does not report the same sale a second time.
    $this->get(route('orders.thanks', ['order' => $order->order_number, 'key' => $order->tracking_key]))->assertOk()
        ->assertDontSee('purchase.'.$order->order_number, false)->assertDontSee('placed.'.$order->order_number, false);

    app(ServerTracker::class)->refund($order->fresh(), 50000, 'RF1');
    expect(TrackingEvent::query()->where('event_name', 'Refund')->pluck('platform')->sort()->values()->all())->toBe(['ga4', 'meta']);
})->with(['zaraz', 'sgtm']);

it('keeps gtag events out of the Tag Manager list, so no event is taken twice (TRK-085)', function () {
    $this->get('/')->assertSee('gtag/js?id=G-ABC1234"', false)->assertDontSee('hsGtag', false); // no Tag Manager: the usual list

    settings()->set('tracking.gtm_id', 'GTM-ABC123');
    settings()->set('tracking.gtm_enabled', true);
    $this->get('/')->assertSee('gtag/js?id=G-ABC1234&amp;l=hsGtag', false)
        ->assertSee('function gtag(){window.hsGtag.push(arguments);}', false)
        ->assertSee("dataLayer.push(arguments);})('consent'", false); // Tag Manager still hears the consent
});

it('gives GA4 the hashed buyer with a server purchase (TRK-084)', function () {
    modeOrder();
    Http::assertSent(fn (Request $r) => str_contains($r->url(), 'google-analytics.com/mp/collect')
        && $r['user_data']['sha256_phone_number'] === hash('sha256', '+8801712345678')
        && ! array_key_exists('item_variant', $r['events'][0]['params']['items'][0]) // Google refuses an empty size
        && ! str_contains($r->body(), '1712345678'));
});
