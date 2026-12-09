<?php

namespace Webkul\Product\Helpers;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Webkul\Product\Contracts\Product;
use Webkul\Product\Models\ProductProxy;

/**
 * Groups simple products that are the same style in different lengths.
 *
 * The relation is read from the SKU: `FF-STR-018` is the 18 inch length of style `FF-STR`.
 * Products whose SKU does not follow the pattern, and styles with a single length, are left alone.
 */
class LengthGroup
{
    /**
     * Style code and three digit length.
     */
    protected const SKU_PATTERN = '/^([A-Z0-9]+-[A-Z0-9]+)-(\d{3})$/';

    /**
     * Groups resolved during this request, keyed by style code.
     */
    protected array $groups = [];

    /**
     * Ids of the listed products, when the listing shows every style once.
     */
    protected array $representatives = [];

    /**
     * Split a SKU into its style code and length.
     */
    public function parse(?string $sku): ?array
    {
        if (! preg_match(self::SKU_PATTERN, (string) $sku, $matches)) {
            return null;
        }

        return [
            'style' => $matches[1],
            'length' => (int) $matches[2],
        ];
    }

    /**
     * Product name without its length, e.g. `Full Frontal Wigs - Straight`.
     */
    public function styleName(string $name): string
    {
        return preg_replace('/\s*[-–]\s*\d+\s*inch(es)?\s*$/iu', '', $name);
    }

    /**
     * Remember that these products stand for their whole style.
     */
    public function markRepresentatives(iterable $ids): void
    {
        foreach ($ids as $id) {
            $this->representatives[$id] = true;
        }
    }

    /**
     * Whether the product stands for its whole style.
     */
    public function isRepresentative(int $id): bool
    {
        return isset($this->representatives[$id]);
    }

    /**
     * All lengths of the product's style, shortest first. Empty when there is nothing to choose.
     */
    public function siblings(Product $product): Collection
    {
        $parsed = $this->parse($product->sku);

        if (! $parsed) {
            return collect();
        }

        return $this->groups[$parsed['style']] ??= $this->loadSiblings($parsed['style']);
    }

    /**
     * Ids to leave out of a listing so that every style shows up once.
     *
     * The choice is restricted to the listed categories, so that a style is never hidden because
     * its representative belongs to another category.
     */
    public function hiddenProductIds(int $channelId, array $categoryIds = []): array
    {
        $query = DB::table('products')
            ->join('product_channels', 'product_channels.product_id', '=', 'products.id')
            ->where('product_channels.channel_id', $channelId)
            ->whereNull('products.parent_id')
            ->where('products.type', 'simple');

        if ($categoryIds) {
            $query->whereIn('products.id', DB::table('product_categories')
                ->select('product_id')
                ->whereIn('category_id', $categoryIds));
        }

        $products = $query->pluck('products.sku', 'products.id')
            ->map(fn ($sku) => $this->parse($sku))
            ->filter();

        $visible = $this->visibleProductIds($products->keys());

        $styles = $products
            ->intersectByKeys($visible)
            ->map(fn ($parsed, $id) => ['id' => $id, ...$parsed])
            ->groupBy('style')
            ->filter(fn ($lengths) => $lengths->count() > 1);

        if ($styles->isEmpty()) {
            return [];
        }

        $ids = $styles->flatten(1)->pluck('id');

        $inStock = DB::table('product_inventory_indices')
            ->whereIn('product_id', $ids)
            ->where('channel_id', $channelId)
            ->where('qty', '>', 0)
            ->pluck('product_id')
            ->flip();

        $withImage = DB::table('product_images')
            ->whereIn('product_id', $ids)
            ->pluck('product_id')
            ->flip();

        return $styles->flatMap(function ($lengths) use ($inStock, $withImage) {
            $representative = $lengths->sortBy([
                fn ($a, $b) => $inStock->has($b['id']) <=> $inStock->has($a['id']),
                fn ($a, $b) => $withImage->has($b['id']) <=> $withImage->has($a['id']),
                fn ($a, $b) => $a['length'] <=> $b['length'],
            ])->first();

            return $lengths->pluck('id')->reject(fn ($id) => $id === $representative['id']);
        })->values()->all();
    }

    /**
     * Active products which are visible on their own, keyed by id.
     */
    protected function visibleProductIds(Collection $ids): Collection
    {
        $visible = $ids->flip();

        foreach (['status', 'visible_individually'] as $code) {
            $active = DB::table('product_attribute_values')
                ->join('attributes', 'attributes.id', '=', 'product_attribute_values.attribute_id')
                ->where('attributes.code', $code)
                ->where('product_attribute_values.boolean_value', 1)
                ->whereIn('product_attribute_values.product_id', $visible->keys())
                ->pluck('product_attribute_values.product_id')
                ->flip();

            $visible = $visible->intersectByKeys($active);
        }

        return $visible;
    }

    /**
     * Load the lengths of a style.
     */
    protected function loadSiblings(string $style): Collection
    {
        $channelId = core()->getCurrentChannel()->id;

        $products = ProductProxy::modelClass()::query()
            ->where('type', 'simple')
            ->whereNull('parent_id')
            ->where('sku', 'like', $style.'-%')
            ->whereHas('channels', fn ($query) => $query->where('channels.id', $channelId))
            ->with([
                'attribute_family',
                'attribute_values',
                'images',
                'videos',
                'price_indices',
                'inventory_indices',
            ])
            ->get()
            ->filter(fn ($product) => ($this->parse($product->sku)['style'] ?? null) === $style
                && $product->status
                && $product->visible_individually
                && $product->url_key
            );

        if ($products->count() < 2) {
            return collect();
        }

        return $products
            ->map(fn ($product) => [
                'id' => $product->id,
                'length' => $this->parse($product->sku)['length'],
                'url_key' => $product->url_key,
                'price' => $product->getTypeInstance()->getMinimalPrice(),
                'is_saleable' => $product->getTypeInstance()->isSaleable(),
                'product' => $product,
            ])
            ->sortBy('length')
            ->values();
    }
}
