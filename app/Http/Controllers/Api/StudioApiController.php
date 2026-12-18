<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditEvent;
use App\Models\Product;
use App\Models\User;
use App\Services\Workflow;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Integrasi Pluto Studio → Marketplace (MK-UP-01 "kirim snapshot Studio").
 * Studio mengirim paket .pluto versi terkunci yang sudah disetujui, memakai Token Studio milik guru (Bearer).
 */
class StudioApiController extends Controller
{
    private function creatorFromToken(Request $r): User
    {
        $token = (string) $r->bearerToken();
        $key = 'studio-token:'.$r->ip();
        if (RateLimiter::tooManyAttempts($key, 20)) {
            abort(429, 'Terlalu banyak percobaan. Coba lagi beberapa menit lagi.');
        }
        $u = $token !== '' ? User::where('studio_token_hash', hash('sha256', $token))->where('status', 'aktif')->first() : null;
        if (! $u || ! $u->isCreator()) {
            RateLimiter::hit($key, 300);
            abort(401, 'Token Studio tidak sah. Buat token baru di Marketplace › Profil kreator.');
        }
        return $u;
    }

    public function ping(Request $r)
    {
        $u = $this->creatorFromToken($r);
        return ['ok' => true, 'creator' => $u->name, 'marketplace' => config('app.name'), 'url' => config('app.url')];
    }

    /** Status karya di Marketplace berdasarkan media_id Studio. */
    public function status(Request $r)
    {
        $u = $this->creatorFromToken($r);
        $ids = array_slice((array) $r->input('media_ids', []), 0, 200);
        return Product::with('latest', 'versions')->where('creator_id', $u->id)->whereIn('media_id', $ids)->get()->map(fn ($p) => [
            'media_id' => $p->media_id, 'status' => $p->status, 'status_label' => Workflow::PRODUCT_STATUS[$p->status] ?? $p->status,
            'latest_version' => $p->latest?->label, 'latest_status' => $p->latest ? (Workflow::VERSION_STATUS[$p->latest->status] ?? $p->latest->status) : null,
            'versions' => $p->versions->map(fn ($v) => ['label' => $v->label, 'status' => $v->status, 'status_label' => Workflow::VERSION_STATUS[$v->status] ?? $v->status])->values(),
            'url' => rtrim(config('app.url'), '/').'/akun/karya/'.$p->id, 'public_url' => $p->status === 'tayang' ? rtrim(config('app.url'), '/').'/materi/'.$p->slug : null,
        ]);
    }

    /** POST /submissions/from-studio */
    public function submit(Request $r)
    {
        $u = $this->creatorFromToken($r);
        $r->validate(['file' => 'required|file|max:'.(config('marketplace.package_max_mb') * 1024), 'studio_version' => 'nullable|string|max:20', 'studio_project' => 'nullable|string|max:80', 'changelog' => 'nullable|string|max:3000']);
        $f = $r->file('file');
        $v = Workflow::receivePackage($u, $f->getRealPath(), $f->getClientOriginalName(), 'studio');
        if ($r->filled('changelog') && $v->editable() && ! $v->changelog) {
            $v->update(['changelog' => $r->changelog]);
        }
        AuditEvent::log('studio_kirim', $v, ['studio_version' => $r->studio_version, 'studio_project' => $r->studio_project], $u);
        $url = rtrim(config('app.url'), '/').'/akun/karya/'.$v->product_id;
        return response()->json([
            'ok' => $v->validation['passed'] ?? false,
            'message' => ($v->validation['passed'] ?? false)
                ? 'Paket diterima sebagai draf versi '.$v->label.'. Lengkapi info katalog, harga, dan halaman contoh di Marketplace, lalu ajukan ke kurator.'
                : 'Paket diterima tetapi validasi otomatis menemukan masalah. Buka Marketplace untuk melihat rinciannya.',
            'product_id' => $v->product_id, 'version' => $v->label, 'status' => $v->status, 'url' => $url,
            'findings' => collect($v->validation['findings'] ?? [])->whereIn('level', ['error', 'peringatan'])->values(),
        ], 201);
    }
}
