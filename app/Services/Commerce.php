<?php

namespace App\Services;

use App\Models\AuditEvent;
use App\Models\Entitlement;
use App\Models\InboxNotification;
use App\Models\MediaVersion;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PaymentEvent;
use App\Models\Payout;
use App\Models\PriceOption;
use App\Models\Product;
use App\Models\SellerLedger;
use App\Models\Setting;
use App\Models\User;
use App\Services\Payments\PaymentGateway;
use App\Services\Payments\SimulasiGateway;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Pesanan, pembayaran idempoten, hak (entitlement), ledger kreator dan pencairan — bagian 8 & 9.
 */
class Commerce
{
    public const ORDER_STATUS = ['menunggu' => 'Menunggu pembayaran', 'lunas' => 'Lunas', 'gagal' => 'Gagal', 'kedaluwarsa' => 'Kedaluwarsa', 'dibatalkan' => 'Dibatalkan', 'refund' => 'Dikembalikan'];

    public static function gateway(?string $name = null): PaymentGateway
    {
        return match ($name ?? config('marketplace.payment_gateway')) {
            default => new SimulasiGateway(),
        };
    }

    public static function code(string $prefix): string
    {
        return $prefix.'-'.now()->format('ymd').'-'.strtoupper(Str::random(6));
    }

    // ------------------------------------------------------------------ pesanan

    /**
     * Buat pesanan untuk satu pilihan harga (MK-OR-01). Harga & lisensi dibekukan sebagai snapshot.
     * Materi gratis langsung lunas dan hak terbit (tombol "Unduh Gratis").
     */
    public static function createOrder(User $buyer, int $priceOptionId, ?string $idempotencyKey = null): Order
    {
        if ($idempotencyKey) {
            $existing = Order::where('idempotency_key', $idempotencyKey)->where('buyer_id', $buyer->id)->first();
            if ($existing) {
                return $existing;
            }
        }
        $po = PriceOption::with(['policy', 'version.product'])->findOrFail($priceOptionId);
        $v = $po->version;
        $p = $v->product;
        if (! $p->isLive() || $p->published_version_id !== $v->id || ! $po->active || ! $po->policy->active) {
            throw ValidationException::withMessages(['price' => 'Pilihan harga ini sudah tidak berlaku. Muat ulang halaman materi.']);
        }
        $scope = $po->policy->scope;
        if ($scope === 'sekolah' && ! $buyer->isSchoolBuyer()) {
            throw ValidationException::withMessages(['price' => 'Lisensi satu sekolah hanya dapat dibeli oleh pengelola sekolah (pembeli sekolah). Tambahkan materi ini ke "Daftar kebutuhan" agar pengelola sekolah Anda membelinya.']);
        }
        if ($po->amount > 0 && Setting::get('paid_enabled') !== '1') {
            throw ValidationException::withMessages(['price' => 'Transaksi berbayar belum diaktifkan. Saat ini hanya materi gratis yang dapat diperoleh.']);
        }
        if (self::holds($buyer, $p, $scope)) {
            throw ValidationException::withMessages(['price' => $scope === 'sekolah' ? 'Sekolah Anda sudah memiliki lisensi materi ini. Buka Pustaka untuk mengunduh.' : 'Anda sudah memiliki materi ini. Buka Pustaka untuk mengunduh.']);
        }
        $commission = (float) Setting::get('commission_percent');
        $adminFee = $po->amount > 0 ? (int) Setting::get('admin_fee') : 0;

        $order = DB::transaction(function () use ($buyer, $po, $v, $p, $scope, $commission, $adminFee, $idempotencyKey) {
            $order = Order::create([
                'code' => self::code('PL'), 'buyer_id' => $buyer->id, 'school_id' => $scope === 'sekolah' ? $buyer->school_id : null,
                'status' => 'menunggu', 'subtotal' => $po->amount, 'admin_fee' => $adminFee, 'total' => $po->amount + $adminFee,
                'currency' => $po->currency, 'idempotency_key' => $idempotencyKey ?: (string) Str::uuid(),
                'billing' => ['name' => $buyer->name, 'email' => $buyer->email, 'school' => $scope === 'sekolah' ? $buyer->school?->name : null, 'npsn' => $scope === 'sekolah' ? $buyer->school?->npsn : null],
                'expires_at' => now()->addHours((int) Setting::get('order_expiry_hours')),
            ]);
            OrderItem::create([
                'order_id' => $order->id, 'product_id' => $p->id, 'media_version_id' => $v->id, 'price_option_id' => $po->id, 'creator_id' => $p->creator_id,
                'title' => $v->title, 'version_label' => $v->label, 'license_code' => $po->policy->code,
                'license_snapshot' => $po->policy->snapshot() + ['amount' => $po->amount, 'currency' => $po->currency],
                'amount' => $po->amount, 'commission_rate' => $po->amount > 0 ? $commission : 0,
            ]);
            AuditEvent::log('pesanan_dibuat', $order, ['total' => $order->total, 'product_id' => $p->id, 'license' => $po->policy->code], $buyer);
            return $order;
        });

        if ($order->total === 0) {
            $order->update(['gateway' => 'gratis']);
            self::markPaid($order, 'gratis', null);
        } else {
            $charge = self::gateway()->createCharge($order);
            $order->update(['gateway' => self::gateway()->name(), 'gateway_ref' => $charge['reference']]);
        }
        return $order->fresh(['items']);
    }

