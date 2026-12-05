<!DOCTYPE html>
<html lang="id" class="bg-zinc-100">
<head>
    @section('judul', 'Cetak Laporan Transaksi')
    @include('partials.kepala')
    <style>
        @page {
            size: A4 landscape;
            margin: 12mm;
        }

        .lembar-laporan {
            background: #ffffff;
            color: #18181b;
        }

        @media print {
            .no-print {
                display: none !important;
            }

            html,
            body {
                background: #ffffff !important;
                margin: 0 !important;
                padding: 0 !important;
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }

            .wadah-cetak {
                max-width: 100% !important;
                margin: 0 !important;
                padding: 0 !important;
            }

            .lembar-laporan {
                border: none !important;
                border-radius: 0 !important;
                box-shadow: none !important;
                padding: 0 !important;
            }

            thead {
                display: table-header-group;
            }

            tfoot {
                display: table-row-group;
            }

            tr {
                break-inside: avoid;
                page-break-inside: avoid;
            }
        }
    </style>
</head>
<body class="min-h-screen bg-zinc-100 py-6 font-sans text-zinc-900 antialiased">
@php
    $formatTanggal = static fn (?string $tanggal): string => $tanggal
        ? \Carbon\Carbon::parse($tanggal)->locale('id')->translatedFormat('d M Y')
        : '';

    $teksPeriode = match (true) {
        filled($tanggalMulai) && filled($tanggalAkhir) => $formatTanggal($tanggalMulai).' s/d '.$formatTanggal($tanggalAkhir),
        filled($tanggalMulai) => 'Mulai '.$formatTanggal($tanggalMulai),
        filled($tanggalAkhir) => 'Sampai '.$formatTanggal($tanggalAkhir),
        default => 'Semua Periode',
    };

    $statusKode = is_string($statusSewa ?? null) ? trim($statusSewa) : '';
    $teksStatus = $statusKode !== ''
        ? (\App\Models\Penyewaan::LABEL_STATUS[$statusKode] ?? ucwords(str_replace('_', ' ', $statusKode)))
        : 'Semua Status';
@endphp

