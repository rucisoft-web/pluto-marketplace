<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tabel Pluto Marketplace (spesifikasi bagian 10).
 */
return new class extends Migration
{
    public function up(): void
    {
        // ---------------------------------------------------------- sekolah & kreator
        Schema::create('schools', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('npsn', 20)->nullable()->unique();
            $t->string('jenjang', 10); // SD | SMP | SMA | SMK
            $t->string('city', 100)->nullable();
            $t->string('province', 100)->nullable();
            $t->string('address')->nullable();
            $t->string('curriculum', 60)->default('Kurikulum Merdeka');
            $t->string('join_code', 16)->unique();
            $t->boolean('verified')->default(false);
            $t->string('status', 20)->default('aktif');
            $t->timestamps();
        });

        Schema::create('school_devices', function (Blueprint $t) {
            $t->id();
            $t->foreignId('school_id')->constrained()->cascadeOnDelete();
            $t->string('name', 120);            // mis. IFP Kelas 4A
            $t->string('brand', 80)->nullable();
            $t->string('os', 40)->default('Android');
            $t->string('player_version', 10)->default('1.0');
            $t->string('location', 120)->nullable();
            $t->string('status', 20)->default('aktif'); // aktif | dipindah | rusak
            $t->text('note')->nullable();
            $t->timestamps();
        });

        Schema::create('creator_profiles', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $t->string('display_name', 120);
            $t->string('slug', 140)->unique();
            $t->string('affiliation', 160)->nullable();
            $t->text('bio')->nullable();
            $t->string('portfolio_url')->nullable();
            $t->string('bank_name', 60)->nullable();
            $t->string('bank_account_name', 120)->nullable();
            $t->string('bank_account_no', 40)->nullable();
            $t->string('npwp', 30)->nullable();
            $t->string('verification', 20)->default('belum'); // belum | menunggu | terverifikasi | ditolak
            $t->timestamp('verified_at')->nullable();
            $t->timestamps();
        });

        // ---------------------------------------------------------- taksonomi
        Schema::create('education_levels', function (Blueprint $t) {
            $t->id();
            $t->string('code', 10)->unique();   // SD, SMP, SMA, SMK
            $t->string('name', 60);             // SD/MI
            $t->string('description')->nullable();
            $t->unsignedSmallInteger('sort')->default(0);
            $t->boolean('active')->default(true);
            $t->timestamps();
        });

        Schema::create('grades', function (Blueprint $t) {
            $t->id();
            $t->foreignId('education_level_id')->constrained()->cascadeOnDelete();
            $t->unsignedTinyInteger('number');
            $t->string('name', 40);
            $t->string('phase', 4)->nullable();
            $t->boolean('active')->default(true);
            $t->unique(['education_level_id', 'number']);
            $t->timestamps();
        });

        Schema::create('vocational_fields', function (Blueprint $t) {
            $t->id();
            $t->foreignId('parent_id')->nullable()->constrained('vocational_fields')->cascadeOnDelete();
            // bidang | program | konsentrasi
            $t->string('kind', 20);
            $t->string('code', 40)->unique();
            $t->string('name', 160);
            $t->unsignedTinyInteger('years')->default(3);
            $t->boolean('active')->default(true);
            $t->timestamps();
        });

        Schema::create('subjects', function (Blueprint $t) {
            $t->id();
            $t->foreignId('education_level_id')->constrained()->cascadeOnDelete();
            $t->foreignId('parent_id')->nullable()->constrained('subjects')->nullOnDelete();
            $t->foreignId('vocational_field_id')->nullable()->constrained('vocational_fields')->nullOnDelete();
            $t->string('code', 60);
            $t->string('name', 160);
            // umum | agama | pilihan | muatan_lokal | kejuruan_dasar | kejuruan_konsentrasi | pkl
            $t->string('group', 30)->default('umum');
            $t->unsignedTinyInteger('grade_from')->nullable();
            $t->unsignedTinyInteger('grade_to')->nullable();
            $t->string('curriculum', 60)->default('Kurikulum Merdeka');
            $t->string('taxonomy_version', 20)->default('2025.1');
            $t->unsignedSmallInteger('sort')->default(0);
            $t->boolean('active')->default(true);
            $t->unique(['education_level_id', 'code']);
            $t->timestamps();
        });

        Schema::create('topics', function (Blueprint $t) {
            $t->id();
            $t->foreignId('subject_id')->constrained()->cascadeOnDelete();
            $t->foreignId('grade_id')->nullable()->constrained()->nullOnDelete();
            $t->string('name', 160);
            $t->string('slug', 180);
            $t->string('keywords')->nullable();
            $t->boolean('active')->default(true);
            $t->timestamps();
        });

        Schema::create('taxonomy_aliases', function (Blueprint $t) {
            $t->id();
            $t->string('target_type', 20); // subject | topic | level
            $t->unsignedBigInteger('target_id');
            $t->string('alias', 160);
            $t->string('alias_code', 60)->nullable();
            $t->string('note')->nullable();
            $t->string('taxonomy_version', 20)->nullable();
            $t->index(['target_type', 'target_id']);
            $t->index('alias_code');
            $t->timestamps();
        });

        // ---------------------------------------------------------- lisensi
        Schema::create('license_policies', function (Blueprint $t) {
            $t->id();
            $t->string('code', 30)->unique();   // gratis | sekolah | individu | perangkat | langganan
            $t->string('name', 80);
            $t->string('scope', 20);            // internal | sekolah | individu | perangkat
            $t->text('summary');
            $t->text('terms');
            $t->unsignedSmallInteger('device_limit')->nullable();
            $t->unsignedSmallInteger('duration_days')->nullable(); // null = tanpa batas
            $t->string('upgrade_policy')->nullable();
            $t->boolean('paid')->default(true);
            $t->boolean('active')->default(true);
            $t->string('stage', 20)->default('pilot'); // pilot | berikutnya
            $t->unsignedSmallInteger('version')->default(1);
            $t->timestamps();
        });

        // ---------------------------------------------------------- produk & versi
        Schema::create('products', function (Blueprint $t) {
            $t->id();
            $t->foreignId('creator_id')->constrained('users');
            $t->foreignId('school_id')->nullable()->constrained()->nullOnDelete();
            $t->string('slug', 190)->unique();
            $t->string('media_id', 80)->nullable()->index();
            // draf | kurasi | revisi | ditolak | tayang | ditangguhkan | ditarik | diarsipkan
            $t->string('status', 20)->default('draf')->index();
            $t->unsignedBigInteger('published_version_id')->nullable();
            $t->unsignedBigInteger('latest_version_id')->nullable();
            // ringkasan publik (disalin dari versi terbit)
            $t->string('title')->nullable();
            $t->string('short_description', 300)->nullable();
            $t->foreignId('education_level_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('grade_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('subject_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('topic_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('vocational_field_id')->nullable()->constrained('vocational_fields')->nullOnDelete();
            $t->boolean('is_free')->default(true);
            $t->unsignedInteger('price_min')->default(0);
            $t->json('interaction_types')->nullable();
            $t->boolean('has_video')->default(false);
            $t->string('cover_path')->nullable();
            $t->unsignedInteger('views')->default(0);
            $t->unsignedInteger('previews')->default(0);
            $t->unsignedInteger('acquisitions')->default(0);
            $t->decimal('rating_avg', 3, 2)->default(0);
            $t->unsignedInteger('rating_count')->default(0);
            $t->timestamp('published_at')->nullable();
            $t->timestamps();
            if (in_array(Schema::getConnection()->getDriverName(), ['mysql', 'mariadb', 'pgsql'], true)) {
                $t->fullText(['title', 'short_description']);
            }
        });

        Schema::create('media_versions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('product_id')->constrained()->cascadeOnDelete();
            $t->unsignedInteger('number');
            $t->string('label', 20);            // 1.0, 1.1, ...
            $t->string('source', 20);           // unggah | studio
            // draf | validasi_gagal | kurasi | revisi | ditolak | disetujui | terbit | diganti | ditarik
            $t->string('status', 20)->default('draf')->index();
            // paket
            $t->string('package_key')->nullable();
            $t->string('package_hash', 64)->nullable();
            $t->unsignedBigInteger('package_size')->nullable();
            $t->string('original_name')->nullable();
            $t->json('manifest')->nullable();
            $t->string('schema_version', 10)->nullable();
            $t->string('min_player_version', 10)->nullable();
            $t->unsignedSmallInteger('page_count')->default(0);
            $t->unsignedSmallInteger('activity_count')->default(0);
            $t->unsignedSmallInteger('video_count')->default(0);
            $t->unsignedInteger('video_seconds')->default(0);
            $t->unsignedSmallInteger('audio_count')->default(0);
            $t->json('interaction_types')->nullable();
            $t->json('page_index')->nullable();  // [{id,title,kind,activities:[template]}]
            $t->json('validation')->nullable();  // {passed, findings:[...], checked_at}
            // metadata katalog
            $t->string('title')->nullable();
            $t->string('short_description', 300)->nullable();
            $t->longText('description')->nullable();
            $t->foreignId('education_level_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('grade_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('subject_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('topic_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('vocational_field_id')->nullable()->constrained('vocational_fields')->nullOnDelete();
            $t->json('extra_classifications')->nullable(); // [{grade_id, subject_id}]
            $t->json('objectives')->nullable();
            $t->unsignedSmallInteger('duration_minutes')->nullable();
            $t->string('language', 30)->default('Bahasa Indonesia');
            $t->string('keywords')->nullable();
            // hak & sumber
            $t->boolean('rights_declared')->default(false);
            $t->text('rights_note')->nullable();
            $t->json('sources')->nullable();
            $t->json('third_party_assets')->nullable();
            $t->text('school_role')->nullable();
            // pratinjau
            $t->json('preview_pages')->nullable();   // ["page-01","page-03"]
            $t->string('preview_note')->nullable();
            $t->text('changelog')->nullable();
            $t->timestamp('submitted_at')->nullable();
            $t->timestamp('decided_at')->nullable();
            $t->timestamp('published_at')->nullable();
            $t->unique(['product_id', 'number']);
            $t->timestamps();
        });

        Schema::create('product_images', function (Blueprint $t) {
            $t->id();
            $t->foreignId('media_version_id')->constrained()->cascadeOnDelete();
            $t->string('kind', 20)->default('tangkapan'); // sampul | tangkapan
            $t->string('path');
            $t->string('alt_text', 255);
            $t->unsignedSmallInteger('sort')->default(0);
            $t->timestamps();
        });

        Schema::create('listing_taxonomies', function (Blueprint $t) {
            $t->id();
            $t->foreignId('product_id')->constrained()->cascadeOnDelete();
            $t->foreignId('education_level_id')->constrained()->cascadeOnDelete();
            $t->foreignId('grade_id')->nullable()->constrained()->cascadeOnDelete();
            $t->foreignId('subject_id')->nullable()->constrained()->cascadeOnDelete();
            $t->foreignId('topic_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('vocational_field_id')->nullable()->constrained('vocational_fields')->nullOnDelete();
            $t->boolean('is_primary')->default(false);
            $t->index(['education_level_id', 'grade_id', 'subject_id']);
        });

        Schema::create('price_options', function (Blueprint $t) {
            $t->id();
            $t->foreignId('media_version_id')->constrained()->cascadeOnDelete();
            $t->foreignId('license_policy_id')->constrained();
            $t->unsignedInteger('amount')->default(0);
            $t->string('currency', 3)->default('IDR');
            $t->boolean('active')->default(true);
            $t->timestamps();
        });

        Schema::create('preview_packages', function (Blueprint $t) {
            $t->id();
            $t->foreignId('media_version_id')->unique()->constrained()->cascadeOnDelete();
            $t->string('status', 20)->default('siap'); // siap | gagal
            $t->json('pages')->nullable();             // halaman contoh (aktivitas sudah digabung)
            $t->unsignedSmallInteger('page_total')->default(0);
            $t->unsignedSmallInteger('activity_total')->default(0);
            $t->unsignedSmallInteger('activity_sample')->default(0);
            $t->string('storage_dir');
            $t->text('error')->nullable();
            $t->timestamps();
        });

        Schema::create('preview_assets', function (Blueprint $t) {
            $t->id();
            $t->foreignId('preview_package_id')->constrained()->cascadeOnDelete();
            $t->string('path');          // path di paket (assets/images/...)
            $t->string('storage_key');
            $t->string('mime', 80);
            $t->unsignedBigInteger('size');
            $t->unique(['preview_package_id', 'path']);
        });

        // ---------------------------------------------------------- kurasi & moderasi
        Schema::create('reviews', function (Blueprint $t) {
            $t->id();
            $t->foreignId('media_version_id')->constrained()->cascadeOnDelete();
            $t->foreignId('product_id')->constrained()->cascadeOnDelete();
            $t->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            // validasi_lulus | validasi_gagal | ambil | setujui | revisi | tolak | tangguhkan | tarik | pulihkan | catatan
            $t->string('decision', 20);
            $t->text('reason')->nullable();
            $t->json('checklist')->nullable();
            $t->json('evidence')->nullable();
            $t->timestamps();
        });

        Schema::create('moderation_cases', function (Blueprint $t) {
            $t->id();
            $t->string('code', 20)->unique();
            $t->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('reporter_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('reporter_name', 120)->nullable();
            $t->string('reporter_email', 160)->nullable();
            // hak_cipta | mutu | paket_rusak | ulasan | transaksi | lainnya
            $t->string('kind', 20);
            $t->text('description');
            $t->string('evidence_url')->nullable();
            $t->unsignedBigInteger('rating_id')->nullable();
            $t->unsignedBigInteger('order_id')->nullable();
            // baru | diproses | selesai | ditolak
            $t->string('status', 20)->default('baru')->index();
            $t->foreignId('handler_id')->nullable()->constrained('users')->nullOnDelete();
            $t->text('resolution')->nullable();
            $t->json('history')->nullable();
            $t->timestamp('closed_at')->nullable();
            $t->timestamps();
        });

        // ---------------------------------------------------------- pesanan & pembayaran
        Schema::create('orders', function (Blueprint $t) {
            $t->id();
            $t->string('code', 24)->unique();
            $t->foreignId('buyer_id')->constrained('users');
            $t->foreignId('school_id')->nullable()->constrained()->nullOnDelete();
            // menunggu | lunas | gagal | kedaluwarsa | dibatalkan | refund
            $t->string('status', 20)->default('menunggu')->index();
            $t->unsignedInteger('subtotal')->default(0);
            $t->unsignedInteger('admin_fee')->default(0);
            $t->unsignedInteger('total')->default(0);
            $t->string('currency', 3)->default('IDR');
            $t->string('gateway', 30)->nullable();
            $t->string('gateway_ref', 80)->nullable();
            $t->string('idempotency_key', 80)->unique();
            $t->json('billing')->nullable();
            $t->timestamp('paid_at')->nullable();
            $t->timestamp('expires_at')->nullable();
            $t->timestamps();
        });

        Schema::create('order_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('order_id')->constrained()->cascadeOnDelete();
            $t->foreignId('product_id')->constrained();
            $t->foreignId('media_version_id')->constrained();
            $t->foreignId('price_option_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('creator_id')->constrained('users');
            $t->string('title');
            $t->string('version_label', 20);
            $t->string('license_code', 30);
            $t->json('license_snapshot');
            $t->unsignedInteger('amount');
            $t->decimal('commission_rate', 5, 2)->default(0);
            $t->timestamps();
        });

        Schema::create('payment_events', function (Blueprint $t) {
            $t->id();
            $t->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $t->string('gateway', 30);
            $t->string('event_id', 100);
            $t->string('type', 40);          // paid | failed | expired | refunded
            $t->json('payload');
            $t->boolean('signature_valid')->default(false);
            $t->string('result', 40)->nullable(); // diproses | duplikat | ditolak | diabaikan
            $t->timestamp('processed_at')->nullable();
            $t->unique(['gateway', 'event_id']);
            $t->timestamps();
        });

        Schema::create('entitlements', function (Blueprint $t) {
            $t->id();
            $t->string('code', 24)->unique();
            $t->foreignId('user_id')->constrained();
            $t->foreignId('school_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('product_id')->constrained();
            $t->foreignId('media_version_id')->constrained();
            $t->foreignId('order_item_id')->nullable()->unique()->constrained()->nullOnDelete();
            $t->string('license_code', 30);
            $t->string('scope', 20);            // internal | sekolah | individu
            $t->string('status', 20)->default('aktif'); // aktif | dicabut | refund
            $t->boolean('upgrades')->default(true); // boleh unduh versi terbit terbaru
            $t->unsignedSmallInteger('device_limit')->nullable();
            $t->timestamp('starts_at');
            $t->timestamp('ends_at')->nullable();
            $t->text('revoke_reason')->nullable();
            $t->timestamps();
        });

        Schema::create('download_logs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('entitlement_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('product_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('media_version_id')->nullable()->constrained()->nullOnDelete();
            $t->string('kind', 20)->default('paket'); // paket | lisensi
            $t->string('result', 20);         // berhasil | ditolak
            $t->string('reason')->nullable();
            $t->string('ip', 45)->nullable();
            $t->string('user_agent')->nullable();
            $t->timestamps();
        });

        // ---------------------------------------------------------- kreator: ledger & pencairan
        Schema::create('seller_ledger', function (Blueprint $t) {
            $t->id();
            $t->foreignId('creator_id')->constrained('users');
            $t->foreignId('order_item_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('payout_id')->nullable();
            // penjualan | komisi | biaya_bayar | refund | koreksi | pencairan
            $t->string('kind', 20);
            $t->integer('amount');            // + masuk, - keluar
            $t->string('note')->nullable();
            $t->timestamp('available_at')->nullable();
            $t->timestamps();
            $t->index(['creator_id', 'kind']);
        });

        Schema::create('payouts', function (Blueprint $t) {
            $t->id();
            $t->string('code', 24)->unique();
            $t->foreignId('creator_id')->constrained('users');
            $t->unsignedInteger('amount');
            // diminta | diproses | ditransfer | gagal
            $t->string('status', 20)->default('diminta');
            $t->json('bank_snapshot')->nullable();
            $t->string('reference', 80)->nullable();
            $t->text('note')->nullable();
            $t->foreignId('processed_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('processed_at')->nullable();
            $t->timestamps();
        });

        // ---------------------------------------------------------- ulasan, koleksi, audit
        Schema::create('ratings', function (Blueprint $t) {
            $t->id();
            $t->foreignId('product_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('entitlement_id')->nullable()->constrained()->nullOnDelete();
            $t->string('version_label', 20)->nullable();
            $t->unsignedTinyInteger('stars');
            $t->text('body')->nullable();
            $t->string('status', 20)->default('tayang'); // tayang | disembunyikan
            $t->text('creator_reply')->nullable();
            $t->timestamp('replied_at')->nullable();
            $t->unique(['product_id', 'user_id']);
            $t->timestamps();
        });

        Schema::create('collections', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('product_id')->constrained()->cascadeOnDelete();
            $t->foreignId('school_id')->nullable()->constrained()->nullOnDelete();
            $t->string('kind', 20)->default('favorit'); // favorit | kebutuhan
            $t->string('note')->nullable();
            $t->string('status', 20)->default('baru'); // untuk kebutuhan: baru | dibeli | ditolak
            $t->unique(['user_id', 'product_id', 'kind']);
            $t->timestamps();
        });

        Schema::create('product_stats_daily', function (Blueprint $t) {
            $t->id();
            $t->foreignId('product_id')->constrained()->cascadeOnDelete();
            $t->date('day');
            $t->unsignedInteger('views')->default(0);
            $t->unsignedInteger('previews')->default(0);
            $t->unique(['product_id', 'day']);
        });

        Schema::create('notifications_inbox', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('title');
            $t->text('body')->nullable();
            $t->string('link')->nullable();
            $t->timestamp('read_at')->nullable();
            $t->timestamps();
        });

        Schema::create('settings', function (Blueprint $t) {
            $t->string('key', 60)->primary();
            $t->text('value')->nullable();
            $t->timestamps();
        });

        Schema::create('audit_events', function (Blueprint $t) {
            $t->id();
            $t->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('action', 60)->index();
            $t->string('subject_type', 40)->nullable();
            $t->unsignedBigInteger('subject_id')->nullable();
            $t->json('data')->nullable();
            $t->string('ip', 45)->nullable();
            $t->timestamp('created_at')->useCurrent();
            $t->index(['subject_type', 'subject_id']);
        });
    }

    public function down(): void
    {
        foreach (['audit_events', 'settings', 'notifications_inbox', 'product_stats_daily', 'collections', 'ratings', 'payouts', 'seller_ledger',
            'download_logs', 'entitlements', 'payment_events', 'order_items', 'orders', 'moderation_cases', 'reviews', 'preview_assets',
            'preview_packages', 'price_options', 'listing_taxonomies', 'product_images', 'media_versions', 'products', 'license_policies',
            'taxonomy_aliases', 'topics', 'subjects', 'vocational_fields', 'grades', 'education_levels', 'creator_profiles', 'school_devices', 'schools'] as $tb) {
            Schema::dropIfExists($tb);
        }
    }
};
