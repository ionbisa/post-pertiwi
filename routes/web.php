<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\RegisterController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\OperationsController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ResellerController;
use App\Http\Middleware\EnsureCashierShift;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'create'])->name('login');
    Route::post('/login', [AuthController::class, 'store']);
});
Route::middleware('auth')->group(function () {
    Route::get('/pilih-sift', fn () => redirect()->route('dashboard'));
    Route::post('/pilih-sift', [AuthController::class, 'storeShift']);
    Route::post('/shift/lanjutkan', [AuthController::class, 'continueShift'])->name('shift.continue');
    Route::post('/shift/tutup', [AuthController::class, 'closeShift'])->name('shift.close');
    Route::post('/logout', [AuthController::class, 'destroy']);
    Route::get('/pengaturan-akun', [ProfileController::class, 'index'])->name('profile.edit');
    Route::post('/pengaturan-akun', [ProfileController::class, 'update'])->name('profile.update');
    Route::get('/pengaturan-akun/foto', [ProfileController::class, 'photo'])->name('profile.photo');
});
Route::middleware(['auth', EnsureCashierShift::class])->group(function () {
    Route::get('/rekap-kasir', [RegisterController::class, 'index'])->name('registers.index');
    Route::post('/rekap-kasir/{id}', [RegisterController::class, 'deposit'])->name('registers.deposit');
    Route::post('/cabang/aktif', [AccountController::class, 'switchBranch'])->can('manage-accounts');
    Route::post('/cabang', [AccountController::class, 'branch'])->can('manage-accounts');
    Route::get('/akun', [AccountController::class, 'index'])->can('manage-accounts');
    Route::post('/akun', [AccountController::class, 'store'])->can('manage-accounts');
    Route::patch('/akun/{user}', [AccountController::class, 'update'])->can('manage-accounts');
    Route::delete('/akun/{user}', [AccountController::class, 'destroy'])->can('manage-accounts');
    Route::get('/', [OperationsController::class, 'dashboard'])->name('dashboard');
    Route::get('/katalog-reseller', [ResellerController::class, 'catalog'])->name('reseller.catalog');
    Route::get('/reseller', [ResellerController::class, 'index'])->name('reseller.index');
    Route::post('/reseller', [ResellerController::class, 'store']);
    Route::get('/reseller/{agreement}/invoice', [ResellerController::class, 'invoice'])->name('reseller.invoice');
    Route::get('/reseller/{agreement}/kartu-stok', [ResellerController::class, 'stockCard'])->name('reseller.stock-card');
    Route::post('/reseller/{agreement}/setoran-retur', [ResellerController::class, 'settleStock'])->name('reseller.settlement.store');
    Route::get('/reseller/{agreement}/bukti-setoran/{payment}', [ResellerController::class, 'paymentReceipt'])->name('reseller.payment-receipt');
    Route::get('/reseller/{agreement}/bukti-setoran/{payment}/lampiran', [ResellerController::class, 'paymentProof'])->name('reseller.payment-proof');
    Route::get('/reseller/{agreement}/bukti-transaksi/{document}', [ResellerController::class, 'settlementReceipt'])->name('reseller.settlement-receipt');
    Route::post('/reseller/{agreement}/pembayaran', [ResellerController::class, 'payment']);
    Route::get('/produk', [OperationsController::class, 'products']);
    Route::get('/produk/{product}/foto', [OperationsController::class, 'productPhoto'])->name('products.photo');
    Route::post('/produk', [OperationsController::class, 'storeProduct'])->can('manage-product-catalog');
    Route::patch('/produk/{product}', [OperationsController::class, 'updateProduct'])->can('manage-product-catalog');
    Route::delete('/produk/{product}', [OperationsController::class, 'deleteProduct'])->can('delete-products');
    Route::get('/member', [OperationsController::class, 'members']);
    Route::post('/member', [OperationsController::class, 'storeMember'])->can('manage-operations');
    Route::patch('/member/{member}', [OperationsController::class, 'updateMember'])->can('manage-operations');
    Route::delete('/member/{member}', [OperationsController::class, 'deleteMember'])->can('manage-operations');
    Route::get('/report', [OperationsController::class, 'report'])->name('report');
    Route::post('/report/catatan-transaksi', [OperationsController::class, 'storeCashierTransactionNote'])->name('report.transaction-note');
    Route::get('/stok', [OperationsController::class, 'inventory']);
    Route::patch('/produk/{product}/stok', [OperationsController::class, 'adjustProductStock'])->can('manage-operations')->name('products.stock.adjust');
    Route::get('/transaksi', [OperationsController::class, 'transactions']);
    Route::post('/transaksi', [OperationsController::class, 'storeTransaction']);
    Route::patch('/transaksi/{document}', [OperationsController::class, 'updateCashierOrder']);
    Route::delete('/transaksi/{document}', [OperationsController::class, 'cancelCashierOrder']);
    Route::get('/invoice/{document}', [OperationsController::class, 'print']);
});
