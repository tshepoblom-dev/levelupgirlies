<?php

namespace Webkul\Shop\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;
use Webkul\Product\Helpers\LengthGroup;
use Webkul\Product\Helpers\Review;

class ProductResource extends JsonResource
{
    /**
     * Create a new resource instance.
     *
     * @param  mixed  $resource
     * @return void
     */
    public function __construct($resource)
    {
        $this->reviewHelper = app(Review::class);

        parent::__construct($resource);
    }

    /**
     * Transform the resource into an array.
     *
     * @param  Request
     * @return array
     */
    public function toArray($request)
    {
        $productTypeInstance = $this->getTypeInstance();

        return [
            'id' => $this->id,
            'sku' => $this->sku,
            'name' => $this->name,
            'description' => $this->description,
            'url_key' => $this->url_key,
            'base_image' => product_image()->getProductBaseImage($this),
            'images' => product_image()->getGalleryImages($this),
            'video' => $this->cardVideo($this->resource),
            'is_new' => (bool) $this->new,
            'is_featured' => (bool) $this->featured,
            'on_sale' => (bool) $productTypeInstance->haveDiscount(),
            'is_saleable' => (bool) $productTypeInstance->isSaleable(),
            'is_wishlist' => (bool) auth()->guard()->user()?->wishlist_items
                ->where('channel_id', core()->getCurrentChannel()->id)
                ->where('product_id', $this->id)->count(),
            'min_price' => core()->formatPrice($productTypeInstance->getMinimalPrice()),
            'prices' => $productTypeInstance->getProductPrices(),
            'price_html' => $productTypeInstance->getPriceHtml(),
            'ratings' => [
                'average' => $this->reviewHelper->getAverageRating($this),
                'total' => $this->reviewHelper->getTotalRating($this),
            ],
            'reviews' => [
                'total' => $this->reviewHelper->getTotalReviews($this),
            ],
            ...$this->lengthGroup(),
        ];
    }

    /**
     * Card data for a product that stands for all the lengths of its style.
     */
    protected function lengthGroup(): array
    {
        $lengthGroup = app(LengthGroup::class);

        if (! $lengthGroup->isRepresentative($this->id)) {
            return [];
        }

        $siblings = $lengthGroup->siblings($this->resource);

        if ($siblings->isEmpty()) {
            return [];
        }

        $data = [
            'name' => $lengthGroup->styleName($this->name),
            'is_saleable' => $siblings->contains('is_saleable', true),
            'length_group' => [
                'count' => $siblings->count(),
                'from_price' => core()->currency($siblings->min('price')),
                'is_single_price' => $siblings->min('price') == $siblings->max('price'),
            ],
        ];

        $withImage = $siblings->first(fn ($sibling) => $sibling['product']->images->isNotEmpty());

        if ($this->images->isEmpty() && $withImage) {
            $data['base_image'] = product_image()->getProductBaseImage($withImage['product']);
        }

        if ($this->videos->isEmpty()) {
            $withVideo = $siblings->first(fn ($sibling) => $sibling['product']->videos->isNotEmpty());

            if ($withVideo) {
                $data['video'] = $this->cardVideo($withVideo['product']);
            }
        }

        return $data;
    }

    /**
     * The product's first video, played silently on product cards.
     *
     * The file is not checked on disk (that would cost a storage call per
     * card): if it is missing the card keeps showing the picture.
     */
    protected function cardVideo($product): ?array
    {
        $video = $product->videos->first();

        if (! $video) {
            return null;
        }

        return [
            'url' => Storage::url($video->path),
        ];
    }
}
