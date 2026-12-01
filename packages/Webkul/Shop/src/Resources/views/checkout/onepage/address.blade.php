{!! view_render_event('bagisto.shop.checkout.onepage.address.before') !!}

<section>
    <div class="flex items-center justify-between gap-4">
        <h2 class="font-dmserif text-2xl text-ink max-md:text-xl">
            @lang('shop::app.checkout.onepage.address.title')
        </h2>

        <button
            type="button"
            class="min-h-[44px] text-sm font-medium text-navyBlue underline underline-offset-4"
            v-if="currentStep != 'address'"
            @click="stepForward('address')"
        >
            @lang('shop::app.checkout.onepage.index.change')
        </button>
    </div>

    <!-- Once completed, the step shrinks to what was entered -->
    <div
        class="grid gap-x-6 gap-y-3 rounded-xl border border-blush-200 p-4 text-sm text-zinc-600 sm:grid-cols-2"
        v-if="currentStep != 'address' && cart.billing_address"
    >
        <p v-for="address in completedAddresses">
            <span class="block font-medium text-ink">
                @{{ address.first_name }} @{{ address.last_name }}
            </span>

            <span class="block">
                @{{ [].concat(address.address || [], address.city, address.postcode).filter(Boolean).join(', ') }}
            </span>

            <span class="block">
                @{{ [address.email, address.phone].filter(Boolean).join(', ') }}
            </span>
        </p>
    </div>

    <!-- Kept in the page so that going back does not lose anything -->
    <div
        class="mt-3"
        v-show="currentStep == 'address'"
    >
        <!-- If the customer is guest -->
        <template v-if="cart.is_guest">
            @include('shop::checkout.onepage.address.guest')
        </template>

        <!-- If the customer is logged in -->
        <template v-else>
            @include('shop::checkout.onepage.address.customer')
        </template>
    </div>
</section>

{!! view_render_event('bagisto.shop.checkout.onepage.address.after') !!}
