<?php

use App\Domain\Access\Role;
use App\Domain\Landing\LandingTemplates;
use App\Domain\Landing\Models\LandingPage;
use App\Domain\Landing\SectionTypes;
use App\Livewire\Admin\Landing\Create as LandingCreate;
use HelloSquare\Addons\LandingPack\Templates;
use Livewire\Livewire;

it('adds the five designed templates', function () {
    foreach (['health', 'fashion', 'gadget', 'beauty', 'story'] as $key) {
        expect(LandingTemplates::exists($key))->toBeTrue($key)
            ->and(LandingTemplates::sections($key))->not->toBeEmpty();
    }
});

it('creates a page from a pack template', function () {
    Livewire::actingAs(staff(Role::Manager))->test(LandingCreate::class)
        ->set('title', 'Herbal oil')->set('template', 'health')->call('create')
        ->assertHasNoErrors()->assertRedirect();

    expect(LandingPage::query()->where('title', 'Herbal oil')->sole()->sections()->pluck('type')->all())
        ->toContain('hero', 'order_form', 'faq');
});

it('uses only real block options, a page font, and never animates the order form', function (string $key) {
    foreach (Templates::all()[$key]['sections'] as $section) {
        $data = SectionTypes::defaults($section['type']);
        expect(array_diff_key($section['data'] ?? [], $data))->toBe([])
            ->and(array_diff_key($section['design'], $data['design']))->toBe([]);
    }

    $sections = collect(LandingTemplates::sections($key));
    foreach ($sections as $i => $section) {
        $rules = SectionTypes::rules($section['type'], 'data');
        // Photos and the video link are the owner's to add.
        expect(validator(['data' => $section['data']], $rules)->errors()->all())->toBe([], $key.' block '.$i);
    }
    expect($sections->pluck('type')->all())->toContain('headline', 'order_form')
        ->and($sections->pluck('data.design.font')->unique()->count())->toBe(1)
        ->and($sections->firstWhere('type', 'order_form')['data']['design']['animate'])->toBe('none')
        ->and($sections->pluck('data.design.animate')->all())->toContain('up');
})->with(['health', 'fashion', 'gadget', 'beauty', 'story']);
