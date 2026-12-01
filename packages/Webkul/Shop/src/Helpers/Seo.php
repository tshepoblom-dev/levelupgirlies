<?php

namespace Webkul\Shop\Helpers;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class Seo
{
    /**
     * Pages which belong to one visitor, or which repeat what other pages list.
     */
    protected const NOINDEX_ROUTES = [
        'shop.booking-product.*',
        'shop.checkout.*',
        'shop.compare.*',
        'shop.customer.*',
        'shop.customers.*',
        'shop.downloadable.*',
        'shop.search.*',
        'shop.subscription.*',
    ];

    /**
     * Regional variant announced to search engines for a store locale.
     */
    protected const REGIONS = [
        'en' => 'en-ZA',
    ];

    /**
     * Name of the store.
     */
    public function brand(): string
    {
        return $this->config('brand_name') ?: config('app.name');
    }

    /**
     * Short description of the store.
     */
    public function brandDescription(): string
    {
        return (string) $this->config('description');
    }

    /**
     * Page title followed by the name of the store, unless it already mentions it.
     */
    public function title(?string $title): string
    {
        $title = Str::squish(html_entity_decode((string) $title, ENT_QUOTES | ENT_HTML5));

        if ($title === '') {
            return $this->brand();
        }

        return Str::contains($title, $this->brand(), true)
            ? $title
            : $title.' | '.$this->brand();
    }

    /**
     * The first text that is not blank, as plain text short enough for a description.
     */
    public function description(?string ...$candidates): string
    {
        foreach ($candidates as $candidate) {
            $text = $this->plainText($candidate);

            if ($text !== '') {
                return Str::limit($text, 160, '…', true);
            }
        }

        return '';
    }

    /**
     * Text without markup. Closing tags separate words.
     */
    public function plainText(?string $html): string
    {
        $text = strip_tags(str_replace('<', ' <', (string) $html));

        return trim(Str::squish(html_entity_decode($text, ENT_QUOTES | ENT_HTML5)), " \u{A0}");
    }

    /**
     * Public address of a page on the canonical host, without query parameters.
     */
    public function canonical(string $path = ''): string
    {
        return rtrim(config('app.url'), '/').'/'.ltrim($path, '/');
    }

    /**
     * Content of the robots meta tag.
     */
    public function robots(bool $indexable = true): string
    {
        return $indexable && ! request()->routeIs(...self::NOINDEX_ROUTES)
            ? 'index, follow, max-image-preview:large'
            : 'noindex, follow';
    }

    /**
     * Language of the document.
     */
    public function language(): string
    {
        $locale = app()->getLocale();

        return self::REGIONS[$locale] ?? str_replace('_', '-', $locale);
    }

    /**
     * Image used when a page is shared and has no image of its own.
     */
    public function shareImage(): string
    {
        $image = $this->config('share_image');

        return $this->absolute($image ? Storage::url($image) : core()->getShopLogoUrl());
    }

    /**
     * Address which can be used outside of the store.
     */
    public function absolute(string $url): string
    {
        return Str::startsWith($url, ['http://', 'https://'])
            ? $url
            : $this->canonical($url);
    }

    /**
     * WhatsApp numbers of the store, entered in local or international format.
     */
    public function whatsAppNumbers(): array
    {
        return collect(preg_split('/[,;\/\r\n]+/', (string) $this->config('whatsapp_numbers')))
            ->map(fn ($number) => preg_replace('/\D+/', '', $number))
            ->filter(fn ($number) => preg_match('/^(0|27)\d{9}$/', $number))
            ->map(function ($number) {
                $international = preg_replace('/^0/', '27', $number);

                $local = '0'.substr($international, 2);

                return [
                    'telephone' => '+'.$international,
                    'url' => 'https://wa.me/'.$international,
                    'label' => substr($local, 0, 3).' '.substr($local, 3, 3).' '.substr($local, 6),
                ];
            })
            ->values()
            ->all();
    }

    /**
     * Social profiles of the store.
     */
    public function socialLinks(): array
    {
        return collect(preg_split('/[,\s]+/', (string) $this->config('social_links')))
            ->filter(fn ($link) => filter_var($link, FILTER_VALIDATE_URL) && Str::startsWith($link, 'https://'))
            ->values()
            ->all();
    }

    /**
     * The store and its website as json ld, for the home page.
     */
    public function storeJsonLd(): array
    {
        $store = [
            '@context' => 'https://schema.org',
            '@type' => 'OnlineStore',
            '@id' => $this->canonical('#store'),
            'name' => $this->brand(),
            'url' => $this->canonical(),
            'logo' => $this->absolute(core()->getShopLogoUrl()),
            'description' => $this->brandDescription(),
            'sameAs' => $this->socialLinks(),
            'contactPoint' => array_map(fn ($number) => [
                '@type' => 'ContactPoint',
                'contactType' => 'customer service',
                'telephone' => $number['telephone'],
                'areaServed' => 'ZA',
            ], $this->whatsAppNumbers()),
        ];

        $website = [
            '@context' => 'https://schema.org',
            '@type' => 'WebSite',
            'name' => $this->brand(),
            'url' => $this->canonical(),
            'publisher' => ['@id' => $this->canonical('#store')],
        ];

        return array_map(
            fn ($data) => $this->encode(array_filter($data, fn ($value) => $value !== '' && $value !== [])),
            [$store, $website]
        );
    }

    /**
     * JSON which is safe inside a script tag.
     */
    public function encode(array $data): string
    {
        return json_encode($data, JSON_HEX_TAG | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    /**
     * Value entered in Configuration > General > Store Identity.
     */
    protected function config(string $field): ?string
    {
        return core()->getConfigData('general.store_identity.settings.'.$field);
    }
}
