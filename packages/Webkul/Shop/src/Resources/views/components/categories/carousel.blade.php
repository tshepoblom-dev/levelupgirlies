<v-categories-carousel
    src="{{ $src }}"
    title="{{ $title }}"
    navigation-link="{{ $navigationLink ?? '' }}"
>
    <x-shop::shimmer.categories.carousel
        :count="10"
        :navigation-link="$navigationLink ?? false"
    />
</v-categories-carousel>

@pushOnce('scripts')
    <script
        type="text/x-template"
        id="v-categories-carousel-template"
    >
        <section
            class="container mt-6 max-md:mt-4"
            :aria-label="title || null"
            v-if="! isLoading && categories?.length"
        >
            <div
                class="mb-3 flex items-end justify-between gap-4"
                v-if="(title && hasLogos) || categories.length > 9"
            >
                <h2
                    class="font-dmserif text-3xl text-ink max-md:text-2xl max-sm:text-xl"
                    v-if="title"
                    v-text="title"
                >
                </h2>

                <div
                    class="flex items-center gap-3 max-lg:hidden ltr:ml-auto rtl:mr-auto"
                    v-if="categories.length > 9"
                >
                    <button
                        type="button"
                        class="icon-arrow-left-stylish rtl:icon-arrow-right-stylish flex h-10 w-10 items-center justify-center rounded-full border border-zinc-200 text-xl transition-colors hover:border-navyBlue hover:text-navyBlue"
                        aria-label="@lang('shop::components.carousel.previous')"
                        @click="swipeLeft"
                    >
                    </button>

                    <button
                        type="button"
                        class="icon-arrow-right-stylish rtl:icon-arrow-left-stylish flex h-10 w-10 items-center justify-center rounded-full border border-zinc-200 text-xl transition-colors hover:border-navyBlue hover:text-navyBlue"
                        aria-label="@lang('shop::components.carousel.next')"
                        @click="swipeRight"
                    >
                    </button>
                </div>
            </div>

            <div
                ref="swiperContainer"
                class="scrollbar-hide flex items-start gap-3 overflow-x-auto scroll-smooth"
                :class="{ 'lg:gap-6': hasLogos }"
            >
                <a
                    :href="category.slug"
                    class="group shrink-0"
                    :class="hasLogos
                        ? 'grid w-[104px] grid-cols-1 justify-items-center gap-2.5 max-md:w-20 max-md:gap-2'
                        : 'flex min-h-[44px] items-center rounded-full border border-blush-200 bg-blush-50 px-5 transition-colors hover:border-navyBlue'"
                    v-for="category in categories"
                >
                    <span
                        v-if="hasLogos"
                        class="block h-[96px] w-[96px] overflow-hidden rounded-full bg-blush-50 ring-2 ring-transparent ring-offset-2 transition group-hover:ring-navyBlue group-focus-visible:ring-navyBlue max-md:h-[72px] max-md:w-[72px]">
                        <x-shop::media.images.lazy
                            ::src="category.logo?.small_image_url || fallback"
                            ::srcset="`
                                ${(category.logo?.small_image_url || fallback)} 60w,
                                ${(category.logo?.medium_image_url || fallback)} 110w,
                                ${(category.logo?.large_image_url || fallback)} 300w
                            `"
                            sizes="(max-width: 767px) 72px, 96px"
                            width="96"
                            height="96"
                            class="h-full w-full rounded-full object-cover"
                            ::alt="category.name"
                        />
                    </span>

                    <span
                        class="line-clamp-2 text-center text-sm font-medium leading-5 text-ink max-md:text-xs"
                        v-text="category.name"
                    >
                    </span>
                </a>
            </div>
        </section>

        <!-- Category Carousel Shimmer -->
        <template v-if="isLoading">
            <x-shop::shimmer.categories.carousel
                :count="10"
                :navigation-link="$navigationLink ?? false"
            />
        </template>
    </script>

    <script type="module">
        app.component('v-categories-carousel', {
            template: '#v-categories-carousel-template',

            props: [
                'src',
                'title',
                'navigationLink',
            ],

            data() {
                return {
                    isLoading: true,

                    categories: [],

                    offset: 323,

                    fallback: "{{ bagisto_asset('images/small-product-placeholder.webp') }}"
                };
            },

            computed: {
                /**
                 * Without photos a row of placeholders says less than the names alone.
                 */
                hasLogos() {
                    return this.categories.some(category => category.logo?.small_image_url);
                },
            },

            mounted() {
                this.getCategories();
            },

            methods: {
                getCategories() {
                    this.$axios.get(this.src)
                        .then(response => {
                            this.isLoading = false;

                            this.categories = response.data.data;
                        }).catch(error => {
                            console.log(error);
                        });
                },

                swipeLeft() {
                    const container = this.$refs.swiperContainer;

                    container.scrollLeft -= this.offset;
                },

                swipeRight() {
                    const container = this.$refs.swiperContainer;

                    container.scrollLeft += this.offset;
                },
            },
        });
    </script>
@endPushOnce
