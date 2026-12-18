<?php

use App\Models\Order;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schedule;

// Untuk cPanel: cron menjalankan "php artisan schedule:run" tiap menit.
Schedule::command('queue:work --stop-when-empty --max-time=55 --tries=1')->everyMinute()->withoutOverlapping();
// Pesanan yang tidak dibayar hingga batas waktu menjadi kedaluwarsa.
Schedule::call(fn () => Order::where('status', 'menunggu')->where('expires_at', '<', now())->update(['status' => 'kedaluwarsa']))->everyFiveMinutes();

// php artisan pluto:admin admin@rucisoft.id "Nama Admin"
Artisan::command('pluto:admin {email} {name?}', function (string $email, ?string $name = null) {
    $password = $this->secret('Kata sandi baru (min. 8 karakter)');
    if (! $password || strlen($password) < 8) {
        $this->error('Kata sandi minimal 8 karakter.');
        return 1;
    }
    if ($password !== $this->secret('Ulangi kata sandi')) {
        $this->error('Kata sandi tidak sama.');
        return 1;
    }
    $user = User::firstOrNew(['email' => strtolower($email)]);
    $user->name = $name ?: ($user->name ?: 'Admin Marketplace');
    $user->password = Hash::make($password);
    $user->status = 'aktif';
    $user->role = 'admin';
    $user->save();
    $this->info(($user->wasRecentlyCreated ? 'Admin dibuat: ' : 'Admin diperbarui: ').$user->email);
    return 0;
})->purpose('Buat atau perbarui akun admin Pluto Marketplace');