    /** Apakah pengguna/sekolahnya sudah memiliki hak aktif atas produk ini untuk cakupan tersebut. */
    public static function holds(User $u, Product $p, ?string $scope = null): bool
    {
        $q = Entitlement::where('product_id', $p->id)->where('status', 'aktif')->where(fn ($w) => $w->whereNull('ends_at')->orWhere('ends_at', '>', now()));
        if ($scope === 'sekolah') {
            return $u->school_id ? (clone $q)->where('scope', 'sekolah')->where('school_id', $u->school_id)->exists() : false;
        }
        return (clone $q)->where(function ($w) use ($u) {
            $w->where('user_id', $u->id);
            if ($u->school_id) {
                $w->orWhere(fn ($x) => $x->where('scope', 'sekolah')->where('school_id', $u->school_id));
            }
        })->exists();
    }

    // ------------------------------------------------------------------ webhook

    /**
     * Webhook gateway (MK-OR-02, AT-07): tanda tangan diverifikasi, peristiwa dicatat unik per event_id,
     * dan pemrosesan idempoten sehingga webhook ganda tidak menimbulkan kredit ganda.
     */
    public static function handleWebhook(Request $request, ?string $gatewayName = null): array
    {
        $gw = self::gateway($gatewayName);
        $data = $gw->parseWebhook($request);
        if (! $data) {
            PaymentEvent::create(['gateway' => $gw->name(), 'event_id' => 'invalid-'.Str::uuid(), 'type' => 'tidak_sah', 'payload' => ['body' => Str::limit($request->getContent(), 2000)], 'signature_valid' => false, 'result' => 'ditolak', 'processed_at' => now()]);
            AuditEvent::log('webhook_ditolak', null, ['gateway' => $gw->name(), 'ip' => $request->ip()]);
            return ['ok' => false, 'status' => 401, 'message' => 'Tanda tangan tidak sah.'];
        }

        return DB::transaction(function () use ($gw, $data) {
            $dupe = PaymentEvent::where('gateway', $gw->name())->where('event_id', $data['event_id'])->lockForUpdate()->first();
            if ($dupe) {
                return ['ok' => true, 'status' => 200, 'message' => 'Peristiwa sudah diproses sebelumnya (duplikat diabaikan).', 'result' => 'duplikat'];
            }
            $order = Order::where('code', $data['order_code'])->lockForUpdate()->first();
            $ev = PaymentEvent::create(['order_id' => $order?->id, 'gateway' => $gw->name(), 'event_id' => $data['event_id'], 'type' => $data['type'], 'payload' => $data['raw'], 'signature_valid' => true]);
            if (! $order) {
                $ev->update(['result' => 'diabaikan', 'processed_at' => now()]);
                return ['ok' => true, 'status' => 200, 'message' => 'Pesanan tidak ditemukan.', 'result' => 'diabaikan'];
            }
            $result = 'diabaikan';
            if ($data['type'] === 'paid') {
                if ($data['amount'] !== $order->total) {
                    $result = 'nominal_tidak_cocok';
                } elseif ($order->status === 'lunas') {
                    $result = 'sudah_lunas';
                } elseif (in_array($order->status, ['menunggu', 'gagal', 'kedaluwarsa'], true)) {
                    self::markPaid($order, $gw->name(), $ev);
                    $result = 'diproses';
                }
            } elseif (in_array($data['type'], ['failed', 'expired'], true) && $order->status === 'menunggu') {
                $order->update(['status' => $data['type'] === 'failed' ? 'gagal' : 'kedaluwarsa']);
                AuditEvent::log('pembayaran_'.$data['type'], $order, ['event_id' => $data['event_id']], null);
                $result = 'diproses';
            }
            $ev->update(['result' => $result, 'processed_at' => now()]);
            return ['ok' => true, 'status' => 200, 'message' => 'OK', 'result' => $result];
        });
    }

