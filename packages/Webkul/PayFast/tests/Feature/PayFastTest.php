<?php

use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Webkul\Checkout\Models\Cart;
use Webkul\Checkout\Models\CartAddress;
use Webkul\Checkout\Models\CartItem;
use Webkul\Checkout\Models\CartPayment;
use Webkul\Checkout\Models\CartShippingRate;
use Webkul\Faker\Helpers\Product as ProductFaker;
use Webkul\PayFast\Http\Controllers\PayFastController;
use Webkul\PayFast\Payment\PayFast;
use Webkul\Sales\Models\Invoice;
use Webkul\Sales\Models\Order;
use Webkul\Sales\Models\OrderAddress;
use Webkul\Sales\Models\OrderItem;
use Webkul\Sales\Models\OrderPayment;
use Webkul\Sales\Models\OrderTransaction;

use function Pest\Laravel\get;
use function Pest\Laravel\post;

const PF_MERCHANT_ID = '10000100';
const PF_MERCHANT_KEY = '46f0cd694581a';
const PF_PASSPHRASE = 'jt7NOE43FZPn';

beforeEach(function () {
    Mail::fake();

    config([
        'payment_methods.payfast.active' => true,
        'payment_methods.payfast.sandbox' => true,
        'payment_methods.payfast.validate_ip' => false,
        'payment_methods.payfast.merchant_id' => PF_MERCHANT_ID,
        'payment_methods.payfast.merchant_key' => PF_MERCHANT_KEY,
        'payment_methods.payfast.passphrase' => PF_PASSPHRASE,
    ]);

    Http::fake([
        'sandbox.payfast.co.za/eng/query/validate' => Http::response('VALID'),
    ]);
});

function payfastPendingOrder(float $grandTotal = 150.00): Order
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
        'method' => 'payfast',
    ]);

    return $order->refresh();
}

function payfastItn(Order $order, array $overrides = []): array
{
    $data = array_merge([
        'm_payment_id' => (string) $order->id,
        'pf_payment_id' => (string) random_int(1000000, 9999999),
        'payment_status' => 'COMPLETE',
        'item_name' => 'Order #'.$order->increment_id,
        'item_description' => '',
        'amount_gross' => number_format($order->grand_total, 2, '.', ''),
        'amount_fee' => '-3.45',
        'amount_net' => number_format($order->grand_total - 3.45, 2, '.', ''),
        'custom_str1' => '',
        'name_first' => 'Test',
        'name_last' => 'Buyer',
        'email_address' => 'buyer@example.com',
        'merchant_id' => PF_MERCHANT_ID,
    ], $overrides);

    $data['signature'] = app(PayFast::class)->generateSignature($data, PF_PASSPHRASE, false);

    return $data;
}

it('builds the PayFast signature from url-encoded fields plus passphrase', function () {
    $payFast = app(PayFast::class);

    $data = [
        'merchant_id' => '10000100',
        'merchant_key' => '46f0cd694581a',
        'name_first' => 'Jane Doe',
        'email_address' => 'jane+test@example.com',
        'empty' => '',
        'amount' => '100.00',
        'item_name' => 'Order #1',
    ];

    $expected = md5(
        'merchant_id=10000100&merchant_key=46f0cd694581a&name_first=Jane+Doe'
        .'&email_address=jane%2Btest%40example.com&amount=100.00&item_name=Order+%231'
        .'&passphrase=jt7NOE43FZPn'
    );

    expect($payFast->generateSignature($data, 'jt7NOE43FZPn'))->toBe($expected);
});

it('is only offered when the shopper pays in ZAR', function () {
    $payFast = app(PayFast::class);

    $isZar = core()->getCurrentCurrencyCode() === 'ZAR';

    expect($payFast->isAvailable())->toBe($isZar);
});

it('marks the order paid and records the transaction on a valid ITN', function () {
    $order = payfastPendingOrder();

    $itn = payfastItn($order);

    post(route('payfast.notify'), $itn)->assertOk();

    expect($order->refresh()->status)->toBe(Order::STATUS_PROCESSING)
        ->and(Invoice::where('order_id', $order->id)->count())->toBe(1)
        ->and(OrderTransaction::where('order_id', $order->id)->value('transaction_id'))->toBe($itn['pf_payment_id']);

    // PayFast may resend the same ITN.
    post(route('payfast.notify'), $itn)->assertOk();

    expect(Invoice::where('order_id', $order->id)->count())->toBe(1);
});

it('ignores an ITN with a bad signature', function () {
    $order = payfastPendingOrder();

    $itn = payfastItn($order);
    $itn['signature'] = md5('tampered');

    post(route('payfast.notify'), $itn)->assertOk();

    expect($order->refresh()->status)->toBe(Order::STATUS_PENDING_PAYMENT)
        ->and(Invoice::where('order_id', $order->id)->exists())->toBeFalse();
});

it('ignores an ITN whose amount does not match the order', function () {
    $order = payfastPendingOrder(150.00);

    post(route('payfast.notify'), payfastItn($order, ['amount_gross' => '1.00']))->assertOk();

    expect($order->refresh()->status)->toBe(Order::STATUS_PENDING_PAYMENT);
});

it('ignores an ITN that PayFast does not confirm', function () {
    Http::swap(new Factory);
    Http::fake(['sandbox.payfast.co.za/eng/query/validate' => Http::response('INVALID')]);

    $order = payfastPendingOrder();

    post(route('payfast.notify'), payfastItn($order))->assertOk();

    expect($order->refresh()->status)->toBe(Order::STATUS_PENDING_PAYMENT);
});

it('cancels the order on a cancelled ITN', function () {
    $order = payfastPendingOrder();

    post(route('payfast.notify'), payfastItn($order, ['payment_status' => 'CANCELLED']))->assertOk();

    expect($order->refresh()->status)->toBe(Order::STATUS_CANCELED);
});

it('cancels the pending order when the shopper cancels on PayFast', function () {
    $order = payfastPendingOrder();

    session([PayFastController::SESSION_KEY => $order->id]);

    get(route('payfast.cancel'))->assertRedirect(route('shop.checkout.cart.index'));

    expect($order->refresh()->status)->toBe(Order::STATUS_CANCELED);
});

it('creates a pending payment order and posts the shopper to PayFast', function () {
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

    CartAddress::factory()->create([
        'cart_id' => $cart->id,
        'address_type' => CartAddress::ADDRESS_TYPE_BILLING,
    ]);

    $shippingAddress = CartAddress::factory()->create([
        'cart_id' => $cart->id,
        'address_type' => CartAddress::ADDRESS_TYPE_SHIPPING,
    ]);

    CartPayment::factory()->create([
        'cart_id' => $cart->id,
        'method' => 'payfast',
        'method_title' => 'PayFast',
    ]);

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

    $response = get(route('payfast.redirect'))
        ->assertOk()
        ->assertSee('https://sandbox.payfast.co.za/eng/process', false)
        ->assertSee('name="merchant_id" value="'.PF_MERCHANT_ID.'"', false)
        ->assertSee('name="signature"', false);

    $order = Order::where('cart_id', $cart->id)->latest('id')->first();

    expect($order)->not->toBeNull()
        ->and($order->status)->toBe(Order::STATUS_PENDING_PAYMENT);

    $response->assertSee('name="m_payment_id" value="'.$order->id.'"', false);

    // Reloading the redirect page reuses the same order.
    get(route('payfast.redirect'))->assertOk();

    expect(Order::where('cart_id', $cart->id)->count())->toBe(1);
});
