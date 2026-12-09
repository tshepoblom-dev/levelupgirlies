<?php

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Webkul\Faker\Helpers\Product as ProductFaker;
use Webkul\Product\Models\Product;
use Webkul\Product\Models\ProductImage;
use Webkul\Product\Models\ProductVideo;

use function Pest\Laravel\get;
use function Pest\Laravel\getJson;
use function Pest\Laravel\post;
use function Pest\Laravel\postJson;
use function Pest\Laravel\putJson;

/**
 * Give a product stored images without touching real files.
 */
function bulkEditImages(Product $product, int $count): array
{
    return collect(range(1, $count))->map(fn ($position) => ProductImage::create([
        'type' => 'images',
        'path' => 'product/'.$product->id.'/existing-'.$position.'.webp',
        'product_id' => $product->id,
        'position' => $position,
    ])->id)->all();
}

/**
 * Give a product stored videos without touching real files.
 */
function bulkEditVideos(Product $product, int $count): array
{
    return collect(range(1, $count))->map(fn ($position) => ProductVideo::create([
        'type' => 'videos',
        'path' => 'product/'.$product->id.'/existing-'.$position.'.mp4',
        'product_id' => $product->id,
        'position' => $position,
    ])->id)->all();
}

it('shows the bulk edit page', function () {
    $this->loginAsAdmin();

    get(route('admin.catalog.products.bulk_edit.index'))
        ->assertOk()
        ->assertSeeText(trans('admin::app.catalog.products.bulk-edit.title'));
});

it('lists products as grid rows and filters by search', function () {
    $product = (new ProductFaker)->getSimpleProductFactory()->create();

    $this->loginAsAdmin();

    getJson(route('admin.catalog.products.bulk_edit.rows', ['search' => $product->sku]))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $product->id)
        ->assertJsonPath('data.0.sku', $product->sku)
        ->assertJsonPath('data.0.name', $product->name)
        ->assertJsonStructure(['data' => [[
            'id', 'type', 'sku', 'name', 'url_key', 'price', 'special_price', 'qty', 'status',
            'new', 'featured', 'visible_individually', 'short_description', 'description',
            'meta_title', 'meta_description', 'weight', 'category_ids', 'images', 'videos', 'locked', 'edit_url',
        ]], 'meta' => ['current_page', 'last_page', 'per_page', 'total']]);
});

it('saves only the changed fields of several products and leaves images and categories alone', function () {
    [$first, $second] = (new ProductFaker)->getSimpleProductFactory()->count(2)->create();

    $first->categories()->sync([1]);

    bulkEditImages($first, 2);

    $this->loginAsAdmin();

    putJson(route('admin.catalog.products.bulk_edit.save'), [
        'rows' => [
            $first->id => ['name' => 'Bulk Edited Wig', 'price' => '1299.50', 'status' => 0, 'meta_title' => 'Bulk meta'],
            $second->id => ['featured' => 1, 'new' => true],
        ],
    ])
        ->assertOk()
        ->assertJsonPath('saved', [$first->id, $second->id])
        ->assertJsonPath('rows.'.$first->id.'.name', 'Bulk Edited Wig');

    $this->assertDatabaseHas('product_flat', [
        'product_id' => $first->id,
        'name' => 'Bulk Edited Wig',
        'price' => 1299.50,
        'status' => 0,
        'meta_title' => 'Bulk meta',
    ]);

    $this->assertDatabaseHas('product_flat', [
        'product_id' => $second->id,
        'featured' => 1,
        'new' => 1,
    ]);

    expect($first->refresh()->images()->count())->toBe(2)
        ->and($first->categories()->pluck('categories.id')->all())->toBe([1]);
});

it('reports invalid rows and still saves the valid ones', function () {
    [$first, $second, $third] = (new ProductFaker)->getSimpleProductFactory()->count(3)->create();

    $this->loginAsAdmin();

    $response = putJson(route('admin.catalog.products.bulk_edit.save'), [
        'rows' => [
            $first->id => ['price' => '100', 'special_price' => '150'],
            $second->id => ['sku' => $third->sku],
            $third->id => ['name' => 'Still Saved'],
        ],
    ])->assertOk();

    expect($response->json('saved'))->toBe([$third->id])
        ->and($response->json('errors.'.$first->id))->toHaveKey('special_price')
        ->and($response->json('errors.'.$second->id))->toHaveKey('sku');

    $this->assertDatabaseHas('product_flat', ['product_id' => $third->id, 'name' => 'Still Saved']);

    $this->assertDatabaseMissing('product_flat', ['product_id' => $first->id, 'special_price' => 150]);
});

