@props(['count' => 0])

@for ($i = 0;  $i < $count; $i++)
    <div class="relative grid w-full content-start gap-2.5 max-sm:grid-cols-1 {{ $attributes["class"] }}">
        <div class="shimmer relative aspect-[4/5] w-full rounded-lg"></div>

        <div class="grid content-start gap-2.5 max-sm:gap-1">
            <p class="shimmer h-4 w-3/4"></p>
            <p class="shimmer h-4 w-[55%]"></p>

            <!-- Needs to implement that in future -->
            <div class="mt-3 flex hidden gap-4">
                <span class="shimmer block h-[30px] w-[30px] rounded-full"></span>
                <span class="shimmer block h-[30px] w-[30px] rounded-full"></span>
            </div>
        </div>
    </div>
@endfor
