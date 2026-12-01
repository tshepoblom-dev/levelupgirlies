<?php

use Illuminate\Support\Facades\Storage;
use Webkul\CMS\Models\Page;
use Webkul\Core\Models\CoreConfig;
use Webkul\Faker\Helpers\Category as CategoryFaker;
use Webkul\Faker\Helpers\Product as ProductFaker;
use Webkul\Sitemap\Jobs\ProcessSitemap;
use Webkul\Sitemap\Models\Sitemap;

use function Pest\Laravel\get;
use function Pest\Laravel\post;

/**
 * Values of every tag matching the pattern in the document head.
 */
function headMatches(string $html, string $pattern): array
{
    preg_match_all($pattern, strstr($html, '</head>', true), $matches);

    return $matches[1];
}

function canonicals(string $html): array
{
    return headMatches($html, '/<link\s+rel="canonical"\s+href="([^"]*)"/');
}

function robots(string $html): array
{
    return headMatches($html, '/<meta\s+name="robots"\s+content="([^"]*)"/');
}

function createCmsPage(string $content, array $translation = []): Page
{
    $page = Page::factory()->create();

    $page->translations()->create([
        'locale' => 'en',
        'url_key' => 'page-'.uniqid(),
        'page_title' => 'Delivery Guide',
        'html_content' => $content,
        'meta_title' => '',
        'meta_description' => '',
        'meta_keywords' => '',
        ...$translation,
    ]);

    $page->channels()->sync([core()->getCurrentChannel()->id]);

    return $page->refresh();
}

beforeEach(function () {
    config(['app.url' => 'https://levelupgirlies.co.za']);
});

it('gives the home page a canonical without query parameters', function () {
    $html = get('https://levelupgirlies.co.za/?utm_source=instagram')->assertOk()->content();

    expect(canonicals($html))->toBe(['https://levelupgirlies.co.za/'])
        ->and(robots($html))->toHaveCount(1)
        ->and(robots($html)[0])->toStartWith('index, follow');
});

it('declares South African English', function () {
    $html = get(route('shop.home.index'))->content();

    expect($html)->toContain('lang="en-ZA"');

    expect(headMatches($html, '/<meta\s+property="og:locale"\s+content="([^"]*)"/'))->toBe(['en_ZA']);
});

it('gives a product one canonical, title, description and set of open graph tags', function () {
    $product = (new ProductFaker)->getSimpleProductFactory()->create();

    $html = get(route('shop.product_or_category.index', [$product->url_key, 'sort' => 'price-asc']))
        ->assertOk()
        ->content();

    expect(canonicals($html))->toBe(['https://levelupgirlies.co.za/'.$product->url_key])
        ->and(headMatches($html, '/(<title>)/'))->toHaveCount(1)
        ->and(headMatches($html, '/<meta\s+name="(description)"/'))->toHaveCount(1)
        ->and(headMatches($html, '/<meta\s+property="og:title"\s+content="([^"]*)"/'))->toHaveCount(1)
        ->and(headMatches($html, '/<meta\s+property="og:type"\s+content="([^"]*)"/'))->toBe(['product'])
        ->and(headMatches($html, '/<meta\s+property="og:url"\s+content="([^"]*)"/'))->toBe(['https://levelupgirlies.co.za/'.$product->url_key])
        ->and(headMatches($html, '/<meta\s+name="(twitter:card)"/'))->toHaveCount(1);
});

it('indexes a category with products on its own address only', function () {
    $category = (new CategoryFaker)->factory()->create();

    (new ProductFaker)->getSimpleProductFactory()->hasAttached($category)->create();

    $html = get(url(strtoupper($category->slug)).'?sort=price-asc')->assertOk()->content();

    expect(canonicals($html))->toBe(['https://levelupgirlies.co.za/'.$category->slug])
        ->and(robots($html)[0])->toStartWith('index, follow');
});

it('indexes a parent category whose products are in its sub category', function () {
    $parent = (new CategoryFaker)->factory()->create();

    $child = (new CategoryFaker)->factory()->create(['parent_id' => $parent->id]);

    (new ProductFaker)->getSimpleProductFactory()->hasAttached($child)->create();

    expect(robots(get(url($parent->slug))->content())[0])->toStartWith('index, follow');
});

it('keeps an empty category out of the index', function () {
    $category = (new CategoryFaker)->factory()->create();

    expect(robots(get(url($category->slug))->content()))->toBe(['noindex, follow']);
});

it('keeps private and search pages out of the index', function (string $route) {
    expect(robots(get(route($route))->assertOk()->content()))->toBe(['noindex, follow']);
})->with([
    'shop.search.index',
    'shop.compare.index',
    'shop.checkout.cart.index',
    'shop.customer.session.index',
    'shop.customers.register.index',
    'shop.customers.forgot_password.create',
]);

