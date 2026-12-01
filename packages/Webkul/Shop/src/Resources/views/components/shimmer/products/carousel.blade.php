<div class="container mt-10 max-md:mt-7">
    <div class="flex items-end justify-between">
        <h3 class="shimmer h-8 w-[200px] max-sm:h-7"></h3>

        <div class="flex items-center gap-3">
            @if ($navigationLink)
                <span class="shimmer block h-5 w-16"></span>
            @endif

            <span
                class="shimmer inline-block h-10 w-10 rounded-full max-lg:hidden"
                role="presentation"
            ></span>

            <span
                class="shimmer inline-block h-10 w-10 rounded-full max-lg:hidden"
                role="presentation"
            ></span>
        </div>
    </div>

    <div class="scrollbar-hide mt-5 flex gap-3 overflow-hidden pb-2 md:gap-4 xl:gap-5">
        <x-shop::shimmer.products.cards.grid
            class="flex-[0_0_calc((100%_-_24px)_/_2.3)] md:flex-[0_0_calc((100%_-_48px)_/_3.3)] lg:flex-[0_0_calc((100%_-_64px)_/_5)] xl:flex-[0_0_calc((100%_-_100px)_/_6)]"
            :count="6"
        />
    </div>
</div>
