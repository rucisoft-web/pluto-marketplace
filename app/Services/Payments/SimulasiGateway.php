<?php

namespace App\Services\Payments;

use App\Models\Order;
use Illuminate\Http\Request;

/**
 * Gateway simulasi untuk uji coba dan demo: tanpa uang nyata.
 * Halaman /bayar/simulasi/{kode} meniru halaman pembayaran gateway, lalu mengirim webhook
 * bertanda tangan HMAC-SHA256 ke /api/payment/webhook — sama seperti gateway sungguhan.
 */
class SimulasiGateway implements PaymentGateway
{
    public function name(): string
    {
        return 'simulasi';
    }

    public static function secret(): string
    {
        return (string) (config('marketplace.webhook_secret') ?: hash('sha256', 'pluto-webhook|'.config('app.key')));
    }

    public static function sign(string $body): string
    {
        return hash_hmac('sha256', $body, self::secret());
    }

    public function createCharge(Order $order): array
    {
        return ['redirect_url' => '/bayar/simulasi/'.$order->code, 'reference' => 'SIM-'.strtoupper(substr(sha1($order->code), 0, 10))];
    }

    public function parseWebhook(Request $request): ?array
    {
        $body = $request->getContent();
        $sig = (string) $request->header('X-Pluto-Signature');
        if ($sig === '' || ! hash_equals(self::sign($body), $sig)) {
            return null;
        }
        $d = json_decode($body, true);
        if (! is_array($d) || empty($d['event_id']) || empty($d['order_code']) || empty($d['status'])) {
            return null;
        }
        return ['event_id' => (string) $d['event_id'], 'order_code' => (string) $d['order_code'], 'type' => (string) $d['status'], 'amount' => (int) ($d['amount'] ?? 0), 'raw' => $d];
    }
}
