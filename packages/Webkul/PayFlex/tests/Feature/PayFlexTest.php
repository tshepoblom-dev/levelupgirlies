<?php

use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Webkul\Checkout\Models\Cart;
use Webkul\Checkout\Models\CartAddress;
use Webkul\Checkout\Models\CartItem;
use Webkul\Checkout\Models\CartPayment;
use Webkul\Checkout\Models\CartShippingRate;
use Webkul\Core\Models\Currency;
use Webkul\Faker\Helpers\Product as ProductFaker;
use Webkul\PayFlex\Helpers\Client;
use Webkul\PayFlex\Http\Controllers\PayFlexController;
use Webkul\PayFlex\Payment\PayFlex;
use Webkul\Sales\Models\Invoice;
use Webkul\Sales\Models\Order;
use Webkul\Sales\Models\OrderAddress;
use Webkul\Sales\Models\OrderItem;
use Webkul\Sales\Models\OrderPayment;
use Webkul\Sales\Models\OrderTransaction;
use Webkul\Sales\Models\Refund;
use Webkul\Sales\Repositories\RefundRepository;

use function Pest\Laravel\artisan;
use function Pest\Laravel\get;
use function Pest\Laravel\postJson;

const PFX_AUTH = 'https://auth-uat.payflex.co.za/auth/merchant';
const PFX_API = 'https://api.uat.payflex.co.za';
const PFX_ORDER_ID = 'pf-order-123';

beforeEach(function () {
    Mail::fake();

    Cache::flush();

    config([
        'payment_methods.payflex.active' => true,
        'payment_methods.payflex.sandbox' => true,
        'payment_methods.payflex.client_id' => 'client-1',
        'payment_methods.payflex.client_secret' => 'secret-1',
        'payment_methods.payflex.product_widget' => true,
        'payment_methods.payflex.min_order_total' => 0,
        'payment_methods.payflex.max_order_total' => 0,
    ]);
});

function pfxOrder(?string $payflexOrderId = PFX_ORDER_ID, float $grandTotal = 300.00): Order
{
    $product = (new ProductFaker)->getSimpleProductFactory()->create();

    $order = Order::factory()->create([
        'status' => Order::STATUS_PENDING_PAYMENT,
        'grand_total' => $grandTotal,
        'base_grand_total' => $grandTotal,
        'grand_total_invoiced' => 0,
        'base_grand_total_invoiced' => 0,
        'grand_total_refunded' => 0,
        'base_grand_total_refunded' => 0,
        'sub_total' => $grandTotal,
        'base_sub_total' => $grandTotal,
        'sub_total_invoiced' => 0,
        'base_sub_total_invoiced' => 0,
        'sub_total_refunded' => 0,
        'base_sub_total_refunded' => 0,
        'order_currency_code' => 'ZAR',
        'customer_email' => 'buyer@example.com',
        'customer_first_name' => 'Test',
        'customer_last_name' => 'Buyer',
    ]);

    OrderItem::factory()->create([
        'product_id' => $product->id,
        'order_id' => $order->id,
        'sku' => $product->sku,
        'type' => $product->type,
        'name' => $product->name,
        'price' => $grandTotal,
        'base_price' => $grandTotal,
        'total' => $grandTotal,
        'base_total' => $grandTotal,
    ]);

    OrderAddress::factory()->create([
        'order_id' => $order->id,
        'address_type' => OrderAddress::ADDRESS_TYPE_BILLING,
    ]);

    OrderPayment::factory()->create([
        'order_id' => $order->id,
        'method' => 'payflex',
        'additional' => $payflexOrderId ? ['payflex_order_id' => $payflexOrderId] : [],
    ]);

    return $order->refresh();
}

function pfxStatus(Order $order, string $status, ?float $amount = null): array
{
    return [
        'orderId' => PFX_ORDER_ID,
        'orderStatus' => $status,
        'amount' => $amount ?? (float) $order->grand_total,
        'merchantReference' => (string) $order->increment_id,
        'taxAmount' => 0,
        'shippingAmount' => 0,
        'token' => 'checkout-token',
    ];
}

/**
 * Fake the token endpoint plus any API responses.
 */