    /** Tandai lunas, terbitkan hak dan catat ledger kreator — dipanggil di dalam transaksi terkunci. */
    public static function markPaid(Order $order, string $gateway, ?PaymentEvent $ev): void
    {
        DB::transaction(function () use ($order, $gateway, $ev) {
            $order = Order::whereKey($order->id)->lockForUpdate()->first();
            if ($order->status === 'lunas') {
                return;
            }
            $order->update(['status' => 'lunas', 'paid_at' => now()]);
            $hold = (int) Setting::get('hold_days');
            $feePct = (float) Setting::get('payment_fee_percent');
            foreach ($order->items as $it) {
                $snap = $it->license_snapshot;
                if (! Entitlement::where('order_item_id', $it->id)->exists()) {
                    Entitlement::create([
                        'code' => self::code('HK'), 'user_id' => $order->buyer_id, 'school_id' => $order->school_id, 'product_id' => $it->product_id,
                        'media_version_id' => $it->media_version_id, 'order_item_id' => $it->id, 'license_code' => $it->license_code,
                        'scope' => $snap['scope'] ?? 'individu', 'status' => 'aktif', 'upgrades' => true, 'device_limit' => $snap['device_limit'] ?? null,
                        'starts_at' => now(), 'ends_at' => ! empty($snap['duration_days']) ? now()->addDays((int) $snap['duration_days']) : null,
                    ]);
                }
                if ($it->amount > 0) {
                    $avail = now()->addDays($hold);
                    SellerLedger::create(['creator_id' => $it->creator_id, 'order_item_id' => $it->id, 'kind' => 'penjualan', 'amount' => $it->amount, 'note' => $it->title.' · '.$order->code, 'available_at' => $avail]);
                    $comm = (int) round($it->amount * $it->commission_rate / 100);
                    if ($comm > 0) {
                        SellerLedger::create(['creator_id' => $it->creator_id, 'order_item_id' => $it->id, 'kind' => 'komisi', 'amount' => -$comm, 'note' => 'Potongan platform '.rtrim(rtrim(number_format($it->commission_rate, 2, ',', ''), '0'), ',').'%', 'available_at' => $avail]);
                    }
                    $fee = (int) round($it->amount * $feePct / 100);
                    if ($fee > 0) {
                        SellerLedger::create(['creator_id' => $it->creator_id, 'order_item_id' => $it->id, 'kind' => 'biaya_bayar', 'amount' => -$fee, 'note' => 'Biaya pembayaran', 'available_at' => $avail]);
                    }
                    InboxNotification::send($it->creator_id, 'Karya Anda terjual', $it->title.' · '.self::rupiah($it->amount), '/akun/penjualan');
                }
                Product::where('id', $it->product_id)->increment('acquisitions');
            }
            InboxNotification::send($order->buyer_id, $order->total > 0 ? 'Pembayaran diterima' : 'Materi gratis ditambahkan', 'Pesanan '.$order->code.' siap diunduh di Pustaka.', '/akun/pustaka');
            AuditEvent::log('pesanan_lunas', $order, ['gateway' => $gateway, 'event' => $ev?->event_id, 'total' => $order->total], null);
        });
    }