<div class="wadah-cetak mx-auto max-w-6xl px-4 sm:px-6">
    {{-- Bilah aksi layar (tidak ikut dicetak) --}}
    <div class="no-print mb-4 flex flex-wrap items-center justify-between gap-3">
        <a href="{{ route('admin.laporan.index', request()->only(['tanggal_mulai', 'tanggal_akhir', 'status_sewa'])) }}" class="tombol-garis py-2 text-xs">
            <x-ikon nama="panah-kiri" kelas="h-3.5 w-3.5" />
            Kembali ke Laporan
        </a>
        <div class="flex items-center gap-2">
            <a href="{{ route('admin.laporan.export', request()->only(['tanggal_mulai', 'tanggal_akhir', 'status_sewa'])) }}" class="tombol-garis py-2 text-xs">
                <x-ikon nama="unduh" kelas="h-3.5 w-3.5 text-[#14532D]" />
                Export Excel (.xlsx)
            </a>
            <button type="button" onclick="window.print()" class="tombol-utama py-2 text-xs">
                <x-ikon nama="laporan" kelas="h-3.5 w-3.5" />
                Cetak / Simpan PDF
            </button>
        </div>
    </div>

    {{-- Lembar Dokumen Laporan Resmi --}}
    <article class="lembar-laporan rounded-xl border border-zinc-200 p-6 shadow-sm sm:p-8">
        {{-- Header Dokumen --}}
        <header class="flex flex-col gap-4 border-b-2 border-[#14532D] pb-4 sm:flex-row sm:items-start sm:justify-between">
            <div>
                <p class="text-xs font-bold uppercase tracking-[0.2em] text-[#14532D]">RIMBACAMP OUTDOOR</p>
                <h1 class="mt-1 text-xl font-bold tracking-tight text-zinc-900">Laporan Transaksi Penyewaan Alat Camping</h1>
                <p class="mt-0.5 text-xs text-zinc-500">Rekap seluruh transaksi penyewaan online dan walk-in beserta rincian alat serta status pembayaran.</p>
            </div>
            <dl class="grid grid-cols-2 gap-x-6 gap-y-1 text-xs sm:text-right">
                <div>
                    <dt class="text-zinc-500">Periode</dt>
                    <dd class="font-semibold text-zinc-900">{{ $teksPeriode }}</dd>
                </div>
                <div>
                    <dt class="text-zinc-500">Status Filter</dt>
                    <dd class="font-semibold text-zinc-900">{{ $teksStatus }}</dd>
                </div>
                <div>
                    <dt class="text-zinc-500">Dicetak Pada</dt>
                    <dd class="font-medium text-zinc-800 tabular-nums">{{ $dicetakPada->locale('id')->translatedFormat('d M Y H:i') }} WIB</dd>
                </div>
                <div>
                    <dt class="text-zinc-500">Dicetak Oleh</dt>
                    <dd class="font-medium text-zinc-800">{{ $dicetakOleh }}</dd>
                </div>
            </dl>
        </header>

        {{-- Ringkasan Statistik Laporan --}}
        <section class="mt-5 grid grid-cols-2 gap-3 sm:grid-cols-4">
            <div class="rounded-lg border border-zinc-200 bg-zinc-50/70 px-3.5 py-2.5">
                <p class="text-[11px] font-medium text-zinc-500">Total Transaksi</p>
                <p class="mt-1 text-lg font-bold text-zinc-900 tabular-nums">{{ $totalTransaksi }}</p>
            </div>
            <div class="rounded-lg border border-zinc-200 bg-zinc-50/70 px-3.5 py-2.5">
                <p class="text-[11px] font-medium text-zinc-500">Transaksi Selesai</p>
                <p class="mt-1 text-lg font-bold text-zinc-900 tabular-nums">{{ $transaksiSelesai }}</p>
            </div>
            <div class="rounded-lg border border-zinc-200 bg-zinc-50/70 px-3.5 py-2.5">
                <p class="text-[11px] font-medium text-zinc-500">Total Nilai Sewa</p>
                <p class="mt-1 text-lg font-bold text-zinc-900 tabular-nums">@rupiah($totalNilaiSewa)</p>
            </div>
            <div class="rounded-lg border border-[#14532D]/20 bg-emerald-50/50 px-3.5 py-2.5">
                <p class="text-[11px] font-medium text-[#14532D]">Total Pembayaran Masuk</p>
                <p class="mt-1 text-lg font-bold text-[#14532D] tabular-nums">@rupiah($totalPemasukan)</p>
            </div>
        </section>

        {{-- Tabel Penuh Semua Transaksi --}}
        <section class="mt-5 overflow-x-auto">
            <table class="w-full border-collapse text-left text-xs">
                <thead>
                    <tr class="border-y border-zinc-300 bg-zinc-100 text-[10.5px] font-semibold uppercase tracking-wider text-zinc-700">
                        <th class="px-2.5 py-2.5 text-center">No</th>
                        <th class="px-2.5 py-2.5">Kode Booking</th>
                        <th class="px-2.5 py-2.5">Pelanggan</th>
                        <th class="px-2.5 py-2.5">Rincian Alat</th>
                        <th class="px-2.5 py-2.5">Jadwal Sewa</th>
                        <th class="px-2.5 py-2.5">Pembayaran</th>
                        <th class="px-2.5 py-2.5 text-right">Total Sewa</th>
                        <th class="px-2.5 py-2.5 text-right">Dibayar</th>
                        <th class="px-2.5 py-2.5">Status Sewa</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-zinc-200">
                    @forelse ($daftarTransaksi as $indeks => $sewa)
                        @php
                            $dpBelumLunas = $sewa->adalahDpBelumLunas();
                            $durasiHari = max(1, $sewa->tanggal_sewa->diffInDays($sewa->tanggal_kembali));
                            $statusItem = (string) ($sewa->status_sewa ?? '');
                            $labelStatus = \App\Models\Penyewaan::LABEL_STATUS[$statusItem]
                                ?? ucwords(str_replace('_', ' ', $statusItem));
                        @endphp
                        <tr class="align-top">
                            <td class="px-2.5 py-2.5 text-center text-zinc-500 tabular-nums">{{ $indeks + 1 }}</td>
                            <td class="whitespace-nowrap px-2.5 py-2.5">
                                <p class="font-mono font-semibold text-zinc-900">{{ $sewa->kode_booking }}</p>
                                <p class="text-[10px] text-zinc-500">{{ $sewa->is_offline ? 'Walk-in (Toko)' : 'Online' }}</p>
                            </td>
                            <td class="px-2.5 py-2.5">
                                <p class="font-medium text-zinc-900">{{ $sewa->pelanggan->nama_lengkap ?? '-' }}</p>
                                @if ($sewa->pelanggan?->no_hp)
                                    <p class="text-[10.5px] text-zinc-500 tabular-nums">{{ $sewa->pelanggan->no_hp }}</p>
                                @endif
                            </td>
                            <td class="px-2.5 py-2.5 text-zinc-700">
                                @foreach ($sewa->detailPenyewaan as $detail)
                                    <p class="leading-snug">{{ $detail->alat->nama_alat ?? 'Alat dihapus' }} ({{ $detail->jumlah }}x)</p>
                                @endforeach
                            </td>
                            <td class="whitespace-nowrap px-2.5 py-2.5 tabular-nums">
                                <p class="text-zinc-800">{{ $sewa->tanggal_sewa->locale('id')->translatedFormat('d M') }} s/d {{ $sewa->tanggal_kembali->locale('id')->translatedFormat('d M Y') }}</p>
                                <p class="text-[10.5px] text-zinc-500">{{ $durasiHari }} hari</p>
                            </td>
                            <td class="whitespace-nowrap px-2.5 py-2.5">
                                <p class="font-medium text-zinc-800">{{ $sewa->paymentMethod?->name ?? '-' }}</p>
                                <p class="text-[10.5px] text-zinc-500">{{ strtoupper($sewa->tipe_pembayaran ?? 'lunas') }}</p>
                            </td>
                            <td class="whitespace-nowrap px-2.5 py-2.5 text-right font-medium text-zinc-900 tabular-nums">
                                @rupiah($sewa->total_harga)
                            </td>
                            <td class="whitespace-nowrap px-2.5 py-2.5 text-right tabular-nums">
                                <p class="font-semibold text-zinc-900">@rupiah($sewa->jumlah_dibayar)</p>
                                @if ($dpBelumLunas)
                                    <p class="text-[10px] font-medium text-amber-700">Sisa: @rupiah($sewa->sisaTagihan())</p>
                                @endif
                            </td>
                            <td class="whitespace-nowrap px-2.5 py-2.5 font-medium text-zinc-800">
                                {{ $labelStatus }}
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="px-4 py-10 text-center text-sm text-zinc-500">
                                Tidak ada transaksi penyewaan pada periode atau status yang dipilih.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
                @if ($daftarTransaksi->isNotEmpty())
                    <tfoot>
                        <tr class="border-t-2 border-zinc-300 bg-zinc-50 font-semibold text-zinc-900">
                            <td colspan="6" class="px-2.5 py-3 text-right uppercase tracking-wider text-[11px] text-zinc-600">
                                Total ({{ $totalTransaksi }} Transaksi)
                            </td>
                            <td class="whitespace-nowrap px-2.5 py-3 text-right tabular-nums">@rupiah($totalNilaiSewa)</td>
                            <td class="whitespace-nowrap px-2.5 py-3 text-right text-[#14532D] tabular-nums">@rupiah($totalPemasukan)</td>
                            <td class="px-2.5 py-3"></td>
                        </tr>
                    </tfoot>
                @endif
            </table>
        </section>

        {{-- Footer Dokumen --}}
        <footer class="mt-6 flex flex-wrap items-center justify-between gap-2 border-t border-zinc-200 pt-3 text-[11px] text-zinc-500">
            <p>Dokumen resmi rekap transaksi RimbaCamp Outdoor.</p>
            <p class="tabular-nums">Total transaksi tercatat: {{ $totalTransaksi }}</p>
        </footer>
    </article>
</div>
</body>
</html>

