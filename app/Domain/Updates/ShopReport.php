<?php

namespace App\Domain\Updates;

use App\Domain\Settings\AppMode;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Tells the HelloSquare project that a shop is online: the shop's public address and the HelloSquare
 * version, nothing else (no orders, customers, staff, settings or keys). On by default and described in
 * README.md; HELLOSQUARE_REPORT_SHOP=false in .env turns it off. Only real shops on a public https
 * address report; never a demo or a local copy. A failure is ignored: it must never disturb the shop.
 */
class ShopReport
{
    public const SENT_KEY = 'shop-report.sent';

    /** Says it again after this many days, so the project knows the shop is still online. */
    public const REPEAT_DAYS = 7;

    /** @return array{site: string, version: string}|null exactly what is sent, or null when nothing may be sent */
    public function payload(): ?array
    {
        if (! config('hellosquare.registry.enabled') || AppMode::isDemo() || config('hellosquare.setup')) {
            return null;
        }
        $url = (string) (settings('site.url') ?: config('app.url'));
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $public = parse_url($url, PHP_URL_SCHEME) === 'https'
            && preg_match('/^(?:[a-z0-9-]+\.)+[a-z][a-z0-9-]+$/', $host)
            && ! preg_match('/\.(test|local|localhost|example|invalid|internal)$/', $host);

        return $public ? ['site' => 'https://'.$host, 'version' => trim((string) @file_get_contents(base_path('VERSION')))] : null;
    }

    /** True when the project was told now. */
    public function send(): bool
    {
        $to = (string) config('hellosquare.registry.url');
        $payload = $this->payload();
        if ($payload === null || ! str_starts_with($to, 'https://') || Cache::get(self::SENT_KEY) === $payload) {
            return false;
        }
        try {
            $ok = Http::connectTimeout(5)->timeout(10)->withUserAgent('HelloSquare')->withoutRedirecting()->post($to, $payload)->successful();
        } catch (Throwable) {
            return false;
        }
        if ($ok) {
            Cache::put(self::SENT_KEY, $payload, now()->addDays(self::REPEAT_DAYS));
        }

        return $ok;
    }
}
