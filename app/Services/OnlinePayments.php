<?php

namespace App\Services;

use App\Enums\OrderPaymentStatus;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\Permission;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use App\Notifications\OnlinePaymentForStaff;
use App\Notifications\OrderUpdate;
use App\Support\Bangladesh;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * Paying for an order online (step 6.2). The order is placed first and its pieces are kept for a short time; the
 * customer pays on SSLCommerz's own page, so no card number or PIN ever touches this site.
 *
 * settle() is the only way an online payment becomes "paid". It asks SSLCommerz, compares the amount with ours, and
 * works the same whether it was the customer's return, their server's message or our own timer that called it, in any
 * order and any number of times. Money that arrives when it shouldn't (order already cancelled, paid twice, wrong
 * amount, flagged as risky) is never lost or quietly accepted: it goes to the team.
 */
class OnlinePayments
{
    public const METHOD = 'sslcommerz';

    /** How long unpaid pieces are kept for the customer. */
    public const HOLD_MINUTES = 45;

    /** Unpaid online orders one customer may have at a time, so nobody can empty the shop without paying. */
    public const MAX_OPEN = 2;

    /** A payment page opened this recently is used again instead of opening a second one. */
    private const REUSE_MINUTES = 10;

    /** Why a payment waits for the team. */
    public const RISK = 'risk';

    public const TWICE = 'twice';

    public const AMOUNT = 'amount';

    public function __construct(private SslCommerz $gateway, private OrderDesk $desk, private OrderMail $mail) {}

    public static function offeredFor(float $amount): bool
    {
        return SslCommerz::available() && $amount >= SslCommerz::MIN && $amount <= SslCommerz::MAX;
    }

    public static function due(Order $order): float
    {
        return round((float) $order->grand_total - (float) $order->deposit_total, 2);
    }

    public static function heldUntil(Order $order): ?Carbon
    {
        return $order->placed_at?->copy()->addMinutes(self::HOLD_MINUTES);
    }

    public static function waiting(Order $order): bool
    {
        return $order->payment_method === self::METHOD && $order->status === OrderStatus::Pending
            && $order->payment_status === OrderPaymentStatus::Unpaid;
    }

    public static function hasHeld(Order $order): bool
    {
        return $order->payments()->where('status', PaymentStatus::Review->value)->exists();
    }

    public static function canPay(Order $order): bool
    {
        return self::waiting($order) && SslCommerz::available() && self::heldUntil($order)?->isFuture() && !self::hasHeld($order);
    }

    /**
     * Where to send the customer to pay; null when the order turns out to be paid (or held) already.
     *
     * @throws GatewayUnavailable
     */
    public function start(Order $order, User $customer): ?string
    {
        abort_unless((int) $order->user_id === (int) $customer->id, 404);
        // An earlier try may have gone through without the customer coming back: never ask for the money twice.
        $this->sync($order);
        $order->refresh();
        if (!self::waiting($order) || self::hasHeld($order)) {
            return null;
        }

        $payment = DB::transaction(function () use ($order) {
            $locked = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
            if (!self::canPay($locked)) {
                throw ValidationException::withMessages(['order' => __('The time to pay for this order has ended. Please order again.')]);
            }
            $open = $locked->payments()->where('gateway', self::METHOD)->where('status', PaymentStatus::Initiated->value)
                ->where('created_at', '>', now()->subMinutes(self::REUSE_MINUTES))->latest('id')->first();

            return $open ?? $locked->payments()->create([
                'gateway' => self::METHOD, 'transaction_id' => 'BB' . strtoupper(bin2hex(random_bytes(12))),
                'amount' => self::due($locked), 'status' => PaymentStatus::Initiated,
            ]);
        });
        if ($url = $payment->gateway_payload['url'] ?? null) {
            return $url;
        }

        $url = $this->gateway->open($this->fields($order, $payment, $customer));
        $payment->forceFill(['gateway_payload' => ['url' => $url, 'test' => SslCommerz::testMode()]])->save();

        return $url;
    }

