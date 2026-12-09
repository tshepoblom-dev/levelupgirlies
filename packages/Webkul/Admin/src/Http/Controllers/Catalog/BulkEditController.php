<?php

namespace Webkul\Admin\Http\Controllers\Catalog;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;
use Webkul\Admin\Http\Controllers\Controller;
use Webkul\Admin\Validations\ProductCategoryUniqueSlug;
use Webkul\Category\Repositories\CategoryRepository;
use Webkul\Core\Rules\Decimal;
use Webkul\Core\Rules\Slug;
use Webkul\Inventory\Repositories\InventorySourceRepository;
use Webkul\Product\Models\ProductFlat;
use Webkul\Product\Repositories\ProductAttributeValueRepository;
use Webkul\Product\Repositories\ProductImageRepository;
use Webkul\Product\Repositories\ProductInventoryRepository;
use Webkul\Product\Repositories\ProductRepository;
use Webkul\Product\Repositories\ProductVideoRepository;

/**
 * Spreadsheet-style editor for many products at once.
 *
 * Every write touches only the fields that were changed: attribute values are
 * saved through the attribute value repository with an explicit attribute
 * list, so categories, images and inventories are never re-synced by accident.
 */
class BulkEditController extends Controller
{
    /**
     * ACL key that guards every bulk edit route.
     */
    const ACL_KEY = 'catalog.bulk-edit';

    /**
     * Fields stored as product attribute values.
     */
    const ATTRIBUTE_FIELDS = [
        'sku',
        'name',
        'url_key',
        'price',
        'special_price',
        'status',
        'new',
        'featured',
        'visible_individually',
        'short_description',
        'description',
        'meta_title',
        'meta_description',
        'weight',
    ];

    /**
     * Boolean attribute fields.
     */
    const BOOLEAN_FIELDS = ['status', 'new', 'featured', 'visible_individually'];

    /**
     * Fields that are not attribute values.
     */
    const RELATION_FIELDS = ['qty', 'category_ids'];

    /**
     * Product types whose own price can be edited.
     */
    const PRICED_TYPES = ['simple', 'virtual', 'downloadable'];

    /**
     * Columns the grid may sort by.
     */
    const SORTABLE = ['product_id', 'name', 'sku', 'price', 'status'];

    /**
     * Accepted image extensions for SKU-named uploads.
     */
    const IMAGE_EXTENSIONS = 'bmp|jpe?g|png|webp';

    /**
     * Inventory source cache (false = not resolved yet).
     */
    protected $inventorySource = false;

    /**
     * Attributes (keyed by code) per attribute family id.
     */
    protected array $familyAttributes = [];

    public function __construct(
        protected ProductRepository $productRepository,
        protected ProductAttributeValueRepository $productAttributeValueRepository,
        protected ProductInventoryRepository $productInventoryRepository,
        protected ProductImageRepository $productImageRepository,
        protected ProductVideoRepository $productVideoRepository,
        protected CategoryRepository $categoryRepository,
        protected InventorySourceRepository $inventorySourceRepository,
    ) {}

    /**
     * Show the bulk editor page.
     */
    public function index(): View
    {
        $this->ensureBulkEditAllowed();

        $inventorySource = $this->inventorySource();

        return view('admin::catalog.products.bulk-edit', [
            'categories' => $this->flatCategories(),
            'inventorySource' => $inventorySource,
            'types' => collect(config('product_types'))
                ->sortBy('sort')
                ->map(fn ($type, $code) => ['code' => $code, 'name' => trans($type['name'])])
                ->values()
                ->all(),
        ]);
    }

