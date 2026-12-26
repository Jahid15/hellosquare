<?php

namespace App\Domain\Tracking;

/**
 * How the shop does server-side tracking (Settings → Tracking & pixels, D-058):
 *
 *  - builtin     the shop's own server sends events straight to Meta, GA4 and TikTok
 *                (default; free; needs nothing else),
 *  - cloudflare  the same, plus Google's scripts are loaded through the shop's own domain with
 *                Cloudflare's free "Google tag gateway" (fewer events lost to ad blockers),
 *  - zaraz       Cloudflare Zaraz sends: the browser tells Zaraz on the shop's own domain, and
 *                Cloudflare's servers tell Meta, TikTok and Google (tools are set up in Cloudflare);
 *                the shop loads no pixels and sends nothing itself,
 *  - sgtm        a server-side Google Tag Manager container (Stape or self-hosted) does the
 *                sending: the shop loads GTM from it, fills the dataLayer and sends nothing itself,
 *  - off         browser pixels only.
 *
 * Only one sender at a time, so a sale is never reported twice from two servers.
 */
final class ServerMode
{
    public const BUILTIN = 'builtin';

    public const CLOUDFLARE = 'cloudflare';

    public const ZARAZ = 'zaraz';

    public const SGTM = 'sgtm';

    public const OFF = 'off';

    public const ALL = [self::BUILTIN, self::CLOUDFLARE, self::ZARAZ, self::SGTM, self::OFF];

    public static function current(): string
    {
        $mode = (string) settings('tracking.server_mode', self::BUILTIN);

        return in_array($mode, self::ALL, true) ? $mode : self::BUILTIN;
    }

    /** Does the shop's own server send events to the ad platforms? */
    public static function sendsDirect(): bool
    {
        return in_array(self::current(), [self::BUILTIN, self::CLOUDFLARE], true);
    }

    /** Cloudflare Zaraz is the only sender: no pixels in the page, no sending from the shop's server. */
    public static function usesZaraz(): bool
    {
        return self::current() === self::ZARAZ;
    }

    /** Zaraz or a server GTM container: they send what the browser tells them, and hear of nothing else. */
    public static function browserReports(): bool
    {
        return in_array(self::current(), [self::ZARAZ, self::SGTM], true);
    }

    /** Cloudflare Google tag gateway: the path on the shop's own domain, e.g. "/metrics" (manual setup only). */
    public static function gatewayPath(): ?string
    {
        if (self::current() !== self::CLOUDFLARE) {
            return null;
        }

        return self::cleanPath((string) settings('tracking.gateway_path', ''));
    }

    /** Server GTM container address, e.g. "https://ss.myshop.com" (no slash at the end). */
    public static function containerUrl(): ?string
    {
        if (self::current() !== self::SGTM) {
            return null;
        }

        return self::cleanUrl((string) settings('tracking.sgtm_url', ''));
    }

    /** Where the browser loads Google Tag Manager from. */
    public static function gtmScript(): string
    {
        if ($url = self::containerUrl()) {
            return $url.'/gtm.js?id=';
        }
        if ($path = self::gatewayPath()) {
            return $path.'/?id=';
        }

        return 'https://www.googletagmanager.com/gtm.js?id=';
    }

    /**
     * The list the Google tag reads its events from. Beside Tag Manager it gets its own: Tag Manager
     * would take every gtag event as one more event of its own, with the details (and id) of the one before.
     */
    public static function gtagLayer(bool $withTagManager): string
    {
        return $withTagManager && (self::containerUrl() || ! self::gatewayPath()) ? 'hsGtag' : 'dataLayer';
    }

    /** Where the browser loads the Google tag (GA4 / Google Ads) from. */
    public static function gtagScript(string $tagId, string $layer = 'dataLayer'): string
    {
        $l = $layer === 'dataLayer' ? '' : '&l='.$layer;
        if ($url = self::containerUrl()) {
            return $url.'/gtag/js?id='.$tagId.$l;
        }
        if ($path = self::gatewayPath()) {
            return $path.'/'; // the gateway already knows the tag ID (set in Cloudflare)
        }

        return 'https://www.googletagmanager.com/gtag/js?id='.$tagId.$l;
    }

    public static function cleanPath(string $path): ?string
    {
        $path = '/'.trim(trim($path), '/');

        return preg_match('#^/[A-Za-z0-9][A-Za-z0-9_\-]{0,39}$#', $path) ? $path : null;
    }

    public static function cleanUrl(string $url): ?string
    {
        $url = rtrim(trim($url), '/');
        if ($url !== '' && ! str_contains($url, '://')) {
            $url = 'https://'.$url;
        }

        // https only, a host name with an optional path; nothing that could break out of a script tag.
        return preg_match('#^https://[A-Za-z0-9.\-]{3,190}(/[A-Za-z0-9_\-/]{0,60})?$#', $url) ? $url : null;
    }
}
