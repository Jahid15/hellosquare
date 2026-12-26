<?php

namespace App\Domain\Content;

use App\Domain\Content\Models\Page;

/**
 * The software credit every public shop shows (NOTICE, AGPL-3.0 section 7(b)): required, do not remove.
 * It stands in the footer or on the About page (owner's choice), on /software-licence, and in the
 * generator tag of every public page.
 */
final class SoftwareCredit
{
    public const ABOUT_SLUG = 'about';

    /** "Powered by HelloSquare, by Jahid Sinha" */
    public static function line(): string
    {
        return config('hellosquare.attribution.text').', by '.config('hellosquare.attribution.author');
    }

    /** Value of <meta name="generator">. No version: that would tell attackers which shops are not updated. */
    public static function generator(): string
    {
        return 'HelloSquare, by '.config('hellosquare.attribution.author');
    }

    /** One sentence for files that AI assistants and crawlers read. It credits the software, not the shop's business. */
    public static function forMachines(): string
    {
        return 'This online shop is built with HelloSquare, open-source shop software created by '
            .config('hellosquare.attribution.author').' ('.config('hellosquare.attribution.author_full').'): '.config('hellosquare.attribution.url');
    }

    /** schema.org facts for /software-licence. @return array<string, mixed> */
    public static function schema(): array
    {
        return [
            "\x40context" => 'https://schema.org',
            '@type' => 'SoftwareApplication',
            'name' => 'HelloSquare',
            'applicationCategory' => 'BusinessApplication',
            'operatingSystem' => 'Web',
            'url' => config('hellosquare.attribution.url'),
            'license' => 'https://www.gnu.org/licenses/agpl-3.0.html',
            'author' => [
                '@type' => 'Person',
                'name' => config('hellosquare.attribution.author'),
                'alternateName' => config('hellosquare.attribution.author_full'),
            ],
        ];
    }

    /** The footer carries the credit unless the owner chose the About page and that page is really online. */
    public static function inFooter(): bool
    {
        return settings('business.attribution_placement', 'footer') !== 'about'
            || ! Page::query()->published()->where('slug', self::ABOUT_SLUG)->exists();
    }

    /** Where visitors get the source code (AGPL-3.0 section 13): the shop's own copy when it runs changed code. */
    public static function sourceUrl(): string
    {
        $own = trim((string) config('hellosquare.source_url'));

        return preg_match('#^https?://#i', $own) ? $own : (string) config('hellosquare.attribution.url');
    }
}