function pfxFake(array $responses = []): void
{
    Http::fake(array_merge(
        [PFX_AUTH => Http::response(['access_token' => 'tok-123', 'expires_in' => 86400, 'token_type' => 'Bearer'])],
        $responses
    ));
}

function pfxFakeStatus(array $status): void
{
    pfxFake([PFX_API.'/order/'.PFX_ORDER_ID => Http::response($status)]);
}

function pfxCallbackUrl(): string
{
    return route('payflex.callback', ['secret' => app(PayFlex::class)->callbackSecret()]);
}

function pfxUseZar(): void
{
    $zar = Currency::firstOrCreate(['code' => 'ZAR'], ['name' => 'South African Rand', 'symbol' => 'R']);

    $channel = core()->getCurrentChannel();

    $channel->currencies()->syncWithoutDetaching([$zar->id]);

    $channel->unsetRelation('currencies');

    core()->setCurrentCurrency('ZAR');
}

it('gets a token with client credentials and caches it', function () {
    pfxFakeStatus(['orderId' => PFX_ORDER_ID, 'orderStatus' => 'Created']);

    $client = app(Client::class);

    $client->getOrder(PFX_ORDER_ID);
    $client->getOrder(PFX_ORDER_ID);

    Http::assertSentCount(3);

    Http::assertSent(fn (HttpRequest $request) => $request->url() === PFX_AUTH
        && $request['client_id'] === 'client-1'
        && $request['client_secret'] === 'secret-1'
        && $request['audience'] === 'https://auth-dev.payflex.co.za'
        && $request['grant_type'] === 'client_credentials');

    Http::assertSent(fn (HttpRequest $request) => $request->url() === PFX_API.'/order/'.PFX_ORDER_ID
        && $request->hasHeader('Authorization', 'Bearer tok-123'));
});

it('uses the production hosts when sandbox is off', function () {
    config(['payment_methods.payflex.sandbox' => false]);

    $client = app(Client::class);

    expect($client->authUrl())->toBe('https://auth.payflex.co.za/auth/merchant')
        ->and($client->audience())->toBe('https://auth-production.payflex.co.za')
        ->and($client->apiUrl('/order'))->toBe('https://api.payflex.co.za/order');
});

it('fetches a new token once when PayFlex rejects the cached one', function () {
    Http::fake([
        PFX_AUTH => Http::sequence()
            ->push(['access_token' => 'old', 'expires_in' => 86400])
            ->push(['access_token' => 'new', 'expires_in' => 86400]),
        PFX_API.'/order/'.PFX_ORDER_ID => Http::sequence()
            ->push(['message' => 'Unauthorized'], 401)
            ->push(['orderId' => PFX_ORDER_ID, 'orderStatus' => 'Created']),
    ]);

    expect(app(Client::class)->getOrder(PFX_ORDER_ID)['orderStatus'])->toBe('Created');

    Http::assertSent(fn (HttpRequest $request) => str_starts_with($request->url(), PFX_API)
        && $request->hasHeader('Authorization', 'Bearer new'));
});

it('is not offered without credentials', function () {
    config(['payment_methods.payflex.client_secret' => '']);

    expect(app(PayFlex::class)->isAvailable())->toBeFalse();
});

it('uses the order limits PayFlex sets, narrowed by admin overrides', function () {
    pfxFake([PFX_API.'/configuration' => Http::response(['minimumAmount' => 50, 'maximumAmount' => 950])]);

    $payFlex = app(PayFlex::class);

    expect($payFlex->withinLimits(40))->toBeFalse()
        ->and($payFlex->withinLimits(500))->toBeTrue()
        ->and($payFlex->withinLimits(1000))->toBeFalse();

    config(['payment_methods.payflex.max_order_total' => 300]);

    expect($payFlex->withinLimits(500))->toBeFalse()
        ->and($payFlex->withinLimits(200))->toBeTrue();

    // The configuration is cached.
    Http::assertSentCount(2);
});

it('does not hide PayFlex when its configuration cannot be loaded', function () {
    pfxFake([PFX_API.'/configuration' => Http::response([], 500)]);

    expect(app(PayFlex::class)->withinLimits(500))->toBeTrue();
});

