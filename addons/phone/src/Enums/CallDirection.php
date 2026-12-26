<?php

namespace HelloSquare\Addons\Phone\Enums;

enum CallDirection: string
{
    case Incoming = 'in';
    case Outgoing = 'out';

    public function label(): string
    {
        return $this === self::Incoming ? 'Incoming' : 'Outgoing';
    }
}
