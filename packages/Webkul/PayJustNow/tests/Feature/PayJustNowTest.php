<?php

use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Webkul\Checkout\Models\Cart;
use Webkul\Checkout\Models\CartAddress;
use Webkul\Checkout\Models\CartItem;
use Webkul\Checkout\Models\CartPayment;
use Webkul\Checkout\Models\CartShippingRate;
use Webkul\Core\Models\CoreConfig;
use Webkul\Faker\Helpers\Product as ProductFaker;
use Webkul\PayJustNow\Helpers\Client;
use Webkul\PayJustNow\Http\Controllers\PayJustNowController;
use Webkul\PayJustNow\Payment\PayJustNow;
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

const PJN_CHECKOUT = 'https://sandbox-checkout.payjustnow.io/v2';

beforeEach(function () {
    Mail::fake();

    config([
        'payment_methods.payjustnow.active' => true,
        'payment_methods.payjustnow.sandbox' => true,
        'payment_methods.payjustnow.merchant_account_id' => '1',
        'payment_methods.payjustnow.api_key' => 'secret',
        'payment_methods.payjustnow.signing_key' => 'test-signing-key',
        'payment_methods.payjustnow.order_expiry_minutes' => 60,
    ]);
});

function pjnOrder(string $token = 'v2.1.test-token', float $grandTotal = 300.00): Order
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
        'method' => 'payjustnow',
        'additional' => ['checkout_token' => $token],
    ]);

    return $order->refresh();
}

function pjnStatus(Order $order, string $status, ?int $cents = null): array
{
    return [
        'checkoutToken' => $order->payment->additional['checkout_token'],
        'checkoutTotalCents' => $cents ?? (int) round($order->grand_total * 100),
        'checkoutPaymentStatus' => $status,
        'merchantOrderReference' => (string) $order->increment_id,
        'payjustnowOrderReference' => 987654,
        'expiresAt' => now()->addHour()->toIso8601String(),
    ];
}

function pjnFakeStatus(array $status): void
{
    Http::fake([PJN_CHECKOUT.'/getstatus' => Http::response($status)]);
}

it('signs the body without whitespace using HMAC-SHA256, base64 encoded', function () {
    $client = app(Client::class);

    $expected = base64_encode(hash_hmac('sha256', '{"a":"bc","n":1}', 'key', true));

    expect($client->sign("{\"a\": \"b c\",\n\t\"n\": 1}", 'key'))->toBe($expected)
        ->and($client->verify('{"a":"bc","n":1}', base64_encode(hash_hmac('sha256', '{"a":"bc","n":1}', 'test-signing-key', true))))->toBeTrue();
});

it('is not offered until the signing key is set', function () {
    config(['payment_methods.payjustnow.signing_key' => '']);

    expect(app(PayJustNow::class)->isAvailable())->toBeFalse();
});

it('marks the order paid when a callback is confirmed by getstatus', function () {
    $order = pjnOrder();

    pjnFakeStatus(pjnStatus($order, 'PAID'));

    postJson(route('payjustnow.callback'), pjnStatus($order, 'PAID'))->assertOk();

    expect($order->refresh()->status)->toBe(Order::STATUS_PROCESSING)
        ->and(Invoice::where('order_id', $order->id)->count())->toBe(1)
        ->and(OrderTransaction::where('order_id', $order->id)->value('transaction_id'))->toBe('v2.1.test-token');

    Http::assertSent(fn (HttpRequest $request) => $request->url() === PJN_CHECKOUT.'/getstatus'
        && $request->hasHeader('X-Merchant-Account-ID', '1')
        && $request->hasHeader('X-Signature', app(Client::class)->sign($request->body())));

    // PayJustNow retries callbacks; only one invoice.
    postJson(route('payjustnow.callback'), pjnStatus($order, 'PAID'))->assertOk();

    expect(Invoice::where('order_id', $order->id)->count())->toBe(1);
});

it('trusts getstatus over the callback payload', function () {
    $order = pjnOrder();

    pjnFakeStatus(pjnStatus($order, 'PENDING_ORDER'));

    postJson(route('payjustnow.callback'), pjnStatus($order, 'PAID'))->assertOk();

    expect($order->refresh()->status)->toBe(Order::STATUS_PENDING_PAYMENT);
});

it('ignores a paid status whose amount does not match the order', function () {
    $order = pjnOrder();

    pjnFakeStatus(pjnStatus($order, 'PAID', 100));

    postJson(route('payjustnow.callback'), pjnStatus($order, 'PAID'))->assertOk();

    expect($order->refresh()->status)->toBe(Order::STATUS_PENDING_PAYMENT);
});

it('ignores callbacks for unknown checkouts', function () {
    $order = pjnOrder();

    Http::fake();

    postJson(route('payjustnow.callback'), array_merge(pjnStatus($order, 'PAID'), ['checkoutToken' => 'other']))->assertOk();

    expect($order->refresh()->status)->toBe(Order::STATUS_PENDING_PAYMENT);

    Http::assertNothingSent();
});

it('cancels the order when the customer cancelled at PayJustNow', function () {
    $order = pjnOrder();

    pjnFakeStatus(pjnStatus($order, 'CANCELLED_BY_CONSUMER'));

    postJson(route('payjustnow.callback'), pjnStatus($order, 'CANCELLED_BY_CONSUMER'))->assertOk();

    expect($order->refresh()->status)->toBe(Order::STATUS_CANCELED);
});

