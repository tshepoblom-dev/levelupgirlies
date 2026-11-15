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
use Webkul\Core\Models\CoreConfig;
use Webkul\Faker\Helpers\Product as ProductFaker;
use Webkul\Sales\Models\Invoice;
use Webkul\Sales\Models\Order;
use Webkul\Sales\Models\OrderAddress;
use Webkul\Sales\Models\OrderComment;
use Webkul\Sales\Models\OrderItem;
use Webkul\Sales\Models\OrderPayment;
use Webkul\Sales\Models\OrderTransaction;
use Webkul\Sales\Models\Refund;
use Webkul\Sales\Repositories\RefundRepository;
use Webkul\Stitch\Helpers\Client;
use Webkul\Stitch\Helpers\StatusSync;
use Webkul\Stitch\Helpers\WebhookSignature;
use Webkul\Stitch\Http\Controllers\StitchController;

use function Pest\Laravel\artisan;
use function Pest\Laravel\get;

const STITCH_REST = 'https://api.stitch.money/v2';
const STITCH_GRAPHQL = 'https://api.stitch.money/graphql';
const STITCH_TOKEN = 'https://secure.stitch.money/connect/token';
const STITCH_WHSEC = 'whsec_MfKQ9r8GKYqrTwjUPD8ILPZIo2LaLaSw';

beforeEach(function () {
    Mail::fake();
    Cache::flush();

    unset($GLOBALS['stitch_fake_status']);

    config([
        'payment_methods.stitch.active' => true,
        'payment_methods.stitch.client_id' => 'test-client',
        'payment_methods.stitch.client_secret' => 'test-secret',
        'payment_methods.stitch.webhook_secret' => STITCH_WHSEC,
        'payment_methods.stitch.statement_reference' => 'LevelUp Girlies!',
        'payment_methods.stitch.beneficiary_name' => 'Level Up Girlies',
        'payment_methods.stitch.beneficiary_bank' => 'fnb',
        'payment_methods.stitch.beneficiary_account_number' => '62 000 111 222',
        'payment_methods.stitch.expiry_minutes' => 60,
    ]);
});

function stitchOrder(string $requestId = 'cGF5cmVxL3Rlc3Q=', float $grandTotal = 450.50): Order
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
        'method' => 'stitch',
        'additional' => ['stitch_payment_request_id' => $requestId],
    ]);

    return $order->refresh();
}

function stitchStatus(Order $order, string $status, ?float $amount = null): array
{
    return [
        'id' => $order->payment->additional['stitch_payment_request_id'],
        'amount' => ['currency' => 'ZAR', 'quantity' => $amount ?? (float) $order->grand_total],
        'externalReference' => 'order-'.$order->id,
        'status' => $status,
    ];
}

/**
 * Fake the token endpoint and GET /payment-requests/{id}. Calling again replaces the status.
 */
function stitchFake(Order $order, string $status, ?float $amount = null, array $extra = []): void
{
    $first = ! isset($GLOBALS['stitch_fake_status']);

    $GLOBALS['stitch_fake_status'] = stitchStatus($order, $status, $amount);

    if ($first) {
        Http::fake(array_merge([
            STITCH_TOKEN => Http::response(['access_token' => 'tok-123', 'expires_in' => 3600, 'token_type' => 'Bearer']),
            STITCH_REST.'/payment-requests/*/cancel' => Http::response(['id' => 'x']),
            STITCH_REST.'/payment-requests/*' => fn () => Http::response($GLOBALS['stitch_fake_status']),
        ], $extra));
    }
}

function stitchWebhook(array $payload, string $secret = STITCH_WHSEC, ?int $timestamp = null)
{
    $body = json_encode($payload);
    $timestamp = (string) ($timestamp ?? time());
    $id = 'msg_'.uniqid();

    return test()->call('POST', route('stitch.webhook'), [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_SVIX_ID' => $id,
        'HTTP_SVIX_TIMESTAMP' => $timestamp,
        'HTTP_SVIX_SIGNATURE' => 'v1,'.WebhookSignature::sign($id, $timestamp, $body, $secret),
    ], $body);
}

function stitchPaymentEvent(Order $order, string $state = 'PaymentInitiationRequestCompleted'): array
{
    return ['data' => ['client' => ['paymentInitiationRequests' => ['node' => [
        'id' => $order->payment->additional['stitch_payment_request_id'],
        'externalReference' => 'order-'.$order->id,
        'state' => ['__typename' => $state],
    ]]]]];
}

