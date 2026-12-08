@extends('layouts.app')

@section('content')
<div class="space-y-6" x-data="penyesuaianReferensi()">
    {{-- Kepala halaman --}}
    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <h1 class="text-xl lg:text-2xl font-extrabold text-slate-800 dark:text-white tracking-tight">Penyesuaian Referensi Katalog</h1>
            <p class="text-sm text-slate-500 dark:text-slate-400 mt-1">
                Item anggaran TA {{ $data['tahun_anggaran'] }} dicocokkan dengan katalog referensi tahun
                <b>{{ $data['tahun_referensi'] }}</b>. Harga anggaran yang sudah Bapak/Ibu isi tidak diubah.
            </p>
        </div>
        <div class="flex items-center gap-2">
            <form method="GET" action="{{ route('penyesuaian.index') }}">
                <select name="tahun" onchange="this.form.submit()" class="px-3 py-2 rounded-xl border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-800 text-sm font-semibold text-slate-700 dark:text-slate-200">
                    @foreach($daftarTahun as $ta)
                        <option value="{{ $ta->tahun }}" @selected($ta->tahun === $data['tahun_anggaran'])>
                            TA {{ $ta->tahun }}{{ $ta->is_active ? ' (aktif)' : '' }}
                        </option>
                    @endforeach
                </select>
            </form>
            <a href="{{ route('penyesuaian.pdf', ['tahun' => $data['tahun_anggaran']]) }}" class="px-4 py-2 rounded-xl border border-slate-300 dark:border-slate-600 text-sm font-semibold text-slate-600 dark:text-slate-300 hover:bg-slate-50 dark:hover:bg-slate-800/60 transition-colors">
                PDF
            </a>
            <a href="{{ route('penyesuaian.excel', ['tahun' => $data['tahun_anggaran']]) }}" class="px-4 py-2 rounded-xl border border-slate-300 dark:border-slate-600 text-sm font-semibold text-slate-600 dark:text-slate-300 hover:bg-slate-50 dark:hover:bg-slate-800/60 transition-colors">
                Excel
            </a>
            <a href="{{ route('pengaturan.arkas') }}" class="px-4 py-2 rounded-xl border border-slate-300 dark:border-slate-600 text-sm font-semibold text-slate-600 dark:text-slate-300 hover:bg-slate-50 dark:hover:bg-slate-800/60 transition-colors">
                Sinkron ARKAS
            </a>
            <a href="{{ route('rkas.index', ['tahun' => $data['tahun_anggaran']]) }}" class="px-4 py-2 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold shadow-md shadow-blue-600/20 transition-colors">
                Lembar Kerja
            </a>
        </div>
    </div>

    {{-- Ringkasan status --}}
    <div class="grid grid-cols-2 lg:grid-cols-6 gap-3">
        @foreach([
            ['Cocok referensi', $data['ringkasan']['cocok'], 'emerald'],
            ['Katalog tahun lain', $data['ringkasan']['katalog_tahun_lain'], 'amber'],
            ['Tanpa katalog', $data['ringkasan']['tanpa_katalog'], 'slate'],
            ['Entri manual', $data['ringkasan']['manual'], 'blue'],
            ['Di atas batas SSH', $data['ringkasan']['di_atas_ssh'], 'red'],
            ['Ditandai tinjau', $data['ringkasan']['ditandai_tinjau'], 'violet'],
        ] as [$label, $nilai, $warna])
        <div class="card p-4">
            <div class="text-[11px] font-semibold uppercase tracking-wide text-slate-400 dark:text-slate-500">{{ $label }}</div>
            <div class="text-lg font-extrabold mt-1
                @switch($warna)
                    @case('emerald') text-emerald-600 dark:text-emerald-400 @break
                    @case('amber') text-amber-600 dark:text-amber-400 @break
                    @case('red') text-red-600 dark:text-red-400 @break
                    @case('blue') text-blue-600 dark:text-blue-400 @break
                    @case('violet') text-violet-600 dark:text-violet-400 @break
                    @default text-slate-700 dark:text-slate-200
                @endswitch">{{ $nilai }}</div>
        </div>
        @endforeach
    </div>

    {{-- Pemadanan massal --}}
    <div class="card p-5">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <div class="text-sm font-bold text-slate-700 dark:text-slate-200">Padanan otomatis (nama + kode rekening sama persis)</div>
                <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">
                    {{ $maskal['jumlah'] }} item bisa dipadankan tanpa menebak. Harga anggaran tetap; hanya acuan/SSH katalog yang diperbarui.
                </p>
            </div>
            <div class="flex gap-2">
                <button type="button" @click="pratinjauMassal()" class="px-4 py-2 rounded-xl border border-slate-300 dark:border-slate-600 text-sm font-semibold text-slate-600 dark:text-slate-300 hover:bg-slate-50 dark:hover:bg-slate-800/60">
                    Pratinjau
                </button>
                <button type="button" @click="terapkanMassal()" :disabled="sibuk || {{ $maskal['jumlah'] }} === 0"
                    class="px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 disabled:opacity-50 text-white text-sm font-semibold shadow-md shadow-emerald-600/20">
                    <span x-show="!sibuk">Terapkan padanan otomatis</span>
                    <span x-show="sibuk" x-cloak>Memproses…</span>
                </button>
            </div>
        </div>

        <div x-show="pesan" x-cloak class="mt-3 rounded-xl px-4 py-3 text-xs"
             :class="gagal ? 'bg-red-50 border border-red-200 text-red-700 dark:bg-red-500/10 dark:border-red-500/30 dark:text-red-300' : 'bg-emerald-50 border border-emerald-200 text-emerald-700 dark:bg-emerald-500/10 dark:border-emerald-500/30 dark:text-emerald-300'">
            <span x-text="pesan"></span>
        </div>

        <template x-if="pratinjau && pratinjau.baris.length">
            <div class="mt-3 rounded-xl border border-slate-200 dark:border-slate-700 overflow-hidden">
                <div class="px-4 py-2 bg-slate-50 dark:bg-slate-800/60 text-xs font-semibold text-slate-600 dark:text-slate-300">
                    Pratinjau <span x-text="pratinjau.jumlah"></span> item
                </div>
                <div class="max-h-56 overflow-y-auto divide-y divide-slate-100 dark:divide-slate-700/60">
                    <template x-for="r in pratinjau.baris" :key="r.id">
                        <div class="px-4 py-2 text-xs flex items-center justify-between gap-3">
                            <div class="min-w-0">
                                <div class="font-semibold text-slate-700 dark:text-slate-200 truncate" x-text="r.uraian"></div>
                                <div class="text-[11px] text-slate-400 dark:text-slate-500 truncate" x-text="r.nama_baru"></div>
                            </div>
                            <div class="text-right shrink-0">
                                <div class="text-slate-500 dark:text-slate-400">Acuan <span x-text="rupiah(r.acuan_lama)"></span> → <span class="font-semibold text-slate-700 dark:text-slate-200" x-text="rupiah(r.acuan_baru)"></span></div>
                            </div>
                        </div>
                    </template>
                </div>
            </div>
        </template>
    </div>

    {{-- Filter --}}
    <div class="card overflow-hidden">
        <div class="px-5 py-3 border-b border-slate-200 dark:border-slate-700/60 flex flex-wrap items-center gap-2">
            @php
                $tab = [
                    '' => ['Semua', $data['total_item']],
                    'perlu_tindakan' => ['Perlu tindakan', $data['ringkasan']['katalog_tahun_lain'] + $data['ringkasan']['tanpa_katalog'] - $data['ringkasan']['ditandai_tinjau']],
                    'di_atas_ssh' => ['Di atas batas SSH', $data['ringkasan']['di_atas_ssh']],
                    'ditandai' => ['Ditandai tinjau', $data['ringkasan']['ditandai_tinjau']],
                ];
            @endphp
            @foreach($tab as $kunci => [$label, $jumlah])
                <a href="{{ route('penyesuaian.index', array_filter(['tahun' => $data['tahun_anggaran'], 'status' => $kunci ?: null, 'q' => $cari])) }}"
                   class="px-3 py-1.5 rounded-lg text-xs font-semibold transition-colors {{ (string) $status === (string) ($kunci ?: null) ? 'bg-blue-600 text-white shadow-sm' : 'bg-slate-100 text-slate-600 hover:bg-slate-200 dark:bg-slate-700/60 dark:text-slate-300 dark:hover:bg-slate-700' }}">
                    {{ $label }} <span class="opacity-70">({{ $jumlah }})</span>
                </a>
            @endforeach

            <form method="GET" action="{{ route('penyesuaian.index') }}" class="ml-auto flex items-center gap-2">
                <input type="hidden" name="tahun" value="{{ $data['tahun_anggaran'] }}">
                @if($status)<input type="hidden" name="status" value="{{ $status }}">@endif
                <input type="text" name="q" value="{{ $cari }}" placeholder="Cari uraian / kode rekening…"
                       class="px-3 py-1.5 rounded-lg border border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-800 text-xs text-slate-700 dark:text-slate-200 w-56">
                <button type="submit" class="px-3 py-1.5 rounded-lg bg-slate-100 dark:bg-slate-700/60 text-xs font-semibold text-slate-600 dark:text-slate-300 hover:bg-slate-200">Cari</button>
            </form>
        </div>

        <div class="overflow-x-auto">
            <table class="min-w-full text-sm">
                <thead>
                    <tr class="bg-slate-50 dark:bg-slate-800/50 text-slate-500 dark:text-slate-400 text-[11px] uppercase tracking-wide">
                        <th class="px-3 py-2 text-left">No</th>
                        <th class="px-3 py-2 text-left">Uraian &amp; Katalog</th>
                        <th class="px-3 py-2 text-left">Rekening</th>
                        <th class="px-3 py-2 text-right">Harga</th>
                        <th class="px-3 py-2 text-left">Status</th>
                        <th class="px-3 py-2 text-center">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-700/50">
                    @forelse($data['baris'] as $row)
                        <tr class="hover:bg-slate-50/70 dark:hover:bg-slate-800/40 align-top">
                            <td class="px-3 py-2.5 text-xs text-slate-400 dark:text-slate-500">{{ $loop->iteration }}</td>
                            <td class="px-3 py-2.5 max-w-[420px]">
                                <div class="font-semibold text-slate-800 dark:text-slate-100">{{ $row['uraian'] }}</div>
                                @if($row['keterangan_kustom'])
                                    <div class="text-[11px] text-amber-600 dark:text-amber-400">📌 {{ $row['keterangan_kustom'] }}</div>
                                @endif
                                <div class="text-[11px] text-slate-500 dark:text-slate-400 mt-1">
                                    @if($row['kode_barang_nama'])
                                        Katalog: {{ $row['kode_barang_nama'] }}
                                        @if($row['kode_barang_tahun'])
                                            <span class="ml-1 px-1.5 py-0.5 rounded text-[10px] font-bold bg-slate-100 dark:bg-slate-700/60 text-slate-600 dark:text-slate-300">TA {{ $row['kode_barang_tahun'] }}</span>
                                        @endif
                                    @else
                                        <span class="text-slate-400 dark:text-slate-500">Tanpa tautan katalog</span>
                                    @endif
                                </div>
                                @if($row['catatan_referensi'])
                                    <div class="text-[11px] text-violet-600 dark:text-violet-400 mt-1">✓ {{ $row['catatan_referensi'] }}</div>
                                @endif
                            </td>
                            <td class="px-3 py-2.5 text-xs">
                                <div class="font-mono text-slate-600 dark:text-slate-300">{{ $row['rekening'] }}</div>
                                <div class="text-[11px] text-slate-400 dark:text-slate-500 max-w-[200px] truncate">{{ $row['rekening_nama'] }}</div>
                            </td>
                            <td class="px-3 py-2.5 text-right whitespace-nowrap">
                                <div class="font-semibold text-slate-800 dark:text-slate-100">Rp {{ number_format($row['harga_satuan'], 0, ',', '.') }}</div>
                                <div class="text-[11px] text-slate-400 dark:text-slate-500">
                                    {{ $row['batas_atas'] > 0 ? 'SSH maks Rp '.number_format($row['batas_atas'], 0, ',', '.') : 'tanpa SSH' }}
                                </div>
                                @if($row['di_atas_ssh'])
                                    <div class="text-[11px] font-bold text-red-600 dark:text-red-400">DI ATAS BATAS ATAS</div>
                                @endif
                            </td>
                            <td class="px-3 py-2.5">
                                @switch($row['status'])
                                    @case('cocok')
                                        <span class="px-2 py-0.5 rounded-full text-[11px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200 dark:bg-emerald-500/10 dark:text-emerald-400 dark:border-emerald-500/30">Cocok</span>
                                        @break
                                    @case('katalog_tahun_lain')
                                        <span class="px-2 py-0.5 rounded-full text-[11px] font-bold bg-amber-50 text-amber-700 border border-amber-200 dark:bg-amber-500/10 dark:text-amber-400 dark:border-amber-500/30">Katalog tahun lain</span>
                                        @if($row['padanan_otomatis_id'])
                                            <div class="text-[11px] text-emerald-600 dark:text-emerald-400 mt-1">ada padanan otomatis</div>
                                        @endif
                                        @break
                                    @case('tanpa_katalog')
                                        <span class="px-2 py-0.5 rounded-full text-[11px] font-bold bg-slate-100 text-slate-600 border border-slate-200 dark:bg-slate-700/60 dark:text-slate-300 dark:border-slate-600">Tanpa katalog</span>
                                        @break
                                    @default
                                        <span class="px-2 py-0.5 rounded-full text-[11px] font-bold bg-blue-50 text-blue-700 border border-blue-200 dark:bg-blue-500/10 dark:text-blue-400 dark:border-blue-500/30">Entri manual</span>
                                @endswitch

                                @if($row['perlu_tinjau'])
                                    <div class="mt-1"><span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-violet-50 text-violet-700 border border-violet-200 dark:bg-violet-500/10 dark:text-violet-300 dark:border-violet-500/30">Ditandai tinjau</span></div>
                                @endif
                            </td>
                            <td class="px-3 py-2.5 text-center whitespace-nowrap">
                                <button type="button" @click="bukaCari({{ $row['id'] }}, @js($row['uraian']))"
                                        class="px-2.5 py-1 rounded-lg text-[11px] font-semibold bg-blue-50 text-blue-700 hover:bg-blue-100 dark:bg-blue-500/10 dark:text-blue-400">Cari padanan</button>
                                @if($row['status'] !== 'cocok')
                                    <button type="button" @click="tandai({{ $row['id'] }})"
                                            class="px-2.5 py-1 rounded-lg text-[11px] font-semibold bg-violet-50 text-violet-700 hover:bg-violet-100 dark:bg-violet-500/10 dark:text-violet-300">Tandai</button>
                                @endif
                                @if($row['kode_barang_id'])
                                    <button type="button" @click="lepas({{ $row['id'] }})"
                                            class="px-2.5 py-1 rounded-lg text-[11px] font-semibold bg-slate-100 text-slate-600 hover:bg-slate-200 dark:bg-slate-700/60 dark:text-slate-300">Lepas</button>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-4 py-10 text-center text-sm text-slate-500 dark:text-slate-400">
                                Tidak ada baris pada filter ini.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- Modal pencarian padanan --}}
    <div x-show="modal" x-cloak class="fixed inset-0 z-50 flex items-start justify-center bg-slate-900/50 p-4 overflow-y-auto">
        <div class="bg-white dark:bg-slate-800 rounded-2xl shadow-2xl w-full max-w-3xl mt-10" @click.outside="modal = false">
            <div class="px-5 py-3 border-b border-slate-200 dark:border-slate-700/60 flex items-start justify-between gap-3">
                <div class="min-w-0">
                    <div class="text-sm font-bold text-slate-800 dark:text-white">Cari katalog referensi {{ $data['tahun_referensi'] }}</div>
                    <div class="text-[11px] text-slate-500 dark:text-slate-400 truncate max-w-[520px]" x-text="judul"></div>
                </div>
                <button type="button" @click="modal = false" class="text-slate-400 hover:text-slate-600 text-xl leading-none">&times;</button>
            </div>

            {{-- Pencarian bebas + saringan rekening, pola sama dengan form tambah anggaran --}}
            <div class="px-4 pt-4 space-y-2">
                <div class="relative">
                    <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-slate-400">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                    </div>
                    <input type="text" x-model="cari" @input.debounce.300ms="muatKandidat()"
                        :placeholder="'Ketik nama / kode barang / kode rekening…'"
                        class="w-full pl-9 pr-3 py-2 text-sm rounded-xl bg-slate-50 dark:bg-slate-700/50 border border-slate-200 dark:border-slate-600 text-slate-800 dark:text-slate-200 placeholder-slate-400 focus:outline-none focus:ring-2 focus:ring-blue-500/20 focus:border-blue-500">
                </div>
                <div class="flex flex-wrap items-center gap-2 text-[11px]">
                    <label class="inline-flex items-center gap-1.5 px-2 py-1 rounded-lg bg-slate-50 dark:bg-slate-700/40 border border-slate-200 dark:border-slate-600 cursor-pointer" title="Tampilkan hanya katalog yang kode rekeningnya sama dengan item ini">
                        <input type="checkbox" x-model="hanyaRekening" @change="muatKandidat()" class="rounded border-slate-300 text-blue-600 focus:ring-blue-500">
                        <span class="font-semibold text-slate-700 dark:text-slate-200">Hanya rekening</span>
                        <span class="font-mono text-slate-500 dark:text-slate-400" x-text="rekeningItem || '(tanpa rekening)'"></span>
                    </label>
                    <span class="text-slate-500 dark:text-slate-400" x-show="!memuat">
                        <span class="font-bold text-slate-700 dark:text-slate-200" x-text="totalKandidat"></span> kandidat
                        <span x-show="totalKandidat > kandidat.length" x-text="'(menampilkan ' + kandidat.length + ' teratas)'"></span>
                    </span>
                </div>
                <div class="flex flex-wrap items-center gap-2 text-[11px]">
                    <label class="inline-flex items-center gap-1.5 px-2 py-1 rounded-lg bg-amber-50 dark:bg-amber-500/10 border border-amber-200 dark:border-amber-500/30 cursor-pointer" title="Bila dicentang, uraian dan satuan item diganti mengikuti katalog yang dipilih. Default mati agar tulisan operator tidak hilang.">
                        <input type="checkbox" x-model="sesuaikanUraian" class="rounded border-amber-300 text-amber-600 focus:ring-amber-500">
                        <span class="font-semibold text-amber-800 dark:text-amber-300">Sesuaikan juga uraian &amp; satuan dengan katalog</span>
                    </label>
                </div>
                <div x-show="sesuaikanUraian" x-cloak class="text-[11px] px-2.5 py-1.5 rounded-lg bg-amber-50 text-amber-800 border border-amber-200 dark:bg-amber-500/10 dark:text-amber-300 dark:border-amber-500/20">
                    Uraian item akan diganti dengan nama katalog dan satuannya mengikuti satuan katalog. Keterangan khusus, volume, dan harga anggaran tidak diubah.
                </div>
                <div x-show="catatanRekening !== ''" x-cloak class="text-[11px] px-2.5 py-1.5 rounded-lg bg-amber-50 text-amber-800 border border-amber-200 dark:bg-amber-500/10 dark:text-amber-300 dark:border-amber-500/20" x-text="catatanRekening"></div>
            </div>

            <div class="p-4 max-h-[56vh] overflow-y-auto">
                <div x-show="memuat" class="text-xs text-slate-500 dark:text-slate-400">Mencari kandidat…</div>
                <template x-if="!memuat && kandidat.length === 0">
                    <div class="text-xs text-slate-500 dark:text-slate-400 space-y-2">
                        <div x-show="hanyaRekening">Tidak ada katalog {{ $data['tahun_referensi'] }} dengan rekening <span class="font-mono" x-text="rekeningItem"></span> yang cocok kata kunci ini.
                            <button type="button" @click="hanyaRekening = false; catatanRekening = ''; muatKandidat()" class="ml-1 font-semibold text-blue-600 hover:underline dark:text-blue-400">Cari di semua rekening</button>
                        </div>
                        <div x-show="!hanyaRekening">Tidak ada kandidat dengan kata kunci ini. Coba kata lain (misal bagian nama barang saja), atau pertahankan item ini dengan tombol "Tandai".</div>
                    </div>
                </template>
                <div class="divide-y divide-slate-100 dark:divide-slate-700/60">
                    <template x-for="k in kandidat" :key="k.id">
                        <div class="py-2.5 flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                <div class="text-sm font-semibold text-slate-800 dark:text-slate-100" x-text="k.nama"></div>
                                <div class="text-[11px] text-slate-500 dark:text-slate-400">
                                    <span x-text="k.kode"></span> · <span x-text="k.kode_rekening"></span>
                                    <span x-show="k.rekening_sama" class="ml-1 px-1.5 py-0.5 rounded text-[10px] font-bold bg-emerald-50 text-emerald-700 dark:bg-emerald-500/10 dark:text-emerald-400">rekening sama</span>
                                </div>
                                <div class="text-[11px] text-slate-400 dark:text-slate-500">
                                    Acuan <span x-text="rupiah(k.harga_acuan)"></span>
                                    <template x-if="k.batas_atas > 0"><span> · Batas atas <span x-text="rupiah(k.batas_atas)"></span></span></template>
                                </div>
                            </div>
                            <div class="shrink-0 flex flex-col gap-1">
                                <button type="button" @click="padankan(k.id, false)"
                                        class="px-3 py-1 rounded-lg text-[11px] font-semibold bg-blue-600 text-white hover:bg-blue-700">Padankan</button>
                                <button type="button" @click="padankan(k.id, true)"
                                        class="px-3 py-1 rounded-lg text-[11px] font-semibold bg-emerald-50 text-emerald-700 hover:bg-emerald-100 dark:bg-emerald-500/10 dark:text-emerald-400">Pakai acuan</button>
                            </div>
                        </div>
                    </template>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
