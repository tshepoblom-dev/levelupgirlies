@inject ('reviewHelper', 'Webkul\Product\Helpers\Review')
@inject ('productViewHelper', 'Webkul\Product\Helpers\View')

@php
    $avgRatings = $reviewHelper->getAverageRating($product);

    $percentageRatings = $reviewHelper->getPercentageRating($product);

    $customAttributeValues = $productViewHelper->getAdditionalData($product);

    $attributeData = collect($customAttributeValues)->filter(fn ($item) => ! empty($item['value']));

    $isSoldOut = $product->type === 'simple' && ! $product->isSaleable(1);

    $isPreOrder = app('Webkul\Product\Helpers\SEO')->isOnBackOrder($product);

    $cartLabel = match (true) {
        $isSoldOut => trans('shop::app.products.view.sold-out'),
        $isPreOrder => trans('shop::app.products.view.pre-order'),
        default => trans('shop::app.products.view.add-to-cart'),
    };

    /**
     * Only offered when PayJustNow can be used for this price (same checks as the payment method).
     */
    $instalment = null;

    $payLater = fn ($field) => core()->getConfigData('sales.payment_methods.payjustnow.'.$field);

    if (
        $product->type === 'simple'
        && ! $isSoldOut
        && $payLater('active')
        && $payLater('signing_key')
        && core()->getCurrentCurrencyCode() === 'ZAR'
    ) {
        $price = $product->getTypeInstance()->getMinimalPrice();

        $maximum = (float) $payLater('max_order_total');

        if ($price >= (float) $payLater('min_order_total') && ($maximum <= 0 || $price <= $maximum)) {
            $instalment = $price / 3;
        }
    }

    /**
     * PayFlex calculator widget, only when PayFlex can be used for this price.
     */
    $payflexWidget = null;

    if (
        $product->type === 'simple'
        && ! $isSoldOut
        && class_exists(\Webkul\PayFlex\Payment\PayFlex::class)
    ) {
        $payflexWidget = app(\Webkul\PayFlex\Payment\PayFlex::class)
            ->productWidgetUrl((float) $product->getTypeInstance()->getMinimalPrice());
    }
@endphp

@php
    $seoHelper = app('Webkul\Shop\Helpers\Seo');

    $seo = [
        'canonical'   => $seoHelper->canonical($product->url_key),
        'description' => $seoHelper->description($product->meta_description, $product->short_description, $product->description),
        'type'        => 'product',
        'image'       => $product->images->isNotEmpty() ? product_image()->getProductBaseImage($product)['large_image_url'] : null,
        'image_alt'   => $product->name,
    ];
@endphp

<!-- SEO Meta Content -->
@push('meta')
    @if (trim($product->meta_keywords) != '')
        <meta name="keywords" content="{{ $product->meta_keywords }}"/>
    @endif

    @if (core()->getConfigData('catalog.rich_snippets.products.enable'))
        <script type="application/ld+json">
            {!! app('Webkul\Product\Helpers\SEO')->getProductJsonLd($product) !!}
        </script>

        <script type="application/ld+json">
            {!! app('Webkul\Product\Helpers\SEO')->getProductBreadcrumbJsonLd($product) !!}
        </script>
    @endif
@endPush

<!-- Page Layout -->
<!-- The services are part of the buying column, so they are not repeated below -->
<x-shop::layouts
    :has-feature="false"
    :seo="$seo"