    /**
     * Asks SSLCommerz about one payment and acts on the answer.
     *
     * @throws GatewayUnavailable
     */
    public function settle(Payment $payment): string
    {
        if ($payment->gateway !== self::METHOD || !$payment->transaction_id || !($payment->payable instanceof Order)) {
            return SslCommerz::NONE;
        }
        if (in_array($payment->status, [PaymentStatus::Success, PaymentStatus::Review, PaymentStatus::Refunded], true)) {
            return SslCommerz::PAID;
        }
        $answer = $this->gateway->look($payment->transaction_id);
        if ($answer['state'] !== SslCommerz::PAID) {
            return $answer['state'];
        }

        $outcome = DB::transaction(function () use ($payment, $answer) {
            $order = Order::whereKey($payment->payable_id)->lockForUpdate()->firstOrFail();
            $p = Payment::whereKey($payment->id)->lockForUpdate()->firstOrFail();
            if (in_array($p->status, [PaymentStatus::Success, PaymentStatus::Review, PaymentStatus::Refunded], true)) {
                return null; // their message and the customer's return came together
            }
            $facts = $this->facts($answer['data']);
            $keep = fn (PaymentStatus $status, array $more = [], array $fields = []) => $p->forceFill($fields + [
                'status' => $status, 'gateway_payload' => $facts + $more + ['test' => SslCommerz::testMode()],
            ])->save();

            if (!$this->amountIsRight($answer['data'], $p)) {
                $keep(PaymentStatus::Review, ['issue' => self::AMOUNT]);

                return self::AMOUNT;
            }
            if ($order->payment_status !== OrderPaymentStatus::Unpaid
                || $order->payments()->where('gateway', self::METHOD)->where('status', PaymentStatus::Review->value)->whereKeyNot($p->id)->exists()) {
                $keep(PaymentStatus::Review, ['issue' => self::TWICE]);

                return self::TWICE;
            }
            if ($order->status === OrderStatus::Cancelled) {
                // Too late: the pieces are back on sale. Marked paid, so its parcels show up under "refund due".
                $keep(PaymentStatus::Success, [], ['paid_at' => now()]);
                $this->desk->paidAfterCancel($order, 'Paid online after the order was cancelled: ' . $p->transaction_id);

                return 'late';
            }
            if ((string) ($answer['data']['risk_level'] ?? '0') === '1') {
                $keep(PaymentStatus::Review, ['issue' => self::RISK]);

                return self::RISK;
            }
            $keep(PaymentStatus::Success, [], ['paid_at' => now()]);
            $this->desk->paidOnline($order, null, 'Paid online: ' . $p->transaction_id);

            return 'paid';
        });

        $payment->refresh();
        $order = $payment->payable()->first();
        if ($outcome === 'paid') {
            $this->mail->paidOnline($order);
        } elseif ($outcome !== null) {
            if ($outcome === 'late') {
                $order->user?->notify(new OrderUpdate($order, OrderUpdate::PAID_LATE));
            }
            $staff = User::permission(Permission::VerifyPayments->value)->where('status', 'active')->whereKeyNot($order->user_id)->get();
            Notification::send($staff, new OnlinePaymentForStaff($order, $outcome));
        }

        return SslCommerz::PAID;
    }

    /** Asks about every unfinished try of an order. True when SSLCommerz is sure nothing was or is being paid. */
    public function sync(Order $order): bool
    {
        $clear = true;
        $tries = $order->payments()->where('gateway', self::METHOD)
            ->whereIn('status', [PaymentStatus::Initiated->value, PaymentStatus::Failed->value, PaymentStatus::Cancelled->value])->get();
        foreach ($tries as $payment) {
            $clear = $this->settle($payment) === SslCommerz::NONE && $clear;
        }

        return $clear;
    }

    /** The customer came back without paying. Their page may still be open, so later money is still looked for. */
    public function gaveUp(Payment $payment, bool $failed): void
    {
        Payment::whereKey($payment->id)->where('status', PaymentStatus::Initiated->value)->first()
            ?->update(['status' => $failed ? PaymentStatus::Failed : PaymentStatus::Cancelled]);
    }

    /**
     * Before an unpaid online order is cancelled by a person: make sure it isn't being paid at this moment.
     */
    public function checkBeforeCancel(Order $order): void
    {
        if (!self::waiting($order)) {
            return;
        }
        try {
            $clear = $this->sync($order);
        } catch (GatewayUnavailable) {
            throw ValidationException::withMessages(['order' => __('We could not check with the payment company just now. Please try again in a few minutes.')]);
        }
        $order->refresh();
        if (!$clear) {
            throw ValidationException::withMessages(['order' => __('A payment for this order has arrived or is on its way, so it can\'t be cancelled now.')]);
        }
    }

