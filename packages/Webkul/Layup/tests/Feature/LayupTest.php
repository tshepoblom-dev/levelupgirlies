<?php

use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Webkul\Checkout\Models\Cart;
use Webkul\Checkout\Models\CartAddress;
use Webkul\Checkout\Models\CartItem;
use Webkul\Checkout\Models\CartPayment;
use Webkul\Checkout\Models\CartShippingRate;
use Webkul\Faker\Helpers\Product as ProductFaker;
use Webkul\Layup\Http\Controllers\LayupController;
use Webkul\Sales\Models\Invoice;
use Webkul\Sales\Models\Order;
use Webkul\Sales\Models\OrderAddress;
use Webkul\Sales\Models\OrderComment;
use Webkul\Sales\Models\OrderItem;
use Webkul\Sales\Models\OrderPayment;
use Webkul\Sales\Models\OrderTransaction;

use function Pest\Laravel\artisan;
use function Pest\Laravel\get;
use function Pest\Laravel\postJson;

const LAYUP_API = 'https://sandbox-api.layup.co.za/v1';
const LAYUP_SECRET = 'webhooksecret1234567890';

beforeEach(function () {
    Mail::fake();

    unset($GLOBALS['layup_fake_response']);

    config([
        'payment_methods.layup.active' => true,
        'payment_methods.layup.sandbox' => true,
        'payment_methods.layup.api_key' => 'layup-key',
        'payment_methods.layup.webhook_secret' => LAYUP_SECRET,
        'payment_methods.layup.deposit_type' => 'PERCENTAGE',
        'payment_methods.layup.deposit_percentage' => 20,
        'payment_methods.layup.min_months' => 1,
        'payment_methods.layup.max_months' => 3,
        'payment_methods.layup.expire_minutes' => 120,
    ]);
});

function layupOrder(string $layupId = 'lay-123', float $grandTotal = 900.00): Order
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
    ]);

    OrderAddress::factory()->create([
        'order_id' => $order->id,
        'address_type' => OrderAddress::ADDRESS_TYPE_BILLING,
    ]);

    OrderPayment::factory()->create([
        'order_id' => $order->id,
        'method' => 'layup',
        'additional' => ['layup_order_id' => $layupId],
    ]);

    return $order->refresh();
}

function layupState(Order $order, string $state, ?int $cents = null): array
{
    return [
        '_id' => $order->payment->additional['layup_order_id'],
        'state' => $state,
        'reference' => (string) $order->increment_id,
        'products' => [['amount' => $cents ?? (int) round($order->grand_total * 100), 'sku' => 'order-'.$order->id]],
    ];
}

/**
 * Fake GET /orders/{id}. Calling it again in the same test replaces the response
 * (Http::fake itself keeps the first stub for a URL).
 */
function layupFakeOrder(Order $order, string $state, ?int $cents = null): void
{
    $first = ! isset($GLOBALS['layup_fake_response']);

    $GLOBALS['layup_fake_response'] = layupState($order, $state, $cents);

    if ($first) {
        Http::fake([
            LAYUP_API.'/orders/*' => fn () => Http::response($GLOBALS['layup_fake_response']),
        ]);
    }
}

function layupWebhook(Order $order, string $type, string $secret = LAYUP_SECRET)
{
    return postJson(route('layup.webhook', $secret), [
        'type' => $type,
        'body' => [
            'orderId' => $order->payment->additional['layup_order_id'],
            'orderRef' => (string) $order->increment_id,
        ],
    ]);
}

function layupCart(): Cart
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

    CartPayment::factory()->create(['cart_id' => $cart->id, 'method' => 'layup', 'method_title' => 'Layup']);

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

it('creates a Layup order and sends the shopper to the Layup payment page', function () {
    $cart = layupCart();

    Http::fake([LAYUP_API.'/orders' => Http::response(['_id' => 'lay-new', 'state' => 'PARTIAL'])]);

    $response = get(route('layup.redirect'));

    $response->assertRedirect();
    expect($response->headers->get('Location'))->toStartWith('https://shopper-sandbox.layup.co.za/order/lay-new');

    $order = Order::where('cart_id', $cart->id)->latest('id')->first();

    expect($order->status)->toBe(Order::STATUS_PENDING_PAYMENT)
        ->and($order->payment->additional['layup_order_id'])->toBe('lay-new');

    Http::assertSent(fn (HttpRequest $request) => $request->url() === LAYUP_API.'/orders'
        && $request->hasHeader('apikey', 'layup-key')
        && $request['reference'] === (string) $order->increment_id
        && $request['products'][0]['amount'] === (int) round($order->grand_total * 100)
        && $request['depositType'] === 'PERCENTAGE'
        && (float) $request['depositPerc'] === 20.0
        && $request['endDateMax'] === now()->addMonths(3)->toDateString()
        && $request['expire'] === 120);

    // Reloading the redirect page reuses the same Layup order.
    get(route('layup.redirect'))->assertRedirect();

    Http::assertSentCount(1);
    expect(Order::where('cart_id', $cart->id)->count())->toBe(1);
});

