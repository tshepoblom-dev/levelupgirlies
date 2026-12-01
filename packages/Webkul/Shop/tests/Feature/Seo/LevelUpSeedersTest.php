<?php

use Database\Seeders\LevelUpHomeCopySeeder;
use Database\Seeders\LevelUpStoreSetupSeeder;
use Illuminate\Support\Facades\DB;
use Webkul\Attribute\Models\Attribute;
use Webkul\Category\Models\Category;
use Webkul\Core\Models\CoreConfig;
use Webkul\Faker\Helpers\Category as CategoryFaker;
use Webkul\Faker\Helpers\Product as ProductFaker;
use Webkul\Product\Models\Product;
use Webkul\Product\Repositories\ProductAttributeValueRepository;

use function Pest\Laravel\get;
use function Pest\Laravel\getJson;

/**
 * A wig as the catalogue import created it.
 */
function importedWig(string $sku, string $description, array $values = []): Product
{
    $product = (new ProductFaker)->getSimpleProductFactory()->create(['sku' => $sku]);

    app(ProductAttributeValueRepository::class)->saveValues(
        ['description' => $description, 'meta_title' => '', 'meta_description' => '', ...$values],
        $product,
        Attribute::query()->whereIn('code', ['description', 'meta_title', 'meta_description'])->get()
    );

    return Product::find($product->id);
}

function wigsCategory(): Category
{
    return Category::query()->whereTranslation('slug', 'wigs')->first()
        ?? tap((new CategoryFaker)->factory()->create(), fn ($category) => $category->translate('en')->update(['name' => 'Wigs', 'slug' => 'wigs']));
}

/**
 * Rows of every table the seeders write to.
 */
function seededState(): array
{
    $tables = [
        'categories', 'category_translations', 'channel_translations', 'product_attribute_values', 'product_categories',
        'product_flat', 'sitemaps', 'theme_customizations', 'theme_customization_translations',
    ];

    $state = collect($tables)->mapWithKeys(fn ($table) => [
        $table => DB::table($table)->get()
            ->map(fn ($row) => json_encode(collect($row)->except(['updated_at'])))
            ->sort()
            ->values()
            ->all(),
    ]);

    return $state->put('core_config', DB::table('core_config')->orderBy('code')->pluck('value', 'code')->all())->all();
}

beforeEach(function () {
    config(['app.url' => 'https://levelupgirlies.co.za']);

    wigsCategory();
});

it('writes copy for imported wigs from their sku', function () {
    $wig = importedWig('FF-STR-090', 'Full Frontal wig with straight texture, 90 inches.');

    $this->seed(LevelUpStoreSetupSeeder::class);

    $wig = Product::find($wig->id);

    expect($wig->meta_title)->toBe('90 Inch Straight Full Frontal Wig')
        ->and($wig->meta_description)->toContain('90 inch straight full frontal wig')
        ->and(mb_strlen($wig->meta_description))->toBeLessThanOrEqual(160)
        ->and($wig->description)->toContain('<p>')->toContain('90 inch')
        ->and($wig->url_key)->not->toBeEmpty();

    expect(DB::table('product_flat')->where('product_id', $wig->id)->value('meta_title'))->toBe('90 Inch Straight Full Frontal Wig');
});

it('keeps copy that somebody wrote', function () {
    $wig = importedWig('FF-STR-091', '<p>Our bestseller.</p>', ['meta_title' => 'My title', 'meta_description' => 'My description']);

    $this->seed(LevelUpStoreSetupSeeder::class);

    $wig = Product::find($wig->id);

    expect($wig->description)->toBe('<p>Our bestseller.</p>')
        ->and($wig->meta_title)->toBe('My title')
        ->and($wig->meta_description)->toBe('My description');
});

it('leaves other products alone', function () {
    $bag = importedWig('BAG-001', 'Tote bag.');

    $this->seed(LevelUpStoreSetupSeeder::class);

    expect(Product::find($bag->id)->meta_title)->toBeEmpty();
});