>
    <!-- Page Title -->
    <x-slot:title>
        {{ trim($product->meta_title) != "" ? $product->meta_title : $product->name }}
    </x-slot>

    {!! view_render_event('bagisto.shop.products.view.before', ['product' => $product]) !!}

    <!-- Breadcrumbs -->
    @if ((core()->getConfigData('general.general.breadcrumbs.shop')))
        <div class="container max-lg:hidden">
            <x-shop::breadcrumbs
                name="product"
                :entity="$product"
            />
        </div>
    @endif

    <!-- Product Information Vue Component -->
    <v-product>
        <x-shop::shimmer.products.view />

        <!-- Description and attributes, shown below the buying options -->
        <template v-slot:details>
            <div class="mt-5">
                {!! view_render_event('bagisto.shop.products.view.description.before', ['product' => $product]) !!}

                <x-shop::accordion :is-active="true">
                    <x-slot:header class="!px-0 !py-3">
                        <h2 class="text-base font-medium">
                            @lang('shop::app.products.view.description')
                        </h2>
                    </x-slot>

                    <x-slot:content class="!px-0 !pb-4 !pt-0">
                        <div class="max-w-[65ch] text-sm leading-6 text-zinc-600">
                            {!! $product->description !!}
                        </div>
                    </x-slot>
                </x-shop::accordion>

                {!! view_render_event('bagisto.shop.products.view.description.after', ['product' => $product]) !!}

                @if (count($attributeData))
                    <x-shop::accordion :is-active="false">
                        <x-slot:header class="!px-0 !py-3">
                            <h2 class="text-base font-medium">
                                @lang('shop::app.products.view.additional-information')
                            </h2>
                        </x-slot>

                        <x-slot:content class="!px-0 !pb-4 !pt-0">
                            <div class="grid max-w-max grid-cols-[auto_1fr] gap-x-6 gap-y-2 text-sm">
                                @foreach ($customAttributeValues as $customAttributeValue)
                                    @if (! empty($customAttributeValue['value']))
                                        <div class="grid">
                                            <p
                                                class="text-sm text-ink"
                                                v-pre
                                            >
                                                {{ $customAttributeValue['label'] }}
                                            </p>
                                        </div>

                                        @if ($customAttributeValue['type'] == 'file')
                                            <a
                                                href="{{ Storage::url($product[$customAttributeValue['code']]) }}"
                                                download="{{ $customAttributeValue['label'] }}"
                                            >
                                                <span class="text-2xl icon-download"></span>
                                            </a>
                                        @elseif ($customAttributeValue['type'] == 'image')
                                            <a
                                                href="{{ Storage::url($product[$customAttributeValue['code']]) }}"
                                                download="{{ $customAttributeValue['label'] }}"
                                            >
                                                <img
                                                    class="w-5 h-5 min-h-5 min-w-5"
                                                    src="{{ Storage::url($customAttributeValue['value']) }}"
                                                    alt="Product Image"
                                                />
                                            </a>
                                        @else
                                            <div class="grid">
                                                <p
                                                    class="text-sm text-zinc-600"
                                                    v-pre
                                                >
                                                    {{ $customAttributeValue['value'] ?? '-' }}
                                                </p>
                                            </div>
                                        @endif
                                    @endif
                                @endforeach
                            </div>
                        </x-slot>
                    </x-shop::accordion>
                @endif
            </div>
        </template>
    </v-product>

    <!-- Reviews -->
    <section
        id="product-reviews"
        class="mt-10 scroll-mt-24 max-md:mt-7"
    >
        <div class="container">
            <h2 class="mb-4 font-dmserif text-2xl text-ink max-md:text-xl">
                @lang('shop::app.products.view.review')
            </h2>
        </div>

        @include('shop::products.view.reviews')
    </section>

    @php
        $hasRelatedProducts = $product->related_products()->exists();

        $hasUpSellProducts = $product->up_sells()->exists();
    @endphp

    @if ($hasRelatedProducts || $hasUpSellProducts)
        <v-product-associations></v-product-associations>
    @endif

    <!-- Keeps the end of the page clear of the mobile buy bar -->
    <div class="h-20 1180:hidden"></div>

    {!! view_render_event('bagisto.shop.products.view.after', ['product' => $product]) !!}

    @pushOnce('scripts')
        <script
            type="text/x-template"
            id="v-product-template"
        >
            <x-shop::form
                v-slot="{ meta, errors, handleSubmit }"
                as="div"
            >
                <form
                    ref="formData"
                    @submit="handleSubmit($event, addToCart)"
                >
                    <input
                        type="hidden"
                        name="product_id"
                        value="{{ $product->id }}"
                    >

                    <input
                        type="hidden"
                        name="is_buy_now"
                        v-model="is_buy_now"
                    >

                    <div class="container max-1180:!px-0">
                        <div class="grid gap-x-12 gap-y-4 max-1180:grid-cols-1 1180:mt-4 1180:grid-cols-[minmax(0,700px)_minmax(0,1fr)]">
                            <!-- Gallery Blade Inclusion -->
                            @include('shop::products.view.gallery')

                            <!-- Details -->
                            <div class="relative min-w-0 max-1180:px-5 max-sm:px-4">
                                {!! view_render_event('bagisto.shop.products.name.before', ['product' => $product]) !!}

                                <div class="flex justify-between gap-4">
                                    <h1 class="break-words font-dmserif text-3xl leading-tight text-ink max-sm:text-2xl" v-pre>
                                        {{ $product->name }}
                                    </h1>

                                    @if (core()->getConfigData('customer.settings.wishlist.wishlist_option'))
                                        <div
                                            class="flex max-h-[46px] min-h-[46px] min-w-[46px] cursor-pointer items-center justify-center rounded-full border bg-white text-2xl transition-all hover:opacity-[0.8] "
                                            role="button"
                                            aria-label="@lang('shop::app.products.view.add-to-wishlist')"
                                            tabindex="0"
                                            :class="isWishlist ? 'icon-heart-fill text-red-600' : 'icon-heart'"
                                            @click="addToWishlist"
                                        >
                                        </div>
                                    @endif
                                </div>

                                {!! view_render_event('bagisto.shop.products.name.after', ['product' => $product]) !!}

                                <!-- Rating -->
                                {!! view_render_event('bagisto.shop.products.rating.before', ['product' => $product]) !!}

                                @if ($totalRatings = $reviewHelper->getTotalFeedback($product))
                                    <!-- Scroll To Reviews Section and Activate Reviews Tab -->
                                    <div
                                        class="mt-1 w-max cursor-pointer max-sm:mt-1.5"
                                        role="button"
                                        tabindex="0"
                                        @click="scrollToReview"
                                    >
                                        <x-shop::products.ratings
                                            class="transition-all hover:border-gray-400 max-sm:px-3 max-sm:py-1"
                                            :average="$avgRatings"
                                            :total="$totalRatings"
                                            ::rating="true"
                                        />
                                    </div>
                                @endif

                                {!! view_render_event('bagisto.shop.products.rating.after', ['product' => $product]) !!}

                                <!-- Pricing -->
                                {!! view_render_event('bagisto.shop.products.price.before', ['product' => $product]) !!}

                                <p class="mt-2 flex items-center gap-2.5 text-2xl !font-medium max-sm:text-xl">
                                    {!! $product->getTypeInstance()->getPriceHtml() !!}
                                </p>

                                @if (\Webkul\Tax\Facades\Tax::isInclusiveTaxProductPrices())
                                    <span class="text-sm font-normal text-zinc-500 max-sm:text-xs">
                                        (@lang('shop::app.products.view.tax-inclusive'))
                                    </span>
                                @endif

                                @if (count($product->getTypeInstance()->getCustomerGroupPricingOffers()))
                                    <div class="mt-2.5 grid gap-1.5">
                                        @foreach ($product->getTypeInstance()->getCustomerGroupPricingOffers() as $offer)
                                            <p class="text-zinc-500 [&>*]:text-black">
                                                {!! $offer !!}
                                            </p>
                                        @endforeach
                                    </div>
                                @endif

                                @if ($instalment)
                                    <p class="mt-1 text-sm text-zinc-600">
                                        @lang('shop::app.products.view.instalments', ['amount' => core()->currency($instalment)])
                                    </p>
                                @endif

                                @if ($payflexWidget)
                                    {{-- Filled by loadPayflexWidget(): script tags can't be nested inside this x-template. --}}
                                    <div
                                        class="mt-1"
                                        ref="payflexWidget"
                                        data-src="{{ $payflexWidget }}"
                                    ></div>
                                @endif

                                {!! view_render_event('bagisto.shop.products.price.after', ['product' => $product]) !!}

                                {!! view_render_event('bagisto.shop.products.short_description.before', ['product' => $product]) !!}

                                <div class="mt-3 max-w-[65ch] text-base text-zinc-600 max-sm:text-sm">
                                    {!! $product->short_description !!}
                                </div>

                                {!! view_render_event('bagisto.shop.products.short_description.after', ['product' => $product]) !!}

                                @include('shop::products.view.lengths')

                                @if ($isPreOrder)
                                    <p
                                        class="mt-4 text-sm text-zinc-600"
                                        role="status"
                                    >
                                        @lang('shop::app.products.view.pre-order-info')

                                        @if ($whatsAppNumber = $seoHelper->whatsAppNumbers()[0] ?? null)
                                            <a
                                                href="{{ $whatsAppNumber['url'] }}"
                                                class="font-medium text-navyBlue"
                                                target="_blank"
                                                rel="noopener"
                                            >@lang('shop::app.products.view.pre-order-ask')</a>
                                        @endif
                                    </p>
                                @endif

                                @include('shop::products.view.types.simple')

                                @include('shop::products.view.types.configurable')

                                @include('shop::products.view.types.grouped')

                                @include('shop::products.view.types.bundle')

                                @include('shop::products.view.types.downloadable')

                                @include('shop::products.view.types.booking')

                                <!-- Product Actions and Quantity Box -->
                                <div
                                    class="mt-5 flex gap-3"
                                    ref="buyActions"
                                >

                                    {!! view_render_event('bagisto.shop.products.view.quantity.before', ['product' => $product]) !!}

                                    @if ($product->getTypeInstance()->showQuantityBox())
                                        <x-shop::quantity-changer
                                            name="quantity"
                                            value="1"
                                            class="min-h-[52px] shrink-0 gap-x-4 rounded-xl px-5"
                                        />
                                    @endif

                                    {!! view_render_event('bagisto.shop.products.view.quantity.after', ['product' => $product]) !!}

                                    @if (core()->getConfigData('sales.checkout.shopping_cart.cart_page'))
                                        <!-- Add To Cart Button -->
                                        {!! view_render_event('bagisto.shop.products.view.add_to_cart.before', ['product' => $product]) !!}

                                        <x-shop::button
                                            type="submit"
                                            class="primary-button min-h-[52px] w-full max-w-full py-3"
                                            button-type="primary-button"
                                            :loading="false"
                                            :title="$cartLabel"
                                            :disabled="! $product->isSaleable(1)"
                                            ::loading="isStoring.addToCart"
                                            ::disabled="isStoring.addToCart"
                                            @click="is_buy_now=0;"
                                        />

                                        {!! view_render_event('bagisto.shop.products.view.add_to_cart.after', ['product' => $product]) !!}
                                    @endif
                                </div>

                                <!-- Buy Now Button -->
                                @if (core()->getConfigData('sales.checkout.shopping_cart.cart_page'))
                                    {!! view_render_event('bagisto.shop.products.view.buy_now.before', ['product' => $product]) !!}

                                    @if (core()->getConfigData('catalog.products.storefront.buy_now_button_display'))
                                        <x-shop::button
                                            type="submit"
                                            class="secondary-button mt-3 min-h-[52px] w-full max-w-full py-3"
                                            button-type="secondary-button"
                                            :title="trans('shop::app.products.view.buy-now')"
                                            :disabled="! $product->isSaleable(1)"
                                            ::loading="isStoring.buyNow"
                                            @click="is_buy_now=1;"
                                            ::disabled="isStoring.buyNow"
                                        />
                                    @endif

                                    {!! view_render_event('bagisto.shop.products.view.buy_now.after', ['product' => $product]) !!}
                                @endif

                                {!! view_render_event('bagisto.shop.products.view.additional_actions.before', ['product' => $product]) !!}

                                <!-- Share Buttons -->
                                <div class="mt-3 flex gap-6 text-sm">
                                    {!! view_render_event('bagisto.shop.products.view.compare.before', ['product' => $product]) !!}

                                    <div
                                        class="flex min-h-[44px] cursor-pointer items-center gap-2"
                                        role="button"
                                        tabindex="0"
                                        @click="is_buy_now=0; addToCompare({{ $product->id }})"
                                    >
                                        @if (core()->getConfigData('catalog.products.settings.compare_option'))
                                            <span
                                                class="text-2xl icon-compare"
                                                role="presentation"
                                            ></span>

                                            @lang('shop::app.products.view.compare')
                                        @endif
                                    </div>

                                    {!! view_render_event('bagisto.shop.products.view.compare.after', ['product' => $product]) !!}
                                </div>

                                {!! view_render_event('bagisto.shop.products.view.additional_actions.after', ['product' => $product]) !!}

                                @include('shop::products.view.services')

                                <slot name="details"></slot>
                            </div>
                        </div>
                    </div>

                    @if (core()->getConfigData('sales.checkout.shopping_cart.cart_page'))
                        <!-- Mobile buy bar, shown while the main button is off screen -->
                        <div
                            class="fixed inset-x-0 bottom-0 z-10 flex items-center gap-4 border-t border-blush-200 bg-white px-4 py-2.5 1180:hidden"
                            v-show="showBuyBar"
                        >
                            @if ($product->type === 'simple')
                                <p class="shrink-0 text-base font-semibold text-ink">
                                    {{ core()->currency($product->getTypeInstance()->getMinimalPrice()) }}
                                </p>
                            @endif

                            <button
                                type="submit"
                                class="primary-button min-h-[48px] w-full max-w-full py-2.5"
                                :disabled="isStoring.addToCart || {{ $product->isSaleable(1) ? 'false' : 'true' }}"
                                @click="is_buy_now=0;"
                            >
                                {{ $cartLabel }}
                            </button>
                        </div>
                    @endif
                </form>
            </x-shop::form>
        </script>

        <script type="module">
            app.component('v-product', {
                template: '#v-product-template',

                data() {
                    return {
                        isWishlist: false,

                        isCustomer: '{{ auth()->guard('customer')->check() }}',

                        is_buy_now: 0,

                        isStoring: {
                            addToCart: false,

                            buyNow: false,
                        },

                        showBuyBar: false,
                    }
                },

                mounted() {
                    this.checkWishlistStatus();

                    this.observeBuyActions();

                    this.revealCurrentLength();

                    this.loadPayflexWidget();
                },

                beforeUnmount() {
                    this.buyActionsObserver?.disconnect();
                },

                methods: {
                    /**
                     * The PayFlex widget renders itself straight after its own script element.
                     */
                    loadPayflexWidget() {
                        const container = this.$refs.payflexWidget;

                        if (! container || container.querySelector('script')) {
                            return;
                        }

                        const script = document.createElement('script');

                        script.src = container.dataset.src;

                        container.appendChild(script);
                    },

                    addToCart(params) {
                        const operation = this.is_buy_now ? 'buyNow' : 'addToCart';

                        this.isStoring[operation] = true;

                        let formData = new FormData(this.$refs.formData);

                        this.ensureQuantity(formData);

                        this.$axios.post('{{ route("shop.api.checkout.cart.store") }}', formData, {
                                headers: {
                                    'Content-Type': 'multipart/form-data'
                                }
                            })
                            .then(response => {
                                if (response.data.message) {
                                    this.$emitter.emit('update-mini-cart', response.data.data);

                                    this.$emitter.emit('add-flash', { type: 'success', message: response.data.message });

                                    if (response.data.redirect) {
                                        window.location.href= response.data.redirect;
                                    }
                                } else {
                                    this.$emitter.emit('add-flash', { type: 'warning', message: response.data.data.message });
                                }

                                this.isStoring[operation] = false;
                            })
                            .catch(error => {
                                this.isStoring[operation] = false;

                                this.$emitter.emit('add-flash', { type: 'warning', message: error.response.data.message });
                            });
                    },

                    observeBuyActions() {
                        if (! this.$refs.buyActions) {
                            return;
                        }

                        this.buyActionsObserver = new IntersectionObserver(([entry]) => {
                            this.showBuyBar = ! entry.isIntersecting;
                        });

                        this.buyActionsObserver.observe(this.$refs.buyActions);
                    },

                    /**
                     * The lengths scroll sideways on small screens. Only the strip itself is moved.
                     */
                    revealCurrentLength() {
                        const strip = this.$refs.lengths;

                        const current = strip?.querySelector('[aria-current]')?.parentElement;

                        if (! current) {
                            return;
                        }

                        strip.scrollLeft += current.getBoundingClientRect().left
                            - strip.getBoundingClientRect().left
                            - (strip.clientWidth - current.clientWidth) / 2;
                    },

                    checkWishlistStatus() {
                        if (this.isCustomer) {
                            /**
                             * Fetches the wishlist items for the customer and checks whether the current
                             * product exists in the wishlist. If found, `isWishlist` is set to true;
                             * otherwise, it is set to false.
                             *
                             * This approach is used due to Full Page Cache (FPC) limitations. We cannot
                             * use a replacer here because `product_id` is dynamic, and the replacer
                             * cannot reliably detect it.
                             */
                            this.$axios.get('{{ route('shop.api.customers.account.wishlist.index') }}')
                                .then(response => {
                                    const wishlistItems = response.data.data || [];

                                    this.isWishlist = Boolean(wishlistItems.find(item => item.product.id == "{{ $product->id }}")?.product?.is_wishlist);
                                })
                                .catch(error => {});
                        }
                    },

                    addToWishlist() {
                        if (this.isCustomer) {
                            this.$axios.post('{{ route('shop.api.customers.account.wishlist.store') }}', {
                                    product_id: "{{ $product->id }}"
                                })
                                .then(response => {
                                    this.isWishlist = ! this.isWishlist;

                                    this.$emitter.emit('add-flash', { type: 'success', message: response.data.data.message });
                                })
                                .catch(error => {});
                        } else {
                            window.location.href = "{{ route('shop.customer.session.index')}}";
                        }
                    },

                    addToCompare(productId) {
                        /**
                         * This will handle for customers.
                         */
                        if (this.isCustomer) {
                            this.$axios.post('{{ route("shop.api.compare.store") }}', {
                                    'product_id': productId
                                })
                                .then(response => {
                                    this.$emitter.emit('add-flash', { type: 'success', message: response.data.data.message });
                                })
                                .catch(error => {
                                    if ([400, 422].includes(error.response.status)) {
                                        this.$emitter.emit('add-flash', { type: 'warning', message: error.response.data.data.message });

                                        return;
                                    }

                                    this.$emitter.emit('add-flash', { type: 'error', message: error.response.data.message});
                                });

                            return;
                        }

                        /**
                         * This will handle for guests.
                         */
                        let existingItems = this.getStorageValue(this.getCompareItemsStorageKey()) ?? [];

                        if (existingItems.length) {
                            if (! existingItems.includes(productId)) {
                                existingItems.push(productId);

                                this.setStorageValue(this.getCompareItemsStorageKey(), existingItems);

                                this.$emitter.emit('add-flash', { type: 'success', message: "@lang('shop::app.products.view.add-to-compare')" });
                            } else {
                                this.$emitter.emit('add-flash', { type: 'warning', message: "@lang('shop::app.products.view.already-in-compare')" });
                            }
                        } else {
                            this.setStorageValue(this.getCompareItemsStorageKey(), [productId]);

                            this.$emitter.emit('add-flash', { type: 'success', message: "@lang('shop::app.products.view.add-to-compare')" });
                        }
                    },

                    updateQty(quantity, id) {
                        this.isLoading = true;

                        let qty = {};

                        qty[id] = quantity;

                        this.$axios.put('{{ route('shop.api.checkout.cart.update') }}', { qty })
                            .then(response => {
                                if (response.data.message) {
                                    this.cart = response.data.data;
                                } else {
                                    this.$emitter.emit('add-flash', { type: 'warning', message: response.data.data.message });
                                }

                                this.isLoading = false;
                            }).catch(error => this.isLoading = false);
                    },

                    getCompareItemsStorageKey() {
                        return 'compare_items';
                    },

                    setStorageValue(key, value) {
                        localStorage.setItem(key, JSON.stringify(value));
                    },

                    getStorageValue(key) {
                        let value = localStorage.getItem(key);

                        if (value) {
                            value = JSON.parse(value);
                        }

                        return value;
                    },

                    scrollToReview() {
                        document.querySelector('#product-reviews')?.scrollIntoView({
                            behavior: 'smooth'
                        });
                    },

                    ensureQuantity(formData) {
                        if (! formData.has('quantity')) {
                            formData.append('quantity', 1);
                        }
                    },
                },
            });
        </script>

        <script
            type="text/x-template"
            id="v-product-associations-template"
        >
            <div ref="carouselWrapper">
                <template v-if="isVisible">
                    <!-- Featured Products -->
                    @if ($hasRelatedProducts)
                        <x-shop::products.carousel
                            :title="trans('shop::app.products.view.related-product-title')"
                            :src="route('shop.api.products.related.index', ['id' => $product->id])"
                        />
                    @endif

                    <!-- Up-sell Products -->
                    @if ($hasUpSellProducts)
                        <x-shop::products.carousel
                            :title="trans('shop::app.products.view.up-sell-title')"
                            :src="route('shop.api.products.up-sell.index', ['id' => $product->id])"
                        />
                    @endif
                </template>
            </div>
        </script>

        <script type="module">
            app.component('v-product-associations', {
                template: '#v-product-associations-template',

                data() {
                    return {
                        isVisible: false,
                    };
                },

                mounted() {
                    const observer = new IntersectionObserver(
                        (entries) => {
                            entries.forEach((entry) => {
                                if (entry.isIntersecting) {
                                    this.isVisible = true;
                                    observer.unobserve(entry.target); // Stop observing
                                }
                            });
                        },
                        { threshold: 0.1 }
                    );

                    observer.observe(this.$refs.carouselWrapper);
                }
            });
        </script>
    @endPushOnce
</x-shop::layouts>
