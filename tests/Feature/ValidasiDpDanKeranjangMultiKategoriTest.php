<?php

namespace Tests\Feature;

use App\Models\AlatCamping;
use App\Models\DetailPenyewaan;
use App\Models\KategoriAlat;
use App\Models\PaymentMethod;
use App\Models\Penyewaan;
use App\Models\User;
use App\Services\LayananCekNik;
use Database\Seeders\PaymentMethodSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Mockery\MockInterface;
use Tests\TestCase;

class ValidasiDpDanKeranjangMultiKategoriTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $petugas;

    private User $pelanggan;

    private KategoriAlat $kategoriTenda;

    private KategoriAlat $kategoriMasak;

    private AlatCamping $alatTenda;

    private AlatCamping $alatKompor;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');

        $this->admin = User::create([
            'nama_lengkap' => 'Admin RimbaCamp',
            'email' => 'admin@gmail.com',
            'no_hp' => '081200000001',
            'password' => Hash::make('password'),
            'peran' => 'admin',
        ]);

        $this->petugas = User::create([
            'nama_lengkap' => 'Petugas Toko',
            'email' => 'petugas@gmail.com',
            'no_hp' => '081200000002',
            'password' => Hash::make('password'),
            'peran' => 'petugas',
        ]);

        $this->pelanggan = User::create([
            'nama_lengkap' => 'Budi Santoso',
            'email' => 'pelanggan@gmail.com',
            'no_hp' => '081200000003',
            'password' => Hash::make('password'),
            'peran' => 'pelanggan',
        ]);

        $this->kategoriTenda = KategoriAlat::create([
            'nama_kategori' => 'Tenda & Shelter',
            'slug' => 'tenda-shelter',
        ]);

        $this->kategoriMasak = KategoriAlat::create([
            'nama_kategori' => 'Peralatan Masak',
            'slug' => 'peralatan-masak',
        ]);

        $this->alatTenda = AlatCamping::create([
            'kategori_id' => $this->kategoriTenda->id,
            'nama_alat' => 'Tenda Dome 4P',
            'deskripsi' => 'Tenda kapasitas 4 orang.',
            'kelengkapan_standar' => '1x Tenda, 1x Flysheet',
            'harga_per_hari' => 50000,
            'stok_total' => 5,
        ]);

        $this->alatKompor = AlatCamping::create([
            'kategori_id' => $this->kategoriMasak->id,
            'nama_alat' => 'Kompor Portable',
            'deskripsi' => 'Kompor camping windproof.',
            'kelengkapan_standar' => '1x Kompor',
            'harga_per_hari' => 20000,
            'stok_total' => 4,
        ]);

        $this->seed(PaymentMethodSeeder::class);
    }

    public function test_pesanan_dp_belum_lunas_tidak_dapat_diselesaikan_sebelum_pelunasan_dan_denda_wajib_lunas(): void
    {
        $metodeBca = PaymentMethod::where('type', 'bank_transfer')->firstOrFail();

        $penyewaan = Penyewaan::create([
            'kode_booking' => 'CMP-20261202-DP001',
            'user_id' => $this->pelanggan->id,
            'petugas_id' => $this->petugas->id,
            'payment_method_id' => $metodeBca->id,
            'tanggal_sewa' => now()->toDateString(),
            'tanggal_kembali' => now()->addDays(2)->toDateString(),
            'tipe_pembayaran' => 'dp',
            'payment_type' => 'dp',
            'payment_status' => 'dp_paid',
            'total_harga' => 200000,
            'jumlah_dibayar' => 100000,
            'dp_amount' => 100000,
            'remaining_amount' => 100000,
            'status_sewa' => 'sedang_disewa',
            'status_jaminan_ktp' => 'ditahan_di_toko',
        ]);

        DetailPenyewaan::create([
            'penyewaan_id' => $penyewaan->id,
            'alat_id' => $this->alatTenda->id,
            'jumlah' => 2,
            'harga_satuan' => 50000,
            'subtotal' => 200000,
        ]);

        // UI antrean & detail menampilkan keterangan Lunasi DP terlebih dahulu dan menonaktifkan tombol selesai
        $this->actingAs($this->petugas)
            ->get(route('petugas.antrean'))
            ->assertOk()
            ->assertSee('Lunasi DP terlebih dahulu')
            ->assertSee('Input Pelunasan DP');

        $this->actingAs($this->petugas)
            ->get(route('petugas.verifikasi.detail', $penyewaan))
            ->assertOk()
            ->assertSee('Lunasi DP terlebih dahulu')
            ->assertSee('Selesaikan Pesanan (Lunasi DP terlebih dahulu)');

        // Admin laporan juga memblokir opsi Selesai pada dropdown
        $this->actingAs($this->admin)
            ->get(route('admin.laporan.index'))
            ->assertOk()
            ->assertSee('Selesai (Lunasi DP dahulu)');

        // Percobaan penyelesaian lewat pengembalianToko ditolak
        $this->actingAs($this->petugas)
            ->patch(route('petugas.verifikasi.pengembalian', $penyewaan), [
                'persen_kerusakan' => 0,
                'catatan_kondisi' => 'Lengkap',
            ])
            ->assertRedirect()
            ->assertSessionHas('galat', 'Pesanan tidak dapat diselesaikan sebelum sisa pembayaran DP dilunasi.');

        $this->assertSame('sedang_disewa', $penyewaan->fresh()->status_sewa);

        // Percobaan ubah status langsung ke selesai oleh Admin via laporan juga ditolak
        $this->actingAs($this->admin)
            ->patch(route('admin.laporan.status', $penyewaan), [
                'status_sewa' => 'selesai',
            ])
            ->assertRedirect()
            ->assertSessionHas('galat', 'Pesanan tidak dapat diselesaikan sebelum sisa pembayaran DP dilunasi.');

        $this->assertSame('sedang_disewa', $penyewaan->fresh()->status_sewa);

        // Petugas mencatat pelunasan DP
        $this->actingAs($this->petugas)
            ->patch(route('petugas.verifikasi.pelunasan-dp', $penyewaan), [
                'settlement_method' => 'Tunai di Toko',
                'settlement_proof' => UploadedFile::fake()->image('pelunasan.jpg'),
                'settlement_note' => 'Lunas saat pengembalian.',
            ])
            ->assertRedirect();

        $penyewaan->refresh();
        $this->assertSame(0, $penyewaan->remaining_amount);
        $this->assertSame('paid', $penyewaan->payment_status);

        // Setelah lunas, tombol konfirmasi pengembalian aktif kembali
        $this->actingAs($this->petugas)
            ->get(route('petugas.verifikasi.detail', $penyewaan))
            ->assertOk()
            ->assertDontSee('Selesaikan Pesanan (Lunasi DP terlebih dahulu)')
            ->assertSee('Konfirmasi Pengembalian');

        // Jika ada denda kerusakan namun status_bayar_denda = belum_lunas, ditolak
        $this->actingAs($this->petugas)
            ->patch(route('petugas.verifikasi.pengembalian', $penyewaan), [
                'persen_kerusakan' => 25,
                'status_bayar_denda' => 'belum_lunas',
                'catatan_kondisi' => 'Resleting rusak',
            ])
            ->assertRedirect()
            ->assertSessionHas('galat');

        $this->assertSame('sedang_disewa', $penyewaan->fresh()->status_sewa);

        // Pengembalian berhasil bila DP lunas dan denda juga dilunasi bersamaan
        $this->actingAs($this->petugas)
            ->patch(route('petugas.verifikasi.pengembalian', $penyewaan), [
                'persen_kerusakan' => 25,
                'status_bayar_denda' => 'lunas',
                'catatan_kondisi' => 'Resleting rusak dan denda sudah dibayar',
            ])
            ->assertRedirect(route('petugas.verifikasi.detail', $penyewaan));

        $penyewaan->refresh();
        $this->assertSame('selesai', $penyewaan->status_sewa);
        $this->assertSame('dikembalikan', $penyewaan->status_jaminan_ktp);
        $this->assertDatabaseHas('denda', [
            'penyewaan_id' => $penyewaan->id,
            'jenis_denda' => 'kerusakan',
            'status_bayar' => 'lunas',
        ]);
    }

    public function test_pelanggan_dapat_memilih_dan_checkout_beberapa_produk_lintas_kategori(): void
    {
        $this->mock(LayananCekNik::class, function (MockInterface $mock) {
            $mock->shouldReceive('periksaNik')->andReturn([
                'berhasil' => true,
                'pesan' => 'NIK valid dan terverifikasi.',
                'data' => [
                    'nik' => '3204123456789099',
                    'jenis_kelamin' => 'Laki-laki',
                    'tanggal_lahir' => '1998-04-12',
                    'provinsi' => 'JAWA BARAT',
                    'kota_kabupaten' => 'KAB. BANDUNG',
                    'kecamatan' => 'DAYEUHKOLOT',
                    'kode_pos' => '40257',
                ],
            ]);
        });

        $tglSewa = now()->toDateString();
        $tglKembali = now()->addDays(2)->toDateString();
        $metodeQris = PaymentMethod::where('type', 'qris')->firstOrFail();

        // Pelanggan menambahkan produk dari kategori 1 (Tenda & Shelter)
        $this->actingAs($this->pelanggan)
            ->post(route('keranjang.tambah', $this->alatTenda), [
                'tanggal_sewa' => $tglSewa,
                'tanggal_kembali' => $tglKembali,
                'jumlah' => 2,
            ])
            ->assertRedirect();

        // Pelanggan menambahkan produk dari kategori 2 (Peralatan Masak)
        $this->actingAs($this->pelanggan)
            ->post(route('keranjang.tambah', $this->alatKompor), [
                'tanggal_sewa' => $tglSewa,
                'tanggal_kembali' => $tglKembali,
                'jumlah' => 1,
            ])
            ->assertRedirect();

        // Kedua produk dari kategori berbeda tersimpan bersamaan di keranjang
        $this->actingAs($this->pelanggan)
            ->get(route('keranjang.index'))
            ->assertOk()
            ->assertSee('Tenda Dome 4P')
            ->assertSee('Tenda &amp; Shelter', false)
            ->assertSee('Kompor Portable')
            ->assertSee('Peralatan Masak')
            ->assertSee('2 kategori');

        // Halaman checkout keranjang menampilkan kedua produk dan total gabungan
        // Total 2 hari: (2 * 50.000 + 1 * 20.000) * 2 = 240.000
        $this->actingAs($this->pelanggan)
            ->get(route('pelanggan.checkout-keranjang'))
            ->assertOk()
            ->assertSee('Tenda Dome 4P')
            ->assertSee('Kompor Portable')
            ->assertSee('Rp 240.000');

        // Submit checkout multi-kategori
        $this->actingAs($this->pelanggan)
            ->post(route('pelanggan.checkout-keranjang.simpan'), [
                'tipe_pembayaran' => 'lunas',
                'payment_method_id' => $metodeQris->id,
                'nik' => '3204123456789099',
                'bukti_bayar' => UploadedFile::fake()->image('bayar.jpg'),
                'foto_ktp_jaminan' => UploadedFile::fake()->image('ktp.jpg'),
                'setuju_ketentuan' => '1',
            ])
            ->assertRedirect(route('pelanggan.sewa-saya'));

        $penyewaan = Penyewaan::with('detailPenyewaan')->firstOrFail();
        $this->assertEquals(240000, (int) $penyewaan->total_harga);
        $this->assertCount(2, $penyewaan->detailPenyewaan);

        $this->assertDatabaseHas('detail_penyewaan', [
            'penyewaan_id' => $penyewaan->id,
            'alat_id' => $this->alatTenda->id,
            'jumlah' => 2,
            'subtotal' => 200000,
        ]);

        $this->assertDatabaseHas('detail_penyewaan', [
            'penyewaan_id' => $penyewaan->id,
            'alat_id' => $this->alatKompor->id,
            'jumlah' => 1,
            'subtotal' => 40000,
        ]);

        // Keranjang otomatis dikosongkan setelah checkout berhasil
        $this->assertEmpty(session('keranjang_sewa.items', []));

        // Stok kedua produk berkurang sesuai transaksi
        $this->assertSame(3, $this->alatTenda->hitungStokTersedia($tglSewa, $tglKembali));
        $this->assertSame(3, $this->alatKompor->hitungStokTersedia($tglSewa, $tglKembali));

        // Halaman Sewa Saya & Struk Cetak menampilkan kedua item lintas kategori
        $this->actingAs($this->pelanggan)
            ->get(route('pelanggan.sewa-saya'))
            ->assertOk()
            ->assertSee('Tenda Dome 4P')
            ->assertSee('Kompor Portable');

        // Struk belum dapat diakses saat status masih menunggu_acc
        $this->actingAs($this->petugas)
            ->get(route('petugas.verifikasi.struk', $penyewaan))
            ->assertRedirect(route('petugas.verifikasi.detail', $penyewaan))
            ->assertSessionHas('galat');

        $penyewaan->update(['status_sewa' => 'selesai']);

        $this->actingAs($this->petugas)
            ->get(route('petugas.verifikasi.struk', $penyewaan))
            ->assertOk()
            ->assertSee('Tenda Dome 4P')
            ->assertSee('Kompor Portable')
            ->assertSee('Rp 240.000');
    }
}
