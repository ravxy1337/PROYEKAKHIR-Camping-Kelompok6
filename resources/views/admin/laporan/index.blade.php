@extends('layouts.dashboard')

@section('judul', 'Laporan Transaksi')

@section('konten')
<div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
    <p class="text-sm text-zinc-600">Rekap seluruh transaksi penyewaan online maupun walk-in dan status pembayaran pelanggan.</p>
    <div class="flex flex-col gap-2 sm:flex-row sm:flex-wrap sm:items-center">
        <a href="{{ route('petugas.offline.create') }}" class="tombol-utama w-full sm:w-auto">
            <x-ikon nama="tambah" kelas="h-4 w-4" />
            Input Pesanan Offline
        </a>
        <a href="{{ route('admin.laporan.export', request()->only(['tanggal_mulai', 'tanggal_akhir', 'status_sewa'])) }}" class="tombol-garis w-full sm:w-auto">
            <x-ikon nama="unduh" kelas="h-4 w-4 text-[#14532D]" />
            Export Excel (.xlsx)
        </a>
        <a href="{{ route('admin.laporan.cetak', request()->only(['tanggal_mulai', 'tanggal_akhir', 'status_sewa'])) }}" target="_blank" rel="noopener" class="tombol-garis w-full sm:w-auto">
            <x-ikon nama="laporan" kelas="h-4 w-4" />
            Cetak Laporan
        </a>
    </div>
</div>

{{-- Filter Laporan --}}
<form action="{{ route('admin.laporan.index') }}" method="GET" class="mt-5 grid grid-cols-1 gap-3 rounded-xl border border-zinc-200 bg-white p-4 sm:grid-cols-2 lg:grid-cols-4">
    <div>
        <label class="label-input">Dari Tanggal</label>
        <input type="date" name="tanggal_mulai" value="{{ $tanggalMulai }}" class="kolom-input">
    </div>
    <div>
        <label class="label-input">Sampai Tanggal</label>
        <input type="date" name="tanggal_akhir" value="{{ $tanggalAkhir }}" class="kolom-input">
    </div>
    <div>
        <label class="label-input">Status Sewa</label>
        <select name="status_sewa" class="kolom-input">
            <option value="">Semua Status</option>
            @foreach (['menunggu_acc' => 'Menunggu ACC', 'siap_diambil' => 'Siap Diambil', 'sedang_disewa' => 'Sedang Disewa', 'selesai' => 'Selesai', 'ditolak' => 'Ditolak', 'dibatalkan' => 'Dibatalkan'] as $kode => $label)
                <option value="{{ $kode }}" @selected($statusSewa === $kode)>{{ $label }}</option>
            @endforeach
        </select>
    </div>
    <div class="flex items-end gap-2">
        <button type="submit" class="tombol-utama flex-1">Filter</button>
        <a href="{{ route('admin.laporan.index') }}" class="tombol-garis">Reset</a>
    </div>
</form>

<div class="mt-6 grid grid-cols-1 gap-4 sm:grid-cols-3">
    <div class="min-w-0 rounded-xl border border-[#E4E4E7] bg-white p-4 sm:p-5">
        <div class="flex items-center justify-between gap-2">
            <span class="truncate text-xs font-medium text-zinc-500">Total Transaksi</span>
            <x-ikon nama="laporan" kelas="h-4 w-4 shrink-0 text-zinc-400" />
        </div>
        <p class="mt-3 text-xl font-semibold tracking-tight text-zinc-900 tabular-nums sm:text-2xl">{{ $totalTransaksi }}</p>
    </div>
    <div class="min-w-0 rounded-xl border border-[#E4E4E7] bg-white p-4 sm:p-5">
        <div class="flex items-center justify-between gap-2">
            <span class="truncate text-xs font-medium text-zinc-500">Transaksi Selesai</span>
            <x-ikon nama="cek-lingkaran" kelas="h-4 w-4 shrink-0 text-zinc-400" />
        </div>
        <p class="mt-3 text-xl font-semibold tracking-tight text-zinc-900 tabular-nums sm:text-2xl">{{ $transaksiSelesai }}</p>
    </div>
    <div class="min-w-0 rounded-xl border border-[#E4E4E7] bg-white p-4 sm:p-5">
        <div class="flex items-center justify-between gap-2">
            <span class="truncate text-xs font-medium text-zinc-500">Total Pembayaran Masuk</span>
            <x-ikon nama="uang" kelas="h-4 w-4 shrink-0 text-zinc-400" />
        </div>
        <p class="mt-3 break-words text-xl font-semibold tracking-tight text-zinc-900 tabular-nums sm:text-2xl">@rupiah($totalPemasukan)</p>
    </div>
</div>

