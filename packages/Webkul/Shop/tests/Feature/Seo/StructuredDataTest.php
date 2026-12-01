<?php

use Illuminate\Support\Facades\DB;
use Webkul\Core\Models\CoreConfig;
use Webkul\Faker\Helpers\Category as CategoryFaker;
use Webkul\Faker\Helpers\Product as ProductFaker;
use Webkul\FPC\Listeners\Product as ProductCacheListener;
use Webkul\Product\Helpers\SEO;
use Webkul\Product\Models\Product;
use Webkul\Product\Models\ProductReview;

use function Pest\Laravel\get;

/**
 * Every JSON-LD block of the page, keyed by its type.
 */
function structuredData(string $html): array
{
    preg_match_all('#<script type="application/ld\+json">(.*?)</script>#s', $html, $matches);

    return collect($matches[1])
        ->map(fn ($json) => json_decode($json, true, flags: JSON_THROW_ON_ERROR))
        ->keyBy('@type')
        ->all();
}

function setConfig(array $values): void
{
    foreach ($values as $code => $value) {
        CoreConfig::query()->where('code', $code)->delete();

        CoreConfig::query()->create(['code' => $code, 'value' => $value]);
    }
}

function setStock(Product $product, int $qty): void
{
    DB::table('product_inventory_indices')->where('product_id', $product->id)->delete();

    DB::table('product_inventory_indices')->insert([
        'product_id' => $product->id,
        'channel_id' => core()->getCurrentChannel()->id,
        'qty' => $qty,
    ]);

    $product->load('inventory_indices');
}

beforeEach(function () {
    config(['app.url' => 'https://levelupgirlies.co.za']);

    setConfig([
        'catalog.rich_snippets.products.enable' => 1,
        'catalog.rich_snippets.products.show_sku' => 1,
        'catalog.rich_snippets.products.show_categories' => 1,
        'catalog.rich_snippets.products.show_images' => 1,
        'catalog.rich_snippets.products.show_reviews' => 1,
        'catalog.rich_snippets.products.show_ratings' => 1,
        'catalog.rich_snippets.products.show_offers' => 1,
        'catalog.rich_snippets.categories.enable' => 1,
        'catalog.inventory.stock_options.back_orders' => 0,
    ]);
});

it('describes a product and its offer', function () {
    $category = (new CategoryFaker)->factory()->create();

    $product = (new ProductFaker)->getSimpleProductFactory()->hasAttached($category)->create();

    setStock($product, 5);

    $data = structuredData(get(route('shop.product_or_category.index', $product->url_key))->content())['Product'];

    expect($data)
        ->toMatchArray([
            '@context' => 'https://schema.org',
            'name' => $product->name,
            'sku' => $product->sku,
            'category' => $category->name,
            'brand' => ['@type' => 'Brand', 'name' => 'Level Up Girlies'],
            'url' => 'https://levelupgirlies.co.za/'.$product->url_key,
        ])
        ->not->toHaveKeys(['categories', 'review', 'aggregateRating'])
        ->and($data['offers'])->toMatchArray([
            '@type' => 'Offer',
            'priceCurrency' => core()->getCurrentCurrencyCode(),
            'price' => number_format($product->getTypeInstance()->getMinimalPrice(), 2, '.', ''),
            'availability' => 'https://schema.org/InStock',
            'itemCondition' => 'https://schema.org/NewCondition',
            'url' => 'https://levelupgirlies.co.za/'.$product->url_key,
        ])
        ->and($data['offers']['seller']['name'])->toBe('Level Up Girlies');
});

it('reports the real availability', function (int $qty, int $backOrders, string $availability) {
    setConfig(['catalog.inventory.stock_options.back_orders' => $backOrders]);

    $product = (new ProductFaker)->getSimpleProductFactory()->create();

    setStock($product, $qty);

    expect(app(SEO::class)->getProductOffers($product)['availability'])->toBe('https://schema.org/'.$availability);
})->with([
    'in stock' => [3, 0, 'InStock'],
    'in stock with back orders allowed' => [3, 1, 'InStock'],
    'sold out' => [0, 0, 'OutOfStock'],
    'available to pre-order' => [0, 1, 'BackOrder'],
]);

it('keeps markup out of the description and can not be broken out of', function () {
    $product = (new ProductFaker)->getSimpleProductFactory()->create();

    $product->description = '<p>Soft &amp; light</p></script><script>alert(1)</script>';

    $json = app(SEO::class)->getProductJsonLd($product);

    expect($json)->not->toContain('</script')
        ->and(json_decode($json, true)['description'])->toStartWith('Soft & light');
});

