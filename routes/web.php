<?php

use App\Http\Controllers\Admin\DashboardAdminController;
use App\Http\Controllers\Admin\KelolaAlatController;
use App\Http\Controllers\Admin\KelolaDendaController;
use App\Http\Controllers\Admin\KelolaKategoriController;
use App\Http\Controllers\Admin\KelolaPaketController;
use App\Http\Controllers\Admin\KelolaPenggunaController;
use App\Http\Controllers\Admin\LaporanTransaksiController;
use App\Http\Controllers\Admin\PaymentMethodController;
use App\Http\Controllers\AutentikasiController;
use App\Http\Controllers\KatalogPublikController;
use App\Http\Controllers\KeranjangController;
use App\Http\Controllers\MediaController;
use App\Http\Controllers\OfflineRentalController;
use App\Http\Controllers\PenyewaanPelangganController;
use App\Http\Controllers\VerifikasiPetugasController;
use Illuminate\Support\Facades\Route;

// Route Streaming Gambar Base64 dari Database (hindari payload besar di HTML/response function)
Route::get('/media/{model}/{id}/{field}', [MediaController::class, 'stream'])->name('media.stream');

// Route Halaman Publik & Simulasi Ketersediaan
Route::get('/', [KatalogPublikController::class, 'beranda'])->name('beranda');
Route::get('/alat/{alatCamping}', [KatalogPublikController::class, 'detailAlat'])->name('alat.detail');

// Route Keranjang Sewa Multi-Kategori
Route::prefix('keranjang')->name('keranjang.')->group(function () {
    Route::get('/', [KeranjangController::class, 'indeks'])->name('index');
    Route::post('/tambah/{alatCamping}', [KeranjangController::class, 'tambah'])->name('tambah');
    Route::patch('/perbarui', [KeranjangController::class, 'perbarui'])->name('perbarui');
    Route::delete('/hapus/{alatCamping}', [KeranjangController::class, 'hapus'])->name('hapus');
    Route::delete('/kosongkan', [KeranjangController::class, 'kosongkan'])->name('kosongkan');
});

// Route Autentikasi Tamu
Route::middleware('guest')->group(function () {
    Route::get('/masuk', [AutentikasiController::class, 'formMasuk'])->name('login');
    Route::post('/masuk', [AutentikasiController::class, 'prosesMasuk'])->name('login.proses');
    Route::get('/daftar', [AutentikasiController::class, 'formDaftar'])->name('register');
    Route::post('/daftar', [AutentikasiController::class, 'prosesDaftar'])->name('register.proses');
});

// Route Keluar Sesi
Route::post('/keluar', [AutentikasiController::class, 'prosesKeluar'])->middleware('auth')->name('logout');

// Route Area Pelanggan
Route::middleware(['auth', 'peran:pelanggan'])->prefix('pelanggan')->name('pelanggan.')->group(function () {
    Route::get('/checkout-keranjang', [PenyewaanPelangganController::class, 'formCheckoutKeranjang'])->name('checkout-keranjang');
    Route::post('/checkout-keranjang', [PenyewaanPelangganController::class, 'simpanCheckoutKeranjang'])->name('checkout-keranjang.simpan');
    Route::get('/checkout/{alatCamping}', [PenyewaanPelangganController::class, 'formCheckout'])->name('checkout');
    Route::post('/checkout/{alatCamping}', [PenyewaanPelangganController::class, 'simpanCheckout'])->name('checkout.simpan');
    Route::post('/cek-nik', [PenyewaanPelangganController::class, 'cekNikAjax'])->name('cek-nik');
    Route::get('/sewa-saya', [PenyewaanPelangganController::class, 'daftarSewaSaya'])->name('sewa-saya');
});

