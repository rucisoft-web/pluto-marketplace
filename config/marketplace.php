<?php

return [
    // Panel "Coba sebagai…" di halaman masuk. Matikan (false) setelah masa uji coba selesai.
    'demo_login' => (bool) env('PLUTO_DEMO_LOGIN', false),
    'demo_password' => env('PLUTO_DEMO_PASSWORD', 'PlutoDemo2026'),
    'demo_domains' => ['pluto-demo.id', 'sdnharapan.sch.id', 'sdcendekia.sch.id', 'sdntunas.sch.id', 'smpcahaya.sch.id', 'smabina.sch.id', 'smkkarya.sch.id'],

    // Versi Pluto Player terbaru yang beredar (paket yang membutuhkan versi lebih baru ditolak)
    'latest_player_version' => env('PLUTO_PLAYER_LATEST', '1.0'),
    'player_url' => env('PLUTO_PLAYER_URL', 'https://studio.pluto-edukasi.com/player'),
    'studio_url' => env('PLUTO_STUDIO_URL', 'https://studio.pluto-edukasi.com'),

    'package_max_mb' => (int) env('MARKETPLACE_PACKAGE_MAX_MB', 1024),
    'package_max_files' => 2000,
    'image_max_mb' => 5,
    'preview_max_pages' => (int) env('MARKETPLACE_PREVIEW_MAX_PAGES', 3),

    // Masa berlaku tautan unduh sementara (menit)
    'download_link_minutes' => 10,

    // Gateway pembayaran: "simulasi" (uji coba, tanpa uang nyata). Adaptor lain ditambahkan di app/Services/Payments.
    'payment_gateway' => env('PAYMENT_GATEWAY', 'simulasi'),
    // Rahasia tanda tangan webhook (HMAC-SHA256). Wajib diganti di produksi.
    'webhook_secret' => env('PAYMENT_WEBHOOK_SECRET', ''),
];
