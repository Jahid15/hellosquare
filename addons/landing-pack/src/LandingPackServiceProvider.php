<?php

namespace HelloSquare\Addons\LandingPack;

use App\Addons\AddonServiceProvider;

final class LandingPackServiceProvider extends AddonServiceProvider
{
    protected string $slug = 'landing-pack';

    public function boot(): void
    {
        $this->bootAddon();
        foreach (Templates::all() as $key => $template) {
            $this->hooks()->landingTemplate($key, $template);
        }
    }
}
