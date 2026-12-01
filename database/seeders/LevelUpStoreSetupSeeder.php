<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Spatie\ResponseCache\Facades\ResponseCache;
use Webkul\Attribute\Models\Attribute;
use Webkul\Category\Models\Category;
use Webkul\Category\Repositories\CategoryRepository;
use Webkul\Core\Models\CoreConfig;
use Webkul\Product\Helpers\Indexers\Flat;
use Webkul\Product\Models\Product;
use Webkul\Product\Repositories\ProductAttributeValueRepository;
use Webkul\Sitemap\Models\Sitemap;

/**
 * Search engine and selling settings of the store.
 *
 *     php artisan db:seed --class=LevelUpStoreSetupSeeder --force
 *
 * Copy is only written where it is blank or still the text of the catalogue import, so it is safe
 * to run again. No product, price, stock or existing address is changed.
 */
class LevelUpStoreSetupSeeder extends Seeder
{
    /**
     * Wigs created by the catalogue import, e.g. `FF-STR-018`.
     */
    const WIG_SKU = '/^(FF|GL)-(STR|CUR)-(\d{3})$/';

    const IMPORTED_DESCRIPTION = '/^(Full Frontal|4×4 Glue-less) wig with (straight|curly) texture, \d+ inches\.$/u';

    const STYLES = [
        'FF' => [
            'title' => 'Full Frontal',
            'name' => 'full frontal',
            'explanation' => 'A full frontal wig has a frontal along the front hairline, so you can part and style it in different directions.',
        ],
        'GL' => [
            'title' => '4×4 Glueless',
            'name' => '4×4 glueless',
            'explanation' => 'A 4×4 wig has a closure of 4 by 4 inches at the top, and a glueless wig is made to be worn without glue.',
        ],
    ];

    const TEXTURES = [
        'STR' => 'Straight',
        'CUR' => 'Curly',
    ];

    /**
     * Copy of the categories. `imported` is the description the catalogue import left behind.
     */
    const CATEGORIES = [
        'wigs' => [
            'imported' => 'Wigs and hair products.',
            'meta_title' => 'Wigs Online South Africa',
            'meta_description' => 'Shop full frontal and 4×4 glueless wigs in straight and curly styles, from 8 to 32 inches. Order online in South Africa from Level Up Girlies.',
            'description' => '<p>Browse full frontal and 4×4 glueless wigs in straight and curly textures. Choose a style first, then pick the length that suits you, from 8 to 32 inches.</p>',
        ],
        'full-frontal-wigs' => [
            'imported' => 'Full frontal wigs in straight and curly textures.',
            'meta_title' => 'Full Frontal Wigs South Africa',
            'meta_description' => 'Shop full frontal wigs in straight and curly textures, from 8 to 32 inches. Compare lengths and prices and order online in South Africa.',
            'description' => '<p>Full frontal wigs have a frontal along the front hairline, so you can part and style them in different directions. Choose straight or curly, in lengths from 8 to 32 inches.</p>',
        ],
        '4x4-glue-less-wigs' => [
            'imported' => '4×4 glue-less wigs in straight and curly textures.',
            'meta_title' => '4×4 Glueless Wigs South Africa',
            'meta_description' => 'Shop 4×4 glueless wigs in straight and curly textures, from 10 to 32 inches. Compare lengths and prices and order online in South Africa.',
            'description' => '<p>4×4 glueless wigs have a closure of 4 by 4 inches at the top and are made to be worn without glue. Choose straight or curly, in lengths from 10 to 32 inches.</p>',
        ],
        'curly-wigs' => [
            'name' => 'Curly Wigs',
            'sku' => '%-CUR-%',
            'position' => 3,
            'meta_title' => 'Curly Wigs South Africa',
            'meta_description' => 'Shop curly wigs in full frontal and 4×4 glueless styles, from 10 to 32 inches. Compare lengths and prices and order online in South Africa.',
            'description' => '<p>All our curly wigs in one place. Choose between full frontal and 4×4 glueless styles, in lengths from 10 to 32 inches.</p>',
        ],
        'straight-wigs' => [
            'name' => 'Straight Wigs',
            'sku' => '%-STR-%',
            'position' => 4,
            'meta_title' => 'Straight Wigs South Africa',
            'meta_description' => 'Shop straight wigs in full frontal and 4×4 glueless styles, from 8 to 32 inches. Compare lengths and prices and order online in South Africa.',
            'description' => '<p>All our straight wigs in one place. Choose between full frontal and 4×4 glueless styles, in lengths from 8 to 32 inches.</p>',
        ],
    ];

