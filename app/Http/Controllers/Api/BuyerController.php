<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditEvent;
use App\Models\CollectionItem;
use App\Models\DownloadLog;
use App\Models\Entitlement;
use App\Models\InboxNotification;
use App\Models\MediaVersion;
use App\Models\Order;
use App\Models\Product;
use App\Models\Rating;
use App\Services\Commerce;
use App\Services\LicenseFile;
use App\Services\Payments\SimulasiGateway;
use App\Services\Present;
use App\Services\Ratings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class BuyerController extends Controller
{
    // ------------------------------------------------------------------ pesanan (MK-OR-01/09)

    /** POST /orders — header Idempotency-Key mencegah pesanan ganda bila tombol ditekan dua kali. */
    public function createOrder(Request $r)
    {
        $d = $r->validate(['price_option_id' => 'required|integer|exists:price_options,id']);
        $key = $r->header('Idempotency-Key') ? substr('u'.$this->user()->id.'-'.$r->header('Idempotency-Key'), 0, 80) : null;
        $o = Commerce::createOrder($this->user(), $d['price_option_id'], $key);
        return ['order' => $this->orderData($o->fresh(['items', 'events']))];
    }

    private function orderData(Order $o): array
    {
        return [
            'code' => $o->code, 'status' => $o->status, 'status_label' => Commerce::ORDER_STATUS[$o->status] ?? $o->status,
            'subtotal' => $o->subtotal, 'admin_fee' => $o->admin_fee, 'total' => $o->total, 'currency' => $o->currency, 'gateway' => $o->gateway, 'gateway_ref' => $o->gateway_ref,
            'billing' => $o->billing, 'school' => $o->school?->name, 'paid_at' => $o->paid_at?->toIso8601String(), 'expires_at' => $o->expires_at?->toIso8601String(), 'created_at' => $o->created_at->toIso8601String(),
            'pay_url' => $o->status === 'menunggu' && $o->gateway === 'simulasi' ? '/bayar/simulasi/'.$o->code : null,
            'items' => $o->items->map(fn ($i) => ['title' => $i->title, 'version' => $i->version_label, 'license' => $i->license_snapshot, 'amount' => $i->amount, 'slug' => $i->product?->slug]),
            'events' => $o->relationLoaded('events') ? $o->events->map(fn ($e) => ['event_id' => $e->event_id, 'type' => $e->type, 'result' => $e->result, 'at' => $e->created_at->toIso8601String()]) : [],
        ];
    }

    private function myOrder(string $code): Order
    {
        $o = Order::with(['items.product', 'events', 'school'])->where('code', $code)->firstOrFail();
        $u = $this->user();
        $this->ensure($o->buyer_id === $u->id || $u->isAdmin() || ($o->school_id && $o->school_id === $u->school_id && $u->isSchoolBuyer()), 'melihat pesanan ini');
        return $o;
    }

    public function orders()
    {
        $u = $this->user();
        $q = Order::with(['items.product', 'school'])->where(function ($w) use ($u) {
            $w->where('buyer_id', $u->id);
            if ($u->isSchoolBuyer()) {
                $w->orWhere('school_id', $u->school_id);
            }
        })->orderByDesc('id');
        return $q->limit(200)->get()->map(fn ($o) => $this->orderData($o));
    }

    public function order(string $code)
    {
        $o = $this->myOrder($code);
        // pesanan kedaluwarsa otomatis
        if ($o->status === 'menunggu' && $o->expires_at && $o->expires_at->isPast()) {
            $o->update(['status' => 'kedaluwarsa']);
        }
        return ['order' => $this->orderData($o->fresh(['items.product', 'events', 'school']))];
    }

    public function cancelOrder(string $code)
    {
        $o = $this->myOrder($code);
        $this->ensure($o->buyer_id === $this->user()->id && $o->status === 'menunggu', 'membatalkan pesanan ini');
        $o->update(['status' => 'dibatalkan']);
        AuditEvent::log('pesanan_dibatalkan', $o);
        return ['ok' => true];
    }

    /**
     * Halaman simulasi gateway: mengirim webhook bertanda tangan ke /api/payment/webhook
     * (melalui jalur pemrosesan yang sama). "Kirim ulang" mengirim event_id yang sama untuk menguji idempotensi (AT-07).
     */
    public function simulatePay(Request $r, string $code)
    {
        $o = $this->myOrder($code);
        $this->ensure($o->gateway === 'simulasi', 'memakai simulasi untuk pesanan ini');
        $d = $r->validate(['status' => 'required|in:paid,failed,expired', 'event_id' => 'nullable|string|max:100']);
        $payload = ['event_id' => $d['event_id'] ?? 'sim-'.Str::uuid(), 'order_code' => $o->code, 'status' => $d['status'], 'amount' => $o->total, 'reference' => $o->gateway_ref, 'sent_at' => now()->toIso8601String()];
        $body = json_encode($payload);
        $req = Request::create('/api/payment/webhook', 'POST', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_PLUTO_SIGNATURE' => SimulasiGateway::sign($body)], $body);
        $res = Commerce::handleWebhook($req, 'simulasi');
        return ['webhook' => $res, 'event_id' => $payload['event_id'], 'order' => $this->orderData($o->fresh(['items.product', 'events', 'school']))];
    }

    // ------------------------------------------------------------------ pustaka & unduhan (MK-OR-03..06)

    /** GET /me/entitlements */
    public function entitlements()
    {
        $u = $this->user();
        $rows = Entitlement::with(['product.creator.creatorProfile', 'product.level', 'product.grade', 'product.subject', 'product.topic', 'product.vocational', 'product.published', 'version', 'user', 'school'])
            ->where(function ($w) use ($u) {
                $w->where('user_id', $u->id);
                if ($u->school_id) {
                    $w->orWhere(fn ($x) => $x->where('scope', 'sekolah')->where('school_id', $u->school_id));
                }
            })->orderByDesc('id')->get();
        return $rows->map(function ($e) use ($u) {
            $versions = Commerce::accessibleVersions($e);
            return [
                'code' => $e->code, 'status' => $e->status, 'active' => $e->isActive(), 'license' => $e->license_code, 'scope' => $e->scope,
                'via' => $e->user_id === $u->id ? 'Anda' : 'Lisensi sekolah ('.$e->school?->name.')', 'holder' => $e->scope === 'sekolah' ? $e->school?->name : $e->user->name,
                'device_limit' => $e->device_limit, 'starts_at' => $e->starts_at->toIso8601String(), 'ends_at' => $e->ends_at?->toIso8601String(), 'revoke_reason' => $e->revoke_reason,
                'product' => Present::card($e->product), 'product_status' => $e->product->status,
                'purchased_version' => $e->version->label,
                'versions' => $versions->map(fn ($v) => ['id' => $v->id, 'label' => $v->label, 'size' => $v->package_size, 'min_player_version' => $v->min_player_version, 'published_at' => $v->published_at?->toIso8601String(), 'changelog' => $v->changelog, 'latest' => $v->id === $e->product->published_version_id]),
                'can_rate' => $e->isActive() && ! Rating::where('product_id', $e->product_id)->where('user_id', $u->id)->exists(),
                'last_download' => DownloadLog::where('entitlement_id', $e->id)->where('result', 'berhasil')->latest('id')->value('created_at'),
            ];
        });
    }

    private function deny(?Entitlement $e, ?MediaVersion $v, string $reason): never
    {
        DownloadLog::create(['entitlement_id' => $e?->id, 'user_id' => $this->user()?->id, 'product_id' => $v?->product_id, 'media_version_id' => $v?->id, 'kind' => 'paket', 'result' => 'ditolak', 'reason' => $reason, 'ip' => request()->ip(), 'user_agent' => Str::limit((string) request()->userAgent(), 250)]);
        AuditEvent::log('unduh_ditolak', $v, ['reason' => $reason]);
        abort(403, $reason);
    }

    /** GET /media/{versionId}/download — memeriksa hak lalu memberi URL sementara bertanda tangan. */
    public function download(int $versionId)
    {
        $u = $this->user();
        $v = MediaVersion::with('product')->find($versionId);
        if (! $v) {
            $this->deny(null, null, 'Versi tidak ditemukan.');
        }
        $e = Commerce::entitlementFor($u, $v);
        if (! $e) {
            $this->deny(null, $v, 'Anda belum memiliki hak unduh untuk materi ini.');
        }
        if ($v->product->status === 'ditarik' || $v->status === 'ditarik') {
            $this->deny($e, $v, 'Materi ditarik dari Marketplace sehingga unduhan dihentikan. Hubungi admin bila perlu.');
        }
        $url = URL::temporarySignedRoute('unduh.paket', now()->addMinutes(config('marketplace.download_link_minutes')), ['entitlement' => $e->code, 'version' => $v->id, 'u' => $u->id]);
        return ['url' => $url, 'expires_minutes' => config('marketplace.download_link_minutes'), 'filename' => $this->fileName($v)];
    }

    private function fileName(MediaVersion $v): string
    {
        return Str::slug($v->title ?: 'materi').'-v'.$v->label.'.pluto';
    }

    /** Berkas paket — tautan bertanda tangan + sesi pengguna yang sama + hak masih aktif. */
    public function file(Request $r, string $entitlement, int $version)
    {
        $u = $this->user();
        $v = MediaVersion::with('product')->find($version);
        if (! $r->hasValidSignature()) {
            $this->deny(null, $v, 'Tautan unduh tidak sah atau sudah kedaluwarsa. Minta tautan baru dari Pustaka.');
        }
        if (! $u || (int) $r->query('u') !== $u->id) {
            $this->deny(null, $v, 'Tautan unduh hanya berlaku untuk akun yang memintanya.');
        }
        $e = Entitlement::where('code', $entitlement)->first();
        $ok = $e && $v && Commerce::entitlementFor($u, $v)?->id === $e->id;
        if (! $ok) {
            $this->deny($e, $v, 'Hak unduh tidak berlaku.');
        }
        $disk = Storage::disk('local');
        if (! $v->package_key || ! $disk->exists($v->package_key)) {
            $this->deny($e, $v, 'Berkas paket tidak ditemukan di server.');
        }
        DownloadLog::create(['entitlement_id' => $e->id, 'user_id' => $u->id, 'product_id' => $v->product_id, 'media_version_id' => $v->id, 'kind' => 'paket', 'result' => 'berhasil', 'ip' => $r->ip(), 'user_agent' => Str::limit((string) $r->userAgent(), 250)]);
        return response()->download($disk->path($v->package_key), $this->fileName($v), ['Content-Type' => 'application/zip', 'Cache-Control' => 'private, no-store']);
    }

    /** Berkas lisensi offline bertanda tangan untuk Player. */
    public function license(int $versionId)
    {
        $u = $this->user();
        $v = MediaVersion::with('product')->findOrFail($versionId);
        $e = Commerce::entitlementFor($u, $v);
        if (! $e) {
            $this->deny(null, $v, 'Anda belum memiliki hak atas materi ini.');
        }
        $lic = LicenseFile::make($e, $v);
        DownloadLog::create(['entitlement_id' => $e->id, 'user_id' => $u->id, 'product_id' => $v->product_id, 'media_version_id' => $v->id, 'kind' => 'lisensi', 'result' => 'berhasil', 'ip' => request()->ip()]);
        return response()->json($lic, 200, ['Content-Disposition' => 'attachment; filename="'.Str::slug($v->title).'-v'.$v->label.'.pluto-lisensi"'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    // ------------------------------------------------------------------ ulasan terverifikasi (MK-CT-05)

    public function rate(Request $r, string $slug)
    {
        $u = $this->user();
        $p = Product::where('slug', $slug)->firstOrFail();
        $e = Entitlement::with('version')->where('product_id', $p->id)->where('status', 'aktif')->where(function ($w) use ($u) {
            $w->where('user_id', $u->id);
            if ($u->school_id) {
                $w->orWhere(fn ($x) => $x->where('scope', 'sekolah')->where('school_id', $u->school_id));
            }
        })->first();
        $this->ensure((bool) $e, 'memberi ulasan (hanya pemilik hak yang dapat mengulas)');
        $d = $r->validate(['stars' => 'required|integer|min:1|max:5', 'body' => 'nullable|string|max:2000']);
        Rating::updateOrCreate(['product_id' => $p->id, 'user_id' => $u->id], ['stars' => $d['stars'], 'body' => $d['body'] ?? null, 'entitlement_id' => $e->id, 'version_label' => $e->version->label, 'status' => 'tayang']);
        Ratings::recalc($p->id);
        InboxNotification::send($p->creator_id, 'Ulasan baru '.$d['stars'].'★', $p->title, '/materi/'.$p->slug.'#ulasan');
        AuditEvent::log('ulasan', $p, ['stars' => $d['stars']]);
        return ['ok' => true];
    }

    // ------------------------------------------------------------------ koleksi: favorit & daftar kebutuhan (MK-CT-06)

    public function collections()
    {
        $u = $this->user();
        return CollectionItem::with(['product.creator.creatorProfile', 'product.level', 'product.grade', 'product.subject', 'product.topic', 'product.vocational', 'product.published'])
            ->where('user_id', $u->id)->orderByDesc('id')->get()
            ->map(fn ($c) => ['id' => $c->id, 'kind' => $c->kind, 'note' => $c->note, 'status' => $c->status, 'product' => Present::card($c->product), 'created_at' => $c->created_at->toIso8601String()]);
    }

    public function addCollection(Request $r)
    {
        $u = $this->user();
        $d = $r->validate(['product_id' => 'required|exists:products,id', 'kind' => 'required|in:favorit,kebutuhan', 'note' => 'nullable|string|max:255']);
        if ($d['kind'] === 'kebutuhan' && ! $u->school_id) {
            throw ValidationException::withMessages(['kind' => 'Daftar kebutuhan hanya untuk guru yang tergabung dengan sekolah.']);
        }
        $c = CollectionItem::updateOrCreate(['user_id' => $u->id, 'product_id' => $d['product_id'], 'kind' => $d['kind']], ['note' => $d['note'] ?? null, 'school_id' => $d['kind'] === 'kebutuhan' ? $u->school_id : null, 'status' => 'baru']);
        if ($d['kind'] === 'kebutuhan') {
            $p = Product::find($d['product_id']);
            foreach (\App\Models\User::where('school_id', $u->school_id)->where('school_role', 'pengelola')->pluck('id') as $id) {
                InboxNotification::send($id, 'Usulan materi dari '.$u->name, $p->title.(! empty($d['note']) ? ' — '.$d['note'] : ''), '/akun/sekolah');
            }
        }
        return ['id' => $c->id];
    }

    public function removeCollection(int $id)
    {
        CollectionItem::where('id', $id)->where('user_id', $this->user()->id)->delete();
        return ['ok' => true];
    }

    // ------------------------------------------------------------------ notifikasi & profil

    public function notifications()
    {
        return InboxNotification::where('user_id', $this->user()->id)->orderByDesc('id')->limit(60)->get();
    }

    public function readNotifications()
    {
        InboxNotification::where('user_id', $this->user()->id)->whereNull('read_at')->update(['read_at' => now()]);
        return ['ok' => true];
    }

    public function updateMe(Request $r)
    {
        $u = $this->user();
        $d = $r->validate(['name' => 'required|string|max:120', 'phone' => 'nullable|string|max:30', 'current_password' => 'nullable|string', 'password' => ['nullable', 'confirmed', Password::min(8)]]);
        if (! empty($d['password'])) {
            if (! Hash::check((string) ($d['current_password'] ?? ''), $u->password)) {
                throw ValidationException::withMessages(['current_password' => 'Kata sandi lama salah.']);
            }
            $u->password = $d['password'];
        }
        $u->name = $d['name'];
        $u->phone = $d['phone'] ?? null;
        $u->save();
        AuditEvent::log('profil_diubah', $u);
        return ['user' => Present::user($u)];
    }
}
