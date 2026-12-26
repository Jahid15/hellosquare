<?php

use App\Domain\Access\Role;
use App\Livewire\Admin\Profile;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;

it('hands a kept message to the page once, as text, without the green box', function () {
    $html = $this->actingAs(staff(Role::Admin))->withSession(['status' => 'Saved "A" <b>x</b>'])
        ->get(adminUrl('profile'))->assertOk()->getContent();

    expect($html)->toContain('data-hs-flash data-message="Saved &quot;A&quot; &lt;b&gt;x&lt;/b&gt;"')
        ->not->toContain('banner-note good');
});

it('shows the message at once when the page stays open', function () {
    Livewire::actingAs(staff(Role::Admin, ['locale' => 'en']))->test(Profile::class)->call('saveProfile')
        ->assertHasNoErrors()->assertNoRedirect()->assertDispatched('hs-toast', message: 'Profile saved.');
    expect(session('status'))->toBeNull();
});

it('keeps a message for the next page only when the action opens another page', function () {
    $wrong = [];
    foreach (File::allFiles(app_path('Livewire/Admin')) as $file) {
        foreach (preg_split('/\n    (?=(?:public|private|protected) function )/', str_replace("\r\n", "\n", $file->getContents())) as $method) {
            foreach (array_slice(explode("session()->flash('status'", $method), 1) as $after) {
                if (! str_contains($after, '$this->redirect')) {
                    $wrong[] = $file->getFilename().': '.strtok($method, "\n");
                }
            }
        }
    }

    expect($wrong)->toBe([]);
});
