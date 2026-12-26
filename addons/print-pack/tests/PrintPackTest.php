<?php

use App\Domain\Access\Role;
use App\Domain\Printing\PrintDesigns;

it('adds 11 invoice and 15 sticker designs, each with its own view', function () {
    $pack = array_filter(PrintDesigns::all(), fn ($d) => str_starts_with($d['view'], 'print-pack::'));

    expect(array_filter($pack, fn ($d) => $d['kind'] === 'invoice'))->toHaveCount(11)
        ->and(array_filter($pack, fn ($d) => $d['kind'] === 'sticker'))->toHaveCount(15)
        ->and(PrintDesigns::find('invoice-15')['size'])->toBe('198.1 × 66 mm');

    foreach ($pack as $key => $d) {
        expect(view()->exists($d['view']))->toBeTrue("missing view for {$key}");
    }
});

it('previews a pack design', function () {
    $this->actingAs(staff(Role::SuperAdmin))->get(route('admin.print.preview', ['design' => 'sticker-21']))
        ->assertOk()->assertSee('HS-7K3M9Q2X')->assertSee('QR code');
});
