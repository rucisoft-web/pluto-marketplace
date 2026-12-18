<?php

use App\Http\Controllers\Api;
use App\Http\Controllers\AuthController;
use Illuminate\Support\Facades\Route;

// ---- Halaman publik (Blade)
Route::view('/', 'landing')->name('landing');
Route::middleware('guest')->group(function () {
    Route::get('/masuk', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/masuk', [AuthController::class, 'login'])->middleware('throttle:10,1,masuk');
    Route::get('/daftar', [AuthController::class, 'showRegister'])->name('register');
    Route::post('/daftar', [AuthController::class, 'register'])->middleware('throttle:5,1,daftar');
});
Route::post('/keluar', [AuthController::class, 'logout'])->middleware('auth')->name('logout');

// ---- Berkas
Route::get('/gambar/{path}', [Api\PublicController::class, 'image'])->where('path', 'promo/.*');
Route::get('/pratinjau/{pp}/{path}', [Api\PublicController::class, 'previewAsset'])->where('path', 'assets/.*')->whereNumber('pp')->middleware('throttle:600,1,pratinjau-aset');
Route::get('/unduh/{entitlement}/{version}', [Api\BuyerController::class, 'file'])->name('unduh.paket')->middleware('throttle:30,1,unduh');

// ---- Aplikasi (Vue SPA): katalog publik + panel akun
$spa = fn () => view('app');
Route::get('/katalog', $spa);
Route::get('/materi/{slug}', $spa);
Route::get('/coba/{slug}', $spa);
Route::get('/kreator/{slug}', $spa);
Route::get('/panduan/{any?}', $spa)->where('any', '.*');
Route::middleware('auth')->get('/akun/{any?}', $spa)->where('any', '.*');
Route::middleware('auth')->get('/bayar/{any?}', $spa)->where('any', '.*');

// ---- API JSON publik (sesi bila ada)
Route::prefix('api')->group(function () {
    Route::get('me', [Api\PublicController::class, 'me']);
    Route::get('taxonomy', [Api\PublicController::class, 'taxonomy']);
    Route::get('home', [Api\PublicController::class, 'home']);
    Route::get('catalog', [Api\PublicController::class, 'catalog'])->middleware('throttle:120,1,katalog');
    Route::get('licenses', [Api\PublicController::class, 'licenses']);
    Route::get('listings/{slug}', [Api\PublicController::class, 'listing']);
    Route::get('listings/{slug}/ratings', [Api\PublicController::class, 'ratings']);
    Route::get('listings/{slug}/preview', [Api\PublicController::class, 'preview'])->middleware('throttle:60,1,pratinjau');
    Route::post('listings/{slug}/report', [Api\PublicController::class, 'report'])->middleware('throttle:5,10,aduan');
    Route::get('creators/{slug}', [Api\PublicController::class, 'creator']);
});

// ---- API JSON (perlu masuk)
Route::middleware('auth')->prefix('api')->group(function () {
    Route::put('me', [Api\BuyerController::class, 'updateMe']);
    Route::get('notifications', [Api\BuyerController::class, 'notifications']);
    Route::post('notifications/read', [Api\BuyerController::class, 'readNotifications']);

    // Pembeli
    Route::post('orders', [Api\BuyerController::class, 'createOrder'])->middleware('throttle:20,1,pesanan');
    Route::get('orders', [Api\BuyerController::class, 'orders']);
    Route::get('orders/{code}', [Api\BuyerController::class, 'order']);
    Route::post('orders/{code}/cancel', [Api\BuyerController::class, 'cancelOrder']);
    Route::post('bayar/simulasi/{code}', [Api\BuyerController::class, 'simulatePay'])->middleware('throttle:30,1,bayar');
    Route::get('me/entitlements', [Api\BuyerController::class, 'entitlements']);
    Route::get('media/{versionId}/download', [Api\BuyerController::class, 'download'])->middleware('throttle:30,1,tautan-unduh');
    Route::get('media/{versionId}/license', [Api\BuyerController::class, 'license']);
    Route::post('listings/{slug}/ratings', [Api\BuyerController::class, 'rate']);
    Route::get('collections', [Api\BuyerController::class, 'collections']);
    Route::post('collections', [Api\BuyerController::class, 'addCollection']);
    Route::delete('collections/{id}', [Api\BuyerController::class, 'removeCollection']);

    // Pembeli sekolah
    Route::get('school', [Api\SchoolController::class, 'overview']);
    Route::post('school/devices', [Api\SchoolController::class, 'saveDevice']);
    Route::put('school/devices/{id}', [Api\SchoolController::class, 'saveDevice']);
    Route::delete('school/devices/{id}', [Api\SchoolController::class, 'deleteDevice']);
    Route::put('school/needs/{id}', [Api\SchoolController::class, 'updateNeed']);
    Route::put('school/teachers/{id}', [Api\SchoolController::class, 'updateTeacher']);

    // Guru/kreator
    Route::get('creator/products', [Api\CreatorController::class, 'products']);
    Route::get('creator/products/{id}', [Api\CreatorController::class, 'product_']);
    Route::delete('creator/products/{id}', [Api\CreatorController::class, 'destroyDraft']);
    Route::post('creator/products/{id}/versions', [Api\CreatorController::class, 'newVersion']);
    Route::post('creator/products/{id}/archive', [Api\CreatorController::class, 'archive']);
    Route::post('submissions/upload', [Api\CreatorController::class, 'upload'])->middleware('throttle:20,1,unggah');
    Route::patch('listings/{versionId}', [Api\CreatorController::class, 'updateListing'])->whereNumber('versionId');
    Route::post('versions/{versionId}/package', [Api\CreatorController::class, 'replacePackage']);
    Route::post('versions/{versionId}/images', [Api\CreatorController::class, 'uploadImage']);
    Route::put('images/{imageId}', [Api\CreatorController::class, 'updateImage']);
    Route::delete('images/{imageId}', [Api\CreatorController::class, 'deleteImage']);
    Route::put('versions/{versionId}/prices', [Api\CreatorController::class, 'savePrices']);
    Route::get('versions/{versionId}/preview', [Api\CreatorController::class, 'draftPreview']);
    Route::post('submissions/{versionId}/submit', [Api\CreatorController::class, 'submit']);
    Route::get('creator/sales', [Api\CreatorController::class, 'sales']);
    Route::get('creator/ledger', [Api\CreatorController::class, 'ledger']);
    Route::post('creator/payouts', [Api\CreatorController::class, 'requestPayout']);
    Route::get('creator/profile', [Api\CreatorController::class, 'profile']);
    Route::put('creator/profile', [Api\CreatorController::class, 'saveProfile']);
    Route::post('creator/studio-token', [Api\CreatorController::class, 'studioToken']);
    Route::post('ratings/{ratingId}/reply', [Api\CreatorController::class, 'replyRating']);

    // Kurator
    Route::get('curation', [Api\CurationController::class, 'queue']);
    Route::get('curation/{versionId}', [Api\CurationController::class, 'show']);
    Route::get('curation/{versionId}/preview', [Api\CurationController::class, 'preview']);
    Route::get('curation/{versionId}/full', [Api\CurationController::class, 'full']);
    Route::get('curation/{versionId}/asset/{path}', [Api\CurationController::class, 'asset'])->where('path', 'assets/.*');
    Route::post('reviews/{versionId}/decision', [Api\CurationController::class, 'decide']);
    Route::post('products/{productId}/moderate', [Api\CurationController::class, 'moderate']);
    Route::get('cases', [Api\CurationController::class, 'cases']);
    Route::get('cases/{id}', [Api\CurationController::class, 'case_']);
    Route::put('cases/{id}', [Api\CurationController::class, 'updateCase']);
    Route::post('ratings/{ratingId}/status', [Api\CurationController::class, 'hideRating']);

    // Admin marketplace
    Route::prefix('admin')->group(function () {
        Route::get('overview', [Api\AdminController::class, 'overview']);
        Route::get('taxonomy', [Api\AdminController::class, 'taxonomy']);
        Route::post('levels', [Api\AdminController::class, 'saveLevel']);
        Route::put('levels/{id}', [Api\AdminController::class, 'saveLevel']);
        Route::post('grades', [Api\AdminController::class, 'saveGrade']);
        Route::put('grades/{id}', [Api\AdminController::class, 'saveGrade']);
        Route::post('subjects', [Api\AdminController::class, 'saveSubject']);
        Route::put('subjects/{id}', [Api\AdminController::class, 'saveSubject']);
        Route::post('topics', [Api\AdminController::class, 'saveTopic']);
        Route::put('topics/{id}', [Api\AdminController::class, 'saveTopic']);
        Route::post('vocational', [Api\AdminController::class, 'saveVocational']);
        Route::put('vocational/{id}', [Api\AdminController::class, 'saveVocational']);
        Route::post('aliases', [Api\AdminController::class, 'saveAlias']);
        Route::delete('aliases/{id}', [Api\AdminController::class, 'deleteAlias']);
        Route::get('users', [Api\AdminController::class, 'users']);
        Route::post('users', [Api\AdminController::class, 'saveUser']);
        Route::put('users/{id}', [Api\AdminController::class, 'saveUser']);
        Route::put('creators/{userId}/verify', [Api\AdminController::class, 'verifyCreator']);
        Route::get('schools', [Api\AdminController::class, 'schools']);
        Route::post('schools', [Api\AdminController::class, 'saveSchool']);
        Route::put('schools/{id}', [Api\AdminController::class, 'saveSchool']);
        Route::get('licenses', [Api\AdminController::class, 'licenses']);
        Route::put('licenses/{id}', [Api\AdminController::class, 'saveLicense']);
        Route::get('settings', [Api\AdminController::class, 'settings']);
        Route::put('settings', [Api\AdminController::class, 'saveSettings']);
        Route::get('orders', [Api\AdminController::class, 'orders']);
        Route::get('orders/{code}', [Api\AdminController::class, 'order']);
        Route::post('orders/{code}/refund', [Api\AdminController::class, 'refund']);
        Route::get('payment-events', [Api\AdminController::class, 'paymentEvents']);
        Route::get('payouts', [Api\AdminController::class, 'payouts']);
        Route::post('payouts/{id}', [Api\AdminController::class, 'processPayout']);
        Route::get('audit', [Api\AdminController::class, 'audit']);
        Route::get('downloads', [Api\AdminController::class, 'downloads']);
        Route::get('products', [Api\AdminController::class, 'products']);
    });
});