    /**
     * Run every few minutes: finds payments whose customer never came back, and cancels orders not paid in time.
     * Nothing is cancelled unless SSLCommerz clearly says there is no payment.
     *
     * @return array{paid: int, cancelled: int, unsure: int}
     */
    public function checkOpen(): array
    {
        $count = ['paid' => 0, 'cancelled' => 0, 'unsure' => 0];
        Order::where('payment_method', self::METHOD)->where('status', OrderStatus::Pending->value)
            ->where('payment_status', OrderPaymentStatus::Unpaid->value)->where('placed_at', '<', now()->subMinutes(2))
            ->whereDoesntHave('payments', fn ($q) => $q->where('status', PaymentStatus::Review->value))
            ->oldest('id')->limit(100)->get()->each(function (Order $order) use (&$count) {
                try {
                    $clear = $this->sync($order);
                } catch (GatewayUnavailable) {
                    $count['unsure']++;

                    return;
                }
                $order->refresh();
                if (!self::waiting($order)) {
                    $count['paid']++;
                } elseif ($clear && self::heldUntil($order)?->isPast() && $this->desk->closeUnpaid($order)) {
                    $count['cancelled']++;
                }
            });

        return $count;
    }

    /** Money can still arrive for an order that was cancelled: look again for a day. */
    public function checkLate(): int
    {
        $found = 0;
        Payment::where('gateway', self::METHOD)->where('created_at', '>', now()->subDay())
            ->whereIn('status', [PaymentStatus::Initiated->value, PaymentStatus::Failed->value, PaymentStatus::Cancelled->value])
            ->where('payable_type', (new Order)->getMorphClass())
            ->whereIn('payable_id', Order::where('status', '!=', OrderStatus::Pending->value)->select('id'))
            ->oldest('id')->limit(200)->get()->each(function (Payment $payment) use (&$found) {
                try {
                    $found += $this->settle($payment) === SslCommerz::PAID ? 1 : 0;
                } catch (GatewayUnavailable) {
                    // Asked again next hour.
                }
            });

        return $found;
    }

    private function amountIsRight(array $data, Payment $payment): bool
    {
        $amount = (string) ($data['amount'] ?? '');

        return strtoupper((string) ($data['currency_type'] ?? $data['currency'] ?? '')) === 'BDT'
            && is_numeric($amount) && bccomp(bcadd($amount, '0', 2), bcadd((string) $payment->amount, '0', 2), 2) === 0;
    }

    /** What we keep of their answer: enough to find it in their panel. No card number, not even the hidden form. */
    private function facts(array $data): array
    {
        return collect($data)->only(['val_id', 'bank_tran_id', 'amount', 'store_amount', 'currency_type', 'card_type', 'card_issuer', 'tran_date', 'risk_level', 'risk_title'])
            ->map(fn ($v) => is_scalar($v) ? mb_substr((string) $v, 0, 150) : null)->filter(fn ($v) => $v !== null && $v !== '')->all();
    }

    /** Only what SSLCommerz requires about the customer. The artworks are not named. */
    private function fields(Order $order, Payment $payment, User $customer): array
    {
        $a = $order->shipping_address;
        $back = fn (string $result) => route('gateway.sslcommerz.back', $result);
        $fields = [
            'total_amount' => number_format((float) $payment->amount, 2, '.', ''),
            'currency' => 'BDT',
            'tran_id' => $payment->transaction_id,
            'success_url' => $back('success'), 'fail_url' => $back('fail'), 'cancel_url' => $back('cancel'),
            'cus_name' => mb_substr((string) ($a['recipient_name'] ?? $customer->name), 0, 50),
            'cus_email' => mb_strlen($customer->email) <= 50 ? $customer->email : 'customer@' . (parse_url(config('app.url'), PHP_URL_HOST) ?: 'example.com'),
            'cus_phone' => mb_substr((string) $order->phone, 0, 20),
            'cus_add1' => mb_substr((string) ($a['address_line'] ?? '-'), 0, 50),
            'cus_city' => mb_substr((string) (Bangladesh::districtName($a['district'] ?? null) ?? 'Dhaka'), 0, 50),
            'cus_postcode' => (string) ($a['postcode'] ?? '') ?: '1000',
            'cus_country' => 'Bangladesh',
            'shipping_method' => 'NO',
            'num_of_item' => 1,
            'product_name' => 'Order ' . $order->number,
            'product_category' => 'Art',
            'product_profile' => 'physical-goods',
            'emi_option' => 0,
        ];
        // Their server can only reach a public address; on a laptop our own timer and the customer's return do the job.
        $ipn = route('gateway.sslcommerz.message');
        $host = (string) parse_url($ipn, PHP_URL_HOST);
        $private = $host === 'localhost' || (filter_var($host, FILTER_VALIDATE_IP) && !filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE));

        return $private ? $fields : $fields + ['ipn_url' => $ipn];
    }
}
