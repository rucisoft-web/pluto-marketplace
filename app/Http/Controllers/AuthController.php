<?php

namespace App\Http\Controllers;

use App\Models\AuditEvent;
use App\Models\CreatorProfile;
use App\Models\School;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

class AuthController extends Controller
{
    public function showLogin()
    {
        return view('auth.login', ['demo' => $this->demoAccounts()]);
    }

    /** Akun data contoh untuk panel "Coba sebagai…" (hanya bila PLUTO_DEMO_LOGIN=true). */
    private function demoAccounts(): ?array
    {
        if (! config('marketplace.demo_login')) {
            return null;
        }
        $labels = ['admin' => 'Admin marketplace', 'kurator' => 'Kurator', 'guru' => 'Guru/kreator', 'sekolah' => 'Pembeli sekolah', 'pembeli' => 'Pembeli individu'];
        $users = User::with(['school', 'creatorProfile'])->where('status', 'aktif')
            ->where(function ($q) {
                foreach (config('marketplace.demo_domains') as $d) {
                    $q->orWhere('email', 'like', '%@'.$d);
                }
            })->orderBy('name')->get();
        $rows = [];
        $entries = [];
        foreach ($users as $u) {
            // pengelola sekolah yang juga guru tampil di dua peran
            if ($u->isSchoolBuyer()) {
                $entries[] = [$u, 'sekolah'];
            }
            if (! $u->isSchoolBuyer() || $u->role === 'guru') {
                $entries[] = [$u, $u->role];
            }
        }
        foreach ($entries as [$u, $key]) {
            if (! isset($labels[$key])) {
                continue;
            }
            $note = match ($key) {
                'admin' => 'Taksonomi, transaksi, pencairan',
                'kurator' => 'Antrean kurasi & aduan',
                'guru' => ($u->school?->name ?? 'Kreator mandiri').' · '.$u->products()->where('status', 'tayang')->count().' karya tayang',
                'sekolah' => 'Pengelola '.$u->school?->name,
                default => 'Pembeli perorangan',
            };
            $rows[] = ['role' => $key, 'name' => $u->name, 'email' => $u->email, 'school' => $note];
        }
        if (! $rows) {
            return null;
        }
        $roles = [];
        foreach ($labels as $k => $l) {
            $n = count(array_filter($rows, fn ($r) => $r['role'] === $k));
            if ($n) {
                $roles[] = ['key' => $k, 'label' => $l, 'count' => $n];
            }
        }
        return ['roles' => $roles, 'accounts' => $rows, 'password' => config('marketplace.demo_password')];
    }

    public function login(Request $r)
    {
        $data = $r->validate(['email' => 'required|email', 'password' => 'required']);
        if (! Auth::attempt(['email' => strtolower($data['email']), 'password' => $data['password'], 'status' => 'aktif'], $r->boolean('remember'))) {
            AuditEvent::log('masuk_gagal', null, ['email' => $data['email']]);
            return back()->withErrors(['email' => 'Email atau kata sandi salah, atau akun belum aktif.'])->onlyInput('email');
        }
        $r->session()->regenerate();
        $u = Auth::user();
        $u->forceFill(['last_login_at' => now()])->save();
        AuditEvent::log('masuk', $u, [], $u);
        return redirect()->intended('/akun');
    }

    public function showRegister()
    {
        return view('auth.register');
    }

    public function register(Request $r)
    {
        $data = $r->validate([
            'name' => 'required|string|max:120',
            'email' => 'required|email|max:190|unique:users,email',
            'password' => ['required', 'confirmed', Password::min(8)],
            'kind' => 'required|in:guru,pembeli',
            'join_code' => 'nullable|string|max:16',
        ], [
            'email.unique' => 'Email ini sudah terdaftar.',
            'password.confirmed' => 'Konfirmasi kata sandi tidak sama.',
        ]);
        $school = null;
        if (! empty($data['join_code'])) {
            $school = School::where('join_code', strtoupper(trim($data['join_code'])))->where('status', 'aktif')->first();
            if (! $school) {
                return back()->withErrors(['join_code' => 'Kode sekolah tidak ditemukan. Kosongkan bila Anda tidak mewakili sekolah.'])->withInput();
            }
        }
        $u = DB::transaction(function () use ($data, $school) {
            $u = User::create(['name' => $data['name'], 'email' => strtolower($data['email']), 'password' => $data['password'], 'role' => $data['kind'],
                'school_id' => $school?->id, 'school_role' => $school ? 'guru' : null, 'status' => 'aktif']);
            if ($data['kind'] === 'guru') {
                CreatorProfile::create(['user_id' => $u->id, 'display_name' => $u->name, 'slug' => $this->slug($u->name), 'affiliation' => $school?->name]);
            }
            AuditEvent::log('daftar', $u, ['school_id' => $school?->id, 'kind' => $data['kind']], $u);
            return $u;
        });
        Auth::login($u);
        $r->session()->regenerate();
        return redirect('/akun');
    }

    private function slug(string $name): string
    {
        $base = Str::slug(preg_replace('/,.*$/', '', $name)) ?: 'kreator';
        $s = $base;
        $i = 2;
        while (CreatorProfile::where('slug', $s)->exists()) {
            $s = $base.'-'.$i++;
        }
        return $s;
    }

    public function logout(Request $r)
    {
        Auth::logout();
        $r->session()->invalidate();
        $r->session()->regenerateToken();
        return redirect('/');
    }
}