    /**
     * Paginated rows for the grid.
     */
    public function rows(Request $request): JsonResponse
    {
        $this->ensureBulkEditAllowed();

        $perPage = min(max((int) $request->query('per_page', 50), 10), 200);

        $sort = in_array($request->query('sort'), self::SORTABLE) ? $request->query('sort') : 'product_id';

        $order = $request->query('order') === 'asc' ? 'asc' : 'desc';

        $query = ProductFlat::query()
            ->where('channel', $this->channel())
            ->where('locale', $this->locale())
            ->whereNull('parent_id');

        if ($search = trim((string) $request->query('search'))) {
            $query->where(function ($query) use ($search) {
                $query->where('name', 'like', '%'.$search.'%')
                    ->orWhere('sku', 'like', '%'.$search.'%');
            });
        }

        if (in_array($request->query('status'), ['0', '1'], true)) {
            $query->where('status', (int) $request->query('status'));
        }

        if ($type = $request->query('type')) {
            $query->where('type', $type);
        }

        if ($categoryId = (int) $request->query('category_id')) {
            $query->whereExists(function ($query) use ($categoryId) {
                $query->select(DB::raw(1))
                    ->from('product_categories')
                    ->whereColumn('product_categories.product_id', 'product_flat.product_id')
                    ->where('product_categories.category_id', $categoryId);
            });
        }

        $paginator = $query->orderBy($sort, $order)->paginate($perPage);

        return new JsonResponse([
            'data' => $this->buildRows($paginator->getCollection()->pluck('product_id')->all()),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    /**
     * Save a batch of changed fields: {rows: {productId: {field: value}}}.
     *
     * Each row is validated and saved on its own, so one bad row never blocks
     * the others.
     */
    public function save(Request $request): JsonResponse
    {
        $this->ensureBulkEditAllowed();

        $request->validate([
            'rows' => ['required', 'array', 'max:500'],
        ]);

        $saved = [];

        $errors = [];

        foreach ($request->input('rows') as $id => $fields) {
            $product = is_numeric($id) ? $this->productRepository->find($id) : null;

            if (! $product) {
                $errors[$id] = ['_row' => [trans('admin::app.catalog.products.bulk-edit.not-found')]];

                continue;
            }

            if (! is_array($fields)) {
                continue;
            }

            $fields = array_intersect_key($fields, array_flip(array_merge(self::ATTRIBUTE_FIELDS, self::RELATION_FIELDS)));

            if ($locked = array_intersect(array_keys($fields), $this->lockedFields($product))) {
                $errors[$id] = array_fill_keys($locked, [trans('admin::app.catalog.products.bulk-edit.field-locked')]);

                continue;
            }

            $fields = $this->normalize($fields);

            $validator = Validator::make($fields, $this->rulesFor($product, $fields), [], $this->fieldLabels());

            if ($validator->fails()) {
                $errors[$id] = $validator->errors()->toArray();

                continue;
            }

            try {
                DB::transaction(fn () => $this->applyRow($product, $fields));

                $saved[] = (int) $id;
            } catch (\Throwable $e) {
                report($e);

                $errors[$id] = ['_row' => [trans('admin::app.catalog.products.bulk-edit.row-failed')]];
            }
        }

        return new JsonResponse([
            'saved' => $saved,
            'errors' => (object) $errors,
            'rows' => (object) collect($this->buildRows($saved))->keyBy('id')->all(),
            'message' => trans('admin::app.catalog.products.bulk-edit.save-summary', [
                'saved' => count($saved),
                'failed' => count($errors),
            ]),
        ]);
    }

    /**
     * Replace one product's image set.
     *
     * `order[]` lists the final images in order: `e:<imageId>` keeps an existing
     * image and `n:<key>` adds the uploaded file `files[<key>]`. Images left
     * out are deleted. The first image becomes the main picture.
     */
    public function images(Request $request, int $id): JsonResponse
    {
        $this->ensureBulkEditAllowed();

        $product = $this->productRepository->findOrFail($id);

        $request->validate([
            'order' => ['nullable', 'array'],
            'order.*' => ['string'],
            'files' => ['nullable', 'array'],
            'files.*' => ['file', 'mimes:bmp,jpeg,jpg,png,webp'],
        ]);

        $existingIds = $product->images->pluck('id');

        $files = [];

        foreach ($request->input('order', []) as $token) {
            [$kind, $key] = array_pad(explode(':', $token, 2), 2, null);

            if ($kind === 'e' && $existingIds->contains((int) $key)) {
                $files[(int) $key] = (int) $key;
            } elseif ($kind === 'n' && ($file = $request->file('files.'.$key)) instanceof UploadedFile) {
                $files['new_'.$key] = $file;
            }
        }

        $this->syncImages($product, $files);

        return new JsonResponse([
            'images' => $this->imagesFor($product->refresh()),
            'message' => trans('admin::app.catalog.products.bulk-edit.images.saved'),
        ]);
    }

    /**
     * Replace one product's video set.
     *
     * Same `order[]` tokens as images(): `e:<videoId>` keeps an existing
     * video and `n:<key>` adds the uploaded file `files[<key>]`. Videos left
     * out are deleted.
     */
    public function videos(Request $request, int $id): JsonResponse
    {
        $this->ensureBulkEditAllowed();

        $product = $this->productRepository->findOrFail($id);

        $maxSize = core()->getConfigData('catalog.products.attribute.file_attribute_upload_size') ?: '2048';

        $request->validate([
            'order' => ['nullable', 'array'],
            'order.*' => ['string'],
            'files' => ['nullable', 'array'],
            'files.*' => ['file', 'mimetypes:video/mp4,video/webm,video/quicktime', 'max:'.$maxSize],
        ], [
            'files.*' => trans('admin::app.catalog.products.bulk-edit.images.videos-invalid', ['max' => $maxSize]),
        ]);

        $existingIds = $product->videos->pluck('id');

        $files = [];

        foreach ($request->input('order', []) as $token) {
            [$kind, $key] = array_pad(explode(':', $token, 2), 2, null);

            if ($kind === 'e' && $existingIds->contains((int) $key)) {
                $files[(int) $key] = (int) $key;
            } elseif ($kind === 'n' && ($file = $request->file('files.'.$key)) instanceof UploadedFile) {
                $files['new_'.$key] = $file;
            }
        }

        Event::dispatch('catalog.product.update.before', $product->id);

        $this->productVideoRepository->upload(['videos' => ['files' => $files]], $product, 'videos');

        Event::dispatch('catalog.product.update.after', $product->refresh());

        return new JsonResponse([
            'videos' => $this->videosFor($product),
            'message' => trans('admin::app.catalog.products.bulk-edit.images.videos-saved'),
        ]);
    }

    /**
     * Match SKU-named image files to products.
     *
     * With `preview=1` only `names[]` is sent and nothing is written. Otherwise
     * `files[]` are uploaded and added to (mode=append) or replace
     * (mode=replace) each matched product's images.
     */
    public function matchImages(Request $request): JsonResponse
    {
        $this->ensureBulkEditAllowed();

        if ($request->boolean('preview')) {
            $request->validate([
                'names' => ['required', 'array', 'max:500'],
                'names.*' => ['string', 'max:255'],
            ]);

            return new JsonResponse($this->matchNames($request->input('names')));
        }

        $request->validate([
            'mode' => ['required', 'in:append,replace'],
            'files' => ['required', 'array', 'max:200'],
            'files.*' => ['file', 'mimes:bmp,jpeg,jpg,png,webp'],
        ]);

        $files = $request->file('files');

        $match = $this->matchNames(array_map(fn (UploadedFile $file) => $file->getClientOriginalName(), $files));

        $byProduct = [];

        foreach ($match['matched'] as $item) {
            $byProduct[$item['product_id']][] = ['position' => $item['position'], 'file' => $files[$item['index']]];
        }

        $updated = [];

        foreach ($byProduct as $productId => $items) {
            $product = $this->productRepository->find($productId);

            usort($items, fn ($a, $b) => $a['position'] <=> $b['position']);

            $data = [];

            if ($request->input('mode') === 'append') {
                foreach ($product->images as $image) {
                    $data[$image->id] = $image->id;
                }
            }

            foreach ($items as $key => $item) {
                $data['new_'.$key] = $item['file'];
            }

            $this->syncImages($product, $data);

            $updated[$productId] = $this->imagesFor($product->refresh());
        }

        return new JsonResponse([
            'images' => (object) $updated,
            'unmatched' => $match['unmatched'],
            'message' => trans('admin::app.catalog.products.bulk-edit.images.matched-summary', [
                'files' => count($match['matched']),
                'products' => count($updated),
            ]),
        ]);
    }

    /**
     * Apply one validated row.
     */
    protected function applyRow($product, array $fields): void
    {
        Event::dispatch('catalog.product.update.before', $product->id);

        $attributeFields = array_intersect_key($fields, array_flip(self::ATTRIBUTE_FIELDS));

        /**
         * Never call the type's full update() here: without an attribute list
         * it re-syncs categories, images and inventories from the request.
         */
        if ($attributeFields) {
            if (array_key_exists('sku', $attributeFields)) {
                $product->update(['sku' => $attributeFields['sku']]);
            }

            if (array_key_exists('description', $attributeFields)) {
                $attributeFields['description'] = clean_content((string) $attributeFields['description']);
            }

            /**
             * The repository skips unset keys, so cleared values are sent as
             * empty strings (prices are stored as null by the repository).
             */
            $data = array_map(fn ($value) => $value ?? '', $attributeFields) + [
                'channel' => $this->channel(),
                'locale' => $this->locale(),
            ];

            $attributes = $this->familyAttributes($product)
                ->only(array_keys($attributeFields))
                ->values();

            $this->productAttributeValueRepository->saveValues($data, $product, $attributes);
        }

        if (array_key_exists('category_ids', $fields)) {
            $product->categories()->sync($fields['category_ids'] ?? []);
        }

        if (array_key_exists('qty', $fields) && ($source = $this->inventorySource())) {
            $this->productInventoryRepository->saveInventories([
                'inventories' => [$source->id => (int) $fields['qty']],
            ], $product);
        }

        Event::dispatch('catalog.product.update.after', $product->refresh());
    }

    /**
     * Replace a product's images through the media repository (webp
     * conversion, positions, deletion of dropped images).
     */
    protected function syncImages($product, array $files): void
    {
        Event::dispatch('catalog.product.update.before', $product->id);

        $this->productImageRepository->upload(['images' => ['files' => $files]], $product, 'images');

        Event::dispatch('catalog.product.update.after', $product->refresh());
    }

    /**
     * Turn grid values into what validation and storage expect.
     */
    protected function normalize(array $fields): array
    {
        foreach ($fields as $field => $value) {
            if (is_string($value)) {
                $value = trim($value);
            }

            if (in_array($field, self::BOOLEAN_FIELDS)) {
                $value = filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);

                $value = $value === null ? $fields[$field] : (int) $value;
            } elseif (in_array($field, ['price', 'special_price', 'weight']) && is_string($value)) {
                $value = $value === '' ? null : str_replace([',', ' '], ['.', ''], $value);
            } elseif ($field === 'category_ids') {
                $value = array_values(array_unique(array_map('intval', (array) $value)));
            }

            $fields[$field] = $value;
        }

        return $fields;
    }

    /**
     * Validation rules for the fields being changed on one product.
     */
    protected function rulesFor($product, array $fields): array
    {
        $rules = [
            'sku' => ['required', 'unique:products,sku,'.$product->id, new Slug],
            'name' => ['required', 'string', 'max:255'],
            'url_key' => ['required', new ProductCategoryUniqueSlug('products', $product->id)],
            'price' => ['required', new Decimal],
            'special_price' => ['nullable', new Decimal],
            'weight' => ['nullable', new Decimal],
            'status' => ['in:0,1'],
            'new' => ['in:0,1'],
            'featured' => ['in:0,1'],
            'visible_individually' => ['in:0,1'],
            'short_description' => ['nullable', 'string'],
            'description' => ['nullable', 'string'],
            'meta_title' => ['nullable', 'string', 'max:255'],
            'meta_description' => ['nullable', 'string'],
            'qty' => ['required', 'integer', 'min:0'],
            'category_ids' => ['array'],
            'category_ids.*' => ['integer', 'exists:categories,id'],
        ];

        /**
         * The special price must stay below the price the product will have
         * after this save.
         */
        $price = array_key_exists('price', $fields) ? $fields['price'] : $product->price;

        $specialPrice = array_key_exists('special_price', $fields) ? $fields['special_price'] : $product->special_price;

        if (
            (array_key_exists('price', $fields) || array_key_exists('special_price', $fields))
            && $specialPrice !== null && $specialPrice !== ''
            && is_numeric($price) && is_numeric($specialPrice)
            && (float) $specialPrice >= (float) $price
        ) {
            $field = array_key_exists('special_price', $fields) ? 'special_price' : 'price';

            $rules[$field][] = function ($attribute, $value, $fail) {
                $fail(trans('admin::app.catalog.products.bulk-edit.special-price-lt-price'));
            };
        }

        /**
         * Text fields the attribute family marks as required stay required.
         */
        foreach ($this->familyAttributes($product) as $code => $attribute) {
            if (
                $attribute->is_required
                && isset($rules[$code])
                && in_array('nullable', $rules[$code], true)
            ) {
                /* Rule objects (Decimal) cannot be compared as strings, so no array_diff(). */
                $rules[$code] = array_values(array_filter($rules[$code], fn ($rule) => $rule !== 'nullable'));

                array_unshift($rules[$code], 'required');
            }
        }

        $relevant = array_keys($fields);

        return array_filter($rules, function ($key) use ($relevant) {
            return in_array(explode('.', $key)[0], $relevant);
        }, ARRAY_FILTER_USE_KEY);
    }

    /**
     * Fields that cannot be edited for this product.
     */
    protected function lockedFields($product): array
    {
        $familyCodes = $this->familyAttributes($product)->keys()->all();

        $locked = array_values(array_diff(self::ATTRIBUTE_FIELDS, $familyCodes));

        if (! in_array($product->type, self::PRICED_TYPES)) {
            $locked = array_merge($locked, ['price', 'special_price']);
        }

        if (! $product->getTypeInstance()->isStockable()) {
            $locked[] = 'qty';
        }

        return array_values(array_unique($locked));
    }

    /**
     * The product family's attributes, keyed by code.
     */
    protected function familyAttributes($product): Collection
    {
        return $this->familyAttributes[$product->attribute_family_id]
            /* A base collection: Eloquent's only() would filter by model id, not by code. */
            ??= $product->attribute_family->custom_attributes->keyBy('code')->toBase();
    }

    /**
     * Build grid rows for the given product ids, in that order.
     */
    protected function buildRows(array $ids): array
    {
        if (! $ids) {
            return [];
        }

        $flats = ProductFlat::query()
            ->whereIn('product_id', $ids)
            ->where('channel', $this->channel())
            ->where('locale', $this->locale())
            ->get()
            ->keyBy('product_id');

        $products = $this->productRepository
            ->with(['images', 'videos', 'categories:id', 'inventories', 'attribute_family'])
            ->findWhereIn('id', $ids)
            ->keyBy('id');

        $sourceId = $this->inventorySource()?->id;

        $rows = [];

        foreach ($ids as $id) {
            $product = $products->get($id);

            if (! $product) {
                continue;
            }

            $flat = $flats->get($id);

            $rows[] = [
                'id' => $product->id,
                'type' => $product->type,
                'sku' => $product->sku,
                'name' => $flat?->name,
                'url_key' => $flat?->url_key,
                'price' => $flat?->price !== null ? (string) round((float) $flat->price, 4) : null,
                'special_price' => $flat?->special_price !== null ? (string) round((float) $flat->special_price, 4) : null,
                'status' => (int) $flat?->status,
                'new' => (int) $flat?->new,
                'featured' => (int) $flat?->featured,
                'visible_individually' => (int) $flat?->visible_individually,
                'short_description' => $flat?->short_description,
                'description' => $flat?->description,
                'meta_title' => $flat?->meta_title,
                'meta_description' => $flat?->meta_description,
                'weight' => $flat?->weight !== null ? (string) round((float) $flat->weight, 4) : null,
                'qty' => (int) $product->inventories->where('inventory_source_id', $sourceId)->sum('qty'),
                'category_ids' => $product->categories->pluck('id')->values()->all(),
                'images' => $this->imagesFor($product),
                'videos' => $this->videosFor($product),
                'locked' => $this->lockedFields($product),
                'edit_url' => route('admin.catalog.products.edit', $product->id),
            ];
        }

        return $rows;
    }

    /**
     * Image payload for one product.
     */
    protected function imagesFor($product): array
    {
        return $product->images->map(fn ($image) => [
            'id' => $image->id,
            'url' => Storage::url($image->path),
            'thumb' => url('cache/small/'.$image->path),
        ])->values()->all();
    }

    /**
     * Video payload for one product.
     */
    protected function videosFor($product): array
    {
        return $product->videos->map(fn ($video) => [
            'id' => $video->id,
            'url' => Storage::url($video->path),
        ])->values()->all();
    }

    /**
     * Match file names like `sku.jpg`, `sku_2.jpg`, `sku-3.png` or
     * `sku (4).webp` to products. A full-name match wins, so SKUs that end in
     * `-1` still work.
     */
    protected function matchNames(array $names): array
    {
        $parsed = [];

        $candidates = [];

        foreach ($names as $index => $name) {
            $base = basename((string) $name);

            if (! preg_match('/^(.+)\.('.self::IMAGE_EXTENSIONS.')$/i', $base, $parts)) {
                $parsed[$index] = ['name' => $base, 'options' => []];

                continue;
            }

            $stem = trim($parts[1]);

            $options = [[mb_strtolower($stem), 0]];

            if (preg_match('/^(.+?)(?:[_\-\s]+|\s*\()(\d+)\)?$/', $stem, $numbered)) {
                $options[] = [mb_strtolower(trim($numbered[1])), (int) $numbered[2]];
            }

            foreach ($options as $option) {
                $candidates[] = $option[0];
            }

            $parsed[$index] = ['name' => $base, 'options' => $options];
        }

        /** @var Collection $products */
        $products = $candidates
            ? $this->productRepository->with('images')->findWhereIn('sku', array_unique($candidates))
                ->keyBy(fn ($product) => mb_strtolower($product->sku))
            : collect();

        $names = ProductFlat::query()
            ->whereIn('product_id', $products->pluck('id'))
            ->where('channel', $this->channel())
            ->where('locale', $this->locale())
            ->pluck('name', 'product_id');

        $matched = [];

        $unmatched = [];

        foreach ($parsed as $index => $item) {
            $hit = null;

            foreach ($item['options'] as [$sku, $position]) {
                if ($product = $products->get($sku)) {
                    $hit = [$product, $position];

                    break;
                }
            }

            if (! $hit) {
                $unmatched[] = $item['name'];

                continue;
            }

            [$product, $position] = $hit;

            $matched[] = [
                'index' => $index,
                'file' => $item['name'],
                'position' => $position,
                'product_id' => $product->id,
                'sku' => $product->sku,
                'name' => $names[$product->id] ?? $product->sku,
                'current_images' => $product->images->count(),
                'thumb' => $product->images->first() ? url('cache/small/'.$product->images->first()->path) : null,
            ];
        }

        return ['matched' => $matched, 'unmatched' => $unmatched];
    }

    /**
     * Categories as a flat, indented list for pickers.
     */
    protected function flatCategories(): array
    {
        $list = [];

        $walk = function ($nodes, $depth, $trail) use (&$walk, &$list) {
            foreach ($nodes as $node) {
                $path = array_merge($trail, [$node->name]);

                $list[] = [
                    'id' => $node->id,
                    'name' => $node->name,
                    'path' => implode(' › ', $path),
                    'depth' => $depth,
                ];

                $walk($node->children, $depth + 1, $path);
            }
        };

        $walk($this->categoryRepository->getCategoryTree(), 0, []);

        return $list;
    }

    /**
     * Inventory source whose stock the qty column edits.
     */
    protected function inventorySource()
    {
        if ($this->inventorySource !== false) {
            return $this->inventorySource;
        }

        $channel = core()->getAllChannels()->firstWhere('code', $this->channel()) ?? core()->getDefaultChannel();

        return $this->inventorySource = $channel?->inventory_sources()->orderBy('priority')->first()
            ?? $this->inventorySourceRepository->first();
    }

    /**
     * Human labels for validation messages.
     */
    protected function fieldLabels(): array
    {
        return collect(array_merge(self::ATTRIBUTE_FIELDS, self::RELATION_FIELDS))
            ->mapWithKeys(fn ($field) => [$field => trans('admin::app.catalog.products.bulk-edit.columns.'.$field)])
            ->all();
    }

    protected function channel(): string
    {
        return core()->getRequestedChannelCode();
    }

    protected function locale(): string
    {
        return core()->getRequestedLocaleCode();
    }

    /**
     * Every bulk route is guarded by one ACL key (the middleware only maps
     * the page route itself).
     */
    protected function ensureBulkEditAllowed(): void
    {
        if (! bouncer()->hasPermission(self::ACL_KEY)) {
            abort(401, 'This action is unauthorized');
        }
    }
}
