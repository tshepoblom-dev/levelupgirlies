<?php

use Illuminate\Support\Facades\DB;
use Webkul\Core\Models\CoreConfig;
use Webkul\Faker\Helpers\Category as CategoryFaker;
use Webkul\Faker\Helpers\Product as ProductFaker;
use Webkul\Theme\Models\ThemeCustomization;

use function Pest\Laravel\get;

function saveConfig(string $code, ?string $value): void
{
    CoreConfig::query()->where('code', $code)->delete();

    CoreConfig::query()->create(['code' => $code, 'value' => $value]);
}

function pageFooter(string $html): string
{
    return strstr($html, '<footer');
}

it('links to categories with products from the footer of every page', function () {
    $filled = (new CategoryFaker)->factory()->create();

    $empty = (new CategoryFaker)->factory()->create();

    (new ProductFaker)->getSimpleProductFactory()->hasAttached($filled)->create();

    $footer = pageFooter(get(route('shop.home.contact_us'))->content());

    expect($footer)
        ->toContain('href="'.$filled->url.'"')
        ->not->toContain('href="'.$empty->url.'"');
});

it('shows the whatsapp numbers in the footer and on the contact page', function () {
    saveConfig('general.store_identity.settings.whatsapp_numbers', '071 705 6003, 083 241 9218');

    $html = get(route('shop.home.contact_us'))->content();

    expect(substr_count($html, 'href="https://wa.me/27717056003"'))->toBe(2)
        ->and(pageFooter($html))->toContain('href="https://wa.me/27832419218"')
        ->and($html)->toContain('071 705 6003');
});

it('shows no whatsapp section without numbers', function () {
    saveConfig('general.store_identity.settings.whatsapp_numbers', '');

    expect(get(route('shop.home.contact_us'))->content())->not->toContain('wa.me');
});

it('tells shoppers that a product is a pre-order', function (int $qty, string $backOrders, bool $isPreOrder) {
    saveConfig('catalog.inventory.stock_options.back_orders', $backOrders);

    $product = (new ProductFaker)->getSimpleProductFactory()->create();

    DB::table('product_inventory_indices')->where('product_id', $product->id)->delete();

    DB::table('product_inventory_indices')->insert([
        'product_id' => $product->id,
        'channel_id' => core()->getCurrentChannel()->id,
        'qty' => $qty,
    ]);

    $html = get(route('shop.product_or_category.index', $product->url_key))->assertOk()->content();

    expect(str_contains($html, trans('shop::app.products.view.pre-order-info')))->toBe($isPreOrder);
})->with([
    'in stock' => [2, '1', false],
    'out of stock' => [0, '0', false],
    'out of stock with pre-orders' => [0, '1', true],
]);

it('renders the first banner without waiting for scripts', function () {
    $banner = ThemeCustomization::query()->create([
        'type' => 'image_carousel',
        'name' => 'Banners',
        'sort_order' => 0,
        'status' => 1,
        'channel_id' => core()->getCurrentChannel()->id,
        'theme_code' => core()->getCurrentChannel()->theme,
    ]);

    DB::table('theme_customization_translations')->insert([
        'theme_customization_id' => $banner->id,
        'locale' => 'en',
        'options' => json_encode(['images' => [
            ['image' => 'storage/theme/1/first.webp', 'title' => 'Curly "wigs"', 'link' => '/curly-wigs'],
            ['image' => 'storage/theme/1/second.webp', 'title' => 'Second', 'link' => ''],
        ]]),
    ]);

    preg_match('#<v-carousel.*?</v-carousel>#s', get(route('shop.home.index'))->content(), $carousel);

    expect($carousel[0])
        ->toMatch('#<img[^>]*src="[^"]*storage/theme/1/first\.webp"#')
        ->toContain('alt="Curly &quot;wigs&quot;"')
        ->toContain('fetchpriority="high"')
        ->toContain('href="/curly-wigs"')
        ->not->toMatch('#<img[^>]*second\.webp#');
});

it('describes product photos in the mobile gallery', function () {
    $product = (new ProductFaker)->getSimpleProductFactory()->create();

    expect(get(route('shop.product_or_category.index', $product->url_key))->content())
        ->not->toContain(':alt="media.large_image_url"');
});

it('loads a fixed version of the image search library', function () {
    expect(file_get_contents(base_path('packages/Webkul/Shop/src/Resources/views/search/images/index.blade.php')))
        ->not->toContain('@latest');
});
