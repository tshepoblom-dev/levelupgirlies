<v-products-carousel
    src="{{ $src }}"
    title="{{ $title }}"
    navigation-link="{{ $navigationLink ?? '' }}"
    :min-items="{{ $minItems ?? 1 }}"
>
    <x-shop::shimmer.products.carousel :navigation-link="$navigationLink ?? false" />
</v-products-carousel>

@pushOnce('scripts')
    <script
        type="text/x-template"
        id="v-products-carousel-template"
    >
        <section
            class="container mt-10 max-md:mt-7"
            :aria-label="title"
            v-if="! isLoading && products.length >= minItems"
        >
            <div class="flex items-end justify-between gap-4">
                <h2 class="font-dmserif text-3xl text-ink max-md:text-2xl max-sm:text-xl">
                    @{{ title }}
                </h2>

                <div class="flex shrink-0 items-center gap-3">
                    <a
                        :href="navigationLink"
                        class="text-sm font-medium text-navyBlue underline-offset-4 hover:underline md:text-base"
                        v-if="navigationLink"
                    >
                        @lang('shop::app.components.products.carousel.view-all')
                    </a>

                    <template v-if="products.length > visibleCount">
                        <button
                            type="button"
                            class="icon-arrow-left-stylish rtl:icon-arrow-right-stylish flex h-10 w-10 items-center justify-center rounded-full border border-zinc-200 text-xl transition-colors hover:border-navyBlue hover:text-navyBlue max-lg:hidden"
                            aria-label="@lang('shop::app.components.products.carousel.previous')"
                            @click="swipeLeft"
                        >
                        </button>

                        <button
                            type="button"
                            class="icon-arrow-right-stylish rtl:icon-arrow-left-stylish flex h-10 w-10 items-center justify-center rounded-full border border-zinc-200 text-xl transition-colors hover:border-navyBlue hover:text-navyBlue max-lg:hidden"
                            aria-label="@lang('shop::app.components.products.carousel.next')"
                            @click="swipeRight"
                        >
                        </button>
                    </template>
                </div>
            </div>

            <div
                ref="swiperContainer"
                class="scrollbar-hide mt-4 flex snap-x snap-mandatory gap-3 overflow-x-auto scroll-smooth pb-2 md:gap-4 xl:gap-5"
            >
                <x-shop::products.card
                    class="snap-start flex-[0_0_calc((100%_-_24px)_/_2.3)] md:flex-[0_0_calc((100%_-_48px)_/_3.3)] lg:flex-[0_0_calc((100%_-_64px)_/_5)] xl:flex-[0_0_calc((100%_-_100px)_/_6)]"
                    v-for="product in products"
                />
            </div>
        </section>

        <!-- Product Card Listing -->
        <template v-if="isLoading">
            <x-shop::shimmer.products.carousel :navigation-link="$navigationLink ?? false" />
        </template>
    </script>

    <script type="module">
        app.component('v-products-carousel', {
            template: '#v-products-carousel-template',

            props: [
                'src',
                'title',
                'navigationLink',
                'minItems',
            ],

            data() {
                return {
                    isLoading: true,

                    products: [],

                    visibleCount: this.getVisibleCount(),
                };
            },

            mounted() {
                this.getProducts();
            },

            created() {
                window.addEventListener('resize', this.updateScreenSize);
            },

            beforeUnmount() {
                window.removeEventListener('resize', this.updateScreenSize);
            },

            methods: {
                getProducts() {
                    this.$axios.get(this.src)
                        .then(response => {
                            this.isLoading = false;

                            this.products = response.data.data;
                        }).catch(error => {
                            console.log(error);
                        });
                },

                getVisibleCount() {
                    const width = window.innerWidth;

                    if (width >= 1240) {
                        return 6;
                    }

                    if (width >= 1024) {
                        return 5;
                    }

                    return width >= 768 ? 3.3 : 2.3;
                },

                updateScreenSize() {
                    this.visibleCount = this.getVisibleCount();
                },

                /**
                 * Width of one "page" of cards: the measured card width plus the gap,
                 * multiplied by the number of fully visible cards.
                 */
                getScrollStep() {
                    const container = this.$refs.swiperContainer;

                    const card = container?.firstElementChild;

                    if (! card) {
                        return 0;
                    }

                    const gap = parseFloat(window.getComputedStyle(container).columnGap) || 0;

                    return (card.offsetWidth + gap) * Math.max(1, Math.floor(this.visibleCount));
                },

                swipeLeft() {
                    const container = this.$refs.swiperContainer;

                    container.scrollLeft -= this.getScrollStep();
                },

                swipeRight() {
                    const container = this.$refs.swiperContainer;

                    // Check if scroll reaches the end
                    if (Math.abs(container.scrollLeft) + container.clientWidth >= container.scrollWidth - 2) {
                        // Reset scroll to the beginning
                        container.scrollLeft = 0;
                    } else {
                        // Scroll to the right
                        container.scrollLeft += this.getScrollStep();
                    }
                },
            },
        });
    </script>
@endPushOnce
