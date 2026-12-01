@inject('themeCustomizationRepository', 'Webkul\Theme\Repositories\ThemeCustomizationRepository')

@php
    $channel = core()->getCurrentChannel();

    $services = $themeCustomizationRepository->findOneWhere([
        'type'       => 'services_content',
        'status'     => 1,
        'theme_code' => $channel->theme,
        'channel_id' => $channel->id,
    ])?->options['services'] ?? [];
@endphp

@if ($services)
    <ul
        class="mt-5 grid gap-x-4 gap-y-3 border-y border-blush-200 py-4 sm:grid-cols-2"
        v-pre
    >
        @foreach ($services as $service)
            <li class="flex gap-3">
                <span
                    class="{{ $service['service_icon'] }} text-2xl text-navyBlue"
                    role="presentation"
                ></span>

                <div>
                    <p class="text-sm font-medium text-ink">
                        {{ $service['title'] }}
                    </p>

                    <p class="text-xs leading-5 text-zinc-600">
                        {{ $service['description'] }}
                    </p>
                </div>
            </li>
        @endforeach
    </ul>
@endif
