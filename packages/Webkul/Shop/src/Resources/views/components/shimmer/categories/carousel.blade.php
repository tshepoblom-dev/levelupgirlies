@props(['count' => 0])

<div class="container mt-10 max-md:mt-6">
    <div class="scrollbar-hide flex gap-6 overflow-hidden max-lg:gap-4">
        @for ($i = 0;  $i < $count; $i++)
            <div class="grid w-[104px] shrink-0 grid-cols-1 justify-items-center gap-2.5 max-md:w-20 max-md:gap-2">
                <div class="shimmer h-[96px] w-[96px] rounded-full max-md:h-[72px] max-md:w-[72px]"></div>

                <p class="shimmer h-4 w-[72px] rounded-2xl max-md:w-14"></p>
            </div>
        @endfor
    </div>
</div>
