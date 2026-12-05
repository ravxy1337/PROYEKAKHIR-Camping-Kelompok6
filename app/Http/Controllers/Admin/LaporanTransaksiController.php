<?php

namespace App\Http\Controllers\Admin;

use App\Exports\LaporanTransaksiExcelExport;
use App\Http\Controllers\Controller;
use App\Models\Penyewaan;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LaporanTransaksiController extends Controller
{
    // Tampilkan rekap dan filter laporan transaksi penyewaan
    public function indeks(Request $request): View
    {
        $tanggalMulai = $request->query('tanggal_mulai');
        $tanggalAkhir = $request->query('tanggal_akhir');
        $statusSewa = $request->query('status_sewa');

        $daftarTransaksi = $this->queryLaporan($tanggalMulai, $tanggalAkhir, $statusSewa)->get();

        $totalTransaksi = $daftarTransaksi->count();
        $transaksiSelesai = $daftarTransaksi->where('status_sewa', 'selesai')->count();
        $totalPemasukan = $daftarTransaksi
            ->whereIn('status_sewa', ['siap_diambil', 'sedang_disewa', 'selesai'])
            ->sum('jumlah_dibayar');

        return view('admin.laporan.index', compact(
            'daftarTransaksi',
            'totalTransaksi',
            'transaksiSelesai',
            'totalPemasukan',
            'tanggalMulai',
            'tanggalAkhir',
            'statusSewa'
        ));
    }

    // Ekspor rekap laporan transaksi penyewaan ke file Excel (.xlsx) terformat rapi
    public function eksporExcel(Request $request): StreamedResponse
    {
        $tanggalMulai = $request->query('tanggal_mulai');
        $tanggalAkhir = $request->query('tanggal_akhir');
        $statusSewa = $request->query('status_sewa');

        $daftarTransaksi = $this->queryLaporan($tanggalMulai, $tanggalAkhir, $statusSewa)->get();
        $eksportir = new LaporanTransaksiExcelExport($daftarTransaksi, [
            'tanggal_mulai' => $tanggalMulai,
            'tanggal_akhir' => $tanggalAkhir,
            'status_sewa' => $statusSewa,
        ]);

        $namaFile = 'Laporan-Transaksi-RimbaCamp-'.now()->format('Ymd-His').'.xlsx';

        return response()->streamDownload(function () use ($eksportir): void {
            $eksportir->tulisKeOutput();
        }, $namaFile, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'max-age=0',
        ]);
    }

    // Tampilkan halaman khusus cetak laporan seluruh transaksi (tanpa layout dashboard)
    public function cetakLaporan(Request $request): View
    {
        $tanggalMulai = $request->query('tanggal_mulai');
        $tanggalAkhir = $request->query('tanggal_akhir');
        $statusSewa = $request->query('status_sewa');

        $daftarTransaksi = $this->queryLaporan($tanggalMulai, $tanggalAkhir, $statusSewa)->get();

        $totalTransaksi = $daftarTransaksi->count();
        $transaksiSelesai = $daftarTransaksi->where('status_sewa', 'selesai')->count();
        $totalNilaiSewa = $daftarTransaksi
            ->whereNotIn('status_sewa', ['ditolak', 'dibatalkan'])
            ->sum('total_harga');
        $totalPemasukan = $daftarTransaksi
            ->whereIn('status_sewa', ['siap_diambil', 'sedang_disewa', 'selesai'])
            ->sum('jumlah_dibayar');
        $dicetakPada = now('Asia/Jakarta');
        $dicetakOleh = $request->user()?->nama_lengkap ?? 'Administrator';

        return view('admin.laporan.cetak', compact(
            'daftarTransaksi',
            'totalTransaksi',
            'transaksiSelesai',
            'totalNilaiSewa',
            'totalPemasukan',
            'tanggalMulai',
            'tanggalAkhir',
            'statusSewa',
            'dicetakPada',
            'dicetakOleh'
        ));
    }

    private function queryLaporan(?string $tanggalMulai, ?string $tanggalAkhir, ?string $statusSewa): Builder
    {
        return Penyewaan::with(['pelanggan', 'detailPenyewaan.alat.kategori', 'paymentMethod'])
            ->when($tanggalMulai, fn ($q) => $q->whereDate('tanggal_sewa', '>=', $tanggalMulai))
            ->when($tanggalAkhir, fn ($q) => $q->whereDate('tanggal_sewa', '<=', $tanggalAkhir))
            ->when($statusSewa, fn ($q) => $q->where('status_sewa', $statusSewa))
            ->latest();
    }

    // Perbarui status transaksi dari halaman laporan dengan validasi pelunasan DP & denda
    public function perbaruiStatus(Request $request, Penyewaan $penyewaan): RedirectResponse
    {
        $dataValid = $request->validate([
            'status_sewa' => ['required', Rule::in(['menunggu_acc', 'ditolak', 'siap_diambil', 'sedang_disewa', 'selesai', 'dibatalkan'])],
        ]);

        if ($dataValid['status_sewa'] === 'selesai') {
            if ($penyewaan->memilikiTagihanDpBelumLunas()) {
                return back()->with('galat', 'Pesanan tidak dapat diselesaikan sebelum sisa pembayaran DP dilunasi.');
            }

            if ($penyewaan->denda()->where('status_bayar', 'belum_lunas')->exists()) {
                return back()->with('galat', 'Pesanan tidak dapat diselesaikan sebelum seluruh denda dilunasi.');
            }
        }

        $penyewaan->update(['status_sewa' => $dataValid['status_sewa']]);

        return redirect()->route('admin.laporan.index')->with('sukses', 'Status transaksi berhasil diperbarui.');
    }

    // Hapus data transaksi penyewaan
    public function hapus(Penyewaan $penyewaan): RedirectResponse
    {
        $penyewaan->delete();

        return redirect()->route('admin.laporan.index')->with('sukses', 'Transaksi penyewaan berhasil dihapus.');
    }
}