function stitchCart(): Cart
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

    CartPayment::factory()->create(['cart_id' => $cart->id, 'method' => 'stitch', 'method_title' => 'Stitch']);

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

it('fetches a client token with the documented fields and caches it', function () {
    $order = stitchOrder();

    stitchFake($order, 'pending');

    $client = app(Client::class);
    $client->getPaymentRequest('a');
    $client->getPaymentRequest('b');

    Http::assertSentCount(3);

    Http::assertSent(fn (HttpRequest $request) => $request->url() === STITCH_TOKEN
        && $request['grant_type'] === 'client_credentials'
        && $request['client_id'] === 'test-client'
        && $request['client_secret'] === 'test-secret'
        && $request['scope'] === 'client_paymentrequest'
        && $request['audience'] === STITCH_TOKEN);

    Http::assertSent(fn (HttpRequest $request) => str_starts_with($request->url(), STITCH_REST)
        && $request->hasHeader('Authorization', 'Bearer tok-123'));
});

it('verifies Svix webhook signatures', function () {
    $body = '{"data":{}}';
    $now = 1_700_000_000;
    $signature = 'v1,'.WebhookSignature::sign('msg_1', (string) $now, $body, STITCH_WHSEC);

    expect(WebhookSignature::verify($body, 'msg_1', (string) $now, 'v1,old '.$signature, STITCH_WHSEC, $now))->toBeTrue()
        ->and(WebhookSignature::verify($body.' ', 'msg_1', (string) $now, $signature, STITCH_WHSEC, $now))->toBeFalse()
        ->and(WebhookSignature::verify($body, 'msg_1', (string) $now, $signature, STITCH_WHSEC, $now + 600))->toBeFalse()
        ->and(WebhookSignature::verify($body, 'msg_1', (string) $now, $signature, 'whsec_'.base64_encode('other'), $now))->toBeFalse();
});

it('creates a payment request and sends the shopper to Stitch', function () {
    $cart = stitchCart();

    $hostedUrl = 'https://secure.stitch.money/connect/payment-request/abc-123';

    Http::fake([
        STITCH_TOKEN => Http::response(['access_token' => 'tok-123', 'expires_in' => 3600]),
        STITCH_REST.'/payment-requests' => Http::response([
            'id' => 'cGF5cmVxL2FiYw==',
            'status' => 'pending',
            'interaction' => ['type' => 'redirect', 'url' => $hostedUrl],
        ], 201),
    ]);

    $response = get(route('stitch.redirect'));

    $location = $response->headers->get('Location');

    expect($location)->toStartWith($hostedUrl.'?')
        ->and($location)->toContain('redirect_uri='.urlencode(route('stitch.return')))
        ->and($location)->toContain('failure_redirect_uri='.urlencode(route('stitch.cancel')));

    $order = Order::where('cart_id', $cart->id)->latest('id')->first();

    expect($order->status)->toBe(Order::STATUS_PENDING_PAYMENT)
        ->and($order->payment->additional['stitch_payment_request_id'])->toBe('cGF5cmVxL2FiYw==');

    Http::assertSent(function (HttpRequest $request) use ($order) {
        if ($request->url() !== STITCH_REST.'/payment-requests') {
            return false;
        }

        $eft = $request['paymentMethods']['eft'];

        return $request['amount'] === ['currency' => 'ZAR', 'quantity' => round((float) $order->grand_total, 2)]
            && $request['externalReference'] === 'order-'.$order->id
            && strlen($eft['payerReference']) <= 12
            && $eft['payerReference'] === 'LevelUp Girl'
            && $eft['beneficiaryReference'] === 'Order '.$order->increment_id
            && $eft['beneficiary'] === ['name' => 'Level Up Girlies', 'bank' => 'fnb', 'accountNumber' => '62000111222']
            && $request['paymentMethods']['card'] === ['enabled' => false]
            && is_string($request['metadata']['billingAddress'])
            && ! isset($request['merchantId']);
    });

    // Reloading the redirect page reuses the payment request.
    get(route('stitch.redirect'))->assertRedirect();

    Http::assertSentCount(2);
});