    /** Pengembalian dana / pencabutan hak (MK-OR-08) oleh admin. */
    public static function refund(Order $order, User $admin, string $reason): void
    {
        if ($order->status !== 'lunas') {
            throw ValidationException::withMessages(['status' => 'Hanya pesanan lunas yang dapat dikembalikan.']);
        }
        DB::transaction(function () use ($order, $admin, $reason) {
            $order->update(['status' => 'refund']);
            foreach ($order->items as $it) {
                Entitlement::where('order_item_id', $it->id)->update(['status' => 'refund', 'revoke_reason' => $reason]);
                $sum = (int) SellerLedger::where('order_item_id', $it->id)->whereIn('kind', ['penjualan', 'komisi', 'biaya_bayar'])->sum('amount');
                if ($sum !== 0) {
                    SellerLedger::create(['creator_id' => $it->creator_id, 'order_item_id' => $it->id, 'kind' => 'refund', 'amount' => -$sum, 'note' => 'Pengembalian dana '.$order->code.': '.$reason, 'available_at' => now()]);
                }
                InboxNotification::send($it->creator_id, 'Pengembalian dana', $it->title.' · '.$order->code, '/akun/penjualan');
            }
            InboxNotification::send($order->buyer_id, 'Dana dikembalikan', 'Pesanan '.$order->code.' dikembalikan. Hak unduh dicabut. Catatan: salinan yang sudah terpasang di IFP offline tidak dapat dicabut seketika.', '/akun/pesanan');
            AuditEvent::log('refund', $order, ['reason' => $reason], $admin);
        });
    }

    // ------------------------------------------------------------------ ledger & pencairan

    public static function balance(int $creatorId): array
    {
        $rows = SellerLedger::where('creator_id', $creatorId)->get();
        $now = now();
        $total = (int) $rows->sum('amount');
        $pending = (int) $rows->filter(fn ($r) => $r->available_at && $r->available_at->gt($now) && $r->kind !== 'pencairan')->sum('amount');
        $paidOut = (int) Payout::where('creator_id', $creatorId)->where('status', 'ditransfer')->sum('amount');
        $inProcess = (int) Payout::where('creator_id', $creatorId)->whereIn('status', ['diminta', 'diproses'])->sum('amount');
        return [
            'total' => $total, 'pending' => $pending, 'available' => max(0, $total - $pending),
            'gross' => (int) $rows->where('kind', 'penjualan')->sum('amount'),
            'commission' => (int) -$rows->where('kind', 'komisi')->sum('amount'),
            'fees' => (int) -$rows->where('kind', 'biaya_bayar')->sum('amount'),
            'refunds' => (int) -$rows->where('kind', 'refund')->sum('amount'),
            'paid_out' => $paidOut, 'in_process' => $inProcess,
        ];
    }

