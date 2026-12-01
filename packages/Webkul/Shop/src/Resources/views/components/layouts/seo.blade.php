@props([
    'title'       => '',
    'description' => '',
    'canonical'   => null,
    'type'        => 'website',
    'image'       => null,
    'imageAlt'    => null,
    'index'       => true,
])

@inject('seo', 'Webkul\Shop\Helpers\Seo')

<meta name="robots" content="{{ $seo->robots($index) }}" />

@if ($description !== '')
    <meta name="description" content="{{ $description }}" />
@endif

@if ($canonical)
    <link rel="canonical" href="{{ $canonical }}" />

    <meta property="og:url" content="{{ $canonical }}" />
@endif

<meta property="og:site_name" content="{{ $seo->brand() }}" />

<meta property="og:locale" content="{{ str_replace('-', '_', $seo->language()) }}" />

<meta property="og:type" content="{{ $type }}" />

<meta property="og:title" content="{{ $title }}" />

@if ($description !== '')
    <meta property="og:description" content="{{ $description }}" />
@endif

<meta property="og:image" content="{{ $seo->absolute($image ?: $seo->shareImage()) }}" />

<meta property="og:image:alt" content="{{ $imageAlt ?: $seo->brand() }}" />

{{-- The other card values are read from the Open Graph tags --}}
<meta name="twitter:card" content="summary_large_image" />