it('cancels the order and returns to the cart when Layup is unavailable', function () {
    $cart = layupCart();

    Http::fake([LAYUP_API.'/orders' => Http::response(['message' => 'down'], 500)]);

    get(route('layup.redirect'))->assertRedirect(route('shop.checkout.cart.index'));

    expect(Order::where('cart_id', $cart->id)->latest('id')->value('status'))->toBe(Order::STATUS_CANCELED);
});

it('rejects webhooks with the wrong secret', function () {
    $order = layupOrder();

    Http::fake();

    layupWebhook($order, 'ORDERCOMPLETED', 'wrong-secret')->assertNotFound();

    Http::assertNothingSent();
    expect($order->refresh()->status)->toBe(Order::STATUS_PENDING_PAYMENT);
});

it('keeps the order pending and notes the deposit once when the lay-by is placed', function () {
    $order = layupOrder();

    layupFakeOrder($order, 'PLACED');

    layupWebhook($order, 'ORDERPLACED')->assertOk();
    layupWebhook($order, 'ORDERPLACED')->assertOk();

    expect($order->refresh()->status)->toBe(Order::STATUS_PENDING)
        ->and(OrderComment::where('order_id', $order->id)->count())->toBe(1)
        ->and(Invoice::where('order_id', $order->id)->exists())->toBeFalse();

    Http::assertSent(fn (HttpRequest $request) => $request->hasHeader('apikey', 'layup-key'));
});

it('invoices the order and moves it to processing once fully paid', function () {
    $order = layupOrder();

    layupFakeOrder($order, 'PLACED');
    layupWebhook($order, 'ORDERPLACED')->assertOk();

    layupFakeOrder($order, 'COMPLETED');
    layupWebhook($order, 'ORDERCOMPLETED')->assertOk();
    layupWebhook($order, 'ORDERCOMPLETED')->assertOk();

    expect($order->refresh()->status)->toBe(Order::STATUS_PROCESSING)
        ->and(Invoice::where('order_id', $order->id)->count())->toBe(1)
        ->and(OrderTransaction::where('order_id', $order->id)->value('transaction_id'))->toBe('lay-123');
});

it('trusts the Layup API over the webhook type', function () {
    $order = layupOrder();

    layupFakeOrder($order, 'PARTIAL');

    layupWebhook($order, 'ORDERCOMPLETED')->assertOk();

    expect($order->refresh()->status)->toBe(Order::STATUS_PENDING_PAYMENT);
});

it('does not mark the order paid when the Layup total differs', function () {
    $order = layupOrder();

    layupFakeOrder($order, 'COMPLETED', 100);

    layupWebhook($order, 'ORDERCOMPLETED')->assertOk();

    expect($order->refresh()->status)->toBe(Order::STATUS_PENDING_PAYMENT);
});

it('cancels the order when the lay-by expires or is cancelled', function (string $state) {
    $order = layupOrder();

    layupFakeOrder($order, $state);

    layupWebhook($order, 'ORDER'.$state)->assertOk();

    expect($order->refresh()->status)->toBe(Order::STATUS_CANCELED);
})->with(['EXPIRED', 'CANCELLED']);

it('cancels an order whose deposit was already paid when the lay-by is cancelled', function () {
    $order = layupOrder();

    layupFakeOrder($order, 'PLACED');
    layupWebhook($order, 'ORDERPLACED')->assertOk();

    layupFakeOrder($order, 'CANCELLED');
    layupWebhook($order, 'ORDERCANCELLED')->assertOk();

    expect($order->refresh()->status)->toBe(Order::STATUS_CANCELED);
});

it('asks Layup to retry when the API check fails', function () {
    $order = layupOrder();

    Http::fake([LAYUP_API.'/orders/lay-123' => Http::response([], 500)]);

    layupWebhook($order, 'ORDERCOMPLETED')->assertStatus(503);
});

it('updates the order when the shopper returns', function () {
    $order = layupOrder();

    layupFakeOrder($order, 'PLACED');

    session([LayupController::SESSION_KEY => $order->id]);

    get(route('layup.return'))->assertRedirect(route('shop.checkout.onepage.success'));

    expect($order->refresh()->status)->toBe(Order::STATUS_PENDING);
});

it('syncs open lay-bys on schedule', function () {
    $order = layupOrder();

    layupFakeOrder($order, 'COMPLETED');

    artisan('layup:sync')->assertSuccessful();

    expect($order->refresh()->status)->toBe(Order::STATUS_PROCESSING);
});
