<?php

namespace App\Services;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * The few Razorpay calls a subscription needs. The secret stays on the server;
 * only the key id goes to the page. Razorpay answers only the server addresses
 * saved in its dashboard (Account & Settings, IP whitelist).
 */
class Razorpay
{
    public static function ready(): bool
    {
        return self::key() !== '' && (string) config('billing.razorpay_secret') !== '' && ! self::testKeyOnLive();
    }

    /** With a test key nobody really pays, so on the live site it counts as not set. */
    public static function testKeyOnLive(): bool
    {
        return app()->isProduction() && str_starts_with(self::key(), 'rzp_test_');
    }

    public static function key(): string
    {
        return (string) config('billing.razorpay_key');
    }

    public function createOrder(int $paise, string $receipt): string
    {
        $id = (string) $this->read($this->http()->post('orders', [
            'amount' => $paise, 'currency' => 'INR', 'receipt' => $receipt, 'notes' => ['for' => 'Apna Invoice subscription'],
        ]))->json('id');

        return $id !== '' ? $id : throw new RuntimeException('Razorpay gave no order id.');
    }

    /** @return list<array<string, mixed>> */
    public function paymentsOf(string $orderId): array
    {
        return $this->read($this->http()->get("orders/{$orderId}/payments"))->json('items') ?? [];
    }

    /** @return array<string, mixed> */
    public function capture(string $paymentId, int $paise): array
    {
        return $this->read($this->http()->post("payments/{$paymentId}/capture", ['amount' => $paise, 'currency' => 'INR']))->json();
    }

    /**
     * Send the whole amount back. The same key twice is one refund, so a second
     * press is safe. Gives the refund id, also when it was already refunded in
     * the Razorpay dashboard.
     */
    public function refund(string $paymentId, int $paise, string $once): string
    {
        $send = fn (int $amount, string $key) => $this->http()->withHeaders(['X-Refund-Idempotency' => $key])->post("payments/{$paymentId}/refund", ['amount' => $amount]);
        $answer = $send($paise, $once);
        if ($answer->clientError()) {
            $back = (int) $this->read($this->http()->get("payments/{$paymentId}"))->json('amount_refunded');
            if ($back >= $paise) {
                return (string) ($this->read($this->http()->get("payments/{$paymentId}/refunds"))->json('items.0.id') ?? $paymentId);
            }
            // A part went back from the dashboard: send the rest.
            if ($back > 0) {
                $answer = $send($paise - $back, $once . '-rest');
            }
            if ($answer->status() === 400 && ($short = $this->shortOf($paise - $back))) {
                throw new RazorpayRefused($short);
            }
        }

        return (string) $this->read($answer)->json('id');
    }

    /**
     * Refunds are paid from the balance held at Razorpay, which is less than what
     * customers paid: the fee is taken and the rest goes to the bank. Razorpay may
     * then only say "invalid request sent". Null when the balance is not the reason.
     */
    private function shortOf(int $paise): ?string
    {
        $has = rescue(fn () => $this->read($this->http()->get('balance'))->json(), report: false);
        if (! is_numeric($has['balance'] ?? null) || max((int) $has['balance'], (int) ($has['refund_credits'] ?? 0)) >= $paise) {
            return null;
        }

        return 'Razorpay pays refunds from your Razorpay balance. It has ₹' . inr($has['balance'] / 100) . ' and this refund needs ₹' . inr($paise / 100)
            . '. Add money to the balance in the Razorpay dashboard, or wait for new payments, then press Refund again.';
    }

    /** Whether the keys work from this server. Null when they do, else what Razorpay said. */
    public function problem(): ?string
    {
        try {
            $this->read($this->http()->get('orders', ['count' => 1]));
        } catch (\Throwable $e) {
            return $e->getMessage();
        }

        return null;
    }

    /** What the payment window hands the page after paying. */
    public static function signedPayment(string $orderId, string $paymentId, string $signature): bool
    {
        $secret = (string) config('billing.razorpay_secret');

        return $secret !== '' && hash_equals(hash_hmac('sha256', $orderId . '|' . $paymentId, $secret), $signature);
    }

    public static function signedWebhook(string $body, string $signature): bool
    {
        $secret = (string) config('billing.razorpay_webhook_secret');

        return $secret !== '' && hash_equals(hash_hmac('sha256', $body, $secret), $signature);
    }

    private function http(): PendingRequest
    {
        // IPv4: that is the address saved in the Razorpay dashboard.
        return Http::baseUrl((string) config('billing.razorpay_url'))->withBasicAuth(self::key(), (string) config('billing.razorpay_secret'))
            ->acceptJson()->asJson()->connectTimeout(5)->timeout(15)->withOptions(['force_ip_resolve' => 'v4']);
    }

    private function read(Response $answer): Response
    {
        if ($answer->successful()) {
            return $answer;
        }
        $no = $answer->clientError() && ! in_array($answer->status(), [408, 409, 429], true);
        $class = $no ? RazorpayRefused::class : RuntimeException::class;
        throw new $class('Razorpay answered ' . $answer->status() . ': ' . ($answer->json('error.description') ?? 'no reason given'));
    }
}