<div class="mt-6 overflow-hidden rounded-xl border border-zinc-200 bg-white">
    <div class="w-full overflow-x-auto">
        <table class="w-full text-left text-sm">
            <thead class="border-b border-zinc-200 bg-zinc-50 text-[11px] font-medium uppercase tracking-wider text-zinc-500">
                <tr>
                    <th class="px-6 py-3">Kode Booking</th>
                    <th class="px-6 py-3">Pelanggan</th>
                    <th class="px-6 py-3">Alat</th>
                    <th class="px-6 py-3">Jadwal</th>
                    <th class="px-6 py-3">Pembayaran</th>
                    <th class="px-6 py-3">Status</th>
                    <th class="px-6 py-3 text-right">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-zinc-200">
                @forelse ($daftarTransaksi as $sewa)
                    @php
                        $dpBelumLunas = $sewa->adalahDpBelumLunas();
                    @endphp
                    <tr class="transition hover:bg-zinc-50/70">
                        <td class="whitespace-nowrap px-6 py-4 font-mono text-xs font-medium text-zinc-900">
                            {{ $sewa->kode_booking }}
                            @if ($sewa->is_offline)
                                <span class="ml-1 rounded border border-zinc-200 bg-zinc-100 px-1.5 py-0.5 font-sans text-[10px] font-medium text-zinc-700">Walk-in</span>
                            @endif
                        </td>
                        <td class="whitespace-nowrap px-6 py-4 text-zinc-800">{{ $sewa->pelanggan->nama_lengkap ?? '-' }}</td>
                        <td class="px-6 py-4 text-zinc-600">
                            @foreach ($sewa->detailPenyewaan as $detail)
                                <span class="block max-w-[200px] truncate">{{ $detail->alat->nama_alat ?? '-' }} ({{ $detail->jumlah }}x)</span>
                            @endforeach
                        </td>
                        <td class="whitespace-nowrap px-6 py-4 text-xs text-zinc-600 tabular-nums">
                            {{ $sewa->tanggal_sewa->locale('id')->translatedFormat('d M') }} s/d {{ $sewa->tanggal_kembali->locale('id')->translatedFormat('d M Y') }}
                        </td>
                        <td class="whitespace-nowrap px-6 py-4 tabular-nums">
                            <p class="font-medium text-zinc-900">@rupiah($sewa->jumlah_dibayar)</p>
                            @if ($dpBelumLunas)
                                <p class="text-[11px] font-medium text-amber-700">DP Dibayar (Sisa: @rupiah($sewa->sisaTagihan()))</p>
                            @else
                                <p class="text-xs text-zinc-500">{{ strtoupper($sewa->tipe_pembayaran) }} &middot; Total @rupiah($sewa->total_harga)</p>
                            @endif
                        </td>
                        <td class="whitespace-nowrap px-6 py-4">
                            <form action="{{ route('admin.laporan.status', $sewa) }}" method="POST">
                                @csrf
                                @method('PATCH')
                                <select name="status_sewa" onchange="this.form.submit()" class="rounded-lg border border-zinc-200 bg-zinc-50 px-2.5 py-1 text-xs font-medium text-zinc-800 focus:border-[#14532D] focus:outline-none">
                                    @foreach (['menunggu_acc' => 'Menunggu ACC', 'siap_diambil' => 'Siap Diambil', 'sedang_disewa' => 'Sedang Disewa', 'selesai' => 'Selesai', 'ditolak' => 'Ditolak', 'dibatalkan' => 'Dibatalkan'] as $kode => $label)
                                        <option value="{{ $kode }}" @selected($sewa->status_sewa === $kode) @disabled($kode === 'selesai' && $dpBelumLunas)>
                                            {{ ($kode === 'selesai' && $dpBelumLunas) ? 'Selesai (Lunasi DP dahulu)' : $label }}
                                        </option>
                                    @endforeach
                                </select>
                            </form>
                            @if ($sewa->status_sewa === 'sedang_disewa' && $dpBelumLunas)
                                <p class="mt-1 text-[11px] font-medium text-amber-700">Lunasi DP terlebih dahulu</p>
                            @endif
                        </td>
                        <td class="whitespace-nowrap px-6 py-4 text-right">
                            <div class="inline-flex items-center gap-2">
                                <a href="{{ route('petugas.verifikasi.detail', $sewa) }}" @class([
                                    'px-3 py-1.5 text-xs',
                                    'tombol-utama' => $dpBelumLunas,
                                    'tombol-garis' => ! $dpBelumLunas,
                                ])>
                                    {{ $dpBelumLunas ? 'Input Pelunasan DP' : 'Lihat' }}
                                </a>
                                <form action="{{ route('admin.laporan.destroy', $sewa) }}" method="POST" onsubmit="return confirm('Hapus transaksi ini secara permanen?')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="tombol-bahaya px-3 py-1.5 text-xs">Hapus</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="px-6 py-14 text-center text-sm text-zinc-500">Belum ada transaksi penyewaan yang tercatat.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
@endsection
