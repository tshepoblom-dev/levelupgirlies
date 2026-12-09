<?php

use Illuminate\Support\Facades\Storage;
use Webkul\Faker\Helpers\Product as ProductFaker;
use Webkul\Product\Models\ProductVideo;
use Webkul\Shop\Http\Resources\ProductResource;

it('gives product cards the first video of a product', function () {
    $product = (new ProductFaker)->getSimpleProductFactory()->create();

    foreach ([2 => 'second.mp4', 1 => 'first.mp4'] as $position => $file) {
        ProductVideo::create([
            'type' => 'videos',
            'path' => 'product/'.$product->id.'/'.$file,
            'product_id' => $product->id,
            'position' => $position,
        ]);
    }

    $data = (new ProductResource($product->refresh()))->toArray(request());

    expect($data['video'])->toBe([
        'url' => Storage::url('product/'.$product->id.'/first.mp4'),
    ]);
});

it('gives no card video to a product without videos', function () {
    $product = (new ProductFaker)->getSimpleProductFactory()->create();

    $data = (new ProductResource($product))->toArray(request());

    expect($data['video'])->toBeNull();
});