it('builds the product page widget url only when PayFlex can be used', function () {
    pfxUseZar();

    pfxFake([PFX_API.'/configuration' => Http::response(['minimumAmount' => 50, 'maximumAmount' => 950])]);

    $payFlex = app(PayFlex::class);

    expect($payFlex->productWidgetUrl(400))
        ->toBe(PayFlex::WIDGET_URL.'?type=calculator&min=50&max=950&amount=400')
        ->and($payFlex->productWidgetUrl(2000))->toBeNull();

    config(['payment_methods.payflex.product_widget' => false]);

    expect($payFlex->productWidgetUrl(400))->toBeNull();
});

it('shows the PayFlex widget on product pages', function () {
    pfxUseZar();

    pfxFake([PFX_API.'/configuration' => Http::response(['minimumAmount' => 1, 'maximumAmount' => 100000])]);

    $product = (new ProductFaker)->getSimpleProductFactory()->create();

    get(route('shop.product_or_category.index', $product->url_key).'?currency=ZAR')
        ->assertOk()
        ->assertSee('ref="payflexWidget"', false)
        ->assertSee('payflex-widget.min.js?type=calculator', false);
});

it('shows no PayFlex widget when PayFlex is switched off', function () {
    pfxUseZar();

    config(['payment_methods.payflex.active' => false]);

    Http::fake();

    $product = (new ProductFaker)->getSimpleProductFactory()->create();

    get(route('shop.product_or_category.index', $product->url_key).'?currency=ZAR')
        ->assertOk()
        ->assertDontSee('ref="payflexWidget"', false);

    Http::assertNothingSent();
});

it('marks the order paid when a callback is confirmed by PayFlex', function () {
    $order = pfxOrder();

    pfxFakeStatus(pfxStatus($order, 'Approved'));

    postJson(pfxCallbackUrl(), pfxStatus($order, 'Approved'))->assertOk();

    expect($order->refresh()->status)->toBe(Order::STATUS_PROCESSING)
        ->and(Invoice::where('order_id', $order->id)->count())->toBe(1)
        ->and(OrderTransaction::where('order_id', $order->id)->value('transaction_id'))->toBe(PFX_ORDER_ID);

    // PayFlex retries callbacks; only one invoice.
    postJson(pfxCallbackUrl(), pfxStatus($order, 'Approved'))->assertOk();

    expect(Invoice::where('order_id', $order->id)->count())->toBe(1);
});

it('rejects callbacks without the secret', function () {
    $order = pfxOrder();

    Http::fake();

    postJson(route('payflex.callback', ['secret' => 'wrong']), pfxStatus($order, 'Approved'))->assertNotFound();

    expect($order->refresh()->status)->toBe(Order::STATUS_PENDING_PAYMENT);

    Http::assertNothingSent();
});

it('trusts the PayFlex order status over the callback payload', function () {
    $order = pfxOrder();

    pfxFakeStatus(pfxStatus($order, 'Created'));

    postJson(pfxCallbackUrl(), pfxStatus($order, 'Approved'))->assertOk();

    expect($order->refresh()->status)->toBe(Order::STATUS_PENDING_PAYMENT);
});

it('ignores an approved status whose amount does not match the order', function () {
    $order = pfxOrder();

    pfxFakeStatus(pfxStatus($order, 'Approved', 1.00));

    postJson(pfxCallbackUrl(), pfxStatus($order, 'Approved'))->assertOk();

    expect($order->refresh()->status)->toBe(Order::STATUS_PENDING_PAYMENT);
});

it('ignores callbacks for unknown PayFlex orders', function () {
    $order = pfxOrder();

    Http::fake();

    postJson(pfxCallbackUrl(), array_merge(pfxStatus($order, 'Approved'), ['orderId' => 'someone-else']))->assertOk();

    expect($order->refresh()->status)->toBe(Order::STATUS_PENDING_PAYMENT);

    Http::assertNothingSent();
});

it('cancels the order when PayFlex declined or the shopper abandoned it', function (string $status) {
    $order = pfxOrder();

    pfxFakeStatus(pfxStatus($order, $status));

    postJson(pfxCallbackUrl(), pfxStatus($order, $status))->assertOk();

    expect($order->refresh()->status)->toBe(Order::STATUS_CANCELED);
})->with(['Declined', 'Abandoned']);

