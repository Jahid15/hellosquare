<?php

// The software credit (NOTICE, AGPL-3.0 section 7(b)): footer or About page, /software-licence, generator tag.

use App\Domain\Access\Role;
use App\Domain\Catalog\ProductLinks;
use App\Domain\Content\Models\Page;
use App\Domain\Content\SoftwareCredit;
use App\Domain\Settings\SiteSettings;

const CREDIT_LINE = 'Powered by HelloSquare, by Jahid Sinha';

/** What a visitor reads: tags removed, spaces joined. */
function visibleText(string $html): string
{
    return trim((string) preg_replace('/\s+/', ' ', strip_tags((string) preg_replace('#<(script|style|head)\b.*?</\1>#s', '', $html))));
}

it('shows the credit in the footer, without a link to the software page', function () {
    $html = $this->get('/shop')->assertOk()->assertDontSee('software-licence', false)->getContent();

    expect(visibleText($html))->toContain(CREDIT_LINE);
});

it('moves the credit to the About page when the owner chose that', function () {
    Page::query()->create(['title' => 'About us', 'slug' => 'about', 'body' => '<p>Hello</p>', 'is_published' => true]);
    settings()->set('business.attribution_placement', 'about');

    expect(visibleText($this->get('/shop')->assertOk()->getContent()))->not->toContain(CREDIT_LINE);
    expect(visibleText($this->get('/pages/about')->assertOk()->getContent()))->toContain(CREDIT_LINE);
});

it('keeps the credit in the footer when the About page is missing or not published', function () {
    settings()->set('business.attribution_placement', 'about');
    expect(visibleText($this->get('/shop')->assertOk()->getContent()))->toContain(CREDIT_LINE);

    Page::query()->create(['title' => 'About us', 'slug' => 'about', 'body' => '<p>Hello</p>', 'is_published' => false]);
    expect(visibleText($this->get('/shop')->assertOk()->getContent()))->toContain(CREDIT_LINE);
});

it('shows the software page with the licence and the source code', function () {
    $html = $this->get('/software-licence')->assertOk()
        ->assertSee('https://www.gnu.org/licenses/agpl-3.0.html', false)
        ->assertSee(config('hellosquare.attribution.url'), false)->getContent();

    expect(visibleText($html))->toContain(CREDIT_LINE);
});

it('links to the source code of a changed version, web addresses only', function () {
    config(['hellosquare.source_url' => 'https://example.com/my-shop-code']);
    $this->get('/software-licence')->assertSee('href="https://example.com/my-shop-code"', false);

    config(['hellosquare.source_url' => 'javascript:alert(1)']);
    expect(SoftwareCredit::sourceUrl())->toBe(config('hellosquare.attribution.url'));
});

it('names the software in the generator tag without the version', function (string $path) {
    $this->get($path)->assertOk()->assertSee('<meta name="generator" content="HelloSquare, by Jahid Sinha">', false);
})->with(['/', '/shop', '/software-licence']);

it('keeps the credit and the generator tag while the shop is closed', function () {
    settings()->set('shop.open', false);

    $html = $this->get('/')->assertStatus(503)->assertSee('name="generator"', false)->getContent();
    expect(visibleText($html))->toContain(CREDIT_LINE);
});

it('lists the software page in the sitemap', function () {
    config(['hellosquare.mode' => 'production']);

    $this->get('/sitemap.xml')->assertOk()->assertSee(route('software-licence'), false);
});

it('keeps the address of the software page free', function () {
    expect(ProductLinks::isReserved('software-licence'))->toBeTrue()
        ->and(SiteSettings::RESERVED_PATHS)->toContain('software-licence');
});

it('names the software on the staff sign-in page', function () {
    expect(visibleText($this->get(route('login'))->assertOk()->assertSee('name="generator"', false)->getContent()))->toContain(CREDIT_LINE);
});

it('does not list the software page in the admin', function () {
    $this->actingAs(staff(Role::SuperAdmin));

    foreach (['admin.content.pages', 'admin.settings.business', 'admin.settings.storefront'] as $name) {
        $this->get(route($name))->assertOk()->assertDontSee('software-licence', false)->assertDontSee('Software & licence');
    }
});

it('credits the software and its author in the files AI assistants and crawlers read', function () {
    config(['hellosquare.mode' => 'production']);
    $credit = 'built with HelloSquare, open-source shop software created by Jahid Sinha (Jahid Ibna Sinha)';

    foreach (['/llms.txt', '/robots.txt', '/humans.txt', '/agent/v1'] as $path) {
        $this->get($path)->assertOk()->assertSee($credit, false);
    }
    // In robots.txt it is a comment, so crawlers' rules stay as they were.
    expect($this->get('/robots.txt')->getContent())->toStartWith('# ')->toContain("\nUser-agent: *\n");

    preg_match_all('#<script type="application/ld\+json">(.*?)</script>#s', $this->get('/software-licence')->getContent(), $found);
    $software = collect($found[1])->map(fn ($json) => json_decode($json, true))->firstWhere('@type', 'SoftwareApplication');
    expect($software['author'])->toMatchArray(['name' => 'Jahid Sinha', 'alternateName' => 'Jahid Ibna Sinha'])
        ->and($software)->toHaveKey('@context');
});
