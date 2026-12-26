<?php

namespace HelloSquare\Addons\Phone;

/** The office phone's permissions (registered with the core in PhoneServiceProvider). */
final class PhonePermission
{
    public const USE = 'phone.use';

    public const VIEW_ALL = 'calls.view-all';

    public const MANAGE = 'phone.manage';
}