it('cancels the order and returns to the cart when Stitch is unavailable', function () {
    $cart = stitchCart();

    Http::fake([
        STITCH_TOKEN => Http::response(['access_token' => 'tok-123', 'expires_in' => 3600]),
        STITCH_REST.'/payment-requests' => Http::response(['title' => 'Bad Request', 'detail' => 'Invalid beneficiary reference'], 400),
    ]);

    get(route('stitch.redirect'))->assertRedirect(route('shop.checkout.cart.index'));

    expect(Order::where('cart_id', $cart->id)->latest('id')->value('status'))->toBe(Order::STATUS_CANCELED);
});

it('rejects webhooks with an invalid signature', function () {
    $order = stitchOrder();

    stitchFake($order, 'completed');

    stitchWebhook(stitchPaymentEvent($order), 'whsec_'.base64_encode('wrong'))->assertUnauthorized();

    expect($order->refresh()->status)->toBe(Order::STATUS_PENDING_PAYMENT);
});

it('marks the order paid on a signed webhook confirmed by the API', function () {
    $order = stitchOrder();

    stitchFake($order, 'completed');

    stitchWebhook(stitchPaymentEvent($order))->assertOk();
    stitchWebhook(stitchPaymentEvent($order))->assertOk();

    expect($order->refresh()->status)->toBe(Order::STATUS_PROCESSING)
        ->and(Invoice::where('order_id', $order->id)->count())->toBe(1)
        ->and(OrderTransaction::where('order_id', $order->id)->value('transaction_id'))->toBe('cGF5cmVxL3Rlc3Q=');
});

it('trusts the API over the webhook payload', function () {
    $order = stitchOrder();

    stitchFake($order, 'pending');

    stitchWebhook(stitchPaymentEvent($order))->assertOk();

    expect($order->refresh()->status)->toBe(Order::STATUS_PENDING_PAYMENT);
});

it('ignores a completed payment whose amount differs', function () {
    $order = stitchOrder();

    stitchFake($order, 'completed', 1.00);

    stitchWebhook(stitchPaymentEvent($order))->assertOk();

    expect($order->refresh()->status)->toBe(Order::STATUS_PENDING_PAYMENT);
});

it('cancels the order when the payment request expires', function () {
    $order = stitchOrder();

    stitchFake($order, 'expired');

    stitchWebhook(stitchPaymentEvent($order, 'PaymentInitiationRequestExpired'))->assertOk();

    expect($order->refresh()->status)->toBe(Order::STATUS_CANCELED);
});

it('asks Svix to retry when the status check fails', function () {
    $order = stitchOrder();

    Http::fake([
        STITCH_TOKEN => Http::response(['access_token' => 'tok-123', 'expires_in' => 3600]),
        STITCH_REST.'/*' => Http::response([], 500),
    ]);

    stitchWebhook(stitchPaymentEvent($order))->assertStatus(503);
});

it('checks the real status when the shopper returns, ignoring the query string', function () {
    $order = stitchOrder();

    stitchFake($order, 'pending');

    session([StitchController::SESSION_KEY => $order->id]);

    get(route('stitch.return', ['status' => 'complete']))->assertRedirect(route('shop.checkout.onepage.success'));

    expect($order->refresh()->status)->toBe(Order::STATUS_PENDING_PAYMENT);

    stitchFake($order, 'completed');

    app(StatusSync::class)->syncOrder($order);

    expect($order->refresh()->status)->toBe(Order::STATUS_PROCESSING);
});

it('cancels at Stitch and locally when the shopper gives up', function () {
    $order = stitchOrder();

    stitchFake($order, 'pending');

    session([StitchController::SESSION_KEY => $order->id]);

    get(route('stitch.cancel'))->assertRedirect(route('shop.checkout.cart.index'));

    expect($order->refresh()->status)->toBe(Order::STATUS_CANCELED);

    Http::assertSent(fn (HttpRequest $request) => $request->url() === STITCH_REST.'/payment-requests/'.rawurlencode('cGF5cmVxL3Rlc3Q=').'/cancel');
});

it('does not cancel a payment that actually completed', function () {
    $order = stitchOrder();

    stitchFake($order, 'completed');

    session([StitchController::SESSION_KEY => $order->id]);

    get(route('stitch.cancel'))->assertRedirect(route('shop.checkout.onepage.success'));

    expect($order->refresh()->status)->toBe(Order::STATUS_PROCESSING);
});

function stitchRefundData(Order $order): array
{
    return [
        'order_id' => $order->id,
        'refund' => [
            'items' => [$order->items->first()->id => 1],
            'shipping' => 0,
            'adjustment_refund' => 0,
            'adjustment_fee' => 0,
        ],
    ];
}

