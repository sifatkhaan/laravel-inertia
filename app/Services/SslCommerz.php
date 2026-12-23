<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Talks to SSLCommerz (step 6.2): opens a payment page, and asks whether a payment really happened.
 *
 * What a browser or an incoming message says about a payment is never believed. The only answers used are the ones
 * this class fetches itself, over HTTPS, from SSLCommerz with our own key. Errors are replaced with a plain one,
 * because the original message would carry the address, and the address carries the store password.
 */
class SslCommerz
{
    /** What SSLCommerz accepts in one payment, in taka. */
    public const MIN = 10;

    public const MAX = 500000;

    public const PAID = 'paid';

    public const PENDING = 'pending';

    public const NONE = 'none';

    /** Offered only with keys; test keys never on the live site, where a test card would "buy" real art. */
    public static function available(): bool
    {
        return filled(config('services.sslcommerz.store_id')) && filled(config('services.sslcommerz.store_password'))
            && !(app()->environment('production') && self::testMode());
    }

    public static function testMode(): bool
    {
        return (bool) config('services.sslcommerz.sandbox', true);
    }

    /**
     * Opens a payment page.
     *
     * @return string the address to send the customer to
     */
    public function open(array $fields): string
    {
        $answer = $this->ask(fn () => $this->http()->asForm()->post($this->host() . '/gwprocess/v4/api.php', $fields + $this->keys()));
        $url = (string) ($answer['GatewayPageURL'] ?? '');
        if (strtoupper((string) ($answer['status'] ?? '')) !== 'SUCCESS' || !self::isTheirs($url)) {
            throw new GatewayUnavailable('SSLCommerz did not open a payment page.');
        }

        return $url;
    }

    /**
     * Whether a payment with our number was made, and what SSLCommerz says about it.
     * NONE is not final: the customer may still be on the payment page.
     *
     * @return array{state: string, data: array}
     */
    public function look(string $tranId): array
    {
        $answer = $this->ask(fn () => $this->http()->get($this->host() . '/validator/api/merchantTransIDvalidationAPI.php',
            ['tran_id' => $tranId, 'format' => 'json'] + $this->keys()));
        if (strtoupper((string) ($answer['APIConnect'] ?? '')) !== 'DONE') {
            throw new GatewayUnavailable('SSLCommerz did not answer the question.');
        }
        // One attempt comes flat, several come as a list.
        $rows = collect(is_array($answer['element'] ?? null) ? $answer['element'] : [$answer])
            ->filter(fn ($r) => is_array($r) && hash_equals($tranId, (string) ($r['tran_id'] ?? '')));
        $status = fn ($r) => strtoupper((string) ($r['status'] ?? ''));

        $paid = $rows->first(fn ($r) => in_array($status($r), ['VALID', 'VALIDATED'], true) && filled($r['val_id'] ?? null));
        if (!$paid) {
            return ['state' => $rows->contains(fn ($r) => $status($r) === 'PENDING') ? self::PENDING : self::NONE, 'data' => []];
        }

        // Their rule: confirm each payment by its own number before giving the goods.
        $data = $this->ask(fn () => $this->http()->get($this->host() . '/validator/api/validationserverAPI.php',
            ['val_id' => $paid['val_id'], 'format' => 'json'] + $this->keys()));
        if (!in_array($status($data), ['VALID', 'VALIDATED'], true) || !hash_equals($tranId, (string) ($data['tran_id'] ?? ''))) {
            throw new GatewayUnavailable('SSLCommerz did not confirm the payment.');
        }

        return ['state' => self::PAID, 'data' => $data];
    }

    /** Customers are only ever sent to SSLCommerz's own https pages. */
    public static function isTheirs(string $url): bool
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));

        return parse_url($url, PHP_URL_SCHEME) === 'https' && ($host === 'sslcommerz.com' || Str::endsWith($host, '.sslcommerz.com'));
    }

    private function ask(callable $request): array
    {
        if (!self::available()) {
            throw new GatewayUnavailable('Online payment is not set up.');
        }
        try {
            $response = $request();
            $json = $response->successful() ? $response->json() : null;
        } catch (\Throwable) {
            $json = null;
        }
        if (!is_array($json)) {
            throw new GatewayUnavailable('SSLCommerz could not be reached.');
        }

        return $json;
    }

    private function http()
    {
        return Http::timeout(20)->connectTimeout(8)->withOptions(['allow_redirects' => false]);
    }

    private function host(): string
    {
        return self::testMode() ? 'https://sandbox.sslcommerz.com' : 'https://securepay.sslcommerz.com';
    }

    private function keys(): array
    {
        return ['store_id' => config('services.sslcommerz.store_id'), 'store_passwd' => config('services.sslcommerz.store_password')];
    }
}
