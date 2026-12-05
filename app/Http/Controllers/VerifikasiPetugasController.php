<?php

namespace App\Http\Controllers;

use App\Models\Denda;
use App\Models\PaymentMethod;
use App\Models\Penyewaan;
use App\Services\LayananCekNik;
use App\Support\MediaHelper;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class VerifikasiPetugasController extends Controller
{
    // Tampilkan daftar antrean pesanan untuk petugas dan admin
    public function daftarAntrean(Request $request): View
    {
        $statusQuery = $request->query('status');
        $filterStatus = is_string($statusQuery) && $statusQuery !== '' ? $statusQuery : null;

        $daftarAntrean = Penyewaan::with(['pelanggan', 'detailPenyewaan.alat.kategori', 'paymentMethod', 'settledBy'])
            ->when(
                $filterStatus,
                fn ($q) => $q->where('status_sewa', $filterStatus),
                fn ($q) => $q->whereIn('status_sewa', ['menunggu_acc', 'siap_diambil', 'sedang_disewa'])
            )
            ->latest()
            ->get();

        $ringkasanAntrean = [
            'menunggu_acc' => Penyewaan::where('status_sewa', 'menunggu_acc')->count(),
            'siap_diambil' => Penyewaan::where('status_sewa', 'siap_diambil')->count(),
            'sedang_disewa' => Penyewaan::where('status_sewa', 'sedang_disewa')->count(),
            'selesai' => Penyewaan::where('status_sewa', 'selesai')->count(),
        ];

        $daftarMetodePelunasan = PaymentMethod::aktif()->orderBy('id')->get();

        return view('petugas.antrean', compact('daftarAntrean', 'filterStatus', 'ringkasanAntrean', 'daftarMetodePelunasan'));
    }

    // Tampilkan detail verifikasi berdampingan antara foto KTP, bukti bayar, pelunasan DP, dan data API NIK
    public function detailVerifikasi(Penyewaan $penyewaan, LayananCekNik $layananCekNik): View
    {
        $penyewaan->load(['pelanggan', 'petugas', 'detailPenyewaan.alat.kategori', 'denda', 'paymentMethod', 'settledBy', 'createdBy']);

        $dataApiNik = null;
        if (! empty($penyewaan->pelanggan->nik)) {
            $dataApiNik = $layananCekNik->periksaNik($penyewaan->pelanggan->nik);
        }

        $daftarMetodePelunasan = PaymentMethod::aktif()->orderBy('id')->get();

        return view('petugas.detail-verifikasi', compact('penyewaan', 'dataApiNik', 'daftarMetodePelunasan'));
    }

    // Setujui pesanan (ACC) dan ubah status menjadi siap diambil
    public function setujuiPesanan(Penyewaan $penyewaan): RedirectResponse
    {
        $penyewaan->update([
            'status_sewa' => 'siap_diambil',
            'petugas_id' => Auth::id(),
            'catatan_penolakan' => null,
        ]);

        return redirect()->route('petugas.verifikasi.detail', $penyewaan->id)
            ->with('sukses', 'Pesanan berhasil di-ACC dan berstatus Siap Diambil.');
    }

    // Tolak pesanan dengan catatan penolakan wajib
    public function tolakPesanan(Request $request, Penyewaan $penyewaan): RedirectResponse
    {
        $dataValid = $request->validate([
            'catatan_penolakan' => ['required', 'string', 'min:5'],
        ], [
            'catatan_penolakan.required' => 'Catatan alasan penolakan wajib diisi.',
        ]);

        $penyewaan->update([
            'status_sewa' => 'ditolak',
            'petugas_id' => Auth::id(),
            'catatan_penolakan' => $dataValid['catatan_penolakan'],
        ]);

        return redirect()->route('petugas.verifikasi.detail', $penyewaan->id)
            ->with('sukses', 'Pesanan telah ditolak beserta catatan penolakan.');
    }

    // Proses serah terima alat di toko dan tahan KTP fisik
    public function serahTerimaToko(Penyewaan $penyewaan): RedirectResponse
    {
        $penyewaan->update([
            'status_sewa' => 'sedang_disewa',
            'status_jaminan_ktp' => 'ditahan_di_toko',
            'ktp_physical_match' => true,
            'ktp_status' => 'verified',
            'pickup_at' => now(),
            'petugas_id' => Auth::id(),
        ]);

        $pesan = $penyewaan->adalahDpBelumLunas()
            ? 'Serah terima berhasil dan alat sedang disewa. Jangan lupa catat bukti pelunasan sisa DP pelanggan.'
            : 'Serah terima berhasil. Alat sedang disewa dan KTP ditahan di toko.';

        return redirect()->route('petugas.verifikasi.detail', $penyewaan->id)
            ->with('sukses', $pesan);
    }

    // Catat pelunasan sisa pembayaran DP beserta bukti pelunasan
    public function pelunasanDp(Request $request, Penyewaan $penyewaan): RedirectResponse
    {
        if (! $penyewaan->adalahDpBelumLunas()) {
            return back()->with('galat', 'Transaksi ini tidak memiliki sisa tagihan DP yang perlu dilunasi.');
        }

        $dataValid = $request->validate([
            'settlement_method' => ['required', 'string', 'max:100'],
            'settlement_proof' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:15360'],
            'settlement_note' => ['nullable', 'string', 'max:500'],
        ], [
            'settlement_method.required' => 'Metode pelunasan wajib dipilih.',
            'settlement_proof.required' => 'Bukti pelunasan DP wajib diunggah.',
            'settlement_proof.image' => 'Bukti pelunasan harus berupa gambar (JPG, PNG, atau WEBP).',
            'settlement_proof.max' => 'Ukuran file bukti pelunasan maksimal 2 MB.',
        ]);

        DB::transaction(function () use ($request, $penyewaan, $dataValid) {
            $pathBukti = MediaHelper::toDataUri($request->file('settlement_proof'));
            $dpAwal = $penyewaan->nominalDpAwal();

            $penyewaan->update([
                'dp_amount' => $dpAwal,
                'remaining_amount' => 0,
                'jumlah_dibayar' => $penyewaan->total_harga,
                'payment_type' => 'dp',
                'payment_status' => 'paid',
                'settlement_proof' => $pathBukti,
                'settlement_method' => $dataValid['settlement_method'],
                'settlement_note' => $dataValid['settlement_note'] ?? null,
                'settled_at' => now(),
                'settled_by' => Auth::id(),
            ]);
        });

        return back()->with('sukses', 'Pelunasan DP berhasil dicatat. Status pembayaran transaksi kini Lunas.');
    }

    // Tampilkan halaman struk cetak transaksi lengkap setelah transaksi selesai
    public function cetakStruk(Penyewaan $penyewaan): View|RedirectResponse
    {
        if ($penyewaan->status_sewa !== 'selesai') {
            return redirect()->route('petugas.verifikasi.detail', $penyewaan)
                ->with('galat', 'Struk hanya dapat dicetak setelah transaksi penyewaan selesai.');
        }

        $penyewaan->load(['pelanggan', 'petugas', 'detailPenyewaan.alat.kategori', 'denda', 'paymentMethod', 'settledBy', 'createdBy']);

        return view('petugas.struk', compact('penyewaan'));
    }

    // Proses pengembalian alat di toko, wajib DP lunas dan seluruh denda dilunasi bersamaan
    public function pengembalianToko(Request $request, Penyewaan $penyewaan): RedirectResponse
    {
        if ($penyewaan->memilikiTagihanDpBelumLunas()) {
            return back()->with('galat', 'Pesanan tidak dapat diselesaikan sebelum sisa pembayaran DP dilunasi.');
        }

        $dataValid = $request->validate([
            'persen_kerusakan' => ['nullable', 'integer', 'min:0', 'max:100'],
            'status_bayar_denda' => ['nullable', Rule::in(['belum_lunas', 'lunas'])],
            'catatan_kondisi' => ['nullable', 'string', 'max:255'],
        ]);

        $hariIni = Carbon::today();
        $tanggalKembali = Carbon::parse($penyewaan->tanggal_kembali);
        $persenKerusakan = (int) ($dataValid['persen_kerusakan'] ?? 0);
        $adaTerlambat = $hariIni->gt($tanggalKembali);
        $adaDendaTersimpanBelumLunas = $penyewaan->denda()->where('status_bayar', 'belum_lunas')->exists();
        $adaDenda = $persenKerusakan > 0 || $adaTerlambat || $adaDendaTersimpanBelumLunas;

        if ($adaDenda && ($dataValid['status_bayar_denda'] ?? null) !== 'lunas') {
            return back()->withInput()->with('galat', 'Denda keterlambatan atau kerusakan wajib dilunasi bersamaan saat menyelesaikan pesanan.');
        }

        $catatanKondisi = $dataValid['catatan_kondisi'] ?: 'Lengkap dan kondisi baik';

        DB::transaction(function () use ($penyewaan, $hariIni, $tanggalKembali, $persenKerusakan, $adaTerlambat, $adaDendaTersimpanBelumLunas, $catatanKondisi) {
            $penyewaan->load('detailPenyewaan');

            $penyewaan->update([
                'status_sewa' => 'selesai',
                'status_jaminan_ktp' => 'dikembalikan',
                'ktp_status' => 'returned',
                'tanggal_dikembalikan_aktual' => $hariIni->toDateString(),
                'catatan_kondisi' => $catatanKondisi,
                'petugas_id' => Auth::id(),
            ]);

            if ($adaDendaTersimpanBelumLunas) {
                $penyewaan->denda()
                    ->where('status_bayar', 'belum_lunas')
                    ->update(['status_bayar' => 'lunas']);
            }

            if ($persenKerusakan > 0) {
                $nominalKerusakan = Denda::hitungDendaKerusakan($penyewaan, $persenKerusakan);
                Denda::create([
                    'penyewaan_id' => $penyewaan->id,
                    'jenis_denda' => 'kerusakan',
                    'keterangan' => "Kerusakan {$persenKerusakan}% ({$catatanKondisi})",
                    'nominal_denda' => $nominalKerusakan,
                    'status_bayar' => 'lunas',
                ]);
            }

            if ($adaTerlambat) {
                $hariTerlambat = (int) $tanggalKembali->diffInDays($hariIni);
                $nominalTerlambat = $hariTerlambat * Denda::hitungTarifHarian($penyewaan);
                Denda::create([
                    'penyewaan_id' => $penyewaan->id,
                    'jenis_denda' => 'keterlambatan',
                    'keterangan' => "Terlambat {$hariTerlambat} hari (100% tarif harian per hari)",
                    'nominal_denda' => $nominalTerlambat,
                    'status_bayar' => 'lunas',
                ]);
            }
        });

        return redirect()->route('petugas.verifikasi.detail', $penyewaan->id)
            ->with('sukses', 'Pengembalian selesai. Alat telah diterima kembali dan KTP fisik telah dikembalikan.');
    }
}
