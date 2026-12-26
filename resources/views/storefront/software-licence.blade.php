{{--
    Software & licence: names the software and its author and links to the licence and the source code
    (NOTICE; AGPL-3.0 sections 7(b) and 13). Required: do not remove this page.
    A fixed page: listed in the sitemap only, not in the shop's menus and not editable in the admin.
--}}
@php
    use App\Domain\Content\SoftwareCredit;
    $shop = settings('business.name', config('app.name'));
@endphp
<x-layouts.store :title="__('Software & licence')" :description="$shop.'. '.SoftwareCredit::line().'.'" :canonical="route('software-licence')">
    <x-slot:head>
        <script type="application/ld+json">{!! json_encode(SoftwareCredit::schema(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!}</script>
    </x-slot:head>
    <div class="mx-auto max-w-3xl px-4 py-8 sm:px-6 sm:py-12">
        <h1 class="text-2xl font-bold text-stone-900 sm:text-3xl">{{ __('Software & licence') }}</h1>
        <div class="mt-6 space-y-3 leading-relaxed text-stone-700 [&_a]:text-brand [&_a]:underline">
            <x-attribution class="!text-lg font-semibold text-stone-900" />
            <p>{{ __(':shop runs on HelloSquare, free and open-source shop software. The shop itself is run by its owner, not by the makers of HelloSquare.', ['shop' => $shop]) }}</p>
            <p>{{ __('HelloSquare is shared under the GNU Affero General Public License, version 3. Anyone may use, study, change and share it under that licence.') }}</p>
            <ul class="list-disc space-y-2 pl-6">
                <li><a href="{{ SoftwareCredit::sourceUrl() }}" target="_blank" rel="noopener">{{ __('Source code') }}</a></li>
                <li><a href="https://www.gnu.org/licenses/agpl-3.0.html" target="_blank" rel="noopener">{{ __('Licence text') }}</a></li>
            </ul>
        </div>
    </div>
</x-layouts.store>
