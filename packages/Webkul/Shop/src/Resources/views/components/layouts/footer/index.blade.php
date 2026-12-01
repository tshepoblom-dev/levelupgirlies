{!! view_render_event('bagisto.shop.layout.footer.before') !!}

<!--
    The category repository is injected directly here because there is no way
    to retrieve it from the view composer, as this is an anonymous component.
-->
@inject('themeCustomizationRepository', 'Webkul\Theme\Repositories\ThemeCustomizationRepository')

@inject('categoryRepository', 'Webkul\Category\Repositories\CategoryRepository')

@inject('seoHelper', 'Webkul\Shop\Helpers\Seo')

<!--
    This code needs to be refactored to reduce the amount of PHP in the Blade
    template as much as possible.
-->
@php
    $channel = core()->getCurrentChannel();

    $customization = $themeCustomizationRepository->findOneWhere([
        'type'       => 'footer_links',
        'status'     => 1,
        'theme_code' => $channel->theme,
        'channel_id' => $channel->id,
    ]);

    /**
     * The menu is rendered in the browser, so these are the links search engines find first.
     */
    $footerCategories = $categoryRepository->getModel()
        ->where('status', 1)
        ->whereDescendantOf($channel->root_category_id)
        ->defaultOrder()
        ->get()
        ->filter(fn ($category) => $category->isIndexable())
        ->take(8);

    $whatsAppNumbers = $seoHelper->whatsAppNumbers();
@endphp

