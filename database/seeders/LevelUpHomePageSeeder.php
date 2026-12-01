<?php

namespace Database\Seeders;

use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Http\File;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Replaces Bagisto's demo home page with the LevelUpGirlies layout.
 *
 * Run on the server (after a database backup):
 *
 *     php artisan db:seed --class=LevelUpHomePageSeeder --force
 *
 * It removes the default channel's image carousels, static blocks, category and
 * product carousels, recreates the sections below and refreshes the services
 * strip. Footer links are left untouched. Every section stays editable in
 * Admin > Settings > Themes afterwards.
 */
class LevelUpHomePageSeeder extends Seeder
{
    /**
     * Source folder for the home page banners (tracked in git).
     */
    const ASSETS_PATH = 'database/seeders/assets/home/';

    /**
     * Section types this seeder owns and replaces.
     */
    const REPLACED_TYPES = [
        'image_carousel',
        'static_content',
        'category_carousel',
        'product_carousel',
    ];

    public function run(): void
    {
        $channel = DB::table('channels')
            ->where('code', config('app.channel', 'default'))
            ->first() ?? DB::table('channels')->first();

        if (! $channel) {
            $this->command?->error('No channel found. Nothing was changed.');

            return;
        }

        $themeCode = $channel->theme ?: 'default';

        $locales = DB::table('channel_locales')
            ->join('locales', 'locales.id', '=', 'channel_locales.locale_id')
            ->where('channel_locales.channel_id', $channel->id)
            ->pluck('locales.code')
            ->all() ?: [config('app.locale', 'en')];

        DB::transaction(function () use ($channel, $themeCode, $locales) {
            $this->removeExistingSections($channel->id, $themeCode);

            $sortOrder = 1;

            /**
             * 1. Hero slides.
             */
            $hero = $this->createSection($channel->id, $themeCode, 'image_carousel', 'Hero Banners', $sortOrder++);

            $slides = [
                // The slide title is used as the image alt text, so it repeats the banner copy.
                ['file' => 'hero-1.webp', 'title' => 'Curly wigs, 10 to 32 inches. Full frontal and 4×4 glueless styles. Shop curly wigs', 'link' => '/curly-wigs'],
                ['file' => 'hero-2.webp', 'title' => 'Sleek straight wigs. Full frontal and 4×4 glueless, from 10 to 32 inches. Shop straight wigs', 'link' => '/straight-wigs'],
                ['file' => 'hero-3.webp', 'title' => 'Bob wigs in colour: ginger, burgundy, chocolate and honey blonde. Shop bob wigs', 'link' => '/search?query=bob'],
            ];

            $images = [];

            foreach ($slides as $slide) {
                if ($path = $this->storeAsset("theme/{$hero}", $slide['file'])) {
                    $images[] = [
                        'title' => $slide['title'],
                        'link'  => $slide['link'],
                        'image' => $path,
                    ];
                }
            }

            $this->translate($hero, $locales, ['images' => $images]);

            /**
             * Heading and introduction, see LevelUpHomeCopySeeder.
             */
            $introduction = $this->createSection($channel->id, $themeCode, 'static_content', LevelUpHomeCopySeeder::SECTION, $sortOrder++);

            $this->translate($introduction, $locales, LevelUpHomeCopySeeder::introduction());

            /**
             * 2. Shop by category.
             */
            $categories = $this->createSection($channel->id, $themeCode, 'category_carousel', 'Shop by Category', $sortOrder++);

            $this->translate($categories, $locales, [
                'title'   => 'Shop by category',
                'filters' => [
                    'parent_id' => $channel->root_category_id ?: 1,
                    'sort'      => 'asc',
                    'limit'     => 12,
                ],
            ]);

            /**
             * 3. Shop all, rendered as a wrapping grid (display=grid).
             */
            $shopAll = $this->createSection($channel->id, $themeCode, 'product_carousel', 'Shop All (grid)', $sortOrder++);

            $this->translate($shopAll, $locales, [
                'title'   => 'Shop all',
                'filters' => [
                    'display' => 'grid',
                    'sort'    => 'created_at-desc',
                    'limit'   => 24,
                ],
            ]);

            /**
             * 4. New in.
             */
            $newIn = $this->createSection($channel->id, $themeCode, 'product_carousel', 'New In', $sortOrder++);

            $this->translate($newIn, $locales, [
                'title'   => 'New in',
                'filters' => [
                    'new'   => 1,
                    'sort'  => 'created_at-desc',
                    'limit' => 12,
                ],
            ]);

            /**
             * 5. Two promo tiles.
             */
            $promos = $this->createSection($channel->id, $themeCode, 'static_content', 'Promo Tiles', $sortOrder++);

            $promoA = $this->storeAsset("theme/{$promos}", 'promo-1.webp');
            $promoB = $this->storeAsset("theme/{$promos}", 'promo-2.webp');

            $this->translate($promos, $locales, [
                'html' => '<div class="lug-promos container">'
                    .'<a class="lug-promo" href="/4x4-glue-less-wigs"><img src="" data-src="'.$promoA.'" class="lazy" width="900" height="600" alt="4×4 glueless wigs, straight or curly, 10 to 32 inches. Shop glueless"></a>'
                    .'<a class="lug-promo" href="/full-frontal-wigs"><img src="" data-src="'.$promoB.'" class="lazy" width="900" height="600" alt="Full frontal wigs, curly or straight, 10 to 32 inches. Shop full frontal"></a>'
                    .'</div>',
                'css' => '.lug-promos{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:20px;margin-top:40px}'
                    .'.lug-promo{display:block;overflow:hidden;border-radius:12px;background:#FBF3F1}'
                    .'.lug-promo img{display:block;width:100%;height:auto;aspect-ratio:2/1;object-fit:cover;transition:transform .5s ease}'
                    .'.lug-promo:hover img{transform:scale(1.03)}'
                    .'.lug-promo:focus-visible{outline:3px solid #7A5220;outline-offset:3px}'
                    .'@media (max-width:767px){.lug-promos{grid-template-columns:1fr;gap:12px;margin-top:28px}}'
                    .'@media (prefers-reduced-motion:reduce){.lug-promo img{transition:none}.lug-promo:hover img{transform:none}}',
            ]);

            /**
             * 6. Trending now.
             */
            $trending = $this->createSection($channel->id, $themeCode, 'product_carousel', 'Trending Now', $sortOrder++);

            $this->translate($trending, $locales, [
                'title'   => 'Trending now',
                'filters' => [
                    'featured' => 1,
                    'sort'     => 'name-asc',
                    'limit'    => 12,
                ],
            ]);

            $this->refreshServices($channel->id, $themeCode, $locales);
        });

        $this->command?->info('LevelUpGirlies home page sections created. Run `php artisan optimize:clear` next.');
    }

