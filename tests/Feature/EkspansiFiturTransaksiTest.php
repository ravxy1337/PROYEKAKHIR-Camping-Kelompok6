<?php

namespace Tests\Feature;

use App\Models\AlatCamping;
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
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

class EkspansiFiturTransaksiTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $petugas;

    private User $pelanggan;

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

        $kategori = KategoriAlat::create([
            'nama_kategori' => 'Tenda & Shelter',
            'slug' => 'tenda-shelter',
        ]);

        $this->alatTenda = AlatCamping::create([
            'kategori_id' => $kategori->id,
            'nama_alat' => 'Tenda Dome 4P',
            'deskripsi' => 'Tenda kapasitas 4 orang.',
            'kelengkapan_standar' => '1x Tenda, 1x Flysheet',
            'harga_per_hari' => 50000,
            'stok_total' => 5,
        ]);

        $this->alatKompor = AlatCamping::create([
            'kategori_id' => $kategori->id,
            'nama_alat' => 'Kompor Portable',
            'deskripsi' => 'Kompor camping windproof.',
            'kelengkapan_standar' => '1x Kompor',
            'harga_per_hari' => 20000,
            'stok_total' => 3,
        ]);

        $this->seed(PaymentMethodSeeder::class);
    }

    public function test_admin_dapat_mengelola_metode_pembayaran_dan_non_admin_ditolak(): void
    {
        $this->actingAs($this->petugas)
            ->get(route('admin.metode-pembayaran.index'))
            ->assertForbidden();

        $this->actingAs($this->admin)
            ->get(route('admin.metode-pembayaran.index'))
            ->assertOk()
            ->assertSee('QRIS RimbaCamp')
            ->assertSee('Transfer Bank BCA');

        $fileQris = UploadedFile::fake()->image('qris-baru.png', 300, 300);

        $this->actingAs($this->admin)
            ->post(route('admin.metode-pembayaran.store'), [
                'name' => 'QRIS Event Gunung',
                'type' => 'qris',
                'account_name' => 'RimbaCamp Official',
                'qris_image' => $fileQris,
                'instructions' => 'Scan QRIS ini.',
                'is_active' => '1',
            ])
            ->assertRedirect(route('admin.metode-pembayaran.index'));

        $metodeBaru = PaymentMethod::where('name', 'QRIS Event Gunung')->firstOrFail();
        $this->assertTrue($metodeBaru->is_active);
        $this->assertNotNull($metodeBaru->qris_image);
        $this->assertStringStartsWith('data:image/', $metodeBaru->qris_image);
        $this->assertStringContainsString('/media/payment_methods/'.$metodeBaru->id.'/qris_image', $metodeBaru->qris_url);

        $this->actingAs($this->admin)
            ->patch(route('admin.metode-pembayaran.toggle', $metodeBaru))
            ->assertRedirect(route('admin.metode-pembayaran.index'));

        $this->assertFalse($metodeBaru->fresh()->is_active);

        $this->actingAs($this->admin)
            ->delete(route('admin.metode-pembayaran.destroy', $metodeBaru))
            ->assertRedirect(route('admin.metode-pembayaran.index'));

        $this->assertDatabaseMissing('payment_methods', ['id' => $metodeBaru->id]);
    }

    public function test_checkout_pelanggan_menyimpan_metode_pembayaran_dan_pelunasan_dp_oleh_petugas(): void
    {
        $this->mock(LayananCekNik::class, function (MockInterface $mock) {
            $mock->shouldReceive('periksaNik')->andReturn([
                'berhasil' => true,
                'pesan' => 'NIK valid dan terverifikasi.',
                'data' => [
                    'nik' => '3204123456789012',
                    'jenis_kelamin' => 'Laki-laki',
                    'tanggal_lahir' => '1999-05-10',
                    'provinsi' => 'JAWA BARAT',
                    'kota_kabupaten' => 'KAB. BANDUNG',
                    'kecamatan' => 'DAYEUHKOLOT',
                    'kode_pos' => '40257',
                ],
            ]);
        });

        $metodeBca = PaymentMethod::where('type', 'bank_transfer')->firstOrFail();
        $tglSewa = now()->toDateString();
        $tglKembali = now()->addDays(2)->toDateString();

        $this->actingAs($this->pelanggan)
            ->get(route('pelanggan.checkout', [
                'alatCamping' => $this->alatTenda,
                'tanggal_sewa' => $tglSewa,
                'tanggal_kembali' => $tglKembali,
                'jumlah' => 2,
            ]))
            ->assertOk()
            ->assertSee('Transfer Bank BCA')
            ->assertSee('Salin Nomor');

        $this->actingAs($this->pelanggan)
            ->post(route('pelanggan.checkout.simpan', $this->alatTenda), [
                'tanggal_sewa' => $tglSewa,
                'tanggal_kembali' => $tglKembali,
                'jumlah' => 2,
                'tipe_pembayaran' => 'dp',
                'payment_method_id' => $metodeBca->id,
                'nik' => '3204123456789012',
                'bukti_bayar' => UploadedFile::fake()->image('dp.jpg'),
                'foto_ktp_jaminan' => UploadedFile::fake()->image('ktp.jpg'),
                'setuju_ketentuan' => '1',
            ])
            ->assertRedirect(route('pelanggan.sewa-saya'));

        // Total: 2 hari * 2 unit * 50.000 = 200.000 -> DP 50% = 100.000
        $penyewaan = Penyewaan::firstOrFail();
        $this->assertSame($metodeBca->id, $penyewaan->payment_method_id);
        $this->assertSame('dp', $penyewaan->payment_type);
        $this->assertSame('dp_paid', $penyewaan->payment_status);
        $this->assertSame(100000, $penyewaan->dp_amount);
        $this->assertSame(100000, $penyewaan->remaining_amount);
        $this->assertTrue($penyewaan->adalahDpBelumLunas());

        // Petugas melihat badge sisa DP pada halaman antrean dan verifikasi detail
        $this->actingAs($this->petugas)
            ->get(route('petugas.antrean'))
            ->assertOk()
            ->assertSee('DP Dibayar (Sisa: Rp 100.000)')
            ->assertSee('Input Pelunasan DP');

        // Petugas mencatat pelunasan DP beserta bukti gambar
        $this->actingAs($this->petugas)
            ->patch(route('petugas.verifikasi.pelunasan-dp', $penyewaan), [
                'settlement_method' => 'Tunai di Toko',
                'settlement_proof' => UploadedFile::fake()->image('pelunasan.jpg'),
                'settlement_note' => 'Dilunasi saat ambil alat.',
            ])
            ->assertRedirect();

        $penyewaan->refresh();
        $this->assertSame(0, $penyewaan->remaining_amount);
        $this->assertSame('paid', $penyewaan->payment_status);
        $this->assertEquals(200000, (int) $penyewaan->jumlah_dibayar);
        $this->assertSame('Tunai di Toko', $penyewaan->settlement_method);
        $this->assertSame($this->petugas->id, $penyewaan->settled_by);
        $this->assertNotNull($penyewaan->settled_at);
        $this->assertStringStartsWith('data:image/', $penyewaan->bukti_bayar);
        $this->assertStringStartsWith('data:image/', $penyewaan->foto_ktp_jaminan);
        $this->assertStringStartsWith('data:image/', $penyewaan->settlement_proof);

        // Selama status masih sedang_disewa, tombol dan halaman cetak struk belum tersedia
        $this->actingAs($this->admin)
            ->get(route('petugas.verifikasi.detail', $penyewaan))
            ->assertOk()
            ->assertDontSee('Cetak Struk');

        $this->actingAs($this->admin)
            ->get(route('petugas.verifikasi.struk', $penyewaan))
            ->assertRedirect(route('petugas.verifikasi.detail', $penyewaan))
            ->assertSessionHas('galat');

        // Selesaikan pengembalian alat agar status menjadi selesai
        $this->actingAs($this->petugas)
            ->patch(route('petugas.verifikasi.pengembalian', $penyewaan), [
                'persen_kerusakan' => 0,
                'catatan_kondisi' => 'Alat lengkap dan bersih',
            ])
            ->assertRedirect(route('petugas.verifikasi.detail', $penyewaan));

        $this->assertSame('selesai', $penyewaan->fresh()->status_sewa);

        // Setelah selesai, tombol cetak muncul dan struk menampilkan kedua bukti & nama petugas pemroses
        $this->actingAs($this->admin)
            ->get(route('petugas.verifikasi.detail', $penyewaan))
            ->assertOk()
            ->assertSee('Cetak Struk');

        $this->actingAs($this->admin)
            ->get(route('petugas.verifikasi.struk', $penyewaan))
            ->assertOk()
            ->assertSee('Bukti DP Awal')
            ->assertSee('Bukti Pelunasan DP')
            ->assertSee('Petugas Toko');
    }

    public function test_pesanan_offline_walkin_multi_item_mengurangi_stok_tersedia_dan_validasi_stok(): void
    {
        $metodeTunai = PaymentMethod::where('type', 'cash')->firstOrFail();
        $tglSewa = now()->toDateString();
        $tglKembali = now()->addDays(2)->toDateString();

        $this->actingAs($this->petugas)
            ->get(route('petugas.offline.create'))
            ->assertOk()
            ->assertSee('Input Pesanan Offline');

        // Walk-in pelanggan baru tanpa email + multi item + langsung sedang_disewa
        $this->actingAs($this->petugas)
            ->post(route('petugas.offline.store'), [
                'mode_pelanggan' => 'baru',
                'nama_lengkap' => 'Andi Pratama',
                'nik' => '3204998877665544',
                'no_hp' => '081355556666',
                'email' => '',
                'tanggal_sewa' => $tglSewa,
                'tanggal_kembali' => $tglKembali,
                'items' => [
                    ['alat_id' => $this->alatTenda->id, 'jumlah' => 2],
                    ['alat_id' => $this->alatKompor->id, 'jumlah' => 1],
                ],
                'payment_method_id' => $metodeTunai->id,
                'tipe_pembayaran' => 'dp',
                'dp_amount' => 100000,
                'status_awal' => 'sedang_disewa',
                'ktp_physical_match' => '1',
            ])
            ->assertRedirect();

        $penyewaan = Penyewaan::latest('id')->firstOrFail();
        $this->assertTrue($penyewaan->is_offline);
        $this->assertSame($this->petugas->id, $penyewaan->created_by);
        $this->assertSame('sedang_disewa', $penyewaan->status_sewa);
        $this->assertNotNull($penyewaan->pickup_at);
        $this->assertTrue($penyewaan->ktp_physical_match);
        $this->assertSame('verified', $penyewaan->ktp_status);
        $this->assertSame('ditahan_di_toko', $penyewaan->status_jaminan_ktp);
        $this->assertSame('walkin_3204998877665544@rimbacamp.local', $penyewaan->pelanggan->email);

        // Total: 2 hari * (2*50.000 + 1*20.000) = 240.000 -> DP 100.000, sisa 140.000
        $this->assertEquals(240000, (int) $penyewaan->total_harga);
        $this->assertSame(100000, $penyewaan->dp_amount);
        $this->assertSame(140000, $penyewaan->remaining_amount);

        // Sisa stok hari ini berkurang langsung (Tenda: 5 - 2 = 3, Kompor: 3 - 1 = 2)
        $this->assertSame(3, $this->alatTenda->hitungStokTersedia($tglSewa, $tglKembali));
        $this->assertSame(2, $this->alatKompor->hitungStokTersedia($tglSewa, $tglKembali));

        // Percobaan melebihi stok tersisa (minta 4 tenda padahal sisa 3) ditolak
        $this->actingAs($this->admin)
            ->post(route('petugas.offline.store'), [
                'mode_pelanggan' => 'terdaftar',
                'user_id' => $this->pelanggan->id,
                'tanggal_sewa' => $tglSewa,
                'tanggal_kembali' => $tglKembali,
                'items' => [
                    ['alat_id' => $this->alatTenda->id, 'jumlah' => 4],
                ],
                'payment_method_id' => $metodeTunai->id,
                'tipe_pembayaran' => 'lunas',
                'status_awal' => 'sedang_disewa',
                'ktp_physical_match' => '1',
            ])
            ->assertSessionHasErrors('items');
    }

    public function test_pesanan_offline_menolak_tanggal_sebelum_hari_ini_dan_tanggal_kembali_yang_sama(): void
    {
        $metodeTunai = PaymentMethod::where('type', 'cash')->firstOrFail();
        $kemarin = now()->subDay()->toDateString();
        $hariIni = now()->toDateString();

        // Tanggal sewa sebelum hari ini ditolak
        $this->actingAs($this->petugas)
            ->post(route('petugas.offline.store'), [
                'mode_pelanggan' => 'terdaftar',
                'user_id' => $this->pelanggan->id,
                'tanggal_sewa' => $kemarin,
                'tanggal_kembali' => $hariIni,
                'items' => [
                    ['alat_id' => $this->alatTenda->id, 'jumlah' => 1],
                ],
                'payment_method_id' => $metodeTunai->id,
                'tipe_pembayaran' => 'lunas',
                'status_awal' => 'sedang_disewa',
                'ktp_physical_match' => '1',
            ])
            ->assertSessionHasErrors('tanggal_sewa');

        // Tanggal sewa dan tanggal kembali di tanggal yang sama ditolak
        $this->actingAs($this->petugas)
            ->post(route('petugas.offline.store'), [
                'mode_pelanggan' => 'terdaftar',
                'user_id' => $this->pelanggan->id,
                'tanggal_sewa' => $hariIni,
                'tanggal_kembali' => $hariIni,
                'items' => [
                    ['alat_id' => $this->alatTenda->id, 'jumlah' => 1],
                ],
                'payment_method_id' => $metodeTunai->id,
                'tipe_pembayaran' => 'lunas',
                'status_awal' => 'sedang_disewa',
                'ktp_physical_match' => '1',
            ])
            ->assertSessionHasErrors('tanggal_kembali');
    }

    public function test_admin_dapat_ekspor_laporan_transaksi_ke_excel_terformat_rapi(): void
    {
        $metodeTunai = PaymentMethod::where('type', 'cash')->firstOrFail();
        $tglSewa = now()->toDateString();
        $tglKembali = now()->addDays(2)->toDateString();

        $this->actingAs($this->petugas)
            ->post(route('petugas.offline.store'), [
                'mode_pelanggan' => 'terdaftar',
                'user_id' => $this->pelanggan->id,
                'tanggal_sewa' => $tglSewa,
                'tanggal_kembali' => $tglKembali,
                'items' => [
                    ['alat_id' => $this->alatTenda->id, 'jumlah' => 2],
                    ['alat_id' => $this->alatKompor->id, 'jumlah' => 1],
                ],
                'payment_method_id' => $metodeTunai->id,
                'tipe_pembayaran' => 'lunas',
                'status_awal' => 'sedang_disewa',
                'ktp_physical_match' => '1',
            ])
            ->assertRedirect();

        $penyewaan = Penyewaan::latest('id')->firstOrFail();

        // Petugas tidak boleh mengakses ekspor laporan admin
        $this->actingAs($this->petugas)
            ->get(route('admin.laporan.export'))
            ->assertForbidden();

        // Halaman laporan admin menampilkan tombol Export Excel (.xlsx)
        $this->actingAs($this->admin)
            ->get(route('admin.laporan.index'))
            ->assertOk()
            ->assertSee('Export Excel (.xlsx)');

        // Ekspor Excel menghasilkan file .xlsx valid dengan dua sheet rapi
        $response = $this->actingAs($this->admin)
            ->get(route('admin.laporan.export', ['status_sewa' => 'sedang_disewa']))
            ->assertOk();

        $this->assertStringContainsString(
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            (string) $response->headers->get('content-type')
        );

        $tempFile = tempnam(sys_get_temp_dir(), 'laporan_test_').'.xlsx';
        file_put_contents($tempFile, $response->streamedContent());

        try {
            $spreadsheet = IOFactory::load($tempFile);
            $this->assertSame(['Rekap Transaksi', 'Rincian Item'], $spreadsheet->getSheetNames());

            $sheetRekap = $spreadsheet->getSheetByName('Rekap Transaksi');
            $this->assertSame('RIMBACAMP OUTDOOR — LAPORAN TRANSAKSI PENYEWAAN', $sheetRekap->getCell('A1')->getValue());
            $this->assertSame($penyewaan->kode_booking, $sheetRekap->getCell('B8')->getValue());
            $this->assertSame('Walk-in', $sheetRekap->getCell('C8')->getValue());
            $this->assertEquals(240000, $sheetRekap->getCell('K8')->getValue());
            $this->assertSame('=SUM(K8:K8)', $sheetRekap->getCell('K9')->getValue());

            $sheetRincian = $spreadsheet->getSheetByName('Rincian Item');
            $this->assertSame('Tenda Dome 4P', $sheetRincian->getCell('E5')->getValue());
            $this->assertSame('Kompor Portable', $sheetRincian->getCell('E6')->getValue());
            $this->assertSame('=SUM(J5:J6)', $sheetRincian->getCell('J7')->getValue());
        } finally {
            @unlink($tempFile);
        }
    }

    public function test_admin_dapat_mencetak_halaman_laporan_semua_transaksi_tanpa_sidebar_dashboard(): void
    {
        $metodeTunai = PaymentMethod::where('type', 'cash')->firstOrFail();

        $sewaAktif = Penyewaan::create([
            'kode_booking' => 'CMP-CETAK-001',
            'user_id' => $this->pelanggan->id,
            'payment_method_id' => $metodeTunai->id,
            'tanggal_sewa' => now()->addDays(1)->toDateString(),
            'tanggal_kembali' => now()->addDays(3)->toDateString(),
            'tipe_pembayaran' => 'lunas',
            'payment_type' => 'full',
            'payment_status' => 'paid',
            'total_harga' => 150000,
            'jumlah_dibayar' => 150000,
            'dp_amount' => 0,
            'remaining_amount' => 0,
            'status_sewa' => 'sedang_disewa',
            'is_offline' => true,
            'status_jaminan_ktp' => 'ditahan_di_toko',
        ]);

        $sewaAktif->detailPenyewaan()->create([
            'alat_id' => $this->alatTenda->id,
            'jumlah' => 1,
            'harga_satuan' => 50000,
            'subtotal' => 100000,
        ]);

        $sewaSelesai = Penyewaan::create([
            'kode_booking' => 'CMP-CETAK-002',
            'user_id' => $this->pelanggan->id,
            'payment_method_id' => $metodeTunai->id,
            'tanggal_sewa' => now()->addDays(4)->toDateString(),
            'tanggal_kembali' => now()->addDays(5)->toDateString(),
            'tipe_pembayaran' => 'lunas',
            'payment_type' => 'full',
            'payment_status' => 'paid',
            'total_harga' => 40000,
            'jumlah_dibayar' => 40000,
            'dp_amount' => 0,
            'remaining_amount' => 0,
            'status_sewa' => 'selesai',
            'is_offline' => false,
            'status_jaminan_ktp' => 'dikembalikan',
        ]);

        $sewaSelesai->detailPenyewaan()->create([
            'alat_id' => $this->alatKompor->id,
            'jumlah' => 2,
            'harga_satuan' => 20000,
            'subtotal' => 40000,
        ]);

        // Petugas ditolak mengakses halaman cetak laporan admin
        $this->actingAs($this->petugas)
            ->get(route('admin.laporan.cetak'))
            ->assertForbidden();

        // Tombol Cetak Laporan pada halaman laporan mengarah ke route cetak khusus
        $this->actingAs($this->admin)
            ->get(route('admin.laporan.index'))
            ->assertOk()
            ->assertSee(route('admin.laporan.cetak'), false);

        // Halaman cetak menampilkan seluruh transaksi tanpa chrome sidebar dashboard
        $this->actingAs($this->admin)
            ->get(route('admin.laporan.cetak'))
            ->assertOk()
            ->assertDontSee('id="sidebar"', false)
            ->assertSee('Laporan Transaksi Penyewaan Alat Camping')
            ->assertSee('CMP-CETAK-001')
            ->assertSee('CMP-CETAK-002')
            ->assertSee('Budi Santoso')
            ->assertSee('Tenda Dome 4P (1x)')
            ->assertSee('Kompor Portable (2x)');

        // Filter status pada halaman cetak hanya menampilkan status yang dipilih
        $this->actingAs($this->admin)
            ->get(route('admin.laporan.cetak', ['status_sewa' => 'selesai']))
            ->assertOk()
            ->assertSee('CMP-CETAK-002')
            ->assertDontSee('CMP-CETAK-001');
    }
}
