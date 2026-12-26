<?php

namespace HelloSquare\Addons\PrintPack;

use App\Addons\AddonServiceProvider;

final class PrintPackServiceProvider extends AddonServiceProvider
{
    protected string $slug = 'print-pack';

    public function boot(): void
    {
        $this->bootAddon();
        foreach (Designs::rows() as $row) {
            $this->hooks()->printDesign($row, 'print-pack::designs.'.$row[0]);
        }
    }
}
