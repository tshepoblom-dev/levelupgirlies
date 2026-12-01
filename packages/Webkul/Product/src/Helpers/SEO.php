<?php

namespace Webkul\Product\Helpers;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Webkul\Category\Contracts\Category;
use Webkul\Product\Contracts\Product;
use Webkul\Shop\Helpers\Seo as StoreSeo;

class SEO
{
    /**
     * Create a new helper instance.
     *
     * @return void
     */
    public function __construct(
        protected StoreSeo $storeSeo,
        protected LengthGroup $lengthGroup
    ) {}

    /**
     * Returns product json ld data for product
     *
     * @param  Product  $product
     * @return string
     */
    public function getProductJsonLd($product)
    {
        $data = [
            '@context' => 'https://schema.org',
            '@type' => 'Product',
            'name' => $product->name,
            'description' => $this->storeSeo->plainText($product->description),
            'url' => $this->storeSeo->canonical($product->url_key),
            'brand' => [
                '@type' => 'Brand',
                'name' => $this->storeSeo->brand(),
            ],
        ];

        if (core()->getConfigData('catalog.rich_snippets.products.show_sku')) {
            $data['sku'] = $product->sku;
        }

        if (core()->getConfigData('catalog.rich_snippets.products.show_weight')) {
            $data['weight'] = $product->weight;
        }

        if (core()->getConfigData('catalog.rich_snippets.products.show_categories')) {
            $data['category'] = $this->getProductCategories($product);
        }

        if (core()->getConfigData('catalog.rich_snippets.products.show_images')) {
            $data['image'] = $this->getProductImages($product);
        }

        $hasReviews = app(Review::class)->getTotalReviews($product) > 0;

        if (
            $hasReviews
            && core()->getConfigData('catalog.rich_snippets.products.show_reviews')
        ) {
            $data['review'] = $this->getProductReviews($product);
        }

        if (
            $hasReviews
            && core()->getConfigData('catalog.rich_snippets.products.show_ratings')
        ) {
            $data['aggregateRating'] = $this->getProductAggregateRating($product);
        }

        if (core()->getConfigData('catalog.rich_snippets.products.show_offers')) {
            $data['offers'] = $this->getProductOffers($product);
        }

        $data = array_merge($data, $this->getProductLengths($product));

        return $this->storeSeo->encode(array_filter($data, fn ($value) => ! in_array($value, ['', [], null], true)));
    }

    /**
     * Returns product categories
     *
     * @param  Product  $product
     * @return string
     */
    public function getProductCategories($product)
    {
        return $this->getCategoryTrail($product)->pluck('name')->implode(' > ');
    }

    /**
     * Returns product images
     *
     * @param  Product  $product
     * @return array
     */
    public function getProductImages($product)
    {
        $images = [];

        foreach ($product->images as $image) {
            if (! Storage::has($image->path)) {
                continue;
            }

            $images[] = $this->storeSeo->absolute($image->url);
        }

        return $images;
    }

    /**
     * Returns product reviews
     *
     * @param  Product  $product
     * @return array
     */
    public function getProductReviews($product)
    {
        $reviews = [];

        foreach ($product->reviews()->where('status', 'approved')->get() as $review) {
            $reviews[] = [
                '@type' => 'Review',
                'reviewRating' => [
                    '@type' => 'Rating',
                    'ratingValue' => $review->rating,
                    'bestRating' => '5',
                ],
                'author' => [
                    '@type' => 'Person',
                    'name' => $review->name,
                ],
            ];
        }

        return $reviews;
    }

    /**
     * Returns product average ratings
     *
     * @param  Product  $product
     * @return array
     */
    public function getProductAggregateRating($product)
    {
        $reviewHelper = app('Webkul\Product\Helpers\Review');

        return [
            '@type' => 'AggregateRating',
            'ratingValue' => $reviewHelper->getAverageRating($product),
            'reviewCount' => $reviewHelper->getTotalReviews($product),
        ];
    }