it('asks PayJustNow to retry when the status check fails', function () {
    $order = pjnOrder();

    Http::fake([PJN_CHECKOUT.'/getstatus' => Http::response([], 500)]);

    postJson(route('payjustnow.callback'), pjnStatus($order, 'PAID'))->assertStatus(503);
});

it('marks the order paid straight away when the shopper returns', function () {
    $order = pjnOrder();

    pjnFakeStatus(pjnStatus($order, 'PAID'));

    session([PayJustNowController::SESSION_KEY => $order->id]);

    get(route('payjustnow.return'))->assertRedirect(route('shop.checkout.onepage.success'));

    expect($order->refresh()->status)->toBe(Order::STATUS_PROCESSING);
});

it('cancels at PayJustNow and locally when the shopper cancels', function () {
    $order = pjnOrder();

    Http::fake([PJN_CHECKOUT.'/cancel' => Http::response(pjnStatus($order, 'CANCELLED_BY_MERCHANT'))]);

    session([PayJustNowController::SESSION_KEY => $order->id]);

    get(route('payjustnow.cancel'))->assertRedirect(route('shop.checkout.cart.index'));

    expect($order->refresh()->status)->toBe(Order::STATUS_CANCELED);

    Http::assertSent(fn (HttpRequest $request) => $request->url() === PJN_CHECKOUT.'/cancel'
        && $request['checkoutToken'] === 'v2.1.test-token');
});

it('sends admin refunds to PayJustNow', function () {
    $order = pjnOrder();

    pjnFakeStatus(pjnStatus($order, 'PAID'));
    postJson(route('payjustnow.callback'), pjnStatus($order, 'PAID'))->assertOk();

    Http::fake([PJN_CHECKOUT.'/refund' => Http::response(['refundStatus' => 'SUCCESS', 'refundedAmountCents' => 30000])]);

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

    Http::assertSent(fn (HttpRequest $request) => $request->url() === PJN_CHECKOUT.'/refund'
        && $request['checkoutToken'] === 'v2.1.test-token'
        && $request['requestId'] === 'refund-'.$refund->id
        && $request['refundAmountCents'] === (int) round($refund->grand_total * 100));
});

it('rolls back the refund when PayJustNow rejects it', function () {
    $order = pjnOrder();

    pjnFakeStatus(pjnStatus($order, 'PAID'));
    postJson(route('payjustnow.callback'), pjnStatus($order, 'PAID'))->assertOk();

    Http::fake([PJN_CHECKOUT.'/refund' => Http::response(['refundStatus' => 'FAILED', 'refundStatusDescription' => 'Too late'])]);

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

it('installs the gateway and stores the signing key', function () {
    Http::fake(['https://install.sandbox-checkout.payjustnow.io/v2' => Http::response(['secretSigningKey' => 'new-signing-key'])]);

    artisan('payjustnow:install')->assertSuccessful();

    expect(CoreConfig::where('code', 'sales.payment_methods.payjustnow.signing_key')->value('value'))->toBe('new-signing-key');

    Http::assertSent(fn (HttpRequest $request) => $request['merchantAccountId'] === '1'
        && $request['merchantAccountApiKey'] === 'secret'
        && $request['checkoutStatusCallbackUrl'] === route('payjustnow.callback')
        && ! $request->hasHeader('X-Signature'));
});

function pjnCart(): Cart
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

    CartPayment::factory()->create(['cart_id' => $cart->id, 'method' => 'payjustnow', 'method_title' => 'PayJustNow']);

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

it('creates a checkout and sends the shopper to PayJustNow', function () {
    $cart = pjnCart();

    $paymentUrl = 'https://sandbox.payjustnow.com/api/v2/app/checkout/v2.1.new-token';

    Http::fake([PJN_CHECKOUT.'/create' => Http::response([
        'checkoutToken' => 'v2.1.new-token',
        'paymentUrl' => $paymentUrl,
        'checkoutPaymentStatus' => 'PENDING_ORDER',
    ])]);

    get(route('payjustnow.redirect'))->assertRedirect($paymentUrl);

    $order = Order::where('cart_id', $cart->id)->latest('id')->first();

    expect($order->status)->toBe(Order::STATUS_PENDING_PAYMENT)
        ->and($order->payment->additional['checkout_token'])->toBe('v2.1.new-token');

    $cents = (int) round($order->grand_total * 100);

    Http::assertSent(fn (HttpRequest $request) => $request->url() === PJN_CHECKOUT.'/create'
        && $request->hasHeader('X-Signature', app(Client::class)->sign($request->body()))
        && $request['requestId'] === 'order-'.$order->id
        && $request['checkoutTotalCents'] === $cents
        && $request['payjustnow']['orderAmountCents'] === $cents
        && $request['payjustnow']['merchantOrderReference'] === (string) $order->increment_id
        && $request['payjustnow']['confirmRedirectUrl'] === route('payjustnow.return')
        && $request['payjustnow']['cancelRedirectUrl'] === route('payjustnow.cancel'));
});

it('cancels the order and returns to the cart when PayJustNow is unavailable', function () {
    $cart = pjnCart();

    Http::fake([PJN_CHECKOUT.'/create' => Http::response(['message' => 'down'], 500)]);

    get(route('payjustnow.redirect'))->assertRedirect(route('shop.checkout.cart.index'));

    expect(Order::where('cart_id', $cart->id)->latest('id')->value('status'))->toBe(Order::STATUS_CANCELED);
});
