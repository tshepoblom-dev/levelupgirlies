<div class="container mt-10 max-md:mt-7">
    <div class="flex items-end justify-between">
        <h3 class="shimmer h-8 w-[200px] max-sm:h-7"></h3>

        <span class="shimmer block h-5 w-16"></span>
    </div>

    <div class="mt-5 grid grid-cols-2 gap-x-3 gap-y-6 md:grid-cols-3 md:gap-x-4 md:gap-y-8 lg:grid-cols-4 xl:grid-cols-6 xl:gap-x-5">
        <x-shop::shimmer.products.cards.grid :count="12" />
    </div>
</div>