function penyesuaianReferensi() {
    return {
        sibuk: false,
        pesan: '',
        gagal: false,
        pratinjau: null,
        modal: false,
        memuat: false,
        judul: '',
        itemId: null,
        kandidat: [],
        cari: '',
        hanyaRekening: true,
        sesuaikanUraian: false,
        rekeningItem: '',
        totalKandidat: 0,
        catatanRekening: '',
        tahunReferensi: {{ (int) $data['tahun_referensi'] }},

        csrf() {
            return document.querySelector('meta[name="csrf-token"]')?.content || '';
        },

        rupiah(n) {
            return 'Rp ' + (Number(n) || 0).toLocaleString('id-ID');
        },

        async kirim(url, metode, payload) {
            const res = await fetch(url, {
                method: metode,
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': this.csrf(),
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: payload ? JSON.stringify(payload) : null,
            });
            const data = await res.json().catch(() => ({}));
            if (!res.ok || data.ok === false) {
                throw new Error(data.message || 'Permintaan gagal (HTTP ' + res.status + ')');
            }
            return data;
        },

        async pratinjauMassal() {
            this.sibuk = true;
            this.gagal = false;
            this.pesan = '';
            try {
                const data = await this.kirim('{{ route('penyesuaian.pratinjau', ['tahun' => $data['tahun_anggaran']]) }}', 'GET');
                this.pratinjau = data.data;
                this.pesan = data.data.jumlah + ' item bisa dipadankan otomatis.';
            } catch (e) {
                this.gagal = true;
                this.pesan = e.message;
            } finally {
                this.sibuk = false;
            }
        },

        async terapkanMassal() {
            if (!confirm('Terapkan padanan otomatis? Backup database dibuat lebih dulu dan harga anggaran tidak diubah.')) {
                return;
            }
            this.sibuk = true;
            this.gagal = false;
            this.pesan = '';
            try {
                const data = await this.kirim('{{ route('penyesuaian.terapkan') }}', 'POST', { tahun: {{ $data['tahun_anggaran'] }} });
                this.pesan = data.message + (data.backup ? ' Backup: ' + data.backup : '');
                setTimeout(() => window.location.reload(), 1200);
            } catch (e) {
                this.gagal = true;
                this.pesan = e.message;
            } finally {
                this.sibuk = false;
            }
        },

        async bukaCari(id, judul) {
            this.itemId = id;
            this.judul = judul;
            this.cari = '';
            this.hanyaRekening = true;
            this.sesuaikanUraian = false;
            this.rekeningItem = '';
            this.totalKandidat = 0;
            this.catatanRekening = '';
            this.modal = true;
            this.kandidat = [];
            await this.muatKandidat();

            // Bila rekening item belum punya katalog tahun referensi, jangan
            // biarkan operator melihat daftar kosong: tampilkan semua rekening
            // dan beri tahu alasannya (tidak ada data yang diubah otomatis).
            if (this.hanyaRekening && this.totalKandidat === 0) {
                this.hanyaRekening = false;
                await this.muatKandidat();
                if (this.totalKandidat > 0) {
                    this.catatanRekening = 'Rekening ' + (this.rekeningItem || 'ini') + ' belum punya katalog '
                        + this.tahunReferensi + ' yang cocok dengan nama item ini — ditampilkan saran dari semua rekening.';
                }
            }
        },

        async muatKandidat() {
            if (!this.itemId) return;
            this.memuat = true;
            try {
                const url = '{{ url('/penyesuaian-referensi') }}/' + this.itemId + '/kandidat?q='
                    + encodeURIComponent(this.cari || '')
                    + '&hanya_rekening=' + (this.hanyaRekening ? 1 : 0);
                const data = await this.kirim(url, 'GET');
                this.kandidat = data.hasil || [];
                this.totalKandidat = data.total || 0;
                if (data.rekening) this.rekeningItem = data.rekening;
                if (data.tahun_referensi) this.tahunReferensi = data.tahun_referensi;
                if (this.hanyaRekening && this.totalKandidat > 0) this.catatanRekening = '';
            } catch (e) {
                this.kandidat = [];
                this.totalKandidat = 0;
            } finally {
                this.memuat = false;
            }
        },

        async padankan(kodeBarangId, sesuaikanHarga) {
            if (this.sesuaikanUraian
                && !confirm('Uraian & satuan item ini akan diganti mengikuti katalog yang dipilih. Keterangan khusus dan volume tetap. Lanjutkan?')) {
                return;
            }
            try {
                const data = await this.kirim('{{ url('/penyesuaian-referensi') }}/' + this.itemId + '/padankan', 'POST', {
                    kode_barang_id: kodeBarangId,
                    sesuaikan_harga: sesuaikanHarga ? 1 : 0,
                    sesuaikan_uraian: this.sesuaikanUraian ? 1 : 0,
                });
                this.modal = false;
                this.gagal = false;
                this.pesan = data.message;
                setTimeout(() => window.location.reload(), 800);
            } catch (e) {
                this.gagal = true;
                this.pesan = e.message;
            }
        },

        async tandai(id) {
            const catatan = prompt('Alasan item dipertahankan (opsional):', 'Dipertahankan sesuai kertas kerja');
            if (catatan === null) {
                return;
            }
            try {
                const data = await this.kirim('{{ url('/penyesuaian-referensi') }}/' + id + '/tandai', 'POST', { catatan });
                this.gagal = false;
                this.pesan = data.message;
                setTimeout(() => window.location.reload(), 700);
            } catch (e) {
                this.gagal = true;
                this.pesan = e.message;
            }
        },

        async lepas(id) {
            if (!confirm('Lepas tautan katalog item ini? Harga anggaran tidak berubah dan item tetap ada.')) {
                return;
            }
            try {
                const data = await this.kirim('{{ url('/penyesuaian-referensi') }}/' + id + '/lepas', 'POST', {});
                this.gagal = false;
                this.pesan = data.message;
                setTimeout(() => window.location.reload(), 700);
            } catch (e) {
                this.gagal = true;
                this.pesan = e.message;
            }
        },
    };
}
</script>
@endsection
