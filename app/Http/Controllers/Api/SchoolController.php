<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditEvent;
use App\Models\CollectionItem;
use App\Models\DownloadLog;
use App\Models\Entitlement;
use App\Models\InboxNotification;
use App\Models\Order;
use App\Models\SchoolDevice;
use App\Models\User;
use App\Services\Commerce;
use App\Services\Present;
use Illuminate\Http\Request;

/** Pembeli sekolah: mewakili sekolah, mengelola hak pakai, perangkat IFP, guru, dan daftar kebutuhan. */
class SchoolController extends Controller
{
    private function manager(): User
    {
        $u = $this->user();
        $this->ensure($u->isSchoolBuyer(), 'mengelola sekolah (khusus pembeli sekolah/pengelola)');
        return $u;
    }

    public function overview()
    {
        $u = $this->manager();
        $s = $u->school;
        $ents = Entitlement::with(['product.level', 'product.grade', 'product.subject', 'product.topic', 'product.vocational', 'product.creator.creatorProfile', 'product.published', 'version'])
            ->where('school_id', $s->id)->where('scope', 'sekolah')->orderByDesc('id')->get();
        $teachers = User::where('school_id', $s->id)->orderBy('name')->get();
        $needs = CollectionItem::with(['product.level', 'product.grade', 'product.subject', 'product.topic', 'product.vocational', 'product.creator.creatorProfile', 'product.published', 'user'])
            ->where('school_id', $s->id)->where('kind', 'kebutuhan')->orderByRaw("FIELD(status,'baru','dibeli','ditolak')")->orderByDesc('id')->get();
        $teacherIds = $teachers->pluck('id');
        return [
            'school' => $s->only(['id', 'name', 'npsn', 'jenjang', 'city', 'province', 'address', 'curriculum', 'join_code', 'verified']),
            'licenses' => $ents->map(fn ($e) => ['code' => $e->code, 'status' => $e->status, 'license' => $e->license_code, 'version' => $e->version->label, 'device_limit' => $e->device_limit,
                'starts_at' => $e->starts_at->toIso8601String(), 'product' => Present::card($e->product), 'min_player_version' => $e->product->published?->min_player_version ?? $e->version->min_player_version,
                'downloads' => DownloadLog::where('entitlement_id', $e->id)->where('result', 'berhasil')->count()]),
            'teachers' => $teachers->map(fn ($t) => ['id' => $t->id, 'name' => $t->name, 'email' => $t->email, 'school_role' => $t->school_role, 'role' => $t->role, 'status' => $t->status,
                'products' => $t->products()->where('status', 'tayang')->count(), 'last_login_at' => $t->last_login_at?->toIso8601String()]),
            'devices' => SchoolDevice::where('school_id', $s->id)->orderBy('name')->get(),
            'needs' => $needs->map(fn ($n) => ['id' => $n->id, 'status' => $n->status, 'note' => $n->note, 'by' => $n->user->name, 'product' => Present::card($n->product),
                'owned' => Commerce::holds($u, $n->product, 'sekolah'), 'created_at' => $n->created_at->toIso8601String()]),
            'orders' => Order::where('school_id', $s->id)->orderByDesc('id')->limit(50)->get(['code', 'status', 'total', 'paid_at', 'created_at']),
            'downloads' => DownloadLog::with(['user', 'product'])->whereIn('user_id', $teacherIds)->orderByDesc('id')->limit(30)->get()
                ->map(fn ($d) => ['user' => $d->user?->name, 'product' => $d->product?->title, 'kind' => $d->kind, 'result' => $d->result, 'reason' => $d->reason, 'at' => $d->created_at->toIso8601String()]),
            'latest_player_version' => config('marketplace.latest_player_version'),
        ];
    }

    /** Perangkat IFP sekolah (MK-OR-07): dipakai untuk cek kecocokan versi Player dan batas perangkat lisensi. */
    public function saveDevice(Request $r, ?int $id = null)
    {
        $u = $this->manager();
        $d = $r->validate(['name' => 'required|string|max:120', 'brand' => 'nullable|string|max:80', 'os' => 'required|in:Android,Windows,Linux,Lainnya',
            'player_version' => 'required|string|max:10|regex:/^\d+\.\d+$/', 'location' => 'nullable|string|max:120', 'status' => 'required|in:aktif,dipindah,rusak', 'note' => 'nullable|string|max:500'],
            ['player_version.regex' => 'Tulis versi Player seperti 1.0']);
        if ($id) {
            $dev = SchoolDevice::where('school_id', $u->school_id)->findOrFail($id);
            $old = $dev->status;
            $dev->update($d);
            AuditEvent::log('perangkat_diubah', $dev, ['from' => $old, 'to' => $d['status']]);
        } else {
            $dev = SchoolDevice::create($d + ['school_id' => $u->school_id]);
            AuditEvent::log('perangkat_ditambah', $dev);
        }
        return $dev;
    }

    public function deleteDevice(int $id)
    {
        $u = $this->manager();
        $dev = SchoolDevice::where('school_id', $u->school_id)->findOrFail($id);
        AuditEvent::log('perangkat_dihapus', $dev, ['name' => $dev->name]);
        $dev->delete();
        return ['ok' => true];
    }

    public function updateNeed(Request $r, int $id)
    {
        $u = $this->manager();
        $n = CollectionItem::with('product')->where('school_id', $u->school_id)->where('kind', 'kebutuhan')->findOrFail($id);
        $d = $r->validate(['status' => 'required|in:baru,dibeli,ditolak', 'note' => 'nullable|string|max:255']);
        $n->update(['status' => $d['status']]);
        InboxNotification::send($n->user_id, 'Usulan materi '.($d['status'] === 'dibeli' ? 'sudah dibeli sekolah' : ($d['status'] === 'ditolak' ? 'tidak disetujui' : 'diperbarui')), $n->product->title.(! empty($d['note']) ? ' — '.$d['note'] : ''), '/materi/'.$n->product->slug);
        return ['ok' => true];
    }

    public function updateTeacher(Request $r, int $id)
    {
        $u = $this->manager();
        $t = User::where('school_id', $u->school_id)->findOrFail($id);
        $this->ensure($t->id !== $u->id, 'mengubah akun sendiri di sini');
        $d = $r->validate(['status' => 'sometimes|in:aktif,nonaktif', 'remove' => 'sometimes|boolean']);
        if (! empty($d['remove'])) {
            $t->update(['school_id' => null, 'school_role' => null]);
            AuditEvent::log('guru_dikeluarkan', $t, ['school_id' => $u->school_id]);
        } elseif (isset($d['status'])) {
            $t->update(['status' => $d['status']]);
            AuditEvent::log('guru_status', $t, ['status' => $d['status']]);
        }
        return ['ok' => true];
    }
}