it('includes reviews once there are approved ones', function () {
    $product = (new ProductFaker)->getSimpleProductFactory()->create();

    ProductReview::factory()->create([
        'product_id' => $product->id,
        'status' => 'approved',
        'rating' => 4,
    ]);

    $data = json_decode(app(SEO::class)->getProductJsonLd($product->refresh()), true);

    expect($data['review'])->toHaveCount(1)
        ->and($data['aggregateRating'])->toMatchArray(['ratingValue' => '4.0', 'reviewCount' => 1]);
});

it('links the lengths of a style', function () {
    $products = collect(['010', '012'])->map(fn ($length) => (new ProductFaker)
        ->getSimpleProductFactory()
        ->create(['sku' => 'TT-SEO-'.$length]));

    $data = json_decode(app(SEO::class)->getProductJsonLd($products[0]), true);

    expect($data['size'])->toBe('10 inch')
        ->and($data['isVariantOf']['@type'])->toBe('ProductGroup')
        ->and($data['isVariantOf']['productGroupID'])->toBe('TT-SEO')
        ->and($data['isVariantOf']['variesBy'])->toBe(['https://schema.org/size'])
        ->and(array_column($data['isVariantOf']['hasVariant'], 'url'))->toBe(['https://levelupgirlies.co.za/'.$products[1]->url_key]);
});

it('gives a product and a category a breadcrumb trail', function () {
    $parent = (new CategoryFaker)->factory()->create();

    $child = (new CategoryFaker)->factory()->create(['parent_id' => $parent->id]);

    $product = (new ProductFaker)->getSimpleProductFactory()->hasAttached($child)->create();

    $trail = fn (string $slug) => collect(structuredData(get(url($slug))->content())['BreadcrumbList']['itemListElement'])
        ->map(fn ($item) => [$item['position'], $item['item']])
        ->all();

    $home = 'https://levelupgirlies.co.za/';

    expect($trail($product->url_key))->toBe([
        [1, $home],
        [2, $home.$parent->slug],
        [3, $home.$child->slug],
        [4, $home.$product->url_key],
    ])->and($trail($child->slug))->toBe([
        [1, $home],
        [2, $home.$parent->slug],
        [3, $home.$child->slug],
    ]);
});

it('does not describe a category page as the website', function () {
    $category = (new CategoryFaker)->factory()->create();

    expect(structuredData(get(url($category->slug))->content()))->not->toHaveKey('WebSite');
});

it('describes the store on the home page', function () {
    setConfig([
        'general.store_identity.settings.whatsapp_numbers' => '071 705 6003 / 083 241 9218, 12345',
        'general.store_identity.settings.social_links' => "https://www.instagram.com/example\njavascript:alert(1)",
        'general.store_identity.settings.description' => 'Hair, fashion and accessories.',
    ]);

    $data = structuredData(get(route('shop.home.index'))->content());

    expect($data['OnlineStore'])
        ->toMatchArray([
            'name' => 'Level Up Girlies',
            'url' => 'https://levelupgirlies.co.za/',
            'description' => 'Hair, fashion and accessories.',
            'sameAs' => ['https://www.instagram.com/example'],
        ])
        ->and(array_column($data['OnlineStore']['contactPoint'], 'telephone'))->toBe(['+27717056003', '+27832419218'])
        ->and($data['OnlineStore']['logo'])->toStartWith('https://')
        ->and($data['WebSite'])->toMatchArray(['name' => 'Level Up Girlies', 'url' => 'https://levelupgirlies.co.za/']);
});

it('refreshes the cached pages which show a changed product', function () {
    $parent = (new CategoryFaker)->factory()->create();

    $child = (new CategoryFaker)->factory()->create(['parent_id' => $parent->id]);

    $product = (new ProductFaker)->getSimpleProductFactory()->hasAttached($child)->create(['sku' => 'TT-FPC-010']);

    $sibling = (new ProductFaker)->getSimpleProductFactory()->create(['sku' => 'TT-FPC-012']);

    expect(app(ProductCacheListener::class)->getForgettableUrls($product->refresh()))
        ->toContain('/'.$product->url_key, '/'.$sibling->url_key, '/'.$child->slug, '/'.$parent->slug);
});
