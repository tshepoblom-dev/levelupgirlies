@php
    $seoHelper = app('Webkul\Shop\Helpers\Seo');

    $seo = [
        'canonical'   => $seoHelper->canonical('page/'.$page->url_key),
        'description' => $seoHelper->description($page->meta_description, $page->html_content),
        'type'        => 'article',
        'index'       => ! $page->isPlaceholder(),
    ];
@endphp

<!-- Page Layout -->
<x-shop::layouts :seo="$seo">
    <!-- Page Title -->
    <x-slot:title>
        {{ trim($page->meta_title) != '' ? $page->meta_title : $page->page_title }}
    </x-slot>

    <!-- Page Content -->
    <div class="container mt-8 px-[60px] max-lg:px-8">
        @unless (preg_match('/<h1[\s>]/i', (string) $page->html_content))
            <h1
                class="mb-5 font-dmserif text-3xl text-ink max-md:text-2xl"
                v-pre
            >
                {{ $page->page_title }}
            </h1>
        @endunless

        {!! $page->html_content !!}
    </div>
</x-shop::layouts>