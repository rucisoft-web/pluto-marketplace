<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditEvent;
use App\Models\CreatorProfile;
use App\Models\DownloadLog;
use App\Models\EducationLevel;
use App\Models\Grade;
use App\Models\InboxNotification;
use App\Models\LicensePolicy;
use App\Models\MediaVersion;
use App\Models\ModerationCase;
use App\Models\Order;
use App\Models\PaymentEvent;
use App\Models\Payout;
use App\Models\Product;
use App\Models\School;
use App\Models\Setting;
use App\Models\Subject;
use App\Models\TaxonomyAlias;
use App\Models\Topic;
use App\Models\User;
use App\Models\VocationalField;
use App\Services\Commerce;
use App\Services\Taxonomy;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AdminController extends Controller
{
    private function admin(): User
    {
        $u = $this->user();
        $this->ensure($u->isAdmin(), 'mengakses administrasi marketplace');
        return $u;
    }

    public function overview()
    {
        $this->admin();
        $from = now()->subDays(29)->startOfDay();
        $paid = Order::where('status', 'lunas')->where('paid_at', '>=', $from)->get();
        $series = [];
        for ($d = $from->copy(); $d->lte(now()); $d->addDay()) {
            $series[$d->toDateString()] = ['day' => $d->toDateString(), 'orders' => 0, 'revenue' => 0];
        }
        foreach ($paid as $o) {
            $k = $o->paid_at->toDateString();
            if (isset($series[$k])) {
                $series[$k]['orders']++;
                $series[$k]['revenue'] += $o->total;
            }
        }
        $commission = (int) -\App\Models\SellerLedger::where('kind', 'komisi')->where('created_at', '>=', $from)->sum('amount');
        return [
            'counts' => [
                'products_live' => Product::where('status', 'tayang')->count(), 'in_curation' => MediaVersion::where('status', 'kurasi')->count(),
                'creators' => User::where('role', 'guru')->count(), 'schools' => School::count(), 'buyers' => User::where('role', 'pembeli')->count() + User::where('school_role', 'pengelola')->count(),
                'orders_paid_30' => $paid->count(), 'revenue_30' => (int) $paid->sum('total'), 'commission_30' => $commission,
                'payouts_pending' => Payout::whereIn('status', ['diminta', 'diproses'])->count(), 'cases_open' => ModerationCase::whereIn('status', ['baru', 'diproses'])->count(),
                'creators_pending' => CreatorProfile::where('verification', 'menunggu')->count(),
                'downloads_30' => DownloadLog::where('result', 'berhasil')->where('created_at', '>=', $from)->count(),
                'downloads_denied_30' => DownloadLog::where('result', 'ditolak')->where('created_at', '>=', $from)->count(),
            ],
            'series' => array_values($series),
            'by_level' => EducationLevel::orderBy('sort')->get()->map(fn ($l) => ['code' => $l->code, 'count' => Product::where('status', 'tayang')->where('education_level_id', $l->id)->count()]),
        ];
    }

    // ------------------------------------------------------------------ taksonomi (MK-TX-04/05)

    public function taxonomy()
    {
        $this->admin();
        return Taxonomy::tree(true) + ['usage' => Product::selectRaw('subject_id, count(*) n')->groupBy('subject_id')->pluck('n', 'subject_id')];
    }

    public function saveLevel(Request $r, ?int $id = null)
    {
        $this->admin();
        $d = $r->validate(['code' => ['required', 'string', 'max:10', Rule::unique('education_levels', 'code')->ignore($id)], 'name' => 'required|string|max:60', 'description' => 'nullable|string|max:255', 'sort' => 'integer', 'active' => 'boolean']);
        $l = $id ? tap(EducationLevel::findOrFail($id))->update($d) : EducationLevel::create($d);
        Taxonomy::flush();
        AuditEvent::log('taksonomi_jenjang', $l, $d);
        return $l;
    }

    public function saveGrade(Request $r, ?int $id = null)
    {
        $this->admin();
        $d = $r->validate(['education_level_id' => 'required|exists:education_levels,id', 'number' => 'required|integer|min:1|max:13', 'name' => 'required|string|max:40', 'phase' => 'nullable|string|max:4', 'active' => 'boolean']);
        $g = $id ? tap(Grade::findOrFail($id))->update($d) : Grade::create($d);
        Taxonomy::flush();
        AuditEvent::log('taksonomi_kelas', $g, $d);
        return $g;
    }

    /** Simpan mapel. Bila nama/kode berubah, nama & kode lama otomatis menjadi alias (AT-11). */
    public function saveSubject(Request $r, ?int $id = null)
    {
        $this->admin();
        $d = $r->validate([
            'education_level_id' => 'required|exists:education_levels,id', 'name' => 'required|string|max:160',
            'code' => 'nullable|string|max:60', 'group' => 'required|in:'.implode(',', array_keys(Taxonomy::GROUPS)),
            'parent_id' => 'nullable|exists:subjects,id', 'vocational_field_id' => 'nullable|exists:vocational_fields,id',
            'grade_from' => 'nullable|integer|min:1|max:13', 'grade_to' => 'nullable|integer|min:1|max:13', 'curriculum' => 'nullable|string|max:60',
            'taxonomy_version' => 'nullable|string|max:20', 'sort' => 'nullable|integer', 'active' => 'boolean', 'keep_alias' => 'boolean',
        ]);
        $d['code'] = Str::slug($d['code'] ?: $d['name']);
        $dup = Subject::where('education_level_id', $d['education_level_id'])->where('code', $d['code'])->when($id, fn ($q) => $q->where('id', '!=', $id))->exists();
        if ($dup) {
            throw ValidationException::withMessages(['code' => 'Kode mapel sudah dipakai di jenjang ini.']);
        }
        $keep = $d['keep_alias'] ?? true;
        unset($d['keep_alias']);
        foreach (['curriculum' => 'Kurikulum Merdeka', 'taxonomy_version' => '2025.1', 'sort' => 0] as $k => $def) {
            $d[$k] ??= $def;
        }
        if ($id) {
            $s = Subject::findOrFail($id);
            if ($keep && ($s->name !== $d['name'] || $s->code !== $d['code'])) {
                TaxonomyAlias::create(['target_type' => 'subject', 'target_id' => $s->id, 'alias' => $s->name, 'alias_code' => $s->code,
                    'note' => 'Nama lama sebelum diganti menjadi "'.$d['name'].'" ('.now()->format('d-m-Y').')', 'taxonomy_version' => $s->taxonomy_version]);
            }
            $s->update($d);
        } else {
            $s = Subject::create($d);
        }
        Taxonomy::flush();
        AuditEvent::log('taksonomi_mapel', $s, $d);
        return $s;
    }

    public function saveTopic(Request $r, ?int $id = null)
    {
        $this->admin();
        $d = $r->validate(['subject_id' => 'required|exists:subjects,id', 'grade_id' => 'nullable|exists:grades,id', 'name' => 'required|string|max:160', 'keywords' => 'nullable|string|max:255', 'active' => 'boolean']);
        $d['slug'] = Str::slug($d['name']);
        $t = $id ? tap(Topic::findOrFail($id))->update($d) : Topic::create($d);
        Taxonomy::flush();
        AuditEvent::log('taksonomi_topik', $t, $d);
        return $t;
    }

    public function saveVocational(Request $r, ?int $id = null)
    {
        $this->admin();
        $d = $r->validate(['parent_id' => 'nullable|exists:vocational_fields,id', 'kind' => 'required|in:bidang,program,konsentrasi', 'name' => 'required|string|max:160',
            'code' => ['required', 'string', 'max:40', Rule::unique('vocational_fields', 'code')->ignore($id)], 'years' => 'integer|min:3|max:4', 'active' => 'boolean']);
        $v = $id ? tap(VocationalField::findOrFail($id))->update($d) : VocationalField::create($d);
        Taxonomy::flush();
        AuditEvent::log('taksonomi_keahlian', $v, $d);
        return $v;
    }

    public function saveAlias(Request $r)
    {
        $this->admin();
        $d = $r->validate(['target_type' => 'required|in:subject,topic', 'target_id' => 'required|integer', 'alias' => 'required|string|max:160', 'note' => 'nullable|string|max:255']);
        $a = TaxonomyAlias::create($d + ['alias_code' => Str::slug($d['alias'])]);
        Taxonomy::flush();
        AuditEvent::log('taksonomi_alias', $a, $d);
        return $a;
    }

    public function deleteAlias(int $id)
    {
        $this->admin();
        TaxonomyAlias::where('id', $id)->delete();
        Taxonomy::flush();
        return ['ok' => true];
    }

    // ------------------------------------------------------------------ pengguna, sekolah, kreator

    public function users(Request $r)
    {
        $this->admin();
        $q = User::with(['school', 'creatorProfile'])->orderBy('name');
        if ($r->filled('q')) {
            $like = '%'.$r->q.'%';
            $q->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('email', 'like', $like));
        }
        if ($r->filled('role')) {
            $r->role === 'sekolah' ? $q->where('school_role', 'pengelola') : $q->where('role', $r->role);
        }
        return $q->limit(300)->get()->map(fn ($u) => ['id' => $u->id, 'name' => $u->name, 'email' => $u->email, 'role' => $u->role, 'role_label' => $u->roleLabel(), 'status' => $u->status,
            'school_id' => $u->school_id, 'school' => $u->school?->name, 'school_role' => $u->school_role, 'last_login_at' => $u->last_login_at?->toIso8601String(),
            'creator' => $u->creatorProfile ? ['verification' => $u->creatorProfile->verification, 'slug' => $u->creatorProfile->slug, 'bank' => $u->creatorProfile->bank_name, 'account' => $u->creatorProfile->maskedAccount(), 'has_npwp' => (bool) $u->creatorProfile->npwp] : null]);
    }

    public function saveUser(Request $r, ?int $id = null)
    {
        $admin = $this->admin();
        $d = $r->validate([
            'name' => 'required|string|max:120', 'email' => ['required', 'email', 'max:190', Rule::unique('users', 'email')->ignore($id)],
            'role' => 'required|in:admin,kurator,guru,pembeli', 'status' => 'required|in:aktif,nonaktif',
            'school_id' => 'nullable|exists:schools,id', 'school_role' => 'nullable|in:pengelola,guru', 'password' => $id ? 'nullable|string|min:8' : 'required|string|min:8',
        ]);
        if ($id === $admin->id && ($d['role'] !== 'admin' || $d['status'] !== 'aktif')) {
            throw ValidationException::withMessages(['role' => 'Anda tidak dapat menurunkan peran atau menonaktifkan akun sendiri.']);
        }
        if (empty($d['school_id'])) {
            $d['school_role'] = null;
        }
        if (empty($d['password'])) {
            unset($d['password']);
        }
        $d['email'] = strtolower($d['email']);
        $u = $id ? tap(User::findOrFail($id))->update($d) : User::create($d);
        if ($u->role === 'guru' && ! $u->creatorProfile) {
            CreatorProfile::create(['user_id' => $u->id, 'display_name' => $u->name, 'slug' => Str::slug($u->name).'-'.$u->id, 'affiliation' => $u->school?->name]);
        }
        AuditEvent::log($id ? 'pengguna_diubah' : 'pengguna_dibuat', $u, collect($d)->except('password')->all(), $admin);
        return ['id' => $u->id];
    }

    public function verifyCreator(Request $r, int $userId)
    {
        $admin = $this->admin();
        $d = $r->validate(['verification' => 'required|in:terverifikasi,ditolak,menunggu,belum', 'note' => 'nullable|string|max:255']);
        $p = CreatorProfile::where('user_id', $userId)->firstOrFail();
        $p->update(['verification' => $d['verification'], 'verified_at' => $d['verification'] === 'terverifikasi' ? now() : null]);
        InboxNotification::send($userId, 'Verifikasi kreator: '.$d['verification'], $d['note'] ?? null, '/akun/profil-kreator');
        AuditEvent::log('verifikasi_kreator', $p, $d, $admin);
        return ['ok' => true];
    }

    public function schools()
    {
        $this->admin();
        return School::withCount(['members', 'devices', 'entitlements'])->orderBy('jenjang')->orderBy('name')->get();
    }

    public function saveSchool(Request $r, ?int $id = null)
    {
        $this->admin();
        $d = $r->validate([
            'name' => 'required|string|max:190', 'npsn' => ['nullable', 'string', 'max:20', Rule::unique('schools', 'npsn')->ignore($id)], 'jenjang' => 'required|in:SD,SMP,SMA,SMK',
            'city' => 'nullable|string|max:100', 'province' => 'nullable|string|max:100', 'address' => 'nullable|string|max:255', 'curriculum' => 'nullable|string|max:60',
            'verified' => 'boolean', 'status' => 'in:aktif,nonaktif',
        ]);
        $d['curriculum'] ??= 'Kurikulum Merdeka';
        if ($id) {
            $s = tap(School::findOrFail($id))->update($d);
        } else {
            $s = School::create($d + ['join_code' => strtoupper(Str::random(8))]);
        }
        AuditEvent::log($id ? 'sekolah_diubah' : 'sekolah_dibuat', $s, $d);
        return $s;
    }

    // ------------------------------------------------------------------ lisensi & biaya (MK-SL-04)

    public function licenses()
    {
        $this->admin();
        return LicensePolicy::orderBy('id')->get();
    }

    public function saveLicense(Request $r, int $id)
    {
        $admin = $this->admin();
        $pol = LicensePolicy::findOrFail($id);
        $d = $r->validate(['name' => 'required|string|max:80', 'summary' => 'required|string|max:500', 'terms' => 'required|string|max:5000', 'device_limit' => 'nullable|integer|min:1|max:1000',
            'duration_days' => 'nullable|integer|min:1|max:3650', 'upgrade_policy' => 'nullable|string|max:255', 'active' => 'boolean']);
        $termsChanged = $pol->terms !== $d['terms'] || $pol->device_limit != ($d['device_limit'] ?? null) || $pol->duration_days != ($d['duration_days'] ?? null);
        if ($termsChanged) {
            $d['version'] = $pol->version + 1; // pesanan lama menyimpan snapshot versi sebelumnya
        }
        $pol->update($d);
        AuditEvent::log('lisensi_diubah', $pol, $d, $admin);
        return $pol;
    }

    public function settings()
    {
        $this->admin();
        return Setting::all_() + ['gateway' => config('marketplace.payment_gateway'), 'webhook_secret_set' => (bool) config('marketplace.webhook_secret')];
    }

    public function saveSettings(Request $r)
    {
        $admin = $this->admin();
        $d = $r->validate([
            'commission_percent' => 'required|numeric|min:0|max:90', 'payment_fee_percent' => 'required|numeric|min:0|max:20', 'admin_fee' => 'required|integer|min:0|max:100000',
            'hold_days' => 'required|integer|min:0|max:120', 'payout_minimum' => 'required|integer|min:0|max:100000000', 'order_expiry_hours' => 'required|integer|min:1|max:720',
            'paid_enabled' => 'required|boolean', 'tax_note' => 'nullable|string|max:500',
        ]);
        $old = Setting::all_();
        foreach ($d as $k => $v) {
            Setting::put($k, is_bool($v) ? ($v ? '1' : '0') : $v);
        }
        AuditEvent::log('konfigurasi_biaya', null, ['lama' => $old, 'baru' => $d, 'catatan' => 'Berlaku prospektif untuk pesanan berikutnya.'], $admin);
        return Setting::all_();
    }

    // ------------------------------------------------------------------ transaksi & pencairan

    public function orders(Request $r)
    {
        $this->admin();
        $q = Order::with(['buyer', 'school', 'items'])->orderByDesc('id');
        if ($r->filled('status')) {
            $q->where('status', $r->status);
        }
        if ($r->filled('q')) {
            $q->where('code', 'like', '%'.$r->q.'%');
        }
        return $q->limit(300)->get()->map(fn ($o) => ['code' => $o->code, 'status' => $o->status, 'total' => $o->total, 'buyer' => $o->buyer->name, 'school' => $o->school?->name,
            'items' => $o->items->map(fn ($i) => $i->title.' · '.$i->license_snapshot['name'])->implode('; '), 'gateway' => $o->gateway, 'paid_at' => $o->paid_at?->toIso8601String(), 'created_at' => $o->created_at->toIso8601String()]);
    }

    public function order(string $code)
    {
        $this->admin();
        $o = Order::with(['buyer', 'school', 'items.entitlement', 'events'])->where('code', $code)->firstOrFail();
        return ['order' => $o, 'audit' => AuditEvent::with('actor')->where('subject_type', 'Order')->where('subject_id', $o->id)->orderBy('id')->get()];
    }

    public function refund(Request $r, string $code)
    {
        $admin = $this->admin();
        $d = $r->validate(['reason' => 'required|string|min:5|max:1000']);
        Commerce::refund(Order::where('code', $code)->firstOrFail(), $admin, $d['reason']);
        return ['ok' => true];
    }

    public function paymentEvents()
    {
        $this->admin();
        return PaymentEvent::with('order:id,code')->orderByDesc('id')->limit(200)->get();
    }

    public function payouts()
    {
        $this->admin();
        return Payout::with('creator')->orderByRaw("FIELD(status,'diminta','diproses','gagal','ditransfer')")->orderByDesc('id')->get()
            ->map(fn ($p) => $p->toArray() + ['creator_name' => $p->creator->name, 'balance' => Commerce::balance($p->creator_id)]);
    }

    public function processPayout(Request $r, int $id)
    {
        $admin = $this->admin();
        $d = $r->validate(['status' => 'required|in:diproses,ditransfer,gagal', 'reference' => 'nullable|string|max:80', 'note' => 'nullable|string|max:500']);
        if ($d['status'] === 'ditransfer' && empty($d['reference'])) {
            throw ValidationException::withMessages(['reference' => 'Isi nomor referensi transfer.']);
        }
        Commerce::processPayout(Payout::findOrFail($id), $admin, $d['status'], $d['reference'] ?? null, $d['note'] ?? null);
        return ['ok' => true];
    }

    public function audit(Request $r)
    {
        $this->admin();
        $q = AuditEvent::with('actor')->orderByDesc('id');
        if ($r->filled('action')) {
            $q->where('action', 'like', $r->action.'%');
        }
        if ($r->filled('subject_type')) {
            $q->where('subject_type', $r->subject_type);
        }
        return $q->limit(300)->get()->map(fn ($a) => ['id' => $a->id, 'action' => $a->action, 'actor' => $a->actor?->name ?? 'Sistem', 'subject' => $a->subject_type ? $a->subject_type.' #'.$a->subject_id : null, 'data' => $a->data, 'ip' => $a->ip, 'at' => $a->created_at?->toIso8601String()]);
    }

    public function downloads()
    {
        $this->admin();
        return DownloadLog::with(['user', 'product'])->orderByDesc('id')->limit(300)->get()
            ->map(fn ($d) => ['id' => $d->id, 'user' => $d->user?->name, 'product' => $d->product?->title, 'kind' => $d->kind, 'result' => $d->result, 'reason' => $d->reason, 'ip' => $d->ip, 'at' => $d->created_at->toIso8601String()]);
    }

    public function products(Request $r)
    {
        $this->admin();
        $q = Product::with(['creator', 'level', 'grade', 'subject'])->orderByDesc('updated_at');
        if ($r->filled('status')) {
            $q->where('status', $r->status);
        }
        return $q->limit(300)->get()->map(fn ($p) => ['id' => $p->id, 'slug' => $p->slug, 'title' => $p->title, 'status' => $p->status, 'creator' => $p->creator->name,
            'tax' => trim(($p->level?->code ?? '').' '.($p->grade?->name ?? '').' · '.($p->subject?->name ?? '')), 'price_min' => $p->price_min, 'is_free' => $p->is_free,
            'acquisitions' => $p->acquisitions, 'views' => $p->views, 'latest_version_id' => $p->latest_version_id, 'published_version_id' => $p->published_version_id]);
    }
}