it('updates categories and stock without touching images', function () {
    $product = (new ProductFaker)->getSimpleProductFactory()->create();

    bulkEditImages($product, 1);

    $this->loginAsAdmin();

    putJson(route('admin.catalog.products.bulk_edit.save'), [
        'rows' => [
            $product->id => ['category_ids' => [1], 'qty' => '37'],
        ],
    ])
        ->assertOk()
        ->assertJsonPath('saved', [$product->id])
        ->assertJsonPath('rows.'.$product->id.'.qty', 37);

    $this->assertDatabaseHas('product_categories', ['product_id' => $product->id, 'category_id' => 1]);

    $this->assertDatabaseHas('product_inventories', ['product_id' => $product->id, 'inventory_source_id' => 1, 'qty' => 37]);

    expect($product->images()->count())->toBe(1);
});

it('clears a special price', function () {
    $product = (new ProductFaker)->getSimpleProductFactory()->create();

    $this->loginAsAdmin();

    putJson(route('admin.catalog.products.bulk_edit.save'), [
        'rows' => [$product->id => ['price' => '500', 'special_price' => '400']],
    ])->assertJsonPath('saved', [$product->id]);

    putJson(route('admin.catalog.products.bulk_edit.save'), [
        'rows' => [$product->id => ['special_price' => null]],
    ])->assertJsonPath('saved', [$product->id]);

    $this->assertDatabaseHas('product_flat', ['product_id' => $product->id, 'special_price' => null]);
});

it('reorders, deletes and uploads pictures for one product', function () {
    Storage::fake('public');

    $product = (new ProductFaker)->getSimpleProductFactory()->create();

    [$firstId, $secondId] = bulkEditImages($product, 2);

    $this->loginAsAdmin();

    post(route('admin.catalog.products.bulk_edit.images', $product->id), [
        'order' => ['n:0', 'e:'.$secondId],
        'files' => [0 => UploadedFile::fake()->image('new.jpg', 40, 40)],
    ], ['Accept' => 'application/json'])
        ->assertOk()
        ->assertJsonCount(2, 'images');

    $images = $product->refresh()->images;

    expect($images->pluck('id')->contains($firstId))->toBeFalse()
        ->and($images->first()->path)->toEndWith('.webp')
        ->and($images->first()->position)->toBe(1)
        ->and($images->last()->id)->toBe($secondId)
        ->and($images->last()->position)->toBe(2);

    Storage::disk('public')->assertExists($images->first()->path);
});

it('previews SKU-named photos without writing anything', function () {
    $product = (new ProductFaker)->getSimpleProductFactory()->create();

    $this->loginAsAdmin();

    $response = postJson(route('admin.catalog.products.bulk_edit.match_images'), [
        'preview' => 1,
        'names' => [$product->sku.'_2.jpg', strtoupper($product->sku).'.png', 'not-a-product.webp', 'notes.txt'],
    ])->assertOk();

    expect(collect($response->json('matched'))->pluck('product_id')->unique()->all())->toBe([$product->id])
        ->and(collect($response->json('matched'))->pluck('position')->all())->toBe([2, 0])
        ->and($response->json('unmatched'))->toBe(['not-a-product.webp', 'notes.txt'])
        ->and($product->images()->count())->toBe(0);
});

it('adds SKU-named photos to products in file-number order', function () {
    Storage::fake('public');

    $product = (new ProductFaker)->getSimpleProductFactory()->create();

    [$existingId] = bulkEditImages($product, 1);

    $this->loginAsAdmin();

    post(route('admin.catalog.products.bulk_edit.match_images'), [
        'mode' => 'append',
        'files' => [
            UploadedFile::fake()->image($product->sku.'_3.jpg', 30, 30),
            UploadedFile::fake()->image($product->sku.'.jpg', 30, 30),
            UploadedFile::fake()->image('unknown-sku.jpg', 30, 30),
        ],
    ], ['Accept' => 'application/json'])
        ->assertOk()
        ->assertJsonPath('unmatched', ['unknown-sku.jpg'])
        ->assertJsonCount(3, 'images.'.$product->id);

    $images = $product->refresh()->images;

    expect($images->pluck('position')->all())->toBe([1, 2, 3])
        ->and($images->first()->id)->toBe($existingId);
});