    /**
     * Returns product offer
     *
     * @param  Product  $product
     * @return array
     */
    public function getProductOffers($product)
    {
        return [
            '@type' => 'Offer',
            'url' => $this->storeSeo->canonical($product->url_key),
            'priceCurrency' => core()->getCurrentCurrencyCode(),
            'price' => number_format(core()->convertPrice($product->getTypeInstance()->getMinimalPrice()), 2, '.', ''),
            'availability' => 'https://schema.org/'.$this->getAvailability($product),
            'itemCondition' => 'https://schema.org/NewCondition',
            'seller' => [
                '@type' => 'Organization',
                'name' => $this->storeSeo->brand(),
            ],
        ];
    }

    /**
     * Returns the schema.org availability of the product.
     */
    public function getAvailability(Product $product): string
    {
        if (! $product->getTypeInstance()->isSaleable()) {
            return 'OutOfStock';
        }

        return $this->isOnBackOrder($product) ? 'BackOrder' : 'InStock';
    }

    /**
     * Whether the product can be ordered although there is no stock of it.
     */
    public function isOnBackOrder(Product $product): bool
    {
        return in_array($product->type, ['simple', 'virtual'])
            && $product->manage_stock
            && $product->getTypeInstance()->totalQuantity() < 1
            && $product->getTypeInstance()->isSaleable();
    }

    /**
     * Returns the length of the product and the other lengths of its style.
     */
    public function getProductLengths(Product $product): array
    {
        $siblings = $this->lengthGroup->siblings($product);

        if ($siblings->isEmpty()) {
            return [];
        }

        $parsed = $this->lengthGroup->parse($product->sku);

        return [
            'size' => $parsed['length'].' inch',
            'isVariantOf' => [
                '@type' => 'ProductGroup',
                'name' => $this->lengthGroup->styleName($product->name),
                'productGroupID' => $parsed['style'],
                'variesBy' => ['https://schema.org/size'],
                'hasVariant' => $siblings
                    ->reject(fn ($sibling) => $sibling['id'] === $product->id)
                    ->map(fn ($sibling) => [
                        '@type' => 'Product',
                        'url' => $this->storeSeo->canonical($sibling['url_key']),
                    ])
                    ->values()
                    ->all(),
            ],
        ];
    }

    /**
     * Returns the enabled categories above the product, from the top level to the closest one.
     */
    public function getCategoryTrail(Product $product): Collection
    {
        return $product->categories
            ->where('status', 1)
            ->map(fn ($category) => $this->getCategoryAncestors($category)->push($category))
            ->sortBy([
                fn ($a, $b) => $b->count() <=> $a->count(),
                fn ($a, $b) => $a->last()->id <=> $b->last()->id,
            ])
            ->first() ?? collect();
    }

    /**
     * Returns the categories above the category, without the root of the store.
     */
    protected function getCategoryAncestors(Category $category): Collection
    {
        $rootIds = core()->getAllChannels()->pluck('root_category_id');

        return $category->ancestors()
            ->defaultOrder()
            ->get()
            ->reject(fn ($ancestor) => $rootIds->contains($ancestor->id) || ! $ancestor->status)
            ->values()
            ->toBase();
    }

    /**
     * Returns breadcrumb json ld data for product
     */
    public function getProductBreadcrumbJsonLd(Product $product): string
    {
        return $this->getBreadcrumbJsonLd(
            $this->getCategoryTrail($product)
                ->map(fn ($category) => [$category->name, $category->slug])
                ->push([$product->name, $product->url_key])
        );
    }

    /**
     * Returns breadcrumb json ld data for the pages below the home page
     */
    protected function getBreadcrumbJsonLd(Collection $pages): string
    {
        return $this->storeSeo->encode([
            '@context' => 'https://schema.org',
            '@type' => 'BreadcrumbList',
            'itemListElement' => $pages
                ->prepend([trans('shop::app.customers.account.home'), ''])
                ->values()
                ->map(fn ($page, $index) => [
                    '@type' => 'ListItem',
                    'position' => $index + 1,
                    'name' => $page[0],
                    'item' => $this->storeSeo->canonical($page[1]),
                ])
                ->all(),
        ]);
    }

    /**
     * Returns json ld data for category
     *
     * @param  Category  $category
     * @return string
     */
    public function getCategoryJsonLd($category)
    {
        return $this->getBreadcrumbJsonLd(
            $this->getCategoryAncestors($category)
                ->push($category)
                ->map(fn ($category) => [$category->name, $category->slug])
        );
    }
}
