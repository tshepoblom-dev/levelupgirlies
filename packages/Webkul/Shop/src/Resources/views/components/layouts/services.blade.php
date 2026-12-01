{!! view_render_event('bagisto.shop.layout.features.before') !!}

<!--
    The ThemeCustomizationRepository repository is injected directly here because there is no way
    to retrieve it from the view composer, as this is an anonymous component.
-->
@inject('themeCustomizationRepository', 'Webkul\Theme\Repositories\ThemeCustomizationRepository')

@php
    $channel = core()->getCurrentChannel();

    $customization = $themeCustomizationRepository->findOneWhere([
        'type'       => 'services_content',
        'status'     => 1,
        'theme_code' => $channel->theme,
        'channel_id' => $channel->id,
    ]); 
@endphp

<!-- Features -->
@if ($customization)
    <div
        class="container mt-10 max-md:mt-7"
        v-pre
    >
        <div class="grid grid-cols-4 gap-x-6 gap-y-4 border-t border-blush-200 pt-6 max-lg:grid-cols-2 max-md:gap-x-4">
            @foreach ($customization->options['services'] as $service)
                <div class="flex items-start gap-3 bg-white">
                    <span
                        class="{{ $service['service_icon'] }} flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-blush-50 text-2xl text-navyBlue"
                        role="presentation"
                    >
                    </span>

                    <div>
                        <!-- Service Title -->
                        <p class="text-sm font-medium text-ink">
                            {{ $service['title'] }}
                        </p>

                        <!-- Service Description -->
                        <p class="mt-0.5 text-xs leading-5 text-zinc-600">
                            {{ $service['description'] }}
                        </p>
                    </div>
                </div>
            @endforeach
        </div>
    </div>
@endif

{!! view_render_event('bagisto.shop.layout.features.after') !!}