<footer class="mt-10 bg-lightOrange max-sm:mt-7">
    <div class="container flex justify-between gap-x-16 gap-y-6 !py-8 max-1060:flex-col-reverse max-md:gap-5 max-sm:!py-5">
        <!-- For Desktop View -->
        <div
            class="flex flex-1 flex-wrap items-start gap-x-16 gap-y-6 max-1180:gap-x-8 max-1060:hidden"
            v-pre
        >
            @if ($footerCategories->isNotEmpty())
                <ul
                    class="grid gap-3 text-sm"
                    aria-label="@lang('shop::app.components.layouts.footer.shop')"
                >
                    @foreach ($footerCategories as $footerCategory)
                        <li>
                            <a href="{{ $footerCategory->url }}">
                                {{ $footerCategory->name }}
                            </a>
                        </li>
                    @endforeach
                </ul>
            @endif

            @if ($customization?->options)
                @foreach ($customization->options as $footerLinkSection)
                    <ul class="grid gap-3 text-sm">
                        @php
                            usort($footerLinkSection, function ($a, $b) {
                                return $a['sort_order'] - $b['sort_order'];
                            });
                        @endphp

                        @foreach ($footerLinkSection as $link)
                            <li>
                                <a href="{{ $link['url'] }}">
                                    {{ $link['title'] }}
                                </a>
                            </li>
                        @endforeach
                    </ul>
                @endforeach
            @endif
        </div>

        <!-- For Mobile view -->
        <x-shop::accordion
            :is-active="false"
            class="hidden !w-full rounded-xl !border !border-blush-200 max-1060:block max-sm:rounded-lg"
        >
            <x-slot:header class="rounded-lg bg-white font-medium max-md:p-2.5 max-sm:px-3 max-sm:py-2 max-sm:text-sm">
                @lang('shop::app.components.layouts.footer.footer-content')
            </x-slot>

            <x-slot:content class="flex flex-wrap justify-between gap-6 !bg-transparent !p-4">
                @if ($footerCategories->isNotEmpty())
                    <ul
                        class="grid gap-5 text-sm"
                        aria-label="@lang('shop::app.components.layouts.footer.shop')"
                        v-pre
                    >
                        @foreach ($footerCategories as $footerCategory)
                            <li>
                                <a
                                    href="{{ $footerCategory->url }}"
                                    class="text-sm font-medium max-sm:text-xs"
                                >
                                    {{ $footerCategory->name }}
                                </a>
                            </li>
                        @endforeach
                    </ul>
                @endif

                @if ($customization?->options)
                    @foreach ($customization->options as $footerLinkSection)
                        <ul
                            class="grid gap-5 text-sm"
                            v-pre
                        >
                            @php
                                usort($footerLinkSection, function ($a, $b) {
                                    return $a['sort_order'] - $b['sort_order'];
                                });
                            @endphp

                            @foreach ($footerLinkSection as $link)
                                <li>
                                    <a
                                        href="{{ $link['url'] }}"
                                        class="text-sm font-medium max-sm:text-xs"
                                    >
                                        {{ $link['title'] }}
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                    @endforeach
                @endif
            </x-slot>
        </x-shop::accordion>

        {!! view_render_event('bagisto.shop.layout.footer.newsletter_subscription.before') !!}

        <!-- News Letter subscription -->
        @if (core()->getConfigData('customer.settings.newsletter.subscription'))
            <div class="grid gap-2.5">
                <p
                    class="font-dmserif text-2xl text-ink max-sm:text-xl"
                    role="heading"
                    aria-level="2"
                >
                    @lang('shop::app.components.layouts.footer.newsletter-text')
                </p>

                <p class="text-xs">
                    @lang('shop::app.components.layouts.footer.subscribe-stay-touch')
                </p>

                <div>
                    <x-shop::form
                        :action="route('shop.subscription.store')"
                        class="mt-2.5 rounded max-sm:mt-0"
                    >
                        <div class="relative w-full">
                            <x-shop::form.control-group.control
                                type="email"
                                class="block w-[420px] max-w-full rounded-xl min-h-[52px] border border-blush-200 bg-white !py-3 text-base max-1060:w-full max-sm:mb-0 ltr:!pl-4 ltr:!pr-36 rtl:!pl-36 rtl:!pr-4"
                                name="email"
                                rules="required|email"
                                label="Email"
                                :aria-label="trans('shop::app.components.layouts.footer.email')"
                                placeholder="email@example.com"
                            />
    
                            <x-shop::form.control-group.error control-name="email" />
    
                            <button
                                type="submit"
                                class="absolute top-1 flex min-h-[44px] w-max items-center rounded-lg bg-navyBlue px-5 text-sm font-medium text-white hover:opacity-90 ltr:right-1 rtl:left-1"
                            >
                                @lang('shop::app.components.layouts.footer.subscribe')
                            </button>
                        </div>
                    </x-shop::form>
                </div>
            </div>
        @endif

        {!! view_render_event('bagisto.shop.layout.footer.newsletter_subscription.after') !!}
    </div>

    <div class="bg-blush-100">
        <div class="container flex flex-wrap justify-between gap-3 !py-3 max-md:justify-center">
        {!! view_render_event('bagisto.shop.layout.footer.footer_text.before') !!}

        <p class="text-sm text-zinc-600 max-md:text-center">
            @if (core()->getConfigData('general.content.footer.copyright_content'))
                {!! core()->getConfigData('general.content.footer.copyright_content') !!}
            @else
                @lang('shop::app.components.layouts.footer.footer-text', ['current_year'=> date('Y') ])
            @endif
        </p>

        {!! view_render_event('bagisto.shop.layout.footer.footer_text.after') !!}

        @if ($whatsAppNumbers)
            <p class="flex flex-wrap gap-3 text-sm text-zinc-600">
                @lang('shop::app.components.layouts.footer.whatsapp')

                @foreach ($whatsAppNumbers as $number)
                    <a
                        href="{{ $number['url'] }}"
                        class="font-medium text-navyBlue"
                        target="_blank"
                        rel="noopener"
                    >{{ $number['label'] }}</a>
                @endforeach
            </p>
        @endif
        </div>
    </div>
</footer>

{!! view_render_event('bagisto.shop.layout.footer.after') !!}