// Route Area Admin
Route::middleware(['auth', 'peran:admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/dashboard', [DashboardAdminController::class, 'indeks'])->name('dashboard');

    Route::get('/alat', [KelolaAlatController::class, 'indeks'])->name('alat.index');
    Route::get('/alat/tambah', [KelolaAlatController::class, 'tambah'])->name('alat.create');
    Route::post('/alat', [KelolaAlatController::class, 'simpan'])->name('alat.store');
    Route::get('/alat/{alatCamping}/ubah', [KelolaAlatController::class, 'ubah'])->name('alat.edit');
    Route::put('/alat/{alatCamping}', [KelolaAlatController::class, 'perbarui'])->name('alat.update');
    Route::delete('/alat/{alatCamping}', [KelolaAlatController::class, 'hapus'])->name('alat.destroy');

    Route::get('/kategori', [KelolaKategoriController::class, 'indeks'])->name('kategori.index');
    Route::post('/kategori', [KelolaKategoriController::class, 'simpan'])->name('kategori.store');
    Route::put('/kategori/{kategoriAlat}', [KelolaKategoriController::class, 'perbarui'])->name('kategori.update');
    Route::delete('/kategori/{kategoriAlat}', [KelolaKategoriController::class, 'hapus'])->name('kategori.destroy');

    Route::get('/paket', [KelolaPaketController::class, 'indeks'])->name('paket.index');
    Route::post('/paket', [KelolaPaketController::class, 'simpan'])->name('paket.store');
    Route::put('/paket/{paketSewa}', [KelolaPaketController::class, 'perbarui'])->name('paket.update');
    Route::delete('/paket/{paketSewa}', [KelolaPaketController::class, 'hapus'])->name('paket.destroy');

    Route::get('/metode-pembayaran', [PaymentMethodController::class, 'indeks'])->name('metode-pembayaran.index');
    Route::post('/metode-pembayaran', [PaymentMethodController::class, 'simpan'])->name('metode-pembayaran.store');
    Route::put('/metode-pembayaran/{paymentMethod}', [PaymentMethodController::class, 'perbarui'])->name('metode-pembayaran.update');
    Route::patch('/metode-pembayaran/{paymentMethod}/toggle', [PaymentMethodController::class, 'toggleStatus'])->name('metode-pembayaran.toggle');
    Route::delete('/metode-pembayaran/{paymentMethod}', [PaymentMethodController::class, 'hapus'])->name('metode-pembayaran.destroy');

    Route::get('/denda', [KelolaDendaController::class, 'indeks'])->name('denda.index');
    Route::post('/denda', [KelolaDendaController::class, 'simpan'])->name('denda.store');
    Route::put('/denda/{denda}', [KelolaDendaController::class, 'perbarui'])->name('denda.update');
    Route::patch('/denda/{denda}/lunasi', [KelolaDendaController::class, 'lunasi'])->name('denda.lunasi');
    Route::delete('/denda/{denda}', [KelolaDendaController::class, 'hapus'])->name('denda.destroy');

    Route::get('/pengguna', [KelolaPenggunaController::class, 'indeks'])->name('pengguna.index');
    Route::post('/pengguna', [KelolaPenggunaController::class, 'simpan'])->name('pengguna.store');
    Route::put('/pengguna/{user}', [KelolaPenggunaController::class, 'perbarui'])->name('pengguna.update');
    Route::delete('/pengguna/{user}', [KelolaPenggunaController::class, 'hapus'])->name('pengguna.destroy');

    Route::get('/laporan', [LaporanTransaksiController::class, 'indeks'])->name('laporan.index');
    Route::get('/laporan/export', [LaporanTransaksiController::class, 'eksporExcel'])->name('laporan.export');
    Route::get('/laporan/cetak', [LaporanTransaksiController::class, 'cetakLaporan'])->name('laporan.cetak');
    Route::patch('/laporan/{penyewaan}/status', [LaporanTransaksiController::class, 'perbaruiStatus'])->name('laporan.status');
    Route::delete('/laporan/{penyewaan}', [LaporanTransaksiController::class, 'hapus'])->name('laporan.destroy');
});

// Route Area Petugas & Admin
Route::middleware(['auth', 'peran:petugas,admin'])->prefix('petugas')->name('petugas.')->group(function () {
    Route::get('/antrean', [VerifikasiPetugasController::class, 'daftarAntrean'])->name('antrean');
    Route::get('/verifikasi/{penyewaan}', [VerifikasiPetugasController::class, 'detailVerifikasi'])->name('verifikasi.detail');
    Route::get('/verifikasi/{penyewaan}/struk', [VerifikasiPetugasController::class, 'cetakStruk'])->name('verifikasi.struk');
    Route::patch('/verifikasi/{penyewaan}/setujui', [VerifikasiPetugasController::class, 'setujuiPesanan'])->name('verifikasi.setujui');
    Route::patch('/verifikasi/{penyewaan}/tolak', [VerifikasiPetugasController::class, 'tolakPesanan'])->name('verifikasi.tolak');
    Route::patch('/verifikasi/{penyewaan}/serah-terima', [VerifikasiPetugasController::class, 'serahTerimaToko'])->name('verifikasi.serah-terima');
    Route::patch('/verifikasi/{penyewaan}/pelunasan-dp', [VerifikasiPetugasController::class, 'pelunasanDp'])->name('verifikasi.pelunasan-dp');
    Route::patch('/verifikasi/{penyewaan}/pengembalian', [VerifikasiPetugasController::class, 'pengembalianToko'])->name('verifikasi.pengembalian');

    // Pesanan Offline (Walk-in)
    Route::get('/pesanan-offline/buat', [OfflineRentalController::class, 'create'])->name('offline.create');
    Route::post('/pesanan-offline', [OfflineRentalController::class, 'store'])->name('offline.store');
    Route::get('/pesanan-offline/stok', [OfflineRentalController::class, 'cekStokTanggal'])->name('offline.cek-stok');
});
