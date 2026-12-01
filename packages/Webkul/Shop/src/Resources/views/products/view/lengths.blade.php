@inject ('lengthGroup', 'Webkul\Product\Helpers\LengthGroup')

@php
    $lengths = $lengthGroup->siblings($product);
@endphp

@if ($lengths->isNotEmpty())
    @php
        $currentLength = $lengths->firstWhere('id', $product->id);
    @endphp

    <!-- Each length is its own product, so the choices are links -->
    <nav
        class="mt-5"
        aria-label="@lang('shop::app.products.view.length')"
    >
        <p class="flex items-baseline gap-2 text-sm text-zinc-600">
            @lang('shop::app.products.view.length')

            @if ($currentLength)
                <span class="text-base font-semibold text-ink">
                    @lang('shop::app.products.view.length-value', ['length' => $currentLength['length']])
                </span>
            @endif
        </p>

        <ol
            class="scrollbar-hide mt-2 flex overflow-x-auto rounded-lg border border-blush-200 bg-blush-50"
            ref="lengths"
        >
            @foreach ($lengths as $length)
                @php
                    $isCurrent = $length['id'] === $product->id;
                @endphp

                <li class="min-w-[44px] flex-1 border-blush-200 ltr:[&:not(:first-child)]:border-l rtl:[&:not(:first-child)]:border-r">
                    <a
                        href="{{ route('shop.product_or_category.index', $length['url_key']) }}"
                        title="{{ core()->currency($length['price']) }}{{ $length['is_saleable'] ? '' : ', '.trans('shop::app.products.view.sold-out') }}"
                        aria-label="@lang('shop::app.products.view.length-value', ['length' => $length['length']]), {{ core()->currency($length['price']) }}{{ $length['is_saleable'] ? '' : ', '.trans('shop::app.products.view.sold-out') }}"
                        @if ($isCurrent) aria-current="page" @endif
                        @class([
                            'flex h-[68px] flex-col items-center justify-end gap-1 pb-2 text-sm transition-colors focus-visible:outline focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-navyBlue',
                            'bg-navyBlue font-semibold text-white' => $isCurrent,
                            'text-ink hover:bg-blush-100' => ! $isCurrent && $length['is_saleable'],
                            'text-zinc-500 hover:bg-blush-100' => ! $isCurrent && ! $length['is_saleable'],
                        ])
                    >
                        <!-- A strand drawn in proportion to the length -->
                        <span
                            @class([
                                'w-1 rounded-full',
                                'bg-white' => $isCurrent,
                                'bg-bronze-400' => ! $isCurrent && $length['is_saleable'],
                                'bg-blush-200' => ! $isCurrent && ! $length['is_saleable'],
                            ])
                            style="height: {{ min(34, max(6, $length['length'])) }}px"
                            aria-hidden="true"
                        ></span>

                        <span @class(['line-through' => ! $length['is_saleable']])>
                            {{ $length['length'] }}
                        </span>
                    </a>
                </li>
            @endforeach
        </ol>
    </nav>
@endif