it('sends admin refunds to Stitch', function () {
    $order = stitchOrder();

    stitchFake($order, 'completed', null, [
        STITCH_GRAPHQL => Http::response(['data' => ['clientRefundInitiate' => ['refund' => ['id' => 'cmVmdW5kLzE=']]]]),
    ]);

    stitchWebhook(stitchPaymentEvent($order))->assertOk();

    $refund = app(RefundRepository::class)->create(stitchRefundData($order->refresh()));

    Http::assertSent(function (HttpRequest $request) use ($refund) {
        if ($request->url() !== STITCH_GRAPHQL || ! str_contains($request['query'], 'clientRefundInitiate')) {
            return false;
        }

        $variables = json_decode($request->body(), true)['variables'];

        return $variables['paymentRequestId'] === 'cGF5cmVxL3Rlc3Q='
            && $variables['nonce'] === 'refund-'.$refund->id
            && $variables['externalReference'] === 'refund-'.$refund->id
            && $variables['amount'] === ['currency' => 'ZAR', 'quantity' => round((float) $refund->grand_total, 2)]
            && $variables['clearingType'] === 'DEFAULT'
            && $variables['reason'] === 'requested_by_user';
    });

    Http::assertSent(fn (HttpRequest $request) => $request->url() === STITCH_TOKEN && $request['scope'] === 'client_refund');
});

it('rolls back the refund when Stitch rejects it', function () {
    $order = stitchOrder();

    stitchFake($order, 'completed', null, [
        STITCH_GRAPHQL => Http::response(['errors' => [['message' => 'No float account', 'extensions' => ['code' => 'INTERNAL_SERVER_ERROR']]]]),
    ]);

    stitchWebhook(stitchPaymentEvent($order))->assertOk();

    expect(fn () => app(RefundRepository::class)->create(stitchRefundData($order->refresh())))
        ->toThrow(ValidationException::class);

    expect(Refund::where('order_id', $order->id)->exists())->toBeFalse();
});

it('notes a failed Stitch refund on the order once', function () {
    $order = stitchOrder();

    stitchFake($order, 'completed', null, [
        STITCH_GRAPHQL => Http::response(['data' => ['clientRefundInitiate' => ['refund' => ['id' => 'cmVmdW5kLzE=']]]]),
    ]);

    stitchWebhook(stitchPaymentEvent($order))->assertOk();

    $refund = app(RefundRepository::class)->create(stitchRefundData($order->refresh()));

    $event = ['data' => ['client' => ['refunds' => ['node' => [
        'id' => 'cmVmdW5kLzE=',
        'externalReference' => 'refund-'.$refund->id,
        'status' => ['__typename' => 'RefundError', 'reason' => 'invalid_account'],
    ]]]]];

    stitchWebhook($event)->assertOk();
    stitchWebhook($event)->assertOk();

    $comments = OrderComment::where('order_id', $order->id)->pluck('comment');

    expect($comments)->toHaveCount(1)
        ->and($comments->first())->toContain('FAILED')
        ->and($comments->first())->toContain('invalid_account');
});

it('syncs pending payments on schedule', function () {
    $order = stitchOrder();
    $order->forceFill(['created_at' => now()->subMinutes(30)])->save();

    stitchFake($order, 'completed');

    artisan('stitch:sync')->assertSuccessful();

    expect($order->refresh()->status)->toBe(Order::STATUS_PROCESSING);
});

it('registers the webhook and saves the signing secret', function () {
    Http::fake([
        STITCH_TOKEN => Http::response(['access_token' => 'tok-wh', 'expires_in' => 3600]),
        STITCH_GRAPHQL => Http::response(['data' => ['clientWebhookAdd' => [
            'url' => route('stitch.webhook'),
            'filterTypes' => ['payment', 'refund'],
            'secret' => 'whsec_newsecret',
        ]]]),
    ]);

    artisan('stitch:register-webhook')->assertSuccessful();

    expect(CoreConfig::where('code', 'sales.payment_methods.stitch.webhook_secret')->value('value'))->toBe('whsec_newsecret');

    Http::assertSent(fn (HttpRequest $request) => $request->url() === STITCH_TOKEN && $request['scope'] === 'client_webhook_manage');
    Http::assertSent(fn (HttpRequest $request) => $request->url() === STITCH_GRAPHQL
        && str_contains($request['query'], 'clientWebhookAdd')
        && str_contains($request['query'], json_encode(route('stitch.webhook'), JSON_UNESCAPED_SLASHES)));
});
