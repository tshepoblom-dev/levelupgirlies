<v-products-grid
    src="{{ $src }}"
    title="{{ $title }}"
    navigation-link="{{ $navigationLink ?? '' }}"
>
    <x-shop::shimmer.products.grid />
</v-products-grid>

@pushOnce('scripts')
    <script
        type="text/x-template"
        id="v-products-grid-template"
    >
        <section
            class="container mt-10 max-md:mt-7"
            :aria-label="title"
            v-if="! isLoading && products.length"
        >
            <div class="flex items-end justify-between gap-4">
                <h2 class="font-dmserif text-3xl text-ink max-md:text-2xl max-sm:text-xl">
                    @{{ title }}
                </h2>

                <a
                    :href="navigationLink"
                    class="shrink-0 text-sm font-medium text-navyBlue underline-offset-4 hover:underline md:text-base"
                    v-if="navigationLink"
                >
                    @lang('shop::app.components.products.grid.view-all')
                </a>
            </div>

            <!-- 24 products fill complete rows at 2, 3, 4 and 6 columns, a short list gets larger cards instead of an empty row -->
            <div
                class="mt-4 grid grid-cols-2 gap-x-3 gap-y-5 md:gap-x-4 md:gap-y-6 xl:gap-x-5"
                :class="products.length > 8 ? 'md:grid-cols-3 lg:grid-cols-4 xl:grid-cols-6' : 'md:grid-cols-4'"
            >
                <x-shop::products.card v-for="product in products" />
            </div>

            <div
                class="mt-8 flex justify-center"
                v-if="hasMorePages"
            >
                <button
                    type="button"
                    class="secondary-button min-w-[220px] rounded-full px-8 py-3 text-base max-sm:w-full"
                    :disabled="isLoadingMore"
                    :aria-busy="isLoadingMore ? 'true' : 'false'"
                    @click="loadMore"
                >
                    <template v-if="isLoadingMore">
                        @lang('shop::app.components.products.grid.loading')
                    </template>

                    <template v-else>
                        @lang('shop::app.components.products.grid.load-more')
                    </template>
                </button>
            </div>
        </section>

        <template v-if="isLoading">
            <x-shop::shimmer.products.grid />
        </template>
    </script>

    <script type="module">
        app.component('v-products-grid', {
            template: '#v-products-grid-template',

            props: [
                'src',
                'title',
                'navigationLink',
            ],

            data() {
                return {
                    isLoading: true,

                    isLoadingMore: false,

                    products: [],

                    currentPage: 1,

                    lastPage: 1,
                };
            },

            computed: {
                hasMorePages() {
                    return this.currentPage < this.lastPage;
                },
            },

            mounted() {
                this.getProducts(1);
            },

            methods: {
                pageUrl(page) {
                    const url = new URL(this.src, window.location.origin);

                    url.searchParams.set('page', page);

                    return url.toString();
                },

                getProducts(page) {
                    return this.$axios.get(this.pageUrl(page))
                        .then(response => {
                            const meta = response.data.meta ?? {};

                            this.products = page === 1
                                ? response.data.data
                                : this.products.concat(response.data.data);

                            this.currentPage = meta.current_page ?? page;

                            this.lastPage = meta.last_page ?? page;

                            this.isLoading = false;
                        })
                        .catch(error => {
                            console.log(error);

                            this.isLoading = false;
                        });
                },

                loadMore() {
                    if (this.isLoadingMore || ! this.hasMorePages) {
                        return;
                    }

                    this.isLoadingMore = true;

                    this.getProducts(this.currentPage + 1)
                        .finally(() => this.isLoadingMore = false);
                },
            },
        });
    </script>
@endPushOnce
