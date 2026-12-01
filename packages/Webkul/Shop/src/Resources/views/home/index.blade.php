@php
    $channel = core()->getCurrentChannel();
@endphp

<!-- SEO Meta Content -->
@push ('meta')
    <meta
        name="title"
        content="{{ $channel->home_seo['meta_title'] ?? '' }}"
    />

    <meta
        name="description"
        content="{{ $channel->home_seo['meta_description'] ?? '' }}"
    />

    <meta
        name="keywords"
        content="{{ $channel->home_seo['meta_keywords'] ?? '' }}"
    />
@endPush

@push('scripts')
    @if(! empty($categories))
        <script>
            localStorage.setItem('categories', JSON.stringify(@json($categories)));
        </script>
    @endif
@endpush

<x-shop::layouts>
    <!-- Page Title -->
    <x-slot:title>
        {{  $channel->home_seo['meta_title'] ?? '' }}
    </x-slot>

    <!-- Loop over the theme customization -->
    @foreach ($customizations as $customization)
        @php ($data = $customization->options) @endphp

        <!-- Static content -->
        @switch ($customization->type)
            @case ($customization::IMAGE_CAROUSEL)
                <!-- Image Carousel -->
                <x-shop::carousel
                    :options="$data"
                    aria-label="{{ trans('shop::app.home.index.image-carousel') }}"
                />

                @break
            @case ($customization::STATIC_CONTENT)
                <!-- push style -->
                @if (! empty($data['css']))
                    @push ('styles')
                        <style>
                            {{ $data['css'] }}
                        </style>
                    @endpush
                @endif

                <!-- render html -->
                @if (! empty($data['html']))
                    {!! $data['html'] !!}
                @endif

                @break
            @case ($customization::CATEGORY_CAROUSEL)
                <!-- Categories carousel -->
                <x-shop::categories.carousel
                    :title="$data['title'] ?? ''"
                    :src="route('shop.api.categories.index', $data['filters'] ?? [])"
                    :navigation-link="route('shop.home.index')"
                    aria-label="{{ trans('shop::app.home.index.categories-carousel') }}"
                />

                @break
            @case ($customization::PRODUCT_CAROUSEL)
                @php
                    /**
                     * A product carousel with the extra filter `display=grid` renders as a
                     * wrapping product grid. The key is stripped before querying products.
                     */
                    $productFilters = \Illuminate\Support\Arr::except($data['filters'] ?? [], ['display']);
                @endphp

                @if (($data['filters']['display'] ?? null) === 'grid')
                    <!-- Product Grid -->
                    <x-shop::products.grid
                        :title="$data['title'] ?? ''"
                        :src="route('shop.api.products.index', $productFilters)"
                        :navigation-link="route('shop.search.index', \Illuminate\Support\Arr::except($productFilters, ['limit']))"
                    />
                @else
                    <!-- Product Carousel -->
                    <x-shop::products.carousel
                        :title="$data['title'] ?? ''"
                        :src="route('shop.api.products.index', $productFilters)"
                        :navigation-link="route('shop.search.index', $productFilters)"
                        :min-items="3"
                        aria-label="{{ trans('shop::app.home.index.product-carousel') }}"
                    />
                @endif

                @break
        @endswitch
    @endforeach
</x-shop::layouts>
