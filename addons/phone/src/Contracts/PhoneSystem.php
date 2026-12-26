<?php

namespace HelloSquare\Addons\Phone\Contracts;

use HelloSquare\Addons\Phone\Data\BrowserPhoneConfig;
use HelloSquare\Addons\Phone\Models\PhoneExtension;

/**
 * The shop's office phone system (PBX). The admin browser phone signs in to it as one staff
 * member's extension and makes / receives calls over WebRTC. Drivers:
 *  - "sip": any PBX that accepts SIP over a secure WebSocket (Asterisk/FreePBX, FreeSWITCH,
 *    EcomDrive VoiceDrive, hosted PBX services)
 *  - "demo": a pretend phone that runs in the browser only (demo mode, local trials, tests)
 */
interface PhoneSystem
{
    /** Short machine name, e.g. "sip" or "demo". */
    public function key(): string;

    /** Has the owner filled in enough to connect? */
    public function isConfigured(): bool;

    /** What one staff member's browser needs to sign in. Sent only to that staff member. */
    public function browserConfig(PhoneExtension $extension, string $displayName): BrowserPhoneConfig;
}
