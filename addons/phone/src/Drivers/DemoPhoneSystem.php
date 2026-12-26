<?php

namespace HelloSquare\Addons\Phone\Drivers;

use HelloSquare\Addons\Phone\Contracts\PhoneSystem;
use HelloSquare\Addons\Phone\Data\BrowserPhoneConfig;
use HelloSquare\Addons\Phone\Models\PhoneExtension;

/**
 * A pretend phone for demo mode, local trials and tests: the browser plays every step of a
 * call (ringing, answered, ended) without any PBX, and calls are logged exactly like real ones.
 * Mock driver required by CLAUDE.md for every external service.
 */
class DemoPhoneSystem implements PhoneSystem
{
    public function key(): string
    {
        return 'demo';
    }

    public function isConfigured(): bool
    {
        return true;
    }

    public function browserConfig(PhoneExtension $extension, string $displayName): BrowserPhoneConfig
    {
        return new BrowserPhoneConfig(mode: 'demo', extension: $extension->extension, displayName: $displayName, connection: $extension->connection->value);
    }
}
