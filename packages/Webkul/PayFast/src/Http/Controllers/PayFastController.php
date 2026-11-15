<?php

namespace Webkul\PayFast\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Webkul\CartRule\Exceptions\CouponUsageLimitExceededException;
use Webkul\Checkout\Facades\Cart;
use Webkul\PayFast\Helpers\Itn;
use Webkul\PayFast\Payment\PayFast;
use Webkul\Payment\Helpers\RedirectCheckout;

class PayFastController extends Controller
{
    /**
     * Session key holding the order awaiting PayFast payment.
     */
    public const SESSION_KEY = 'payfast_order_id';

    public function __construct(
        protected RedirectCheckout $checkout,
        protected PayFast $payFast,
        protected Itn $itn
    ) {}

    /**
     * Create the order as "pending payment" and auto-post the shopper to PayFast.
     */
    public function redirect()
    {
        $cart = Cart::getCart();

        if (! $cart || $cart->payment?->method !== 'payfast') {
            return redirect()->route('shop.checkout.cart.index');
        }

        try {
            $order = $this->checkout->pendingOrder($cart, self::SESSION_KEY);
        } catch (CouponUsageLimitExceededException) {
            return $this->checkout->couponFailure();
        }

        return view('payfast::redirect', [
            'action' => $this->payFast->getProcessUrl(),
            'fields' => $this->payFast->getFormFields($order),
        ]);
    }

    /**
     * Shopper came back from PayFast after paying. The ITN confirms the payment separately.
     */
    public function return()
    {
        return $this->checkout->finishReturn(self::SESSION_KEY);
    }

    /**
     * Shopper cancelled on PayFast: cancel the pending order and keep the cart so they can retry.
     */
    public function cancel()
    {
        return $this->checkout->abandon(self::SESSION_KEY, trans('payfast::app.shop.payment-cancelled'));
    }

    /**
     * PayFast ITN endpoint. PayFast only needs an HTTP 200 back.
     */
    public function notify(Request $request)
    {
        $this->itn->process($request->request->all(), $request->ip());

        return response('', 200);
    }
}