it('asks PayFlex to retry when the status check fails', function () {
    $order = pfxOrder();

    pfxFake([PFX_API.'/order/'.PFX_ORDER_ID => Http::response([], 500)]);

    postJson(pfxCallbackUrl(), pfxStatus($order, 'Approved'))->assertStatus(503);
});

it('marks the order paid straight away when the shopper returns', function () {
    $order = pfxOrder();

    pfxFakeStatus(pfxStatus($order, 'Approved'));

    session([PayFlexController::SESSION_KEY => $order->id]);

    get(route('payflex.return').'?status=confirmed&orderId='.PFX_ORDER_ID)
        ->assertRedirect(route('shop.checkout.onepage.success'));

    expect($order->refresh()->status)->toBe(Order::STATUS_PROCESSING);
});

it('cancels the order and keeps the cart when the shopper cancels', function () {
    $order = pfxOrder();

    pfxFakeStatus(pfxStatus($order, 'Created'));

    session([PayFlexController::SESSION_KEY => $order->id]);

    get(route('payflex.cancel'))->assertRedirect(route('shop.checkout.cart.index'));

    expect($order->refresh()->status)->toBe(Order::STATUS_CANCELED);
});

it('does not cancel an order that PayFlex already approved', function () {
    $order = pfxOrder();

    pfxFakeStatus(pfxStatus($order, 'Approved'));

    session([PayFlexController::SESSION_KEY => $order->id]);

    get(route('payflex.cancel'))->assertRedirect(route('shop.checkout.cart.index'));

    expect($order->refresh()->status)->toBe(Order::STATUS_PROCESSING);
});

it('sends admin refunds to PayFlex', function () {
    $order = pfxOrder();

    pfxFakeStatus(pfxStatus($order, 'Approved'));
    postJson(pfxCallbackUrl(), pfxStatus($order, 'Approved'))->assertOk();

    Http::fake([PFX_API.'/order/'.PFX_ORDER_ID.'/refund' => Http::response(['id' => 'r-1', 'amount' => 300])]);

    $item = $order->refresh()->items->first();

    $refund = app(RefundRepository::class)->create([
        'order_id' => $order->id,
        'refund' => [
            'items' => [$item->id => 1],
            'shipping' => 0,
            'adjustment_refund' => 0,
            'adjustment_fee' => 0,
        ],
    ]);

    Http::assertSent(fn (HttpRequest $request) => $request->url() === PFX_API.'/order/'.PFX_ORDER_ID.'/refund'
        && $request['merchantRefundReference'] === 'refund-'.$refund->id
        && $request['amount'] === round((float) $refund->grand_total, 2)
        && ! empty($request['requestId']));
});

it('rolls back the refund when PayFlex rejects it', function () {
    $order = pfxOrder();

    pfxFakeStatus(pfxStatus($order, 'Approved'));
    postJson(pfxCallbackUrl(), pfxStatus($order, 'Approved'))->assertOk();

    Http::fake([PFX_API.'/order/'.PFX_ORDER_ID.'/refund' => Http::response(['message' => 'Refund not allowed'], 422)]);

    $item = $order->refresh()->items->first();

    expect(fn () => app(RefundRepository::class)->create([
        'order_id' => $order->id,
        'refund' => [
            'items' => [$item->id => 1],
            'shipping' => 0,
            'adjustment_refund' => 0,
            'adjustment_fee' => 0,
        ],
    ]))->toThrow(ValidationException::class);

    expect(Refund::where('order_id', $order->id)->exists())->toBeFalse();
});

it('picks up missed callbacks in the scheduled sync', function () {
    $abandoned = pfxOrder();
    $abandoned->forceFill(['created_at' => now()->subMinutes(70)])->save();

    $neverStarted = pfxOrder(null);
    $neverStarted->forceFill(['created_at' => now()->subHours(3)])->save();

    pfxFakeStatus(pfxStatus($abandoned, 'Abandoned'));

    artisan('payflex:sync')->assertSuccessful();

    expect($abandoned->refresh()->status)->toBe(Order::STATUS_CANCELED)
        ->and($neverStarted->refresh()->status)->toBe(Order::STATUS_CANCELED);
});

