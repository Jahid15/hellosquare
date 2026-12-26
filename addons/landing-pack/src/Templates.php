<?php

namespace HelloSquare\Addons\LandingPack;

use App\Domain\Landing\LandingTemplates as T;

/**
 * More designed landing-page templates. Same format as the core's LandingTemplates (merged into its list
 * through Hooks::landingTemplate), so every block and setting stays editable.
 */
final class Templates
{
    /** @return array<string, array<string, mixed>> */
    public static function all(): array
    {
        return [
            'health' => [
                'label' => 'Health and herbal',
                'tag' => 'Health',
                'description' => 'Green and calm. Benefits as cards, a video, before/after, reviews and a call button.',
                'colors' => ['#065f46', '#10b981'],
                'settings' => ['button_color' => '#059669'],
                'sections' => self::styled('anek', [
                    ['type' => 'notice', 'data' => ['text' => 'সারা দেশে হোম ডেলিভারি • পণ্য হাতে পেয়ে টাকা দিন', 'style' => 'brand']],
                    ['type' => 'hero', 'data' => ['heading' => 'প্রাকৃতিক উপায়ে ভালো থাকুন', 'subheading' => 'মানসম্মত উপাদানে তৈরি, প্রতিদিনের ব্যবহারের জন্য সহজ ও নিরাপদ।', 'layout' => 'right', 'show_price' => true], 'design' => ['bg' => 'gradient', 'bg_color' => '#064e3b', 'bg_color2' => '#10b981']],
                    ['type' => 'trust', 'data' => ['items' => [T::COD, T::HOME, T::ORIGINAL, T::SUPPORT]]],
                    ['type' => 'features', 'data' => ['heading' => 'কেন এটি বেছে নেবেন?', 'layout' => 'cards', 'items' => [
                        ['title' => 'মানসম্মত উপাদান', 'text' => 'প্রতিটি ব্যাচ যত্ন নিয়ে তৈরি ও প্যাক করা।'],
                        ['title' => 'ব্যবহার সহজ', 'text' => 'প্যাকেটের নিয়ম মেনে প্রতিদিন ব্যবহার করুন।'],
                        ['title' => 'নিরাপদ প্যাকেজিং', 'text' => 'ভালোভাবে সিল করা, যাতে মান ঠিক থাকে।'],
                        ['title' => 'পরামর্শ ফ্রি', 'text' => 'ব্যবহার নিয়ে প্রশ্ন থাকলে আমাদের কল করুন।'],
                    ]], 'design' => ['bg' => 'soft']],
                    ['type' => 'headline', 'data' => ['eyebrow' => 'প্রতিদিনের যত্ন', 'heading' => 'ছোট একটি অভ্যাস, নিজের প্রতি যত্ন', 'highlight' => 'নিজের প্রতি যত্ন', 'subheading' => 'নিয়ম মেনে ব্যবহার করুন। প্রশ্ন থাকলে অর্ডারের আগেই আমাদের কল করুন।', 'underline' => true]],
                    ['type' => 'video', 'data' => ['heading' => 'ভিডিওতে দেখুন']],
                    ['type' => 'before_after', 'data' => ['heading' => 'ব্যবহারের আগে ও পরে']],
                    T::reviews(),
                    T::orderForm(['bg' => 'gradient', 'bg_color' => '#ecfdf5', 'bg_color2' => '#d1fae5', 'bg_angle' => 'down']),
                    T::faq([['question' => 'কতদিন ব্যবহার করতে হবে?', 'answer' => 'প্যাকেটের নির্দেশনা অনুযায়ী নিয়মিত ব্যবহার করুন। প্রশ্ন থাকলে আমাদের কল করুন।']]),
                    ['type' => 'contact', 'data' => ['heading' => 'অর্ডার বা প্রশ্নের জন্য কল করুন', 'text' => 'সকাল ১০টা থেকে রাত ১০টা পর্যন্ত আমরা ফোনে আছি।'], 'design' => ['bg' => 'brand']],
                ]),
            ],
            'fashion' => [
                'label' => 'Clothing and fashion',
                'tag' => 'Fashion',
                'description' => 'Dark and elegant. A big photo up top, a photo carousel, sizes and colours to pick.',
                'colors' => ['#111827', '#b45309'],
                'settings' => ['button_color' => '#b45309'],
                'sections' => self::styled('noto_serif', [
                    ['type' => 'notice', 'data' => ['text' => 'নতুন কালেকশন • সারা দেশে ক্যাশ অন ডেলিভারি • সীমিত স্টক', 'scroll' => true, 'style' => 'dark']],
                    ['type' => 'hero', 'data' => ['heading' => 'নতুন কালেকশন, আরামদায়ক ও স্টাইলিশ', 'subheading' => 'উন্নত মানের কাপড় আর নিখুঁত সেলাই। পছন্দের সাইজ ও রং বেছে নিন।', 'layout' => 'background', 'align' => 'center', 'show_price' => true], 'design' => ['bg' => 'dark']],
                    ['type' => 'headline', 'data' => ['eyebrow' => 'নতুন কালেকশন', 'heading' => 'যে পোশাকে নিজেকে ভালো লাগে', 'highlight' => 'নিজেকে ভালো লাগে', 'size' => 'huge'], 'design' => ['animate' => 'fade']],
                    ['type' => 'gallery', 'data' => ['heading' => 'কাছ থেকে দেখুন', 'display' => 'carousel', 'shape' => 'portrait']],
                    ['type' => 'products', 'data' => ['heading' => 'সাইজ ও রং বেছে নিন', 'layout' => 'grid']],
                    ['type' => 'image_text', 'data' => ['heading' => 'আরাম আর স্টাইল একসাথে', 'text' => 'ঘরে, অফিসে বা দাওয়াতে, যেখানে খুশি পরুন।', 'side' => 'right', 'shape' => 'portrait', 'show_button' => true], 'design' => ['heading_size' => 'large', 'animate' => 'fade']],
                    ['type' => 'features', 'data' => ['heading' => 'কেন আমাদের পোশাক?', 'layout' => 'cards', 'items' => [
                        ['title' => 'উন্নত মানের কাপড়', 'text' => 'গরমেও আরামদায়ক, পরতে নরম।'],
                        ['title' => 'নিখুঁত সেলাই', 'text' => 'প্রতিটি পিস দেখে-শুনে পাঠানো হয়।'],
                        ['title' => 'সঠিক মাপ', 'text' => 'সাইজ নিয়ে প্রশ্ন থাকলে কল করুন।'],
                        ['title' => 'সহজ এক্সচেঞ্জ', 'text' => 'সাইজ না মিললে বদলে নেওয়ার সুযোগ।'],
                    ]], 'design' => ['bg' => 'soft']],
                    ['type' => 'trust', 'data' => ['items' => [T::COD, T::HOME, T::RETURN, T::SUPPORT]]],
                    T::reviews('carousel'),
                    T::orderForm(['bg' => 'dark']),
                    T::faq([['question' => 'সাইজ না মিললে কী করব?', 'answer' => 'ডেলিভারির সময় পণ্য দেখে নিন। সাইজ না মিললে আমাদের কল করুন, আমরা বদলে দেওয়ার ব্যবস্থা করব।']]),
                ]),
            ],
            'gadget' => [
                'label' => 'Gadgets and electronics',
                'tag' => 'Gadget',
                'description' => 'Dark blue and modern. Video first, features as cards, photos and quick ordering.',
                'colors' => ['#0f172a', '#2563eb'],
                'settings' => ['button_color' => '#2563eb'],
                'sections' => self::styled('anek', [
                    ['type' => 'hero', 'data' => ['heading' => 'স্মার্ট গ্যাজেট, সহজ জীবন', 'subheading' => 'কাজ হবে দ্রুত আর ঝামেলাহীন। আজই অর্ডার করুন, ঘরে বসে বুঝে নিন।', 'layout' => 'right', 'show_price' => true], 'design' => ['bg' => 'gradient', 'bg_color' => '#0f172a', 'bg_color2' => '#1f3c8c']],
                    ['type' => 'video', 'data' => ['heading' => 'কীভাবে কাজ করে দেখুন']],
                    ['type' => 'features', 'data' => ['heading' => 'যা যা পাচ্ছেন', 'layout' => 'cards', 'items' => [
                        ['title' => 'নির্ভরযোগ্য পারফরম্যান্স', 'text' => 'প্রতিদিনের কাজে ভরসা করার মতো।'],
                        ['title' => 'ব্যবহার সহজ', 'text' => 'বাক্স খুলেই চালু করুন।'],
                        ['title' => 'মজবুত গঠন', 'text' => 'টেকসই উপকরণে তৈরি।'],
                        ['title' => 'বিক্রয়োত্তর সাহায্য', 'text' => 'যেকোনো সমস্যায় আমাদের কল করুন।'],
                    ]], 'design' => ['bg' => 'dark']],
                    ['type' => 'headline', 'data' => ['eyebrow' => 'কাছ থেকে দেখুন', 'heading' => 'ছোট ডিভাইস, বড় সুবিধা', 'highlight' => 'বড় সুবিধা', 'size' => 'huge'], 'design' => ['animate' => 'zoom']],
                    ['type' => 'gallery', 'data' => ['display' => 'grid', 'columns' => '2'], 'design' => ['animate' => 'zoom']],
                    ['type' => 'trust', 'data' => ['items' => [T::COD, ['icon' => 'clock', 'title' => 'দ্রুত ডেলিভারি', 'text' => 'ঢাকায় ১–২ দিনে'], T::ORIGINAL, T::SUPPORT]]],
                    T::reviews(),
                    T::orderForm(),
                    ['type' => 'cta', 'data' => ['heading' => 'স্টক সীমিত, আজই অর্ডার করুন', 'text' => 'পণ্য হাতে পেয়ে টাকা দিন।'], 'design' => ['bg' => 'gradient', 'bg_color' => '#1f3c8c', 'bg_color2' => '#0f172a']],
                    T::faq(),
                ]),
            ],
            'beauty' => [
                'label' => 'Beauty and skin care',
                'tag' => 'Beauty',
                'description' => 'Soft pink. Before/after photos, benefits, a review carousel and the order form.',
                'colors' => ['#be185d', '#f9a8d4'],
                'settings' => ['button_color' => '#db2777'],
                'sections' => self::styled('baloo', [
                    ['type' => 'hero', 'data' => ['heading' => 'আপনার ত্বকের যত্নে সঠিক সঙ্গী', 'subheading' => 'প্রতিদিনের রুটিনে সহজে ব্যবহার করুন, নিজেই পার্থক্য দেখুন।', 'layout' => 'right', 'show_price' => true], 'design' => ['bg' => 'gradient', 'bg_color' => '#9d174d', 'bg_color2' => '#db2777']],
                    ['type' => 'trust', 'data' => ['items' => [T::COD, T::HOME, T::ORIGINAL, T::SUPPORT]]],
                    ['type' => 'headline', 'data' => ['eyebrow' => 'নিজের জন্য একটু সময়', 'heading' => 'যত্ন নিন, আত্মবিশ্বাসী থাকুন', 'highlight' => 'আত্মবিশ্বাসী থাকুন', 'underline' => true], 'design' => ['heading_color' => '#9d174d']],
                    ['type' => 'before_after', 'data' => ['heading' => 'ব্যবহারের আগে ও পরে']],
                    ['type' => 'features', 'data' => ['heading' => 'কেন এটি বেছে নেবেন?', 'layout' => 'cards', 'items' => [
                        ['title' => 'সব ধরনের ত্বকে', 'text' => 'নিয়ম মেনে ব্যবহার করুন।'],
                        ['title' => 'হালকা ও আরামদায়ক', 'text' => 'ত্বকে ভারী লাগে না।'],
                        ['title' => 'সহজ রুটিন', 'text' => 'দিনে মাত্র কয়েক মিনিট।'],
                    ]], 'design' => ['bg' => 'color', 'bg_color' => '#fdf2f8']],
                    ['type' => 'gallery', 'data' => ['heading' => 'কাছ থেকে দেখুন', 'display' => 'carousel']],
                    ['type' => 'features', 'data' => ['heading' => 'যেভাবে ব্যবহার করবেন', 'layout' => 'numbered', 'items' => [
                        ['title' => 'মুখ পরিষ্কার করুন', 'text' => ''],
                        ['title' => 'অল্প পরিমাণে লাগান', 'text' => ''],
                        ['title' => 'আলতো করে মিশিয়ে নিন', 'text' => ''],
                    ]]],
                    T::reviews('carousel'),
                    T::orderForm(['bg' => 'gradient', 'bg_color' => '#fdf2f8', 'bg_color2' => '#fbcfe8', 'bg_angle' => 'down']),
                    T::faq(),
                ]),
            ],

            'story' => [
                'label' => 'Product story',
                'tag' => 'Simple',
                'description' => 'Longer page with text, photos and benefits before the order form.',
                'colors' => ['#334155', '#94a3b8'],
                'settings' => [],
                'sections' => self::styled('tiro', [
                    ['type' => 'hero', 'data' => ['heading' => 'আমাদের পণ্যের গল্প', 'subheading' => 'কীভাবে তৈরি হয়, কেন আলাদা — পড়ে দেখুন।', 'layout' => 'top', 'align' => 'center'], 'design' => ['bg' => 'soft']],
                    ['type' => 'rich_text', 'data' => ['html' => '<h3>কেন এই পণ্য?</h3><p>এখানে আপনার পণ্যের গল্প লিখুন: কোথা থেকে আসে, কীভাবে তৈরি হয় আর কেন কাস্টমাররা এটি পছন্দ করেন।</p>']],
                    ['type' => 'image_text', 'data' => ['heading' => 'যেভাবে তৈরি হয়', 'text' => 'এখানে লিখুন পণ্যটি কোথায়, কার হাতে আর কীভাবে তৈরি হয়।', 'side' => 'left'], 'design' => ['animate' => 'left']],
                    ['type' => 'headline', 'data' => ['heading' => 'যত্নের ছাপ প্রতিটি ধাপে', 'highlight' => 'প্রতিটি ধাপে', 'underline' => true]],
                    ['type' => 'gallery', 'data' => ['display' => 'grid']],
                    ['type' => 'features', 'data' => ['heading' => 'যা পাচ্ছেন', 'items' => [
                        ['title' => 'মানসম্মত পণ্য', 'text' => ''],
                        ['title' => 'নিরাপদ প্যাকেজিং', 'text' => ''],
                        ['title' => 'দ্রুত ডেলিভারি', 'text' => ''],
                    ]]],
                    T::orderForm(),
                    T::faq(),
                ]),
            ],
        ];
    }

    /**
     * One font for the whole page and a soft entrance for the blocks below the top. The offer strip,
     * the hero and the order form never animate, so the offer and the form are visible at once.
     *
     * @param  list<array<string, mixed>>  $sections
     * @return list<array<string, mixed>>
     */
    private static function styled(string $font, array $sections): array
    {
        $still = ['notice', 'hero', 'order_form'];

        return array_map(fn (array $s) => [...$s, 'design' => [
            'font' => $font,
            'animate' => in_array($s['type'], $still, true) ? 'none' : 'up',
            ...($s['design'] ?? []),
        ]], $sections);
    }
}
