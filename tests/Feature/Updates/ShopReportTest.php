<?php

// A shop tells the project it is online: address and version only, real shops only.

use App\Domain\Updates\ShopReport;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    config(['hellosquare.mode' => 'production', 'app.url' => 'https://shop.example.com',
        'hellosquare.registry' => ['enabled' => true, 'url' => 'https://registry.example.com/shop']]);
});

it('sends the address and the version, nothing else, once a week', function () {
    Http::fake(['*' => Http::response('', 204)]);

    expect(app(ShopReport::class)->send())->toBeTrue()->and(app(ShopReport::class)->send())->toBeFalse();
    Http::assertSentCount(1);
    Http::assertSent(fn ($r) => $r->url() === 'https://registry.example.com/shop'
        && $r->data() === ['site' => 'https://shop.example.com', 'version' => trim(file_get_contents(base_path('VERSION')))]);

    $this->travel(8)->days();
    expect(app(ShopReport::class)->send())->toBeTrue();
});

it('sends again at once when the shop gets another address', function () {
    Http::fake(['*' => Http::response('', 204)]);
    app(ShopReport::class)->send();
    settings()->set('site.url', 'https://new.example.com');

    expect(app(ShopReport::class)->send())->toBeTrue();
});

it('sends nothing from a demo, a local copy, or a shop that switched it off', function (array $config) {
    Http::fake();
    config($config);

    expect(app(ShopReport::class)->send())->toBeFalse();
    Http::assertNothingSent();
})->with([
    'demo' => [['hellosquare.mode' => 'demo']],
    'switched off' => [['hellosquare.registry.enabled' => false]],
    'no receiver' => [['hellosquare.registry.url' => '']],
    'local' => [['app.url' => 'http://127.0.0.1:8080']],
    'local name' => [['app.url' => 'https://shop.test']],
    'ip address' => [['app.url' => 'https://127.0.0.1']],
]);

it('never disturbs the shop when the project cannot be reached', function () {
    Http::fake(fn () => throw new ConnectionException('down'));
    $this->artisan('hellosquare:report-shop')->assertSuccessful()->expectsOutput('Nothing sent.');

    Http::fake(['*' => Http::response('', 500)]);
    expect(app(ShopReport::class)->send())->toBeFalse();
});

it('shows what would be sent', function () {
    Http::fake();
    $this->artisan('hellosquare:report-shop --show')->assertSuccessful()->expectsOutputToContain('"site":"https://shop.example.com"');
    Http::assertNothingSent();
});
