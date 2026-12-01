<?php

namespace Database\Seeders;

use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Spatie\ResponseCache\Facades\ResponseCache;
use Webkul\Core\Models\CoreConfig;

/**
 * Home page copy for the hair, fashion and accessories positioning.
 *
 *     php artisan db:seed --class=LevelUpHomeCopySeeder --force
 *
 * Only blank or placeholder copy is replaced, so it is safe to run again. Afterwards edit
 *
 * - the title and description in Settings > Channels > Home Page SEO
 * - the heading and introduction in Settings > Themes > Home Introduction
 * - the description of the store in Configuration > General > Store Identity
 */
class LevelUpHomeCopySeeder extends Seeder
{
    const TITLE = 'Level Up Girlies | Hair, Fashion & Accessories South Africa';

    const DESCRIPTION = 'Shop hair, fashion and accessories for women and men at Level Up Girlies. Discover wigs and everyday style picks, and order online in South Africa.';

    const HEADING = 'Hair, Fashion & Accessories That Level Up Your Style';

    const INTRODUCTION = 'Level Up Girlies brings together hair, fashion and accessories for women and men. From full frontal and 4×4 glueless wigs to everyday style, find the pieces that feel like you and shop online in South Africa.';

    const SECTION = 'Home Introduction';

    /**
     * Offer which is part of the installation. The store does not have it.
     */
    const DEMO_OFFER = 'Get UPTO 40% OFF on your 1st order';

    /**
     * Values left over from the installation or from testing.
     */
    const PLACEHOLDERS = [
        'meta_title' => ['', 'Demo store', 'Default', 'Level Up Girlies'],
        'meta_description' => ['', 'Demo store meta description', 'jhjhj'],
        'meta_keywords' => ['Demo store meta keyword', 'Level Up Girlies, brazillian, weave'],
    ];

    public function run(): void
    {
        $channel = core()->getDefaultChannel();

        DB::transaction(function () use ($channel) {
            $this->fillSeo($channel->id);

            $this->addIntroduction($channel->id, $channel->theme ?: 'default');

            $this->describeStore();
        });

        ResponseCache::clear();
    }

    /**
     * Section of the home page with its heading and introduction.
     */
    public static function introduction(): array
    {
        return [
            'html' => '<section class="lug-intro container">'
                .'<h1>'.e(self::HEADING).'</h1>'
                .'<p>'.e(self::INTRODUCTION).'</p>'
                .'</section>',
            'css' => '.lug-intro{margin-top:32px;text-align:center}'
                .'.lug-intro h1{font-family:DM Serif Display,serif;font-size:36px;line-height:1.2;color:#2A1F1A}'
                .'.lug-intro p{max-width:68ch;margin:12px auto 0;font-size:16px;line-height:1.6;color:#52525b}'
                .'@media (max-width:767px){.lug-intro{margin-top:24px}.lug-intro h1{font-size:26px}.lug-intro p{font-size:14px}}',
        ];
    }

    protected function fillSeo(int $channelId): void
    {
        $values = [
            'meta_title' => self::TITLE,
            'meta_description' => self::DESCRIPTION,
            'meta_keywords' => '',
        ];

        foreach (DB::table('channel_translations')->where('channel_id', $channelId)->get() as $translation) {
            $seo = json_decode((string) $translation->home_seo, true) ?: [];

            foreach ($values as $field => $value) {
                if (in_array(trim($seo[$field] ?? ''), self::PLACEHOLDERS[$field], true)) {
                    $seo[$field] = $value;
                }
            }

            DB::table('channel_translations')
                ->where('id', $translation->id)
                ->update(['home_seo' => json_encode($seo)]);
        }
    }

    /**
     * Add the introduction below the first banner, unless the home page already has a heading.
     */
    protected function addIntroduction(int $channelId, string $theme): void
    {
        $sections = DB::table('theme_customizations')
            ->where('channel_id', $channelId)
            ->where('theme_code', $theme);

        $demoOffers = DB::table('theme_customization_translations')
            ->whereIn('theme_customization_id', (clone $sections)->where('type', 'static_content')->pluck('id'))
            ->get()
            ->filter(fn ($translation) => str_contains((string) $translation->options, self::DEMO_OFFER))
            ->pluck('theme_customization_id');

        (clone $sections)->whereIn('id', $demoOffers)->update(['status' => 0]);

        $hasHeading = DB::table('theme_customization_translations')
            ->whereIn('theme_customization_id', (clone $sections)->where('type', 'static_content')->where('status', 1)->pluck('id'))
            ->where('options', 'like', '%<h1%')
            ->exists();

        if ($hasHeading || (clone $sections)->where('name', self::SECTION)->exists()) {
            return;
        }

        $sortOrder = (int) (clone $sections)
            ->where('type', 'image_carousel')
            ->where('status', 1)
            ->min('sort_order');

        (clone $sections)->where('sort_order', '>', $sortOrder)->increment('sort_order');

        $id = DB::table('theme_customizations')->insertGetId([
            'type' => 'static_content',
            'name' => self::SECTION,
            'sort_order' => $sortOrder + 1,
            'status' => 1,
            'channel_id' => $channelId,
            'theme_code' => $theme,
            'created_at' => Carbon::now(),
            'updated_at' => Carbon::now(),
        ]);

        $locales = DB::table('channel_locales')
            ->join('locales', 'locales.id', '=', 'channel_locales.locale_id')
            ->where('channel_locales.channel_id', $channelId)
            ->pluck('locales.code');

        foreach ($locales as $locale) {
            DB::table('theme_customization_translations')->insert([
                'theme_customization_id' => $id,
                'locale' => $locale,
                'options' => json_encode(self::introduction()),
            ]);
        }
    }

    protected function describeStore(): void
    {
        CoreConfig::query()->firstOrCreate(
            ['code' => 'general.store_identity.settings.description'],
            ['value' => 'Hair, fashion and accessories for women and men, available online in South Africa.']
        );
    }
}
