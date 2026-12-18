<?php

namespace App\Services\Payments;

use App\Models\Order;
use Illuminate\Http\Request;

/**
 * Adaptor gateway pembayaran (MK-OR-02). Marketplace tidak menyimpan data kartu.
 * Tambahkan adaptor baru (mis. Midtrans, Xendit) dengan mengimplementasikan antarmuka ini
 * dan mendaftarkannya di Commerce::gateway().
 */
interface PaymentGateway
{
    public function name(): string;

    /** Membuat tagihan di gateway. Mengembalikan ['redirect_url' => ..., 'reference' => ...]. */
    public function createCharge(Order $order): array;

    /**
     * Memverifikasi tanda tangan webhook dan menormalkan isinya.
     * Mengembalikan null bila tanda tangan tidak sah.
     *
     * @return null|array{event_id: string, order_code: string, type: string, amount: int, raw: array}
     */
    public function parseWebhook(Request $request): ?array;
}