    /**
     * Settings which have to be on.
     */
    const ENABLED_SETTINGS = [
        'catalog.inventory.stock_options.back_orders',
        'catalog.rich_snippets.categories.enable',
        'catalog.rich_snippets.products.enable',
        'catalog.rich_snippets.products.show_categories',
        'catalog.rich_snippets.products.show_images',
        'catalog.rich_snippets.products.show_offers',
        'catalog.rich_snippets.products.show_ratings',
        'catalog.rich_snippets.products.show_reviews',
        'catalog.rich_snippets.products.show_sku',
        'general.sitemap.settings.enabled',
    ];

    /**
     * Settings which are only filled in when they were never saved.
     */
    const INITIAL_SETTINGS = [
        'general.store_identity.settings.brand_name' => 'Level Up Girlies',
        'general.store_identity.settings.whatsapp_numbers' => '071 705 6003, 083 241 9218',
    ];

    public function __construct(
        protected CategoryRepository $categoryRepository,
        protected ProductAttributeValueRepository $attributeValueRepository,
        protected Flat $flatIndexer
    ) {}

    public function run(): void
    {
        DB::transaction(function () {
            $this->saveSettings();

            $this->writeCategories();

            $this->writeProducts();

            $this->repairFooterLinks();

            $this->createSitemap();
        });

        ResponseCache::clear();

        $this->command?->info('Store settings saved. Run `php artisan indexer:index --mode=full` and `php artisan sitemap:generate` next.');
    }

    protected function saveSettings(): void
    {
        foreach (self::ENABLED_SETTINGS as $code) {
            CoreConfig::query()->updateOrCreate(['code' => $code], ['value' => '1']);
        }

        foreach (self::INITIAL_SETTINGS as $code => $value) {
            CoreConfig::query()->firstOrCreate(['code' => $code], ['value' => $value]);
        }
    }

    protected function writeCategories(): void
    {
        $locale = core()->getDefaultLocaleCodeFromDefaultChannel();

        $parent = $this->categoryRepository->findBySlug('wigs');

        foreach (self::CATEGORIES as $slug => $copy) {
            $category = $this->categoryRepository->findBySlug($slug);

            if (! $category && isset($copy['sku'])) {
                $category = $this->createTextureCategory($slug, $copy, $parent);
            }

            if (! $category) {
                $this->command?->warn("Category {$slug} does not exist and was skipped.");

                continue;
            }

            $this->fillCategory($category, $copy, $locale);
        }
    }

    protected function createTextureCategory(string $slug, array $copy, ?Category $parent): ?Category
    {
        $productIds = Product::query()
            ->where('sku', 'like', $copy['sku'])
            ->get(['id', 'sku'])
            ->filter(fn ($product) => preg_match(self::WIG_SKU, $product->sku))
            ->pluck('id');

        if (! $parent || $productIds->isEmpty()) {
            return null;
        }

        $translations = core()->getAllLocales()->mapWithKeys(fn ($locale) => [$locale->code => [
            'locale_id' => $locale->id,
            'name' => $copy['name'],
            'slug' => $slug,
            'description' => $copy['description'],
            'meta_title' => $copy['meta_title'],
            'meta_description' => $copy['meta_description'],
            'meta_keywords' => '',
        ]]);

        $category = $this->categoryRepository->create([
            'status' => 1,
            'position' => $copy['position'],
            'display_mode' => 'products_and_description',
            'parent_id' => $parent->id,
            ...$translations->all(),
        ]);

        $category->products()->syncWithoutDetaching($productIds);

        return $category->refresh();
    }

