@extends('layouts.app')

@section('content')
@php
    $bulanIndonesia = ['', 'Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];
@endphp

<div class="space-y-6">
    @if(session('success'))
        <div class="mb-4 px-4 py-3 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm dark:bg-emerald-500/10 dark:border-emerald-500/30 dark:text-emerald-400">{{ session('success') }}</div>
    @endif
    @if(session('error'))
        <div class="mb-4 px-4 py-3 rounded-xl bg-red-50 border border-red-200 text-red-800 text-sm dark:bg-red-500/10 dark:border-red-500/30 dark:text-red-400">{{ session('error') }}</div>
    @endif
    @if($errors->any())
        <div class="mb-4 px-4 py-3 rounded-xl bg-red-50 border border-red-200 text-red-800 text-sm dark:bg-red-500/10 dark:border-red-500/30 dark:text-red-400">
            @foreach($errors->all() as $err)<div>{{ $err }}</div>@endforeach
        </div>
    @endif

    <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
        <div>
            <div class="flex items-center gap-3">
                <h1 class="text-xl lg:text-2xl font-extrabold text-slate-800 dark:text-white tracking-tight">Lembar Kerja RKAS {{ $tahunAnggaran->tahun }}</h1>
            </div>
            <p class="text-sm text-slate-500 dark:text-slate-400 mt-1">
                {{ $tahunAnggaran->sumber_dana }} &mdash; {{ $sekolah->nama_sekolah }}
                (NPSN {{ $sekolah->npsn }})
                <span class="inline-flex items-center gap-1 ml-2 px-2 py-0.5 rounded-full text-[11px] font-bold border
                    @if($tahunAnggaran->status_pengesahan === 'Disahkan') bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-500/10 dark:text-emerald-400 dark:border-emerald-500/30
                    @elseif($tahunAnggaran->status_pengesahan === 'Pergeseran') bg-amber-50 text-amber-700 border-amber-200 dark:bg-amber-500/10 dark:text-amber-400 dark:border-amber-500/30
                    @else bg-slate-100 text-slate-600 border-slate-200 dark:bg-slate-700/50 dark:text-slate-300 dark:border-slate-600
                    @endif">{{ $tahunAnggaran->status_pengesahan }}</span>
            </p>
        </div>
        <div class="flex items-center gap-2 flex-wrap">
            @php $pdfBulanAktif = $selectedBulan > 0 ? $selectedBulan : (int) date('n'); @endphp
            <div id="tour-rkas-cetak" class="relative" x-data="{ open:false }" @click.outside="open=false" @keydown.escape.window="open=false">
                <button type="button" @click="open=!open" class="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-800 text-sm font-semibold text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-700/50 transition-colors">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                    Cetak/Unduh
                    <svg class="w-3.5 h-3.5 text-slate-400" :class="open ? 'rotate-180' : ''" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                </button>
                <div x-show="open" x-cloak x-transition.opacity class="absolute right-0 mt-2 w-72 rounded-xl bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 shadow-xl z-30 overflow-hidden">
                    <div class="p-2 space-y-3 max-h-[70vh] overflow-auto">
                        <div>
                            <div class="px-2 py-1 text-[10px] font-bold tracking-widest uppercase text-slate-400 dark:text-slate-500">Ringkas</div>
                            <a href="{{ route('rkas.pdf-grouped', ['tahun' => $tahunAnggaran->tahun]) }}" class="flex items-center gap-2 px-3 py-2 rounded-lg text-sm text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-700/50">
                                <svg class="w-4 h-4 shrink-0 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                                PDF Lengkap (1 Tahun)
                            </a>
                            <a href="{{ route('rkas.export-grouped', ['tahun' => $tahunAnggaran->tahun]) }}" class="flex items-center gap-2 px-3 py-2 rounded-lg text-sm text-slate-700 dark:text-slate-200 hover:bg-indigo-50 dark:hover:bg-indigo-500/10">
                                <svg class="w-4 h-4 shrink-0 text-emerald-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                                Excel Lengkap (1 Tahun)
                            </a>
                        </div>
                        <div class="border-t border-slate-100 dark:border-slate-700/50 pt-2">
                            <div class="px-2 py-1 text-[10px] font-bold tracking-widest uppercase text-slate-400 dark:text-slate-500">Per Tahap</div>
                            <a href="{{ route('rkas.pdf-per-tahap', ['tahun' => $tahunAnggaran->tahun, 'tahap' => 1]) }}" class="flex items-center gap-2 px-3 py-2 rounded-lg text-sm text-slate-700 dark:text-slate-200 hover:bg-violet-50 dark:hover:bg-violet-500/10">
                                <svg class="w-4 h-4 shrink-0 text-violet-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/></svg>
                                PDF Tahap I
                            </a>
                            <a href="{{ route('rkas.pdf-per-tahap', ['tahun' => $tahunAnggaran->tahun, 'tahap' => 2]) }}" class="flex items-center gap-2 px-3 py-2 rounded-lg text-sm text-slate-700 dark:text-slate-200 hover:bg-amber-50 dark:hover:bg-amber-500/10">
                                <svg class="w-4 h-4 shrink-0 text-amber-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/></svg>
                                PDF Tahap II
                            </a>
                        </div>
                        <div class="border-t border-slate-100 dark:border-slate-700/50 pt-2">
                            <div class="px-2 py-1 text-[10px] font-bold tracking-widest uppercase text-slate-400 dark:text-slate-500">Per Bulan ({{ $bulanIndonesia[$pdfBulanAktif] }})</div>
                            <a href="{{ route('rkas.pdf-per-bulan', ['tahun' => $tahunAnggaran->tahun, 'bulan' => $pdfBulanAktif]) }}" class="flex items-center gap-2 px-3 py-2 rounded-lg text-sm text-slate-700 dark:text-slate-200 hover:bg-teal-50 dark:hover:bg-teal-500/10">
                                <svg class="w-4 h-4 shrink-0 text-teal-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7H3v12a2 2 0 002 2z"/></svg>
                                PDF Bulan {{ $bulanIndonesia[$pdfBulanAktif] }}
                            </a>
                        </div>
                    </div>
                </div>
            </div>
            @if($tahunAnggaran->status_pengesahan !== 'Disahkan')
            <button type="button" id="btn-open-modal" data-tour="tambah-anggaran" class="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold shadow-md shadow-blue-600/20 transition-colors">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                Tambah Anggaran
            </button>
            @else
            <span class="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl bg-slate-100 dark:bg-slate-700/50 text-slate-400 dark:text-slate-500 text-sm font-semibold border border-slate-200 dark:border-slate-600 cursor-not-allowed" title="RKAS terkunci — buka kembali di Pengaturan untuk revisi">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/></svg>
                Terkunci
            </span>
            @endif
        </div>
    </div>

    @if($tahunAnggaran->status_pengesahan === 'Disahkan')
        <div class="px-4 py-3 rounded-xl bg-red-50 border border-red-200 text-red-800 text-sm dark:bg-red-500/10 dark:border-red-500/30 dark:text-red-400 flex items-start gap-3">
            <svg class="w-5 h-5 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/></svg>
            <div>
                <div class="font-bold">RKAS ini sudah disahkan. Data terkunci — tidak bisa ditambah/diedit/dihapus.</div>
                <div class="text-xs mt-1 opacity-80">Jika perlu revisi, buka kembali dari <a href="{{ route('pengaturan.pagu') }}" class="underline font-semibold hover:no-underline">halaman Pengaturan → Pagu &amp; Status RKAS</a>.</div>
            </div>
        </div>
    @elseif($tahunAnggaran->status_pengesahan === 'Pergeseran')
        <div class="px-4 py-3 rounded-xl bg-amber-50 border border-amber-200 text-amber-800 text-sm dark:bg-amber-500/10 dark:border-amber-500/30 dark:text-amber-300 flex items-start gap-3">
            <svg class="w-5 h-5 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
            <div>
                <div class="font-bold">RKAS ini sedang dalam masa revisi (dibuka kembali dari status Disahkan).</div>
                <div class="text-xs mt-1 opacity-80">Perubahan tetap tercatat di audit log. Sahkan kembali jika revisi selesai.</div>
            </div>
        </div>
    @endif

    @php
        $tahap1Total = \App\Models\RkasItemBulan::whereHas('item', fn($q) => $q->where('tahun_anggaran_id', $tahunAnggaran->id))->whereBetween('bulan', [1, 6])->sum('jumlah');
        $tahap1Pct = $tahunAnggaran->pagu_total > 0 ? round($tahap1Total / $tahunAnggaran->pagu_total * 100, 2) : 0;
        $jatahTahap1 = ($tahunAnggaran->pagu_total ?? 0) * 0.5;
        $isLebihTahap1 = $tahap1Total > $jatahTahap1;
        $isPasTahap1 = abs($tahap1Total - $jatahTahap1) < 1;
    @endphp
    <div class="grid grid-cols-2 {{ $selectedBulan > 0 ? 'lg:grid-cols-5' : 'lg:grid-cols-4' }} gap-4">
        <div class="card p-4">
            <div class="text-[11px] font-medium text-slate-500 dark:text-slate-400 uppercase tracking-wide">Pagu Total</div>
            <div class="text-lg md:text-xl font-extrabold text-slate-800 dark:text-white mt-1">Rp {{ number_format($tahunAnggaran->pagu_total, 0, ',', '.') }}</div>
            <div class="text-[11px] text-slate-400 dark:text-slate-500 mt-0.5">Tahap I: Rp {{ number_format($tahunAnggaran->pagu_tahap1, 0, ',', '.') }} &middot; Tahap II: Rp {{ number_format($tahunAnggaran->pagu_tahap2, 0, ',', '.') }}</div>
        </div>
        <div class="card p-4">
            <div class="text-[11px] font-medium text-slate-500 dark:text-slate-400 uppercase tracking-wide">Sudah Dianggarkan</div>
            <div class="text-lg md:text-xl font-extrabold text-indigo-600 dark:text-indigo-400 mt-1">Rp {{ number_format($totalSudahDianggarkan, 0, ',', '.') }}</div>
            <div class="text-[11px] text-slate-400 dark:text-slate-500 mt-0.5">{{ $items->total() }} item belanja @if($items->hasPages())· hal {{ $items->currentPage() }} / {{ $items->lastPage() }} @endif</div>
        </div>
        <div class="card p-4">
            <div class="text-[11px] font-medium text-slate-500 dark:text-slate-400 uppercase tracking-wide">Belum Dianggarkan <span class="normal-case">&middot; Sisa Pagu</span></div>
            <div class="text-lg md:text-xl font-extrabold {{ $sisaPagu === 0 ? 'text-emerald-600 dark:text-emerald-400' : ($sisaPagu > 0 ? 'text-amber-600' : 'text-red-600') }} mt-1">Rp {{ number_format($sisaPagu, 0, ',', '.') }}</div>
            <div class="text-[11px] text-slate-400 dark:text-slate-500 mt-0.5">
                @if($sisaPagu === 0)
                    Anggaran pas 100% (siap pengesahan)
                @elseif($sisaPagu > 0)
                    Tersisa Rp {{ number_format($sisaPagu, 0, ',', '.') }} (harus Rp 0 sebelum pengesahan)
                @else
                    Melebihi pagu total (-Rp {{ number_format(abs($sisaPagu), 0, ',', '.') }})
                @endif
            </div>
        </div>
        <div class="card p-4">
            <div class="text-[11px] font-medium text-slate-500 dark:text-slate-400 uppercase tracking-wide">Alokasi Tahap I (Jatah 50%)</div>
            <div class="text-lg md:text-xl font-extrabold {{ $isLebihTahap1 ? 'text-rose-600' : ($isPasTahap1 ? 'text-emerald-600 dark:text-emerald-400' : 'text-amber-600') }} mt-1">Rp {{ number_format($tahap1Total, 0, ',', '.') }}</div>
            <div class="text-[11px] text-slate-400 dark:text-slate-500 mt-0.5">
                @if($isLebihTahap1)
                    {{ $tahap1Pct }}% dari pagu &middot; <span class="font-bold text-rose-600 dark:text-rose-400">melebihi jatah 50% (+Rp {{ number_format($tahap1Total - $jatahTahap1, 0, ',', '.') }})</span>
                @elseif($isPasTahap1)
                    {{ $tahap1Pct }}% dari pagu &middot; tepat 50% jatah Tahap I
                @else
                    {{ $tahap1Pct }}% dari pagu &middot; belum mencapai 50%
                @endif
            </div>
        </div>
        @if($selectedBulan > 0)
            @php
                $pctBulan = ($tahunAnggaran->pagu_total ?? 0) > 0
                    ? round(($totalBulanTerpilih ?? 0) / $tahunAnggaran->pagu_total * 100, 2)
                    : 0;
            @endphp
            <div class="card p-4 ring-2 ring-blue-500/40 dark:ring-blue-400/30">
                <div class="text-[11px] font-medium text-blue-600 dark:text-blue-400 uppercase tracking-wide">Total Bulan {{ $bulanIndonesia[$selectedBulan] }}</div>
                <div class="text-lg md:text-xl font-extrabold text-blue-700 dark:text-blue-300 mt-1">Rp {{ number_format($totalBulanTerpilih ?? 0, 0, ',', '.') }}</div>
                <div class="text-[11px] text-slate-400 dark:text-slate-500 mt-0.5">{{ $pctBulan }}% dari pagu &middot; {{ $items->total() }} item dianggarkan bulan ini</div>
            </div>
        @endif
    </div>

    <div class="card overflow-hidden">
        <div class="px-5 lg:px-6 py-4 border-b border-slate-200 dark:border-slate-700/60">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div>
                    <h2 class="text-sm font-bold text-slate-700 dark:text-slate-200">Kertas Kerja &mdash; Daftar Kegiatan &amp; Rincian Anggaran</h2>
                    <p class="text-[11px] text-slate-400 dark:text-slate-500">Pilih bulan atau cari kata kunci untuk menyaring rincian anggaran yang sudah diinput.</p>
                </div>
                <div class="flex items-center gap-2">
                    @if($q !== '')
                        <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-semibold bg-blue-50 text-blue-700 border border-blue-200 dark:bg-blue-500/15 dark:text-blue-300 dark:border-blue-500/30">
                            Cari: &ldquo;{{ $q }}&rdquo; ({{ $items->total() }})
                        </span>
                    @endif
                    @if($selectedBulan > 0 || $q !== '')
                        <a href="{{ route('rkas.index', array_filter(['tahun' => request('tahun')])) }}" class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg text-xs font-semibold text-rose-600 hover:text-rose-700 hover:bg-rose-50 dark:text-rose-400 dark:hover:bg-rose-500/10 transition-colors" title="Hapus semua filter">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                            Reset Filter
                        </a>
                    @endif
                </div>
            </div>

            <form id="tour-rkas-filter" method="GET" action="{{ route('rkas.index') }}" class="mt-4 flex flex-col md:flex-row md:items-center justify-between gap-3">
                @if(request('tahun'))<input type="hidden" name="tahun" value="{{ request('tahun') }}">@endif
                <input type="hidden" name="bulan" id="rkas-form-bulan" value="{{ $selectedBulan }}">

                {{-- Filter Bulan: dropdown ringkas di layar < 1280 px, pill cepat di layar lebar --}}
                <div class="flex items-center gap-2 xl:hidden">
                    <label for="rkas-bulan-pilih" class="text-[11px] font-bold uppercase tracking-wide text-slate-400 dark:text-slate-500">Bulan</label>
                    <select id="rkas-bulan-pilih" title="Saring rincian anggaran per bulan"
                        onchange="document.getElementById('rkas-form-bulan').value = this.value; this.form.submit();"
                        class="text-xs font-semibold rounded-lg bg-slate-50 dark:bg-slate-700/50 border border-slate-200 dark:border-slate-600 text-slate-700 dark:text-slate-200 px-2 py-1.5 focus:outline-none focus:ring-1 focus:ring-blue-500">
                        <option value="0" @if($selectedBulan === 0) selected @endif>Semua bulan (1 tahun)</option>
                        @for($b = 1; $b <= 12; $b++)
                            <option value="{{ $b }}" @if($selectedBulan === $b) selected @endif>{{ $bulanIndonesia[$b] }}</option>
                        @endfor
                    </select>
                </div>
                <div class="hidden xl:flex gap-1.5 items-center">
                    <button type="submit" onclick="document.getElementById('rkas-form-bulan').value = 0" class="px-2.5 py-1.5 rounded-lg text-xs font-semibold whitespace-nowrap transition-colors {{ $selectedBulan === 0 ? 'bg-blue-600 text-white shadow-md shadow-blue-600/20' : 'bg-slate-100 dark:bg-slate-700/50 text-slate-600 dark:text-slate-300 hover:bg-slate-200 dark:hover:bg-slate-600/50' }}">Semua</button>
                    @for($b = 1; $b <= 12; $b++)
                        <button type="submit" onclick="document.getElementById('rkas-form-bulan').value = {{ $b }}" class="px-2.5 py-1.5 rounded-lg text-xs font-semibold whitespace-nowrap transition-colors {{ $selectedBulan === $b ? 'bg-blue-600 text-white shadow-md shadow-blue-600/20' : 'bg-slate-100 dark:bg-slate-700/50 text-slate-600 dark:text-slate-300 hover:bg-slate-200 dark:hover:bg-slate-600/50' }}">{{ substr($bulanIndonesia[$b], 0, 3) }}</button>
                    @endfor
                </div>

                {{-- Input Pencarian Data Terinput --}}
                <div class="relative w-full md:w-80 shrink-0">
                    <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-slate-400">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                    </div>
                    <input type="text" name="q" value="{{ $q }}" placeholder="Cari uraian, kegiatan, rekening..."
                        class="w-full pl-9 pr-8 py-1.5 text-xs rounded-xl bg-slate-50 dark:bg-slate-700/50 border border-slate-200 dark:border-slate-600 text-slate-800 dark:text-slate-200 placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500 transition-all"
                        title="Ketik kata kunci lalu tekan Enter untuk menyaring data yang sudah terinput">
                    @if($q !== '')
                        <a href="{{ route('rkas.index', array_filter(['tahun' => request('tahun'), 'bulan' => $selectedBulan])) }}" class="absolute inset-y-0 right-0 pr-2.5 flex items-center text-slate-400 hover:text-slate-600 dark:hover:text-slate-200" title="Hapus kata kunci pencarian">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                        </a>
                    @endif
                </div>
            </form>
        </div>

        @php
            $refCocok = $referensiRingkas[\App\Services\PenyesuaianReferensiService::COCOK] ?? 0;
            $refLama = $referensiRingkas[\App\Services\PenyesuaianReferensiService::KATALOG_TAHUN_LAIN] ?? 0;
            $refTanpa = $referensiRingkas[\App\Services\PenyesuaianReferensiService::TANPA_KATALOG] ?? 0;
            $refManual = $referensiRingkas[\App\Services\PenyesuaianReferensiService::MANUAL] ?? 0;
            $refDitandai = $referensiRingkas['ditandai'] ?? 0;
            $refPerluTinjau = max(0, ($refLama + $refTanpa) - $refDitandai);
            $refTotal = $refCocok + $refLama + $refTanpa + $refManual;
        @endphp
        <div class="px-5 lg:px-6 py-2.5 border-b border-slate-200 dark:border-slate-700/60 flex flex-wrap items-center gap-x-3 gap-y-1.5 text-[11px] bg-slate-50/60 dark:bg-slate-800/30">
            <span class="font-bold uppercase tracking-wide text-slate-400 dark:text-slate-500">Status referensi {{ $tahunReferensi }}</span>
            @if($refTotal > 0)
            <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded bg-emerald-50 text-emerald-700 dark:bg-emerald-500/10 dark:text-emerald-400 font-semibold" title="Kode barang sudah memakai katalog tahun referensi {{ $tahunReferensi }}">
                <span class="w-1 h-1 rounded-full bg-emerald-500"></span>Terbaru {{ $refCocok }}
            </span>
            <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded bg-amber-50 text-amber-700 dark:bg-amber-500/10 dark:text-amber-400 font-semibold" title="Kode barang masih memakai katalog tahun lain (referensi lama)">
                <span class="w-1 h-1 rounded-full bg-amber-500"></span>Referensi lama {{ $refLama }}
            </span>
            <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded bg-slate-100 text-slate-600 dark:bg-slate-700/50 dark:text-slate-300 font-semibold" title="Item tanpa tautan katalog">
                Tanpa katalog {{ $refTanpa }}
            </span>
            @if($refManual > 0)
                <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded bg-slate-100 text-slate-600 dark:bg-slate-700/50 dark:text-slate-300 font-semibold" title="Entri manual sekolah (berlaku semua tahun)">
                    Manual {{ $refManual }}
                </span>
            @endif
            @if($refDitandai > 0)
                <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded bg-blue-50 text-blue-700 dark:bg-blue-500/10 dark:text-blue-300 font-semibold" title="Sudah diperiksa dan sengaja dipertahankan">
                    Sudah ditinjau {{ $refDitandai }}
                </span>
            @endif
            @endif
            @if($refTotal === 0)
                <span class="ml-auto font-semibold text-slate-500 dark:text-slate-400">Belum ada anggaran diinput pada tahun ini</span>
            @elseif($refPerluTinjau > 0)
                <a href="{{ route('penyesuaian.index', ['tahun' => $tahunAnggaran->tahun, 'status' => 'perlu_tindakan']) }}" class="ml-auto inline-flex items-center gap-1 font-semibold text-amber-700 dark:text-amber-400 hover:underline" title="Buka halaman Penyesuaian Referensi">
                    {{ $refPerluTinjau }} item perlu ditinjau
                    <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg>
                </a>
            @else
                <span class="ml-auto font-semibold text-emerald-700 dark:text-emerald-400">Semua kode sudah sesuai referensi {{ $tahunReferensi }}</span>
            @endif
        </div>

        @php
            // Sudah di-sort natural program→rekening→no_urut di controller sebelum paginate; paginator hanya slice halaman
            $itemsFlat = $items->getCollection();
        @endphp
        <div id="tour-rkas-tabel" class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead>
                    <tr class="bg-slate-50 dark:bg-slate-800/50 text-slate-500 dark:text-slate-400 text-[11px] uppercase tracking-wide">
                        <th class="px-2.5 py-2.5 text-center font-semibold w-10">No</th>
                        <th class="px-2.5 py-2.5 text-left font-semibold min-w-[185px] max-w-[240px]">Program / Kegiatan</th>
                        <th class="px-2.5 py-2.5 text-left font-semibold min-w-[150px] max-w-[190px]">Rekening Belanja</th>
                        <th class="px-2.5 py-2.5 text-left font-semibold min-w-[175px]">Uraian Barang / Jasa</th>
                        <th class="px-2.5 py-2.5 text-right font-semibold min-w-[78px]">Volume</th>
                        <th class="px-2.5 py-2.5 text-right font-semibold min-w-[100px]" title="Kontrol: harga tidak boleh melebihi batas atas SSH. Lebih murah dari acuan tetap OK.">Harga Satuan</th>
                        <th class="px-2.5 py-2.5 text-right font-semibold min-w-[112px]">Total Anggaran</th>
                        <th class="px-2.5 py-2.5 text-center font-semibold w-12">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-700/50">
                    @forelse($itemsFlat as $item)
                        @php
                            $volRow = $selectedBulan > 0 ? ($item->volume_bulan ?? 0) : $item->volume;
                            $jmlRow = $selectedBulan > 0 ? ($item->jumlah_bulan ?? 0) : $item->jumlah_koreksi;
                        @endphp
                        <tr class="hover:bg-slate-50/70 dark:hover:bg-slate-800/40 transition-colors">
                            <td class="px-2.5 py-2.5 text-center">
                                <div class="font-bold text-slate-800 dark:text-slate-100 text-xs">{{ ($items->currentPage() - 1) * $items->perPage() + $loop->iteration }}</div>
                            </td>
                            {{-- Program/Standar + Kegiatan digabung satu kolom agar tabel muat di layar 14" --}}
                            <td class="px-2.5 py-2.5">
                                <div class="text-[10px] text-slate-400 dark:text-slate-500 truncate max-w-[230px]" title="{{ $item->program->program ?? $item->program->nama ?? '-' }}">{{ $item->program->program ?? $item->program->nama ?? '-' }}</div>
                                <div class="text-xs font-semibold text-slate-800 dark:text-slate-100 truncate max-w-[230px]" title="[{{ $item->program->kode ?? '' }}] {{ $item->program->nama ?? '' }}">[{{ $item->program->kode ?? '-' }}] {{ $item->program->nama ?? '-' }}</div>
                            </td>
                            <td class="px-2.5 py-2.5">
                                <div class="text-xs text-slate-700 dark:text-slate-200 font-medium truncate max-w-[180px]" title="{{ $item->kodeRekening->nama ?? '-' }}">{{ $item->kodeRekening->nama ?? '-' }}</div>
                                <div class="text-[10px] text-slate-400 dark:text-slate-500 truncate max-w-[180px]" title="{{ $item->kodeRekening->kode ?? '' }}">{{ $item->kodeRekening->kode ?? '' }} <span class="text-slate-300">·</span> {{ $item->kodeRekening->jenisBelanja->nama ?? '' }}</div>
                            </td>
                            <td class="px-2.5 py-2.5">
                                <div class="text-xs text-slate-800 dark:text-slate-100 font-medium leading-snug">{{ $item->uraian }}</div>
                                @if($item->keterangan_kustom)
                                    <div class="inline-flex items-center gap-1 mt-1 px-2 py-0.5 rounded text-[11px] font-medium bg-amber-50 text-amber-800 border border-amber-200 dark:bg-amber-500/10 dark:text-amber-300 dark:border-amber-500/20">
                                        📌 {{ $item->keterangan_kustom }}
                                    </div>
                                @endif
                                {{-- Status referensi katalog: terbaru (tahun referensi) vs masih referensi lama --}}
                                @php $refStatus = $item->status_referensi ?? null; @endphp
                                @if($refStatus === \App\Services\PenyesuaianReferensiService::COCOK)
                                    <div class="mt-1">
                                        <span title="Kode barang memakai katalog {{ $item->tahun_katalog }} — sama dengan tahun referensi aktif" class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded text-[10px] font-bold bg-emerald-50 text-emerald-700 dark:bg-emerald-500/10 dark:text-emerald-400">
                                            <span class="w-1 h-1 rounded-full bg-emerald-500"></span>✓ {{ $item->label_referensi }}
                                        </span>
                                    </div>
                                @elseif($refStatus === \App\Services\PenyesuaianReferensiService::KATALOG_TAHUN_LAIN && $item->perlu_tinjau)
                                    <div class="mt-1">
                                        <span title="Kode masih referensi {{ $item->tahun_katalog }}, sudah diperiksa & sengaja dipertahankan{{ $item->catatan_referensi ? ' — '.$item->catatan_referensi : '' }}" class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded text-[10px] font-bold bg-blue-50 text-blue-700 dark:bg-blue-500/10 dark:text-blue-300">
                                            ✓ Sudah ditinjau
                                        </span>
                                    </div>
                                @elseif($refStatus === \App\Services\PenyesuaianReferensiService::KATALOG_TAHUN_LAIN)
                                    <div class="mt-1">
                                        <a href="{{ route('penyesuaian.index', ['tahun' => $tahunAnggaran->tahun, 'q' => $item->uraian]) }}" title="Kode masih memakai referensi {{ $item->tahun_katalog }}; katalog {{ $tahunReferensi }} sudah tersedia. Klik untuk meninjau padanannya." class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded text-[10px] font-bold bg-amber-50 text-amber-800 dark:bg-amber-500/10 dark:text-amber-300 hover:underline">
                                            <span class="w-1 h-1 rounded-full bg-amber-500"></span>⚠ {{ $item->label_referensi }}
                                        </a>
                                    </div>
                                @elseif($refStatus === \App\Services\PenyesuaianReferensiService::MANUAL)
                                    <div class="mt-1">
                                        <span title="Entri manual sekolah — berlaku untuk semua tahun" class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-semibold bg-slate-100 text-slate-600 dark:bg-slate-700/50 dark:text-slate-300">
                                            {{ $item->label_referensi }}
                                        </span>
                                    </div>
                                @elseif($refStatus === \App\Services\PenyesuaianReferensiService::TANPA_KATALOG)
                                    <div class="mt-1">
                                        <span title="Item ini tidak tertaut katalog barang; KONTROL otomatis OK" class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-semibold bg-slate-100 text-slate-500 dark:bg-slate-700/50 dark:text-slate-400">
                                            Tanpa katalog
                                        </span>
                                    </div>
                                @endif
                            </td>
                            <td class="px-2.5 py-2.5 text-right text-slate-700 dark:text-slate-200">
                                <div class="text-xs font-semibold">{{ rtrim(rtrim(number_format($volRow, 2, ',', '.'), '0'), ',') }} <span class="text-[11px] font-normal text-slate-500">{{ $item->satuan }}</span></div>
                                @if($selectedBulan > 0 && (float)$item->volume !== (float)$volRow)
                                    <div class="text-[10px] text-slate-400 dark:text-slate-500">1 Thn: {{ rtrim(rtrim(number_format($item->volume, 2, ',', '.'), '0'), ',') }} {{ $item->satuan }}</div>
                                @endif
                            </td>
                            <td class="px-2.5 py-2.5 text-right text-slate-700 dark:text-slate-200">
                                <div class="text-xs font-medium">Rp {{ number_format($item->harga_satuan, 0, ',', '.') }}</div>
                                <div class="flex items-center justify-end gap-1.5 mt-0.5">
                                    @if($item->kontrol === 'OK')
                                        <span title="{{ $item->batas_ssh > 0 ? 'Harga tidak melebihi batas atas SSH (Rp '.number_format($item->batas_ssh, 0, ',', '.').')' : 'Tanpa data SSH katalog — tidak ada batas yang dilanggar' }}" class="inline-flex items-center gap-1 px-1.5 py-0.2 rounded text-[9px] font-bold bg-emerald-50 text-emerald-700 dark:bg-emerald-500/10 dark:text-emerald-400">
                                            <span class="w-1 h-1 rounded-full bg-emerald-500"></span>OK
                                        </span>
                                    @else
                                        <span title="Harga melebihi batas atas SSH katalog: Rp {{ number_format($item->batas_ssh, 0, ',', '.') }}" class="inline-flex items-center gap-1 px-1.5 py-0.2 rounded text-[9px] font-bold bg-red-50 text-red-700 dark:bg-red-500/10 dark:text-red-400">
                                            <span class="w-1 h-1 rounded-full bg-red-500"></span>DI ATAS SSH
                                        </span>
                                    @endif
                                </div>
                            </td>
                            <td class="px-2.5 py-2.5 text-right font-bold text-slate-800 dark:text-white">
                                <div class="text-xs">Rp {{ number_format($jmlRow, 0, ',', '.') }}</div>
                                @if((float)$item->koreksi !== 0.0 && $selectedBulan === 0)
                                    <div class="text-[10px] font-normal text-amber-600 dark:text-amber-400">(Koreksi: {{ $item->koreksi > 0 ? '+' : '' }}Rp {{ number_format($item->koreksi, 0, ',', '.') }})</div>
                                @endif
                                @if($selectedBulan > 0 && (float)$item->jumlah_koreksi !== (float)$jmlRow)
                                    <div class="text-[10px] font-normal text-slate-400 dark:text-slate-500">1 Thn: Rp {{ number_format($item->jumlah_koreksi, 0, ',', '.') }}</div>
                                @endif
                            </td>
                            <td class="px-2.5 py-2.5 text-center">
                                <div class="relative inline-block" x-data="{ open:false }" @click.outside="open=false" @keydown.escape.window="open=false" @if($loop->first) id="tour-rkas-aksi" @endif>
                                    <button type="button" @click="open=!open" class="w-8 h-8 inline-flex items-center justify-center rounded-lg text-slate-500 hover:text-slate-700 hover:bg-slate-100 dark:text-slate-400 dark:hover:text-slate-200 dark:hover:bg-slate-700/50 transition-colors" title="Aksi">⋯</button>
                                    <div x-show="open" x-cloak x-transition.opacity class="absolute right-0 mt-1 w-44 rounded-xl bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 shadow-xl z-20 overflow-hidden text-left">
                                        <button type="button" data-action="view" data-id="{{ $item->id }}" @click="open=false" class="w-full text-left px-3 py-2 text-xs font-medium text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-700/50 flex items-center gap-2">
                                            <svg class="w-3.5 h-3.5 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                                            Lihat Detail
                                        </button>
                                        @if($tahunAnggaran->status_pengesahan !== 'Disahkan')
                                        <button type="button" data-action="sisip-item" data-kegiatan-id="{{ $item->master_program_id }}" data-kegiatan-text="[{{ $item->program->kode ?? '' }}] {{ $item->program->nama ?? '' }}" data-rekening-id="{{ $item->master_kode_rekening_id }}" data-rekening-text="[{{ $item->kodeRekening->kode ?? '' }}] {{ $item->kodeRekening->nama ?? '' }}" @click="open=false" class="w-full text-left px-3 py-2 text-xs font-medium text-slate-700 dark:text-slate-200 hover:bg-slate-50 dark:hover:bg-slate-700/50 flex items-center gap-2">
                                            <svg class="w-3.5 h-3.5 text-emerald-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v3m0 0v3m0-3h3m-3 0H9m12 0a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                            Sisip Serupa
                                        </button>
                                        <button type="button" data-action="edit" data-id="{{ $item->id }}" @click="open=false" class="w-full text-left px-3 py-2 text-xs font-medium text-slate-700 dark:text-slate-200 hover:bg-blue-50 dark:hover:bg-blue-500/10 flex items-center gap-2">
                                            <svg class="w-3.5 h-3.5 text-blue-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                                            Edit
                                        </button>
                                        <button type="button" data-action="delete" data-id="{{ $item->id }}" @click="open=false" class="w-full text-left px-3 py-2 text-xs font-medium text-red-600 dark:text-red-400 hover:bg-red-50 dark:hover:bg-red-500/10 flex items-center gap-2">
                                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                                            Hapus
                                        </button>
                                        @endif
                                    </div>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="px-6 py-16 text-center text-slate-400 dark:text-slate-500">
                                @if($q !== '')
                                    <div class="text-sm font-semibold text-slate-700 dark:text-slate-200">Tidak ada anggaran yang cocok</div>
                                    <div class="text-xs mt-1 text-slate-500 dark:text-slate-400">Tidak ditemukan data yang sesuai dengan kata kunci &ldquo;<span class="font-bold text-slate-700 dark:text-slate-200">{{ $q }}</span>&rdquo;.</div>
                                    <a href="{{ route('rkas.index', array_filter(['tahun' => request('tahun'), 'bulan' => $selectedBulan])) }}" class="inline-flex items-center gap-1.5 mt-3 px-3 py-1.5 rounded-xl bg-blue-50 dark:bg-blue-500/15 text-blue-600 dark:text-blue-300 text-xs font-semibold hover:bg-blue-100 dark:hover:bg-blue-500/25 transition-colors">
                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                                        Hapus Pencarian
                                    </a>
                                @else
                                    <div class="text-sm font-semibold">Belum ada rincian anggaran</div>
                                    <div class="text-xs mt-1">Klik tombol &ldquo;Tambah Anggaran&rdquo; untuk mulai menyusun RKAS {{ $tahunAnggaran->tahun }}.</div>
                                @endif
                            </td>
                        </tr>
                    @endforelse
                </tbody>
                @if($items->total() > 0)
                <tfoot class="bg-slate-50 dark:bg-slate-800/50 border-t border-slate-200 dark:border-slate-700/60 text-sm">
                    <tr>
                        <td colspan="6" class="px-4 py-3.5 text-right font-bold text-slate-600 dark:text-slate-300">
                            Total {{ ($selectedBulan > 0 || $q !== '') ? 'Hasil Filter' : 'Keseluruhan' }}
                            <span class="font-normal text-[11px] text-slate-400">({{ $items->total() }} item, semua halaman)</span>
                        </td>
                        <td colspan="2" class="px-4 py-3.5 text-right font-extrabold text-blue-700 dark:text-blue-400 text-base">
                            Rp {{ number_format($totalFiltered ?? ($totalSudahKoreksi ?? $totalSudahDianggarkan), 0, ',', '.') }}
                        </td>
                    </tr>
                </tfoot>
                @endif
            </table>
        </div>
        @if($items->total() > 0)
        <div class="px-4 lg:px-6 py-3 bg-white dark:bg-slate-800 border-t border-slate-200 dark:border-slate-700/60 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div class="text-xs font-semibold text-slate-500 dark:text-slate-400">Rincian per Tahap <span class="font-normal">· grand total (semua halaman)</span></div>
            <div class="flex flex-wrap items-center gap-2">
                <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full text-xs font-bold bg-blue-50 text-blue-700 border border-blue-200 dark:bg-blue-500/15 dark:text-blue-300 dark:border-blue-500/30">Tahap I: Rp {{ number_format($grandTahap1Jumlah ?? 0, 0, ',', '.') }}</span>
                <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full text-xs font-bold bg-emerald-50 text-emerald-700 border border-emerald-200 dark:bg-emerald-500/15 dark:text-emerald-300 dark:border-emerald-500/30">Tahap II: Rp {{ number_format($grandTahap2Jumlah ?? 0, 0, ',', '.') }}</span>
            </div>
        </div>
        @endif
        @if($items->hasPages())
        <div class="px-4 lg:px-6 py-4 bg-slate-50 dark:bg-slate-800/50 border-t border-slate-200 dark:border-slate-700/60">
            {{ $items->appends(request()->query())->links() }}
        </div>
        @endif
    </div>

    <div id="rkas-modal" class="fixed inset-0 z-50 overflow-y-auto hidden" style="background-color: rgba(15,23,42,.6); backdrop-filter: blur(3px);">
        <div class="min-h-full flex items-center justify-center p-4" x-data="modalForm()">
            <div class="bg-white dark:bg-slate-800 w-full max-w-6xl rounded-2xl shadow-2xl flex flex-col max-h-[94vh] ring-1 ring-slate-200 dark:ring-slate-700/60">
                <div class="flex items-center justify-between px-6 py-5 border-b border-slate-200 dark:border-slate-700/60">
                    <div>
                        <h3 class="text-base font-extrabold text-slate-800 dark:text-white" x-text="mode === 'view' ? 'Detail Anggaran Kegiatan' : mode === 'sisip' ? 'Sisip Uraian — Detail Anggaran' : mode === 'edit' ? 'Ubah Anggaran — Detail Kegiatan' : 'Tambah Anggaran — Detail Kegiatan'"></h3>
                        <p class="text-[11px] text-slate-400 dark:text-slate-500">{{ $tahunAnggaran->sumber_dana }} Tahun {{ $tahunAnggaran->tahun }} <span x-show="mode === 'sisip'" x-cloak class="ml-1 px-1.5 py-0.5 rounded bg-amber-100 text-amber-700 dark:bg-amber-500/20 dark:text-amber-300 font-semibold">mode sisip — otomatis terisi dari baris sumber</span><span x-show="mode === 'view'" x-cloak class="ml-1 px-1.5 py-0.5 rounded bg-slate-100 text-slate-600 dark:bg-slate-700 dark:text-slate-300 font-semibold">mode lihat — read-only</span></p>
                    </div>
                    <button @click="close()" class="p-2 rounded-lg text-slate-400 hover:text-slate-600 hover:bg-slate-100 dark:hover:bg-slate-700">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                </div>
                <div x-show="mode === 'sisip' && sisipContext" x-cloak class="mx-6 mt-4 px-3 py-2.5 rounded-xl bg-amber-50 border border-amber-200 dark:bg-amber-500/10 dark:border-amber-500/30 text-xs text-amber-800 dark:text-amber-300 flex items-start justify-between gap-3">
                    <div>
                        <div class="font-bold">Sisip dari: <span x-text="sisipContext"></span></div>
                        <div class="text-[11px] opacity-80 mt-0.5">Kegiatan &amp; rekening otomatis terisi — tetap bisa diubah manual.</div>
                    </div>
                    <button type="button" @click="clearSisip()" class="shrink-0 text-[11px] font-semibold underline hover:no-underline">Kosongkan</button>
                </div>

                <!-- Step indicator — hidden in view mode -->
                <div x-show="mode !== 'view'" class="mx-6 mt-4 flex items-center gap-3 text-xs">
                    <div class="flex items-center gap-2 cursor-pointer" @click="step=1">
                        <span :class="step===1 ? 'bg-blue-600 text-white' : 'bg-emerald-500 text-white'" class="w-7 h-7 rounded-full flex items-center justify-center font-bold">1</span>
                        <span :class="step===1 ? 'text-slate-800 dark:text-white font-bold' : 'text-emerald-600 dark:text-emerald-400 font-semibold'">Pilih Kegiatan & Rekening</span>
                    </div>
                    <div class="flex-1 h-0.5" :class="step===2 ? 'bg-emerald-500' : 'bg-slate-200 dark:bg-slate-700'"></div>
                    <div class="flex items-center gap-2 cursor-pointer" @click="if(pickers.kegiatan.value && pickers.rekening.value) step=2">
                        <span :class="step===2 ? 'bg-blue-600 text-white' : 'bg-slate-200 dark:bg-slate-700 text-slate-500'" class="w-7 h-7 rounded-full flex items-center justify-center font-bold">2</span>
                        <span :class="step===2 ? 'text-slate-800 dark:text-white font-bold' : 'text-slate-400'">Detail Uraian & Alokasi</span>
                    </div>
                </div>

                <!-- VIEW MODE read-only -->
                <div x-show="mode === 'view'" x-cloak class="flex-1 overflow-y-auto px-6 py-5 space-y-6">
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div class="rounded-xl bg-slate-50 dark:bg-slate-800/50 border border-slate-200 dark:border-slate-700/60 p-4">
                            <div class="text-[11px] font-bold tracking-wide uppercase text-slate-400 dark:text-slate-500">Kegiatan</div>
                            <div class="text-sm font-semibold text-slate-800 dark:text-white mt-1" x-text="pickers.kegiatan.label || '-'"></div>
                            <div class="text-[11px] text-slate-400 dark:text-slate-500 mt-1" x-text="pickers.kegiatan.kode ? 'Kode: ' + pickers.kegiatan.kode : ''"></div>
                        </div>
                        <div class="rounded-xl bg-slate-50 dark:bg-slate-800/50 border border-slate-200 dark:border-slate-700/60 p-4">
                            <div class="text-[11px] font-bold tracking-wide uppercase text-slate-400 dark:text-slate-500">Kode Rekening Belanja</div>
                            <div class="text-sm font-semibold text-slate-800 dark:text-white mt-1" x-text="pickers.rekening.label || '-'"></div>
                            <div class="text-[11px] text-slate-400 dark:text-slate-500 mt-1" x-text="pickers.rekening.kode ? 'Kode: ' + pickers.rekening.kode : ''"></div>
                        </div>
                    </div>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <div class="text-[11px] font-bold tracking-wide uppercase text-slate-400 dark:text-slate-500">Uraian</div>
                            <div class="mt-1 text-sm text-slate-800 dark:text-slate-100 bg-slate-50 dark:bg-slate-800/50 border border-slate-200 dark:border-slate-700/60 rounded-xl px-3 py-2.5" x-text="form.uraian || '-'"></div>
                        </div>
                        <div>
                            <div class="text-[11px] font-bold tracking-wide uppercase text-slate-400 dark:text-slate-500">Keterangan Khusus / Peruntukan</div>
                            <div class="mt-1 text-sm text-slate-800 dark:text-slate-100 bg-slate-50 dark:bg-slate-800/50 border border-slate-200 dark:border-slate-700/60 rounded-xl px-3 py-2.5" x-text="form.keterangan_kustom || '-'"></div>
                        </div>
                    </div>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div class="rounded-xl bg-slate-50 dark:bg-slate-800/50 border border-slate-200 dark:border-slate-700/60 p-4">
                            <div class="text-[11px] font-bold tracking-wide uppercase text-slate-400 dark:text-slate-500">Harga Satuan</div>
                            <div class="text-sm font-bold text-slate-800 dark:text-white mt-1" x-text="'Rp ' + form.harga_satuan.toLocaleString('id-ID')"></div>
                            <div class="text-[11px] text-slate-600 dark:text-slate-300 mt-1">Satuan: <span class="font-semibold" x-text="form.satuan || '-'"></span></div>
                            <div class="text-[11px] text-slate-400 mt-1" x-show="form.harga_satuan_arkas > 0" x-text="'Harga Acuan: Rp ' + form.harga_satuan_arkas.toLocaleString('id-ID')"></div>
                            <div class="text-[11px] text-slate-400 mt-1" x-show="form.harga_min > 0 || form.harga_max > 0" x-text="'SSH: Rp ' + form.harga_min.toLocaleString('id-ID') + ' — Rp ' + form.harga_max.toLocaleString('id-ID')"></div>
                            <div x-show="form.koreksi !== 0" class="text-[11px] font-semibold text-amber-600 dark:text-amber-400 mt-1" x-text="'Koreksi: Rp ' + form.koreksi.toLocaleString('id-ID') + ' → Total: ' + totalAll()"></div>
                        </div>
                        <div class="rounded-xl bg-slate-800 dark:bg-slate-900 border border-slate-900 dark:border-slate-700 p-4 text-center flex flex-col justify-center">
                            <div class="text-[10px] font-semibold text-slate-300 uppercase">Total Anggaran</div>
                            <div class="text-lg font-extrabold text-white mt-1" x-text="totalAll()"></div>
                            <div class="text-[11px] text-slate-200 mt-1">Tahap I: <span x-text="sumTahap(1)"></span> · Tahap II: <span x-text="sumTahap(2)"></span></div>
                        </div>
                    </div>
                    <div>
                        <div class="text-xs font-semibold text-slate-700 dark:text-slate-200 mb-2">Alokasi Bulanan (Bulan | Volume | Jumlah)</div>
                        <div class="overflow-hidden rounded-xl border border-slate-200 dark:border-slate-700/60">
                            <table class="min-w-full text-xs">
                                <thead class="bg-slate-50 dark:bg-slate-800/50 text-[11px] uppercase tracking-wide text-slate-500">
                                    <tr>
                                        <th class="px-3 py-2 text-left font-semibold">Bulan</th>
                                        <th class="px-3 py-2 text-right font-semibold">Volume</th>
                                        <th class="px-3 py-2 text-left font-semibold">Satuan</th>
                                        <th class="px-3 py-2 text-right font-semibold">Jumlah</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100 dark:divide-slate-700/50">
                                    <template x-for="b in months" :key="b.no">
                                        <tr class="hover:bg-slate-50/50 dark:hover:bg-slate-800/30">
                                            <td class="px-3 py-2 flex items-center gap-2"><span class="font-semibold text-slate-700 dark:text-slate-200" x-text="b.nama"></span><span class="px-1.5 py-0.2 rounded text-[9px] font-bold" :class="b.no <= 6 ? 'bg-blue-100 text-blue-700 dark:bg-blue-500/20 dark:text-blue-300' : 'bg-emerald-100 text-emerald-700 dark:bg-emerald-500/20 dark:text-emerald-300'" x-text="b.no <= 6 ? 'Tahap I' : 'Tahap II'"></span></td>
                                            <td class="px-3 py-2 text-right font-medium text-slate-700 dark:text-slate-200" x-text="alokasi[b.no].volume || 0"></td>
                                            <td class="px-3 py-2 text-slate-500" x-text="alokasi[b.no].satuan || '-'"></td>
                                            <td class="px-3 py-2 text-right font-semibold text-slate-800 dark:text-white" x-text="subtotal(b.no)"></td>
                                        </tr>
                                    </template>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <div x-show="mode !== 'view'" class="flex-1 overflow-y-auto px-6 py-5 space-y-6">
                    <!-- STEP 1 -->
                    <div x-show="step===1" class="space-y-6 min-h-[380px]">
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <label class="label">Kegiatan <span class="text-red-500">*</span></label>
                            <div class="relative" @click.outside="pickers.kegiatan.open = false">
                                <input type="text" x-model="pickers.kegiatan.q" @input="debouncedSearch('kegiatan')" placeholder="Klik untuk melihat daftar / ketik untuk mencari kegiatan..." autocomplete="off"
                                    @focus="openPicker('kegiatan')"
                                    class="input">
                                <template x-if="pickers.kegiatan.open && pickers.kegiatan.loading"><div class="absolute z-30 w-full mt-1 bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-600/60 rounded-lg shadow-2xl px-3 py-2 text-xs text-slate-400">Mencari...</div></template>
                                <template x-if="pickers.kegiatan.open && !pickers.kegiatan.loading">
                                    <ul @scroll="gulirMuat('kegiatan', $event)" class="absolute z-30 w-full mt-1 bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-600/60 rounded-xl shadow-2xl max-h-72 overflow-auto divide-y divide-slate-100 dark:divide-slate-700/60">
                                        <template x-for="r in pickers.kegiatan.results" :key="r.id">
                                            <li @click="selectKegiatan(r)" class="px-3 py-2 hover:bg-blue-50 dark:hover:bg-blue-500/15 cursor-pointer">
                                                <div class="text-sm text-slate-700 dark:text-slate-200" x-text="r.text"></div>
                                                <div class="text-[11px] text-slate-400 dark:text-slate-500" x-text="'Sub Program: ' + r.subtext"></div>
                                            </li>
                                        </template>
                                        <template x-if="pickers.kegiatan.results.length === 0"><li class="px-3 py-2 text-xs text-slate-400 dark:text-slate-500">Tidak ada data cocok.</li></template>
                                        <template x-if="pickers.kegiatan.hasMore"><li class="px-3 py-2 text-[11px] text-center text-slate-400 dark:text-slate-500">Gulir ke bawah untuk memuat lebih banyak…</li></template>
                                    </ul>
                                </template>
                                <template x-if="pickers.kegiatan.label"><div class="mt-1 flex items-center gap-1.5 text-[11px]"><span class="text-emerald-600 dark:text-emerald-400" x-text="'Terpilih: ' + pickers.kegiatan.label"></span><span x-show="mode === 'sisip'" x-cloak class="px-1.5 py-0.2 rounded bg-amber-100 text-amber-700 dark:bg-amber-500/20 dark:text-amber-300 text-[10px] font-bold">otomatis terisi</span></div></template>
                            </div>
                        </div>
                        <div>
                            <label class="label">Kode Rekening Belanja <span class="text-red-500">*</span></label>
                            <div class="relative" @click.outside="pickers.rekening.open = false">
                                <input type="text" x-model="pickers.rekening.q" @input="debouncedSearch('rekening')" placeholder="Klik untuk melihat daftar / ketik untuk mencari kode rekening..." autocomplete="off"
                                    @focus="openPicker('rekening')"
                                    class="input">
                                <template x-if="pickers.rekening.open && pickers.rekening.loading"><div class="absolute z-30 w-full mt-1 bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-600/60 rounded-lg shadow-2xl px-3 py-2 text-xs text-slate-400">Mencari...</div></template>
                                <template x-if="pickers.rekening.open && !pickers.rekening.loading">
                                    <ul @scroll="gulirMuat('rekening', $event)" class="absolute z-30 w-full mt-1 bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-600/60 rounded-xl shadow-2xl max-h-72 overflow-auto divide-y divide-slate-100 dark:divide-slate-700/60">
                                        <template x-for="r in pickers.rekening.results" :key="r.id">
                                            <li @click="selectRekening(r)" class="px-3 py-2 hover:bg-blue-50 dark:hover:bg-blue-500/15 cursor-pointer">
                                                <div class="text-sm text-slate-700 dark:text-slate-200" x-text="r.text"></div>
                                                <div class="text-[11px] text-slate-400 dark:text-slate-500" x-text="r.subtext"></div>
                                            </li>
                                        </template>
                                        <template x-if="pickers.rekening.results.length === 0"><li class="px-3 py-2 text-xs text-slate-400 dark:text-slate-500">Tidak ada data cocok.</li></template>
                                        <template x-if="pickers.rekening.hasMore"><li class="px-3 py-2 text-[11px] text-center text-slate-400 dark:text-slate-500">Gulir ke bawah untuk memuat lebih banyak…</li></template>
                                    </ul>
                                </template>
                                <template x-if="pickers.rekening.label"><div class="mt-1 flex items-center gap-1.5 text-[11px]"><span class="text-emerald-600 dark:text-emerald-400" x-text="'Terpilih: ' + pickers.rekening.label"></span><span x-show="mode === 'sisip'" x-cloak class="px-1.5 py-0.2 rounded bg-amber-100 text-amber-700 dark:bg-amber-500/20 dark:text-amber-300 text-[10px] font-bold">otomatis terisi</span></div></template>
                            </div>
                        </div>
                    </div>
                    </div>
                    <!-- STEP 2 -->
                    <div x-show="step===2" class="space-y-6">
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <div class="flex items-center justify-between gap-2">
                                <label class="label mb-0">Uraian <span class="text-red-500">*</span></label>
                                <label class="inline-flex items-center gap-1.5 text-[10px] font-semibold text-slate-500 dark:text-slate-400 cursor-pointer select-none" title="Nonaktifkan bila ingin menulis uraian sendiri tanpa saran katalog (mis. Pemeliharaan Ruang Kelas 1)">
                                    <input type="checkbox" x-model="form.saran_katalog" @change="if (!$event.target.checked) { pickers.barang.open = false; pickers.barang.results = []; }" class="rounded border-slate-300 text-blue-600 focus:ring-blue-500">
                                    Saran katalog
                                </label>
                            </div>
                            <div class="relative" @click.outside="pickers.barang.open = false">
                                <textarea x-model="form.uraian" maxlength="500" rows="2" placeholder="Klik untuk melihat saran katalog, atau ketik uraian bebas. Contoh: spidol snowman / kertas hvs a4 — boleh beberapa kata, urutan bebas. Untuk pemeliharaan, tulis sendiri mis. &quot;Pemeliharaan Ruang Kelas 1&quot;." class="input resize-none"
                                    @input="searchUraianSuggestion($event)"
                                    @focus="form.saran_katalog && openPicker('barang')"></textarea>
                                <template x-if="pickers.barang.open && pickers.barang.loading"><div class="absolute z-30 inset-x-0 mt-1 bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-600/60 rounded-lg shadow-2xl px-3 py-2 text-xs text-slate-400">Mencari...</div></template>
                                <template x-if="pickers.barang.open && !pickers.barang.loading">
                                    <ul @scroll="gulirMuat('barang', $event)" class="absolute z-30 inset-x-0 mt-1 bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-600/60 rounded-xl shadow-2xl max-h-72 overflow-auto divide-y divide-slate-100 dark:divide-slate-700/60">
                                        <template x-for="r in pickers.barang.results" :key="r.id">
                                            <li @click="applyBarangSuggestion(r)" class="px-3 py-2 hover:bg-blue-50 dark:hover:bg-blue-500/15 cursor-pointer">
                                                <div class="text-sm text-slate-700 dark:text-slate-200 font-medium" x-text="r.nama"></div>
                                                <div class="text-[11px] text-slate-400 dark:text-slate-500" x-text="r.subtext"></div>
                                            </li>
                                        </template>
                                        <template x-if="pickers.barang.results.length === 0">
                                            <li class="px-3 py-2 text-xs text-slate-500 dark:text-slate-400">
                                                <span x-text="pickers.barang.semua ? 'Tidak ada data cocok — coba kata lain atau kurangi kata kunci.' : (pickers.rekening.kode ? 'Tidak ada hasil pada rekening terpilih. Barang ini mungkin terdaftar di kode rekening lain.' : 'Tidak ada data cocok — coba kata lain atau kurangi kata kunci.')"></span>
                                                <button type="button" x-show="pickers.rekening.kode && !pickers.barang.semua" @click="cariSemuaRekening()" class="mt-1.5 block text-[11px] font-bold text-blue-600 dark:text-blue-400 underline hover:no-underline">🔎 Cari di semua rekening</button>
                                            </li>
                                        </template>
                                        <template x-if="pickers.barang.hasMore"><li class="px-3 py-2 text-[11px] text-center text-slate-400 dark:text-slate-500">Gulir ke bawah untuk memuat lebih banyak…</li></template>
                                    </ul>
                                </template>
                            </div>
                            <div class="mt-0.5 flex items-center justify-between gap-2">
                                <span class="text-[10px] text-slate-400 dark:text-slate-500" x-show="pickers.barang.open" x-cloak>Saran katalog — boleh beberapa kata &amp; urutan bebas (mis. “hvs a4 kertas”)</span>
                                <span class="text-[10px] text-slate-400 dark:text-slate-500 ml-auto" x-text="form.uraian.length + ' / 500'"></span>
                            </div>
                            {{-- Penjelas agar filter rekening tidak dikira "pencarian rusak" --}}
                            <template x-if="pickers.rekening.kode && !pickers.barang.semua">
                                <div class="mt-1 flex flex-wrap items-center gap-x-2 gap-y-1 text-[10px] text-amber-600 dark:text-amber-400">
                                    <span>Saran dibatasi ke rekening terpilih<span x-show="pickers.rekening.label" x-text="' (' + pickers.rekening.kode + ')'"></span>.</span>
                                    <button type="button" @click="cariSemuaRekening()" class="font-bold underline hover:no-underline">Cari di semua rekening</button>
                                </div>
                            </template>

                            {{-- Status ikatan katalog: bisa dilepas agar uraian 100% manual --}}
                            <template x-if="form.kode_barang_id">
                                <div class="mt-1.5 flex flex-wrap items-center gap-2 px-2.5 py-1.5 rounded-lg bg-blue-50 dark:bg-blue-500/10 border border-blue-200 dark:border-blue-500/30">
                                    <span class="text-[10px] text-blue-700 dark:text-blue-300">
                                        🔗 Terhubung katalog: <span class="font-semibold" x-text="form.katalog_nama || 'barang katalog'"></span>
                                    </span>
                                    <button type="button" @click="detachKatalog()" class="ml-auto text-[10px] font-bold text-blue-700 dark:text-blue-300 underline hover:no-underline">Lepas dari katalog</button>
                                </div>
                            </template>
                            <template x-if="uraianBerbedaKatalog()">
                                <div class="mt-1 text-[10px] font-medium text-amber-600 dark:text-amber-400">
                                    ⚠️ Uraian sudah diubah manual. Klik <span class="font-bold">“Lepas dari katalog”</span> agar batas SSH/KONTROL tidak mengikuti barang katalog lama.
                                </div>
                            </template>
                            <template x-if="!form.kode_barang_id">
                                <div class="mt-1 text-[10px] text-slate-400 dark:text-slate-500">
                                    Uraian bebas / tanpa katalog — boleh diketik sendiri, mis. <span class="font-semibold">“Pemeliharaan Ruang Kelas 1”</span>. KONTROL otomatis OK karena tidak ada batas SSH.
                                </div>
                            </template>

                            <div x-show="pickers.rekening.kode" x-cloak class="mt-1 text-[10px] text-indigo-600 dark:text-indigo-400">Filter aktif: hanya barang untuk rekening <span class="font-mono font-bold" x-text="pickers.rekening.kode"></span> • kosongkan rekening untuk lihat semua</div>
                        </div>
                        <div>
                            <label class="label">Keterangan Khusus / Peruntukan Anggaran</label>
                            <textarea x-model="form.keterangan_kustom" maxlength="255" rows="2" placeholder="Contoh: Pemeliharaan Ruang Kelas 1" class="input resize-none"></textarea>
                            <div class="text-[10px] text-slate-400 mt-0.5">Ketikan bebas untuk membedakan peruntukan walau kode rekening sama.</div>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <label class="label">Harga Satuan yang Dianggarkan <span class="text-red-500">*</span></label>
                            <div class="flex items-center gap-1.5">
                                <span class="text-sm font-semibold text-slate-400">Rp</span>
                                <input type="text" inputmode="numeric" x-bind:value="form.harga_satuan ? form.harga_satuan.toLocaleString('id-ID') : ''"
                                    @input="form.harga_satuan = Number(String($event.target.value).replace(/[^\d]/g, '')) || 0"
                                    placeholder="0" class="input w-full max-w-sm font-bold text-slate-800 dark:text-white text-base">
                            </div>

                            {{-- SSH / Batas Harga Info & Warning --}}
                            <div x-show="form.harga_min > 0 || form.harga_max > 0" class="mt-2 p-2.5 rounded-xl bg-slate-50 dark:bg-slate-800/80 border border-slate-200 dark:border-slate-700/80 text-xs">
                                <div class="flex items-center justify-between text-[11px] text-slate-500 dark:text-slate-400">
                                    <span class="font-semibold text-slate-700 dark:text-slate-300">Standar Satuan Harga (SSH)</span>
                                    <span>Batas: Rp <span x-text="form.harga_min.toLocaleString('id-ID')"></span> s.d. Rp <span x-text="form.harga_max.toLocaleString('id-ID')"></span></span>
                                </div>
                                <div x-show="form.harga_max > 0 && form.harga_satuan > form.harga_max" class="mt-1.5 text-[11px] font-bold text-red-600 dark:text-red-400 flex items-center gap-1">
                                    ⚠️ Harga melebihi Batas Atas SSH (Maks Rp <span x-text="form.harga_max.toLocaleString('id-ID')"></span>)
                                </div>
                                <div x-show="form.harga_min > 0 && form.harga_satuan < form.harga_min && form.harga_satuan > 0" class="mt-1.5 text-[11px] font-medium text-amber-600 dark:text-amber-400 flex items-center gap-1">
                                    ℹ️ Harga di bawah Batas Bawah SSH (Min Rp <span x-text="form.harga_min.toLocaleString('id-ID')"></span>)
                                </div>
                                <div x-show="form.harga_min > 0 && form.harga_max > 0 && form.harga_satuan >= form.harga_min && form.harga_satuan <= form.harga_max" class="mt-1.5 text-[11px] text-emerald-600 dark:text-emerald-400 flex items-center gap-1">
                                    ✓ Sesuai rentang Standar Satuan Harga (SSH)
                                </div>
                            </div>

                            <div class="mt-1 text-[10px] text-slate-400" x-show="form.harga_satuan_arkas > 0">
                                Harga acuan katalog: Rp <span x-text="form.harga_satuan_arkas.toLocaleString('id-ID')"></span> &mdash; hanya referensi. Yang dinilai kolom KONTROL adalah <span class="font-bold text-slate-500 dark:text-slate-300">batas atas SSH</span>: harga boleh lebih murah, asal tidak melebihi batas atas.
                            </div>
                        </div>
                        <div>
                            <label class="label">Satuan Barang <span class="text-red-500">*</span></label>
                            <input type="text" x-model="form.satuan" @input="syncSatuan()" placeholder="paket, buah, rim, unit, dsb" class="input font-medium text-slate-800 dark:text-white" maxlength="50">
                            <div class="text-[10px] text-slate-400 mt-1">Otomatis terisi dari katalog & menyamakan ke semua 12 bulan. Bisa diubah manual per bulan jika perlu.</div>
                        </div>
                    </div>

                    {{-- Opsi Lanjutan: Koreksi Manual (Disembunyikan dalam menu lipat) --}}
                    <details class="group rounded-xl border border-slate-200 dark:border-slate-700/60 bg-slate-50/50 dark:bg-slate-800/40 transition-all" :open="form.koreksi !== 0">
                        <summary class="px-4 py-2.5 text-xs font-semibold text-slate-600 dark:text-slate-300 cursor-pointer flex items-center justify-between select-none hover:text-blue-600 dark:hover:text-blue-400">
                            <span class="flex items-center gap-2">
                                <span>⚙️</span>
                                <span>Penyesuaian Khusus / Koreksi Manual (Opsional)</span>
                                <span x-show="form.koreksi !== 0" x-cloak class="px-2 py-0.5 rounded text-[10px] font-bold bg-amber-100 text-amber-800 dark:bg-amber-500/20 dark:text-amber-300" x-text="'Koreksi: Rp ' + form.koreksi.toLocaleString('id-ID')"></span>
                            </span>
                            <span class="text-[10px] text-slate-400 group-open:rotate-180 transition-transform">▼</span>
                        </summary>
                        <div class="px-4 pb-3.5 pt-2 border-t border-slate-200/60 dark:border-slate-700/40">
                            <label class="label text-[11px]">KOREKSI (selisih rupiah manual, boleh negatif)</label>
                            <div class="flex items-center gap-1.5 mt-1">
                                <span class="text-sm text-slate-400 font-semibold">Rp</span>
                                <input type="text" inputmode="numeric" x-bind:value="form.koreksi ? form.koreksi.toLocaleString('id-ID') : ''"
                                    @input="form.koreksi = Number(String($event.target.value).replace(/[^\d-]/g, '')) || 0"
                                    placeholder="0" class="input w-full max-w-sm text-xs font-semibold">
                            </div>
                            <div class="mt-1.5 text-[11px] text-slate-400 dark:text-slate-500">
                                Angka ini untuk penyesuaian khusus selisih pembulatan rupiah. Total terpakai = (&Sigma; Vol &times; Harga) + Koreksi = <span class="font-semibold text-slate-700 dark:text-slate-200" x-text="'Rp ' + totalAll()"></span>
                            </div>
                        </div>
                    </details>

                    <div>
                        <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
                            <div>
                                <span class="text-xs font-semibold text-slate-700 dark:text-slate-200">Dianggarkan untuk Bulan</span>
                                <span class="text-[11px] text-slate-400 dark:text-slate-500 ml-2">Kartu biru = Tahap I (Jan&ndash;Jun) &middot; kartu hijau = Tahap II (Jul&ndash;Des)</span>
                            </div>
                            <button type="button" @click="copyJanToAll()" class="text-[11px] font-semibold text-blue-600 dark:text-blue-400 hover:underline">
                                📋 Salin Volume Jan ke Semua Bulan
                            </button>
                        </div>
                        <div class="grid grid-cols-3 sm:grid-cols-4 lg:grid-cols-6 gap-2">
                            <template x-for="b in months" :key="b.no">
                                <div :class="b.no <= 6 ? 'border-blue-300 dark:border-blue-500/40 bg-blue-50/30 dark:bg-blue-900/10' : 'border-emerald-300 dark:border-emerald-500/40 bg-emerald-50/30 dark:bg-emerald-900/10'" class="rounded-xl border p-2 transition-all">
                                    <div class="flex items-center justify-between mb-1.5">
                                        <span class="text-[11px] font-bold text-slate-700 dark:text-slate-300" x-text="b.nama"></span>
                                        <span :class="b.no <= 6 ? 'bg-blue-100 text-blue-700 dark:bg-blue-500/20 dark:text-blue-300' : 'bg-emerald-100 text-emerald-700 dark:bg-emerald-500/20 dark:text-emerald-300'" class="px-1.5 py-0.5 rounded text-[9px] font-bold" x-text="b.no <= 6 ? 'Tahap I' : 'Tahap II'"></span>
                                    </div>
                                    <input type="number" x-model.number="alokasi[b.no].volume" min="0" step="any" placeholder="Vol" class="w-full rounded-md border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-800 px-1.5 py-1 text-xs focus:ring-1 focus:ring-blue-500 focus:border-blue-500">
                                    <input type="text" x-model="alokasi[b.no].satuan" placeholder="satuan" class="w-full rounded-md border border-slate-200 dark:border-slate-600 bg-white dark:bg-slate-800 px-1.5 py-1 text-[10px] mt-1 focus:ring-1 focus:ring-blue-500 focus:border-blue-500">
                                    <div class="text-[10px] text-slate-500 dark:text-slate-400 mt-1.5 text-right font-medium" x-text="subtotal(b.no)"></div>
                                </div>
                            </template>
                        </div>
                        <div class="mt-3 grid grid-cols-1 md:grid-cols-3 gap-2 text-center">
                            <div class="rounded-xl bg-blue-50 dark:bg-blue-500/10 border border-blue-100 dark:border-blue-500/30 px-3 py-2.5">
                                <div class="text-[10px] font-semibold text-blue-500 dark:text-blue-400 uppercase">Subtotal Tahap I</div>
                                <div class="text-sm font-bold text-blue-700 dark:text-blue-300" x-text="sumTahap(1)"></div>
                            </div>
                            <div class="rounded-xl bg-emerald-50 dark:bg-emerald-500/10 border border-emerald-100 dark:border-emerald-500/30 px-3 py-2.5">
                                <div class="text-[10px] font-semibold text-emerald-600 dark:text-emerald-400 uppercase">Subtotal Tahap II</div>
                                <div class="text-sm font-bold text-emerald-700 dark:text-emerald-300" x-text="sumTahap(2)"></div>
                            </div>
                            <div class="rounded-xl bg-slate-800 dark:bg-slate-900 border border-slate-900 dark:border-slate-700 px-3 py-2.5">
                                <div class="text-[10px] font-semibold text-slate-300 uppercase">Total Anggaran</div>
                                <div class="text-sm font-bold text-white" x-text="totalAll()"></div>
                            </div>
                        </div>
                    </div>

                    </div>
                    <div class="flex items-center justify-between pt-4 border-t border-slate-200 dark:border-slate-700/60 gap-3">
                        <div class="text-[11px]" x-show="error" x-cloak style="color:#dc2626" x-text="error"></div>
                        <div class="flex items-center gap-2 ml-auto">
                            <button @click="close()" class="px-5 py-2.5 rounded-xl border border-slate-300 dark:border-slate-600 text-sm font-semibold text-slate-600 dark:text-slate-300 hover:bg-slate-50 dark:hover:bg-slate-700/50">Tutup</button>
                            <template x-if="mode !== 'view' && step===1">
                                <button @click="nextStep()" class="px-5 py-2.5 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold shadow-md shadow-blue-600/20">Lanjut ke Detail →</button>
                            </template>
                            <template x-if="mode !== 'view' && step===2">
                                <div class="flex items-center gap-2">
                                    <button @click="prevStep()" class="px-5 py-2.5 rounded-xl border border-slate-300 dark:border-slate-600 text-sm font-semibold text-slate-600 dark:text-slate-300 hover:bg-slate-50 dark:hover:bg-slate-700/50">← Kembali</button>
                                    <button @click="submit()" :disabled="saving" class="px-5 py-2.5 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold inline-flex items-center gap-2 shadow-md shadow-blue-600/20">
                                        <svg x-show="saving" x-cloak class="w-4 h-4 animate-spin" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"></path></svg>
                                        <span x-text="editingId ? 'Simpan Perubahan' : 'Simpan ke Anggaran'"></span>
                                    </button>
                                </div>
                            </template>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
const BASE_URL = @json(url('/'));
const CSRF = document.querySelector('meta[name="csrf-token"]').content;

const NAMA_BULAN = ['', 'Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];
const BULAN_KE = [1,2,3,4,5,6,7,8,9,10,11,12];

function makeAlokasi() {
    const a = {};
    BULAN_KE.forEach(m => a[m] = { volume: 0, satuan: '' });
    return a;
}

function makePickerState() {
    return { q: '', results: [], open: false, loading: false, value: '', label: '', kode: '', offset: 0, hasMore: false, semua: false };
}

function modalForm() {
    return {
        open: false,
        editingId: null,
        saving: false,
        error: '',
        mode: 'new',
        step: 1,
        sisipContext: '',
        months: BULAN_KE.map(m => ({ no: m, nama: NAMA_BULAN[m] })),
        form: { uraian: '', keterangan_kustom: '', harga_satuan: 0, harga_satuan_arkas: 0, harga_min: 0, harga_max: 0, koreksi: 0, kode_barang_id: null, katalog_nama: '', saran_katalog: true, satuan: '' },
        alokasi: makeAlokasi(),
        pickers: { kegiatan: makePickerState(), rekening: makePickerState(), barang: makePickerState() },
        _timers: {},

        reset() {
            this.editingId = null;
            this.error = '';
            this.mode = 'new';
            this.step = 1;
            this.sisipContext = '';
            this.form = { uraian: '', keterangan_kustom: '', harga_satuan: 0, harga_satuan_arkas: 0, harga_min: 0, harga_max: 0, koreksi: 0, kode_barang_id: null, katalog_nama: '', saran_katalog: true, satuan: '' };
            this.alokasi = makeAlokasi();
            this.pickers = { kegiatan: makePickerState(), rekening: makePickerState(), barang: makePickerState() };
        },
        nextStep(){
            this.error='';
            if(!this.pickers.kegiatan.value){ this.error='Silakan pilih Kegiatan terlebih dahulu.'; return; }
            if(!this.pickers.rekening.value){ this.error='Silakan pilih Kode Rekening terlebih dahulu.'; return; }
            this.step=2;
        },
        prevStep(){ this.error=''; this.step=1; },
        clearSisip() {
            this.mode = 'new';
            this.sisipContext = '';
            this.pickers.kegiatan = makePickerState();
            this.pickers.rekening = makePickerState();
        },

        close() {
            if (window.__rkasModalHost) window.__rkasModalHost.close();
        },

        copyJanToAll() {
            const janVol = Number(this.alokasi[1]?.volume) || 0;
            const janSat = this.alokasi[1]?.satuan || '';
            BULAN_KE.forEach(m => {
                this.alokasi[m].volume = janVol;
                if (janSat && !this.alokasi[m].satuan) this.alokasi[m].satuan = janSat;
            });
        },

        syncSatuan() {
            const s = (this.form.satuan || '').trim();
            if (s) {
                BULAN_KE.forEach(m => { this.alokasi[m].satuan = s; });
            }
        },

        async debouncedSearch(key) {
            clearTimeout(this._timers[key]);
            this._timers[key] = setTimeout(() => this.search(key, true), 250);
        },

        /**
         * Buka daftar saran saat field diklik/di-fokus walau belum mengetik.
         * Server mengirim halaman pertama (q kosong = daftar awal).
         */
        openPicker(key) {
            const p = this.pickers[key];
            if (!p) return;
            if (key === 'barang' && !this.form.saran_katalog) return;
            p.open = true;
            if (!p.loading && p.results.length === 0) this.search(key, true);
        },

        /** Muat halaman berikutnya saat daftar saran digulir ke bawah. */
        gulirMuat(key, ev) {
            const el = ev && ev.target;
            const p = this.pickers[key];
            if (!el || !p) return;
            if (el.scrollTop + el.clientHeight >= el.scrollHeight - 24) {
                if (!p.loading && p.hasMore) this.search(key, false);
            }
        },

        async search(key, reset = true) {
            const url = key === 'kegiatan' ? '/api/search/kegiatan' : key === 'rekening' ? '/api/search/rekening' : '/api/search/barang';
            const p = this.pickers[key];
            // Jika mengetik rekening baru (q != label), reset pilihan sebelumnya agar filter tidak salah
            if (key === 'rekening' && p.q !== p.label) {
                p.value = '';
                p.kode = '';
            }
            if (reset) {
                p.results = [];
                p.offset = 0;
                p.hasMore = false;
            }
            p.loading = true;
            p.open = true;
            try {
                const batas = key === 'barang' ? 30 : 25;
                let fetchUrl = url + '?q=' + encodeURIComponent(key === 'barang' ? (this.pickers.barang.q || '') : p.q)
                    + '&limit=' + batas + '&offset=' + p.offset;
                if (key === 'barang' && this.pickers.rekening.kode && !p.semua) {
                    fetchUrl += '&kode_rekening=' + encodeURIComponent(this.pickers.rekening.kode);
                }
                const res = await fetch(fetchUrl);
                const d = await res.json();
                const baru = d.results || [];
                p.results = reset ? baru : p.results.concat(baru);
                p.offset = p.results.length;
                p.hasMore = !!d.has_more;
            } catch (e) {
                if (reset) p.results = [];
                p.hasMore = false;
            } finally {
                p.loading = false;
            }
        },

        /** Cari katalog tanpa membatasi ke rekening terpilih (jalan keluar bila 0 hasil). */
        cariSemuaRekening() {
            const p = this.pickers.barang;
            p.semua = true;
            p.open = true;
            this.search('barang', true);
        },

        selectKegiatan(r) {
            const p = this.pickers.kegiatan;
            p.q = r.text; p.value = r.id; p.label = r.text; p.kode = r.kode || ''; p.open = false;
        },
        selectRekening(r) {
            const p = this.pickers.rekening;
            p.q = r.text; p.value = r.id; p.label = r.text; p.kode = r.kode || ''; p.open = false;
            // Reset barang selection karena filter rekening berubah
            this.pickers.barang.q = '';
            this.pickers.barang.results = [];
            this.pickers.barang.open = false;
            this.pickers.barang.hasMore = false;
            this.pickers.barang.offset = 0;
            this.pickers.barang.semua = false;
        },
        searchUraianSuggestion(ev) {
            if (!this.form.saran_katalog) { this.pickers.barang.open = false; this.pickers.barang.results = []; return; }
            const v = (ev && ev.target && ev.target.value) || this.form.uraian || '';
            // Batasi panjang kata kunci agar tidak mengirim kalimat panjang ke server.
            const trimmed = v.trim().slice(0, 120);
            this.pickers.barang.q = trimmed;
            if (trimmed.length < 2) { this.pickers.barang.open = false; this.pickers.barang.results = []; return; }
            this.debouncedSearch('barang');
        },
        applyBarangSuggestion(r) {
            const p = this.pickers.barang;
            if (r.nama) { this.form.uraian = r.nama; p.q = r.nama; }
            p.value = r.id; p.open = false;
            this.form.kode_barang_id = r.id;
            this.form.katalog_nama = r.nama || '';
            this.form.harga_min = Number(r.harga_min) || 0;
            this.form.harga_max = Number(r.harga_max) || 0;
            this.form.harga_satuan_arkas = Number(r.harga) || 0;
            if (r.satuan) { this.form.satuan = r.satuan; this.syncSatuan(); }
            if (Number(r.harga) > 0 && this.form.harga_satuan === 0) this.form.harga_satuan = Number(r.harga);
            this.$nextTick(() => { p.results = []; p.hasMore = false; p.offset = 0; });
        },

        /**
         * Uraian tetap manual: lepaskan ikatan katalog tanpa mengubah teks
         * uraian/harga/satuan yang sudah diketik. Dipakai untuk belanja seperti
         * "Pemeliharaan Ruang Kelas 1" yang tidak punya kode barang.
         */
        detachKatalog() {
            this.form.kode_barang_id = null;
            this.form.katalog_nama = '';
            this.form.harga_min = 0;
            this.form.harga_max = 0;
            this.form.harga_satuan_arkas = 0;
            this.pickers.barang.open = false;
            this.pickers.barang.results = [];
            this.pickers.barang.q = '';
        },

        uraianBerbedaKatalog() {
            const nama = (this.form.katalog_nama || '').trim();
            return !!this.form.kode_barang_id && nama !== '' && (this.form.uraian || '').trim() !== nama;
        },

        subtotal(b) {
            return 'Rp ' + ((Number(this.alokasi[b].volume) || 0) * (this.form.harga_satuan || 0)).toLocaleString('id-ID');
        },
        sumTahap(phase) {
            const lo = phase === 1 ? 1 : 7, hi = phase === 1 ? 6 : 12;
            let total = 0;
            for (let b = lo; b <= hi; b++) total += (Number(this.alokasi[b].volume) || 0) * (this.form.harga_satuan || 0);
            return 'Rp ' + total.toLocaleString('id-ID');
        },
        totalAll() {
            let total = 0;
            BULAN_KE.forEach(m => total += (Number(this.alokasi[m].volume) || 0) * (this.form.harga_satuan || 0));
            return 'Rp ' + total.toLocaleString('id-ID');
        },

        async load(id) {
            this.reset();
            this.mode = 'edit';
            this.editingId = id;
            try {
                const res = await fetch('/rkas/' + id + '/json', { headers: { 'Accept': 'application/json' } });
                const d = await res.json();
                this.editingId = d.id;
                this.form = {
                    uraian: d.uraian || '',
                    keterangan_kustom: d.keterangan_kustom || '',
                    harga_satuan: Number(d.harga_satuan) || 0,
                    harga_satuan_arkas: Number(d.harga_satuan_arkas) || 0,
                    harga_min: Number(d.harga_min) || 0,
                    harga_max: Number(d.harga_max) || 0,
                    koreksi: Number(d.koreksi) || 0,
                    kode_barang_id: d.kode_barang_id || null,
                    katalog_nama: d.kode_barang_nama || '',
                    saran_katalog: true,
                    satuan: d.satuan || ''
                };
                if (d.kegiatan_id) { this.pickers.kegiatan.value = d.kegiatan_id; this.pickers.kegiatan.label = d.kegiatan_text; this.pickers.kegiatan.q = d.kegiatan_text; this.pickers.kegiatan.kode = d.kegiatan_kode || (d.kegiatan_text.match(/\[(.*?)\]/)?.[1] || ''); }
                if (d.rekening_id) { this.pickers.rekening.value = d.rekening_id; this.pickers.rekening.label = d.rekening_text; this.pickers.rekening.q = d.rekening_text; this.pickers.rekening.kode = d.rekening_kode || (d.rekening_text.match(/\[(.*?)\]/)?.[1] || ''); }
                const a = makeAlokasi();
                for (const b in d.alokasi) {
                    a[b] = { volume: Number(d.alokasi[b].volume) || 0, satuan: d.alokasi[b].satuan || '' };
                }
                this.alokasi = a;
            } catch (e) {
                this.error = 'Gagal memuat data item: ' + e.message;
            }
        },

        async openView(id) {
            await this.load(id);
            this.mode = 'view';
        },

        async submit() {
            this.error = '';
            const keg = this.pickers.kegiatan, rek = this.pickers.rekening;
            if (!keg.value) { this.error = 'Silakan pilih Kegiatan terlebih dahulu.'; return; }
            if (!rek.value) { this.error = 'Silakan pilih Kode Rekening terlebih dahulu.'; return; }
            if (!this.form.uraian.trim()) { this.error = 'Uraian wajib diisi.'; return; }
            if (!this.form.satuan.trim()) { this.error = 'Satuan wajib diisi.'; return; }
            // Minimal satu bulan harus punya volume > 0. Tanpa ini baris akan
            // tersimpan dengan total Rp 0 dan menggantung di kertas kerja.
            if (!BULAN_KE.some(m => (Number(this.alokasi[m].volume) || 0) > 0)) {
                this.error = 'Isi volume minimal pada satu bulan sebelum menyimpan (misalnya Januari).';
                return;
            }
            // pastikan satuan utama menyebar ke semua bulan sebelum simpan (jika masih ada yang kosong)
            const _mainSat = (this.form.satuan||'').trim();
            if (_mainSat) { BULAN_KE.forEach(m=>{ if(!this.alokasi[m].satuan) this.alokasi[m].satuan = _mainSat; }); }

            const payload = {
                _token: CSRF,
                tahun: {{ $tahunAnggaran->tahun }},
                master_program_id: keg.value,
                master_kode_rekening_id: rek.value,
                kode_barang_id: this.form.kode_barang_id || null,
                uraian: this.form.uraian,
                keterangan_kustom: this.form.keterangan_kustom || null,
                harga_satuan: this.form.harga_satuan || 0,
                harga_satuan_arkas: this.form.harga_satuan_arkas || 0, // dikirim untuk audit, server tetap ambil dari harga_acuan KodeBarang
                koreksi: this.form.koreksi || 0,
                satuan: (this.form.satuan || '').trim(),
                satuan_barang: (this.form.satuan || '').trim(), // alias untuk validasi server
                alokasi: {}
            };
            BULAN_KE.forEach(m => {
                payload.alokasi[m] = { volume: Number(this.alokasi[m].volume) || 0, satuan: (this.alokasi[m].satuan || '').trim() };
            });

            this.saving = true;
            try {
                const url = this.editingId ? '/rkas/' + this.editingId + '/update' : '/rkas/store';
                const res = await fetch(url, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': CSRF },
                    body: JSON.stringify(payload)
                });
                const data = await res.json();
                if (!res.ok || !data.success) {
                    let msg = data.message || 'Terjadi kesalahan.';
                    if (data.errors) msg = Object.values(data.errors).flat().join('; ');
                    this.error = msg;
                    return;
                }
                window.location.reload();
            } catch (e) {
                this.error = 'Gagal menyimpan: ' + e.message;
            } finally {
                this.saving = false;
            }
        }
    };
}

function getModal() {
    const el = document.querySelector('#rkas-modal [x-data="modalForm()"]');
    if (!el) return null;
    if (el._x_dataStack && el._x_dataStack[0]) return el._x_dataStack[0];
    // Alpine v3 fallback via Alpine.$data
    try { if (window.Alpine && Alpine.$data) return Alpine.$data(el); } catch (e) {}
    return null;
}

window.__rkasModalHost = {
    openNew() {
        const m = getModal();
        if (!m) return;
        m.reset();
        m.mode = 'new';
        document.getElementById('rkas-modal').classList.remove('hidden');
    },
    openSisip(kegiatanId, kegiatanText, rekeningId = null, rekeningText = null) {
        const m = getModal();
        if (!m) return;
        m.reset();
        m.mode = 'sisip';
        const parts = [];
        if (kegiatanId) {
            m.pickers.kegiatan.value = kegiatanId;
            m.pickers.kegiatan.label = kegiatanText;
            m.pickers.kegiatan.q = kegiatanText;
            m.pickers.kegiatan.kode = (kegiatanText.match(/\[(.*?)\]/)?.[1] || '');
            parts.push(kegiatanText);
        }
        if (rekeningId) {
            m.pickers.rekening.value = rekeningId;
            m.pickers.rekening.label = rekeningText;
            m.pickers.rekening.q = rekeningText;
            m.pickers.rekening.kode = (rekeningText.match(/\[(.*?)\]/)?.[1] || '');
            parts.push(rekeningText);
        }
        m.sisipContext = parts.join(' → ');
        document.getElementById('rkas-modal').classList.remove('hidden');
    },
    openEdit(id) {
        const m = getModal();
        if (!m) return;
        document.getElementById('rkas-modal').classList.remove('hidden');
        m.load(id);
    },
    openView(id) {
        const m = getModal();
        if (!m) return;
        document.getElementById('rkas-modal').classList.remove('hidden');
        m.openView(id);
    },
    close() {
        document.getElementById('rkas-modal').classList.add('hidden');
    }
};

document.addEventListener('click', function (e) {
    const btn = e.target.closest('[data-action]');
    if (!btn) return;
    const action = btn.getAttribute('data-action');
    const id = btn.getAttribute('data-id');

    if (action === 'view') {
        window.__rkasModalHost.openView(id);
    } else if (action === 'edit') {
        window.__rkasModalHost.openEdit(id);
    } else if (action === 'delete') {
        if (!confirm('Hapus item anggaran ini?')) return;
        fetch('/rkas/' + id + '/delete', {
            method: 'DELETE',
            headers: { 'X-CSRF-TOKEN': CSRF, 'Accept': 'application/json' }
        }).finally(() => window.location.reload());
    } else if (action === 'sisip-kegiatan') {
        const kegId = btn.dataset.kegiatanId || btn.getAttribute('data-kegiatan-id');
        const kegText = btn.dataset.kegiatanText || btn.getAttribute('data-kegiatan-text');
        window.__rkasModalHost.openSisip(kegId, kegText);
    } else if (action === 'sisip-item') {
        const kegId = btn.dataset.kegiatanId || btn.getAttribute('data-kegiatan-id');
        const kegText = btn.dataset.kegiatanText || btn.getAttribute('data-kegiatan-text');
        const rekId = btn.dataset.rekeningId || btn.getAttribute('data-rekening-id');
        const rekText = btn.dataset.rekeningText || btn.getAttribute('data-rekening-text');
        window.__rkasModalHost.openSisip(kegId, kegText, rekId, rekText);
    }
});

const _btnOpen = document.getElementById('btn-open-modal');
if (_btnOpen) _btnOpen.addEventListener('click', function () {
    window.__rkasModalHost.openNew();
});
</script>
@endsection