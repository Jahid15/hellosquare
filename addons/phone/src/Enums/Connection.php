<?php

namespace HelloSquare\Addons\Phone\Enums;

/** The way a staff line reaches the phone network. Each has its own settings, so both can be used at once. */
enum Connection: string
{
    /** An IP number (096…) from a VoIP company, reached through the phone bridge. */
    case IpNumber = 'ip';

    /** An office phone system that browsers can sign in to: Asterisk, FreePBX, EcomDrive VoiceDrive… */
    case Pbx = 'pbx';

    public function label(): string
    {
        return match ($this) {
            self::IpNumber => 'IP number',
            self::Pbx => 'PBX',
        };
    }

    /** Shown before the line's number: "IP 09600000000", "Ext. 101". */
    public function prefix(): string
    {
        return $this === self::IpNumber ? 'IP' : 'Ext.';
    }

    public function serverKey(): string
    {
        return $this === self::IpNumber ? 'phone.ip_ws_server' : 'phone.ws_server';
    }

    public function domainKey(): string
    {
        return $this === self::IpNumber ? 'phone.ip_sip_domain' : 'phone.sip_domain';
    }
}