    /**
     * Delete the sections this seeder owns, with their uploaded images.
     */
    protected function removeExistingSections(int $channelId, string $themeCode): void
    {
        $ids = DB::table('theme_customizations')
            ->where('channel_id', $channelId)
            ->where('theme_code', $themeCode)
            ->whereIn('type', self::REPLACED_TYPES)
            ->pluck('id');

        foreach ($ids as $id) {
            Storage::deleteDirectory("theme/{$id}");
        }

        DB::table('theme_customization_translations')->whereIn('theme_customization_id', $ids)->delete();

        DB::table('theme_customizations')->whereIn('id', $ids)->delete();
    }

    protected function createSection(int $channelId, string $themeCode, string $type, string $name, int $sortOrder): int
    {
        $now = Carbon::now();

        return DB::table('theme_customizations')->insertGetId([
            'type'       => $type,
            'name'       => $name,
            'sort_order' => $sortOrder,
            'status'     => 1,
            'channel_id' => $channelId,
            'theme_code' => $themeCode,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    protected function translate(int $customizationId, array $locales, array $options): void
    {
        DB::table('theme_customization_translations')
            ->where('theme_customization_id', $customizationId)
            ->delete();

        foreach ($locales as $locale) {
            DB::table('theme_customization_translations')->insert([
                'theme_customization_id' => $customizationId,
                'locale'                 => $locale,
                'options'                => json_encode($options),
            ]);
        }
    }

    /**
     * Copy a banner into public storage and return the path Bagisto stores.
     */
    protected function storeAsset(string $targetPath, string $file): ?string
    {
        $source = base_path(self::ASSETS_PATH.$file);

        if (! file_exists($source)) {
            $this->command?->warn("Missing banner: {$file}");

            return null;
        }

        return 'storage/'.Storage::putFile($targetPath, new File($source));
    }

    /**
     * Replace the demo services (EMI, free shipping, ...) with store-relevant copy.
     * Edit the wording any time in Admin > Settings > Themes > Services Content.
     */
    protected function refreshServices(int $channelId, string $themeCode, array $locales): void
    {
        $servicesId = DB::table('theme_customizations')
            ->where('channel_id', $channelId)
            ->where('theme_code', $themeCode)
            ->where('type', 'services_content')
            ->value('id') ?? $this->createSection($channelId, $themeCode, 'services_content', 'Services Content', 99);

        $this->translate($servicesId, $locales, [
            'services' => [
                [
                    'title'        => 'Delivery across South Africa',
                    'description'  => 'Track your order from checkout to your door.',
                    'service_icon' => 'icon-truck',
                ], [
                    'title'        => 'Pay later with PayJustNow',
                    'description'  => 'Split your order into 3 interest-free payments.',
                    'service_icon' => 'icon-dollar-sign',
                ], [
                    'title'        => 'Secure checkout',
                    'description'  => 'Pay by card or instant EFT through trusted gateways.',
                    'service_icon' => 'icon-gdpr-safe',
                ], [
                    'title'        => 'Here to help',
                    'description'  => 'Questions about an order? Our team will get back to you.',
                    'service_icon' => 'icon-support',
                ],
            ],
        ]);
    }
}