it('adds texture categories with the matching wigs, listed once', function () {
    Category::query()->whereTranslationIn('slug', ['curly-wigs', 'straight-wigs'])->get()->each->delete();

    $curly = importedWig('FF-CUR-092', 'Full Frontal wig with curly texture, 92 inches.');

    $straight = importedWig('GL-STR-092', '4×4 Glue-less wig with straight texture, 92 inches.');

    $this->seed(LevelUpStoreSetupSeeder::class);

    $category = Category::query()->whereTranslation('slug', 'curly-wigs')->first();

    expect($category->parent->slug)->toBe('wigs')
        ->and($category->products()->pluck('products.id'))->toContain($curly->id)->not->toContain($straight->id);

    $ids = Category::query()->descendantsAndSelf(wigsCategory()->id)->pluck('id')->implode(',');

    $listed = collect(getJson(route('shop.api.products.index', ['category_id' => $ids, 'limit' => 100]))->json('data'))->pluck('id');

    expect($listed)->not->toBeEmpty()
        ->and($listed->duplicates())->toBeEmpty();

    get(url('curly-wigs'))->assertOk()->assertSee('Curly Wigs South Africa | Level Up Girlies');
});

it('allows pre-orders, enables structured data and creates the sitemap', function () {
    CoreConfig::query()->updateOrCreate(['code' => 'catalog.inventory.stock_options.back_orders'], ['value' => '0']);

    DB::table('sitemaps')->delete();

    $this->seed(LevelUpStoreSetupSeeder::class);

    expect(core()->getConfigData('catalog.inventory.stock_options.back_orders'))->toBeTruthy()
        ->and(core()->getConfigData('catalog.rich_snippets.products.show_offers'))->toBeTruthy()
        ->and(core()->getConfigData('general.store_identity.settings.whatsapp_numbers'))->toBe('071 705 6003, 083 241 9218')
        ->and(DB::table('sitemaps')->where(['file_name' => 'sitemap.xml', 'path' => '/'])->count())->toBe(1);
});

it('does not bring back contact details which were removed in admin', function () {
    CoreConfig::query()->updateOrCreate(['code' => 'general.store_identity.settings.whatsapp_numbers'], ['value' => '']);

    $this->seed(LevelUpStoreSetupSeeder::class);

    expect(core()->getConfigData('general.store_identity.settings.whatsapp_numbers'))->toBeEmpty();
});

it('repairs footer links to localhost', function () {
    $this->seed(LevelUpStoreSetupSeeder::class);

    expect(get(route('shop.home.index'))->content())->not->toContain('http://localhost/');
});

it('replaces placeholder home page copy and adds one heading', function () {
    $demo = DB::table('theme_customizations')->insertGetId([
        'type' => 'static_content',
        'name' => 'Offer Information',
        'sort_order' => 2,
        'status' => 1,
        'channel_id' => core()->getCurrentChannel()->id,
        'theme_code' => core()->getCurrentChannel()->theme,
    ]);

    DB::table('theme_customization_translations')->insert([
        'theme_customization_id' => $demo,
        'locale' => 'en',
        'options' => json_encode(['html' => '<h1>Get UPTO 40% OFF on your 1st order SHOP NOW</h1>', 'css' => '']),
    ]);

    DB::table('theme_customizations')->where('name', LevelUpHomeCopySeeder::SECTION)->delete();

    DB::table('channel_translations')->update(['home_seo' => json_encode([
        'meta_title' => 'Level Up Girlies',
        'meta_description' => 'jhjhj',
        'meta_keywords' => 'Level Up Girlies, brazillian, weave',
    ])]);

    $this->seed(LevelUpHomeCopySeeder::class);

    $html = get(route('shop.home.index'))->content();

    expect($html)
        ->toContain('<title>Level Up Girlies | Hair, Fashion &amp; Accessories South Africa</title>')
        ->toContain('content="Shop hair, fashion and accessories for women and men at Level Up Girlies.')
        ->toContain('<h1>Hair, Fashion &amp; Accessories That Level Up Your Style</h1>')
        ->not->toContain('40% OFF')
        ->and(preg_match_all('/<h1[\s>]/', $html))->toBe(1);
});

it('keeps home page copy that somebody wrote', function () {
    DB::table('channel_translations')->update(['home_seo' => json_encode([
        'meta_title' => 'Written title',
        'meta_description' => 'Written description',
        'meta_keywords' => '',
    ])]);

    $this->seed(LevelUpHomeCopySeeder::class);

    expect(json_decode(DB::table('channel_translations')->value('home_seo'), true))->toMatchArray([
        'meta_title' => 'Written title',
        'meta_description' => 'Written description',
    ]);
});

it('changes nothing the second time', function () {
    importedWig('FF-CUR-093', 'Full Frontal wig with curly texture, 93 inches.');

    $this->seed([LevelUpStoreSetupSeeder::class, LevelUpHomeCopySeeder::class]);

    $first = seededState();

    $this->seed([LevelUpStoreSetupSeeder::class, LevelUpHomeCopySeeder::class]);

    expect(seededState())->toBe($first);
});