it('keeps placeholder cms pages out of the index', function (string $content) {
    $page = createCmsPage($content);

    expect(robots(get(route('shop.cms.page', $page->url_key))->assertOk()->content()))->toBe(['noindex, follow']);
})->with([
    '<div class="static-container"><div class="mb-5">Return Policy Page Content</div></div>',
    '<div class="static-container"><div class="mb-5">What&#039;s New page content</div></div>',
    '<p>&nbsp;</p>',
]);

it('indexes a written cms page with a fallback title, description and heading', function () {
    $page = createCmsPage('<p>We pack orders with care &amp; send a tracking number.</p>');

    $html = get(route('shop.cms.page', $page->url_key))->assertOk()->content();

    expect(robots($html)[0])->toStartWith('index, follow')
        ->and(canonicals($html))->toBe(['https://levelupgirlies.co.za/page/'.$page->url_key])
        ->and($html)->toMatch('/<title>\s*Delivery Guide \| Level Up Girlies\s*<\/title>/')
        ->and(headMatches($html, '/<meta\s+name="description"\s+content="([^"]*)"/'))->toBe(['We pack orders with care &amp; send a tracking number.'])
        ->and(preg_match_all('/<h1[\s>]/', $html))->toBe(1);
});

it('does not add a second heading to a cms page which has its own', function () {
    $page = createCmsPage('<h1>How we deliver</h1><p>Text.</p>');

    expect(preg_match_all('/<h1[\s>]/', get(route('shop.cms.page', $page->url_key))->content()))->toBe(1);
});

it('returns 404 for addresses that are not a product or category', function (string $path) {
    get($path)->assertNotFound();
})->with(['/foo.php', '/.env', '/wp-login.php', '/no-such-page']);

it('marks api and admin responses as not indexable', function () {
    expect(get(route('shop.api.categories.index'))->headers->get('X-Robots-Tag'))->toBe('noindex')
        ->and(get(route('admin.session.create'))->headers->get('X-Robots-Tag'))->toBe('noindex')
        ->and(get(route('shop.home.index'))->headers->has('X-Robots-Tag'))->toBeFalse();
});

it('redirects to the canonical host in a single hop', function (string $from, string $to) {
    get($from)->assertStatus(301)->assertRedirect($to);
})->with([
    ['http://levelupgirlies.co.za/wigs?sort=price-asc', 'https://levelupgirlies.co.za/wigs?sort=price-asc'],
    ['https://www.levelupgirlies.co.za/wigs', 'https://levelupgirlies.co.za/wigs'],
    ['http://www.levelupgirlies.co.za/', 'https://levelupgirlies.co.za/'],
]);

it('does not redirect the canonical host, other hosts or submitted forms', function () {
    get('https://levelupgirlies.co.za/contact-us')->assertOk();

    get('http://127.0.0.1:8000/contact-us')->assertOk();

    expect(post('http://levelupgirlies.co.za/contact-us/send-mail')->getStatusCode())->not->toBe(301);
});

it('lists only indexable pages in the sitemap and serves it from the root', function () {
    Storage::fake('public');

    $filled = (new CategoryFaker)->factory()->create();

    $empty = (new CategoryFaker)->factory()->create();

    $product = (new ProductFaker)->getSimpleProductFactory()->hasAttached($filled)->create();

    $written = createCmsPage('<p>Real information.</p>');

    $placeholder = createCmsPage('<div>Shipping Policy Page Content</div>');

    CoreConfig::query()->where('code', 'general.sitemap.settings.enabled')->delete();

    Sitemap::query()->delete();

    ProcessSitemap::dispatchSync($sitemap = Sitemap::create(['file_name' => 'sitemap.xml', 'path' => '/']));

    $index = get('/sitemap.xml')->assertOk();

    expect($index->headers->get('Content-Type'))->toContain('xml');

    preg_match('#<loc>(.*?)</loc>#', $index->content(), $match);

    expect($match[1])->toEndWith('/sitemap-'.$sitemap->id.'-1.xml')->not->toContain('/storage/');

    $urls = get($match[1])->assertOk()->content();

    expect($urls)
        ->toContain('/'.$filled->slug.'</loc>')
        ->toContain('/'.$product->url_key.'</loc>')
        ->toContain('/page/'.$written->url_key.'</loc>')
        ->toContain('/contact-us</loc>')
        ->not->toContain('/'.$empty->slug.'</loc>')
        ->not->toContain('/page/'.$placeholder->url_key.'</loc>')
        ->not->toContain('/customer')
        ->not->toContain('/checkout')
        ->not->toContain('/admin');
});

it('returns 404 when there is no sitemap', function () {
    Storage::fake('public');

    get('/sitemap.xml')->assertNotFound();
});

it('points crawlers to the sitemap and leaves the api open for rendering', function () {
    $robots = file_get_contents(base_path('public/robots.txt'));

    expect($robots)
        ->toContain('Sitemap: https://levelupgirlies.co.za/sitemap.xml')
        ->toContain('Disallow: /checkout')
        ->toContain('Disallow: /customer')
        ->not->toContain('Disallow: /api')
        ->not->toContain('Disallow: /search');
});