    public static function requestPayout(User $creator, int $amount): Payout
    {
        $prof = $creator->creatorProfile;
        if (! $prof || ! $prof->bank_account_no || ! $prof->bank_name) {
            throw ValidationException::withMessages(['amount' => 'Lengkapi identitas pembayaran (bank & nomor rekening) di Profil kreator.']);
        }
        if ($prof->verification !== 'terverifikasi') {
            throw ValidationException::withMessages(['amount' => 'Profil kreator harus terverifikasi admin sebelum pencairan.']);
        }
        $min = (int) Setting::get('payout_minimum');
        $bal = self::balance($creator->id);
        if ($amount < $min) {
            throw ValidationException::withMessages(['amount' => 'Minimal pencairan '.self::rupiah($min).'.']);
        }
        if ($amount > $bal['available']) {
            throw ValidationException::withMessages(['amount' => 'Saldo tersedia hanya '.self::rupiah($bal['available']).'.']);
        }
        return DB::transaction(function () use ($creator, $amount, $prof) {
            $po = Payout::create(['code' => self::code('CR'), 'creator_id' => $creator->id, 'amount' => $amount, 'status' => 'diminta',
                'bank_snapshot' => ['bank' => $prof->bank_name, 'name' => $prof->bank_account_name, 'account' => $prof->maskedAccount()]]);
            SellerLedger::create(['creator_id' => $creator->id, 'payout_id' => $po->id, 'kind' => 'pencairan', 'amount' => -$amount, 'note' => 'Permintaan pencairan '.$po->code, 'available_at' => now()]);
            AuditEvent::log('pencairan_diminta', $po, ['amount' => $amount], $creator);
            return $po;
        });
    }

    public static function processPayout(Payout $po, User $admin, string $status, ?string $reference, ?string $note): void
    {
        $allowed = ['diminta' => ['diproses', 'ditransfer', 'gagal'], 'diproses' => ['ditransfer', 'gagal']];
        if (! in_array($status, $allowed[$po->status] ?? [], true)) {
            throw ValidationException::withMessages(['status' => 'Perubahan status tidak diizinkan.']);
        }
        DB::transaction(function () use ($po, $admin, $status, $reference, $note) {
            $po->update(['status' => $status, 'reference' => $reference ?: $po->reference, 'note' => $note, 'processed_by' => $admin->id, 'processed_at' => now()]);
            if ($status === 'gagal') {
                SellerLedger::create(['creator_id' => $po->creator_id, 'payout_id' => $po->id, 'kind' => 'koreksi', 'amount' => $po->amount, 'note' => 'Pembetulan: pencairan '.$po->code.' gagal'.($note ? ' — '.$note : ''), 'available_at' => now()]);
            }
            InboxNotification::send($po->creator_id, 'Pencairan '.$po->code.': '.$status, $note, '/akun/penjualan');
            AuditEvent::log('pencairan_'.$status, $po, ['reference' => $reference, 'note' => $note], $admin);
        });
    }

    public static function rupiah(int $n): string
    {
        return 'Rp'.number_format($n, 0, ',', '.');
    }

    // ------------------------------------------------------------------ hak akses unduh

    /** Hak aktif yang mengizinkan pengguna mengunduh versi tertentu (atau null). */
    public static function entitlementFor(User $u, MediaVersion $v): ?Entitlement
    {
        $cands = Entitlement::with('version')->where('product_id', $v->product_id)->where('status', 'aktif')
            ->where(fn ($w) => $w->whereNull('ends_at')->orWhere('ends_at', '>', now()))
            ->where(function ($w) use ($u) {
                $w->where('user_id', $u->id);
                if ($u->school_id) {
                    $w->orWhere(fn ($x) => $x->where('scope', 'sekolah')->where('school_id', $u->school_id));
                }
            })->get();
        foreach ($cands as $e) {
            if ($e->media_version_id === $v->id) {
                return $e;
            }
            if ($e->upgrades && in_array($v->status, ['terbit', 'diganti'], true) && $v->number >= ($e->version->number ?? 0)) {
                return $e;
            }
        }
        return null;
    }

    /** Versi yang boleh diunduh pemegang hak: versi yang dibeli + versi terbit sesudahnya (bila hak pembaruan). */
    public static function accessibleVersions(Entitlement $e)
    {
        $base = $e->version;
        return MediaVersion::where('product_id', $e->product_id)
            ->where(function ($w) use ($e, $base) {
                $w->where('id', $e->media_version_id);
                if ($e->upgrades) {
                    $w->orWhere(fn ($x) => $x->whereIn('status', ['terbit', 'diganti'])->where('number', '>', $base->number ?? 0));
                }
            })->orderByDesc('number')->get();
    }
}