    protected function fillCategory(Category $category, array $copy, string $locale): void
    {
        $translation = $category->translate($locale);

        if (! $translation) {
            return;
        }

        foreach (['meta_title', 'meta_description'] as $field) {
            if (trim((string) $translation->{$field}) === '') {
                $translation->{$field} = $copy[$field];
            }
        }

        $description = trim(strip_tags((string) $translation->description));

        if ($description === '' || $description === ($copy['imported'] ?? null)) {
            $translation->description = $copy['description'];

            if ($category->display_mode === 'products_only') {
                $category->display_mode = 'products_and_description';

                $category->save();
            }
        }

        $translation->save();
    }

    protected function writeProducts(): void
    {
        $attributes = Attribute::query()
            ->whereIn('code', ['description', 'meta_title', 'meta_description'])
            ->get();

        $wigs = Product::query()
            ->where('type', 'simple')
            ->get()
            ->filter(fn ($product) => preg_match(self::WIG_SKU, $product->sku));

        $lengths = $wigs
            ->groupBy(fn ($product) => substr($product->sku, 0, -4))
            ->map(fn ($products) => $products->map(fn ($product) => (int) substr($product->sku, -3)));

        foreach ($wigs as $product) {
            $copy = $this->wigCopy($product, $lengths[substr($product->sku, 0, -4)]);

            $values = array_filter($copy, fn ($field) => $this->isReplaceable($product, $field), ARRAY_FILTER_USE_KEY);

            if (! $values) {
                continue;
            }

            $this->attributeValueRepository->saveValues(
                $values,
                $product,
                $attributes->whereIn('code', array_keys($values))
            );

            $this->flatIndexer->refresh(Product::find($product->id));
        }
    }

    protected function isReplaceable(Product $product, string $field): bool
    {
        $current = trim(strip_tags((string) $product->{$field}));

        return $current === ''
            || ($field === 'description' && preg_match(self::IMPORTED_DESCRIPTION, $current));
    }

    protected function wigCopy(Product $product, Collection $lengths): array
    {
        preg_match(self::WIG_SKU, $product->sku, $parts);

        $style = self::STYLES[$parts[1]];

        $texture = self::TEXTURES[$parts[2]];

        $length = (int) $parts[3];

        $textureName = strtolower($texture);

        $range = $lengths->count() > 1
            ? "Available from {$lengths->min()} to {$lengths->max()} inches."
            : '';

        return [
            'meta_title' => "{$length} Inch {$texture} {$style['title']} Wig",
            'meta_description' => trim("Shop the {$length} inch {$textureName} {$style['name']} wig at Level Up Girlies. {$range} Order online in South Africa."),
            'description' => "<p>A {$style['name']} wig with a {$textureName} texture, {$length} inches long. {$style['explanation']}</p>"
                ."<ul><li>Length: {$length} inch</li><li>Texture: {$texture}</li><li>Style: {$style['title']}</li></ul>"
                .($range ? "<p>{$range} Use the length selector to compare prices.</p>" : ''),
        ];
    }

    /**
     * The footer links were saved with the address of the installation.
     */
    protected function repairFooterLinks(): void
    {
        $translations = DB::table('theme_customization_translations')
            ->join('theme_customizations', 'theme_customizations.id', '=', 'theme_customization_translations.theme_customization_id')
            ->where('theme_customizations.type', 'footer_links')
            ->get(['theme_customization_translations.id', 'theme_customization_translations.options']);

        foreach ($translations as $translation) {
            $options = json_decode((string) $translation->options, true) ?: [];

            array_walk_recursive($options, function (&$value, $key) {
                if ($key === 'url') {
                    $value = preg_replace('#^https?://(localhost|127\.0\.0\.1)(:\d+)?(?=/|$)#', rtrim(config('app.url'), '/'), $value);
                }
            });

            DB::table('theme_customization_translations')
                ->where('id', $translation->id)
                ->update(['options' => json_encode($options)]);
        }
    }

    protected function createSitemap(): void
    {
        Sitemap::query()->firstOrCreate(['file_name' => 'sitemap.xml', 'path' => '/']);
    }
}