it('replaces pictures with SKU-named photos', function () {
    Storage::fake('public');

    $product = (new ProductFaker)->getSimpleProductFactory()->create();

    [$existingId] = bulkEditImages($product, 1);

    $this->loginAsAdmin();

    post(route('admin.catalog.products.bulk_edit.match_images'), [
        'mode' => 'replace',
        'files' => [UploadedFile::fake()->image($product->sku.'.jpg', 30, 30)],
    ], ['Accept' => 'application/json'])->assertOk();

    $images = $product->refresh()->images;

    expect($images)->toHaveCount(1)
        ->and($images->first()->id)->not->toBe($existingId);
});

it('blocks admins whose role lacks the bulk edit permission', function () {
    $role = \Webkul\User\Models\Role::factory()->create([
        'permission_type' => 'custom',
        'permissions' => ['catalog', 'catalog.products'],
    ]);

    $this->loginAsAdmin(\Webkul\User\Models\Admin::factory()->create(['role_id' => $role->id]));

    getJson(route('admin.catalog.products.bulk_edit.rows'))->assertUnauthorized();

    putJson(route('admin.catalog.products.bulk_edit.save'), ['rows' => [1 => ['name' => 'x']]])->assertUnauthorized();
});

it('lists the videos of a product in its grid row', function () {
    $product = (new ProductFaker)->getSimpleProductFactory()->create();

    [$videoId] = bulkEditVideos($product, 1);

    $this->loginAsAdmin();

    getJson(route('admin.catalog.products.bulk_edit.rows', ['search' => $product->sku]))
        ->assertOk()
        ->assertJsonCount(1, 'data.0.videos')
        ->assertJsonPath('data.0.videos.0.id', $videoId);
});

it('reorders, deletes and uploads videos for one product', function () {
    Storage::fake('public');

    $product = (new ProductFaker)->getSimpleProductFactory()->create();

    [$firstId, $secondId] = bulkEditVideos($product, 2);

    $this->loginAsAdmin();

    post(route('admin.catalog.products.bulk_edit.videos', $product->id), [
        'order' => ['n:0', 'e:'.$secondId],
        'files' => [0 => UploadedFile::fake()->create('clip.mp4', 100, 'video/mp4')],
    ], ['Accept' => 'application/json'])
        ->assertOk()
        ->assertJsonCount(2, 'videos');

    $videos = $product->refresh()->videos;

    expect($videos->pluck('id')->contains($firstId))->toBeFalse()
        ->and($videos->first()->position)->toBe(1)
        ->and($videos->first()->type)->toBe('videos')
        ->and($videos->last()->id)->toBe($secondId)
        ->and($videos->last()->position)->toBe(2);

    Storage::disk('public')->assertExists($videos->first()->path);
});

it('rejects files that are not videos', function () {
    Storage::fake('public');

    $product = (new ProductFaker)->getSimpleProductFactory()->create();

    $this->loginAsAdmin();

    postJson(route('admin.catalog.products.bulk_edit.videos', $product->id), [
        'order' => ['n:0'],
        'files' => [0 => UploadedFile::fake()->image('not-a-video.jpg')],
    ])->assertUnprocessable();

    expect($product->videos()->count())->toBe(0);
});

it('leaves videos alone when pictures are saved', function () {
    Storage::fake('public');

    $product = (new ProductFaker)->getSimpleProductFactory()->create();

    bulkEditVideos($product, 1);

    $this->loginAsAdmin();

    post(route('admin.catalog.products.bulk_edit.images', $product->id), [
        'order' => ['n:0'],
        'files' => [0 => UploadedFile::fake()->image('new.jpg', 40, 40)],
    ], ['Accept' => 'application/json'])->assertOk();

    expect($product->videos()->count())->toBe(1);
});