function pfxCart(): Cart
{
    $product = (new ProductFaker([
        'attributes' => [26 => 'guest_checkout'],
        'attribute_value' => ['guest_checkout' => ['boolean_value' => true]],
    ]))->getSimpleProductFactory()->create();

    $cart = Cart::factory()->create([
        'shipping_method' => 'free_free',
        'customer_email' => 'buyer@example.com',
        'customer_first_name' => 'Test',
        'customer_last_name' => 'Buyer',
    ]);

    CartItem::factory()->create([
        'cart_id' => $cart->id,
        'product_id' => $product->id,
        'sku' => $product->sku,
        'quantity' => 1,
        'name' => $product->name,
        'price' => $price = $product->price,
        'price_incl_tax' => $price,
        'base_price' => $price,
        'base_price_incl_tax' => $price,
        'total' => $price,
        'total_incl_tax' => $price,
        'base_total' => $price,
        'weight' => $product->weight ?? 0,
        'total_weight' => $product->weight ?? 0,
        'base_total_weight' => $product->weight ?? 0,
        'type' => $product->type,
        'additional' => ['product_id' => $product->id, 'quantity' => 1],
    ]);

    CartAddress::factory()->create(['cart_id' => $cart->id, 'address_type' => CartAddress::ADDRESS_TYPE_BILLING]);

    $shippingAddress = CartAddress::factory()->create(['cart_id' => $cart->id, 'address_type' => CartAddress::ADDRESS_TYPE_SHIPPING]);

    CartPayment::factory()->create(['cart_id' => $cart->id, 'method' => 'payflex', 'method_title' => 'PayFlex']);

    CartShippingRate::factory()->create([
        'carrier' => 'free',
        'carrier_title' => 'Free shipping',
        'method' => 'free_free',
        'method_title' => 'Free Shipping',
        'method_description' => 'Free Shipping',
        'cart_address_id' => $shippingAddress->id,
        'cart_id' => $cart->id,
    ]);

    cart()->setCart($cart);
    cart()->collectTotals();

    return $cart;
}

it('creates a PayFlex order and sends the shopper there', function () {
    $cart = pfxCart();

    $redirectUrl = 'https://checkout.uat.payflex.co.za/checkout?token=abc';

    pfxFake([PFX_API.'/order' => Http::response([
        'token' => 'abc',
        'expiryDateTime' => now()->addHour()->toIso8601String(),
        'redirectUrl' => $redirectUrl,
        'orderId' => 'pf-new',
    ])]);

    get(route('payflex.redirect'))->assertRedirect($redirectUrl);

    $order = Order::where('cart_id', $cart->id)->latest('id')->first();

    expect($order->status)->toBe(Order::STATUS_PENDING_PAYMENT)
        ->and($order->payment->additional['payflex_order_id'])->toBe('pf-new');

    Http::assertSent(fn (HttpRequest $request) => $request->url() === PFX_API.'/order'
        && $request->hasHeader('Authorization', 'Bearer tok-123')
        && $request['amount'] === round((float) $order->grand_total, 2)
        && $request['merchantReference'] === (string) $order->increment_id
        && $request['merchant']['redirectConfirmUrl'] === route('payflex.return')
        && $request['merchant']['redirectCancelUrl'] === route('payflex.cancel')
        && $request['merchant']['statusCallbackUrl'] === pfxCallbackUrl()
        && count($request['items']) === 1
        && array_key_exists('taxAmount', $request->data())
        && array_key_exists('shippingAmount', $request->data()));
});

it('cancels the order and returns to the cart when PayFlex is unavailable', function () {
    $cart = pfxCart();

    pfxFake([PFX_API.'/order' => Http::response(['message' => 'down'], 500)]);

    get(route('payflex.redirect'))->assertRedirect(route('shop.checkout.cart.index'));

    expect(Order::where('cart_id', $cart->id)->latest('id')->value('status'))->toBe(Order::STATUS_CANCELED);
});
