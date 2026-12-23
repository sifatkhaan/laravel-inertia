<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\Payment;
use App\Services\GatewayUnavailable;
use App\Services\OnlinePayments;
use App\Services\SslCommerz;
use Illuminate\Http\Request;

/**
 * Where SSLCommerz sends the customer back, and where its server sends its message (step 6.2).
 *
 * These come from another site, so they have no login, session or form token: the routes are outside the "web" group
 * (a session here would also replace the customer's own and sign them out). So nothing in the request is trusted. It
 * only names one of our payments, by a number nobody can guess, and we then ask SSLCommerz ourselves.
 */
class SslCommerzController extends Controller
{
    public function __construct(private OnlinePayments $payments) {}

    public function back(Request $request, string $result)
    {
        $payment = $this->payment($request);
        if (!$payment) {
            return redirect()->route('orders.index', [], 303);
        }
        try {
            if ($this->payments->settle($payment) === SslCommerz::NONE && $result !== 'success') {
                $this->payments->gaveUp($payment, $result === 'fail');
            }
        } catch (GatewayUnavailable) {
            // The order page says we are checking; the timer asks again.
        }

        return redirect()->route('orders.show', $payment->payable->number, 303);
    }

    public function message(Request $request)
    {
        $payment = $this->payment($request);
        if ($payment) {
            try {
                $this->payments->settle($payment);
            } catch (GatewayUnavailable) {
                return response('Try again', 503)->header('Content-Type', 'text/plain');
            }
        }

        // The same answer whether we know the number or not.
        return response('OK')->header('Content-Type', 'text/plain');
    }

    private function payment(Request $request): ?Payment
    {
        $id = $request->input('tran_id');
        if (!is_string($id) || !preg_match('/^BB[0-9A-F]{24}$/', $id)) {
            return null;
        }
        $payment = Payment::where('gateway', OnlinePayments::METHOD)->where('transaction_id', $id)->first();

        return $payment?->payable instanceof Order ? $payment : null;
    }
}
