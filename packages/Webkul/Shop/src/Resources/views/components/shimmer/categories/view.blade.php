@props(['hasFilters' => true])

<div class="container">
    <div class="flex items-start gap-8 max-lg:gap-5 md:mt-5">
        <!-- Desktop Filter Shimmer Effect -->
        <div @class(['max-md:hidden', 'hidden' => ! $hasFilters])>
            <x-shop::shimmer.categories.filters />
        </div>

        <div class="flex-1">
            <!-- Desktop Toolbar Shimmer Effect -->
            <div class="max-md:hidden">
                <x-shop::shimmer.categories.toolbar />
            </div>

            <!-- Product Card Container -->
            @if(request()->query('mode') =='list')
                <div class="mt-8 grid grid-cols-1 gap-6">
                    <x-shop::shimmer.products.cards.list count="12" />
                </div>
            @else
                <div class="mt-4 grid grid-cols-2 gap-x-3 gap-y-5 md:grid-cols-3 md:gap-x-4 md:gap-y-6 lg:grid-cols-4">
                    <!-- Product Card Shimmer Effect -->
                    <x-shop::shimmer.products.cards.grid count="12" />
                </div> 
            @endif

            <button class="shimmer mx-auto mt-14 block h-12 w-[171.516px] rounded-2xl py-3"></button>
        </div>
    </div>
</div>