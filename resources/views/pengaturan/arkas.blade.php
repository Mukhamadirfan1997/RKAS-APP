@extends('layouts.app')

@section('content')
<div class="space-y-6" x-data="arkasSyncPage()">
    @if(session('success'))
        <div class="px-4 py-3 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm dark:bg-emerald-500/10 dark:border-emerald-500/30 dark:text-emerald-400">{{ session('success') }}</div>
    @endif
    @if($errors->any())
        <div class="px-4 py-3 rounded-xl bg-red-50 border border-red-200 text-red-800 text-sm dark:bg-red-500/10 dark:border-red-500/30 dark:text-red-400">
            @foreach($errors->all() as $err)<div>{{ $err }}</div>@endforeach
        </div>
    @endif

    <div class="flex items-center justify-between gap-4">
        <div>
            <h1 class="text-xl lg:text-2xl font-extrabold text-slate-800 dark:text-white tracking-tight">Sinkronisasi Master dari ARKAS</h1>
            <p class="text-sm text-slate-500 dark:text-slate-400 mt-1">Ambil referensi terbaru dari ARKAS yang terpasang di komputer ini. Hanya data master/referensi yang diperbarui; RKAS sekolah tidak diubah.</p>
        </div>
        <a href="{{ route('pengaturan.index') }}" class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl border border-slate-300 dark:border-slate-600 text-sm font-semibold text-slate-600 dark:text-slate-300 hover:bg-slate-50 dark:hover:bg-slate-700/50 transition-colors">← Kembali ke Pengaturan</a>
    </div>

    <div class="rounded-xl border p-4 text-sm" :class="bannerClass">
        <div class="font-bold" x-text="bannerTitle"></div>
        <div class="mt-1" x-text="bannerText"></div>
    </div>

    <!-- Sinkron otomatis saat aplikasi dibuka -->
    <div class="card overflow-hidden">
        <div class="px-6 py-4 border-b border-slate-200 dark:border-slate-700/60 flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="text-sm font-bold text-slate-700 dark:text-slate-200">Sinkron Otomatis Saat Aplikasi Dibuka</h2>
                <p class="text-[11px] text-slate-400 dark:text-slate-500">KARSA memeriksa referensi ARKAS setiap aplikasi dijalankan. Snapshot hanya dibuat ulang bila berkas ARKAS berubah.</p>
            </div>
            <label class="inline-flex items-center gap-2 cursor-pointer select-none">
                <input type="checkbox" class="sr-only peer" :checked="autoAktif" @change="ubahAuto($event.target.checked)">
                <span class="w-11 h-6 rounded-full bg-slate-300 dark:bg-slate-600 peer-checked:bg-emerald-500 transition-colors relative">
                    <span class="absolute top-0.5 left-0.5 w-5 h-5 rounded-full bg-white transition-transform" :class="autoAktif ? 'translate-x-5' : ''"></span>
                </span>
                <span class="text-sm font-semibold text-slate-700 dark:text-slate-200" x-text="autoAktif ? 'Aktif' : 'Mati'"></span>
            </label>
        </div>
        <div class="p-6 grid grid-cols-1 md:grid-cols-2 gap-4 text-sm">
            <div class="rounded-xl border p-3" :class="autoClass">
                <div class="font-bold" x-text="autoJudul"></div>
                <div class="mt-1 text-xs" x-text="status.auto?.pesan || '-'"></div>
                <template x-if="status.auto?.status === 'gagal'">
                    <div class="mt-2 text-xs space-y-1">
                        <div class="font-semibold">Data RKAS Anda tidak diubah.</div>
                        <div x-show="status.auto?.penyebab_ringkas">
                            Penyebab: <span x-text="status.auto.penyebab_ringkas"></span>
                        </div>
                        <ol class="ml-4 list-decimal space-y-0.5" x-show="(status.auto?.langkah_ringkas || []).length">
                            <template x-for="(langkah, i) in (status.auto?.langkah_ringkas || [])" :key="i">
                                <li x-text="langkah"></li>
                            </template>
                        </ol>
                        {{-- Detail teknis sudah disanitasi; pesan mentah tetap hanya di laravel.log. --}}
                        <details x-show="status.auto?.error_ringkas">
                            <summary class="cursor-pointer font-semibold">Detail teknis (untuk teknisi)</summary>
                            <code class="block mt-1 break-words font-mono" x-text="status.auto.error_ringkas"></code>
                        </details>
                    </div>
                </template>
            </div>
            <dl class="grid grid-cols-2 gap-3">
                <div class="rounded-xl bg-slate-50 dark:bg-slate-900/40 border border-slate-200 dark:border-slate-700/60 p-3">
                    <dt class="text-[11px] uppercase text-slate-500">Terakhir dijalankan</dt>
                    <dd class="font-semibold text-slate-800 dark:text-slate-100 text-xs" x-text="status.auto?.terakhir_jalankan || '-'"></dd>
                </div>
                <div class="rounded-xl bg-slate-50 dark:bg-slate-900/40 border border-slate-200 dark:border-slate-700/60 p-3">
                    <dt class="text-[11px] uppercase text-slate-500">Terakhir berhasil</dt>
                    <dd class="font-semibold text-slate-800 dark:text-slate-100 text-xs" x-text="status.auto?.terakhir_sukses || '-'"></dd>
                </div>
                <div class="rounded-xl bg-slate-50 dark:bg-slate-900/40 border border-slate-200 dark:border-slate-700/60 p-3">
                    <dt class="text-[11px] uppercase text-slate-500">Tahun referensi</dt>
                    <dd class="font-semibold text-slate-800 dark:text-slate-100 text-xs" x-text="status.auto?.tahun_referensi || status.auto?.tahun_terdeteksi || '-'"></dd>
                </div>
                <div class="rounded-xl bg-slate-50 dark:bg-slate-900/40 border border-slate-200 dark:border-slate-700/60 p-3">
                    <dt class="text-[11px] uppercase text-slate-500">Bersih referensi usang</dt>
                    <dd class="font-semibold text-slate-800 dark:text-slate-100 text-xs" x-text="ringkasAutoBersih"></dd>
                </div>
            </dl>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <div class="card overflow-hidden">
            <div class="px-6 py-4 border-b border-slate-200 dark:border-slate-700/60">
                <h2 class="text-sm font-bold text-slate-700 dark:text-slate-200">Status Snapshot ARKAS</h2>
                <p class="text-[11px] text-slate-400 dark:text-slate-500">KARSA membaca salinan sementara (snapshot) dari ARKAS. Berkas ARKAS asli tidak diubah.</p>
            </div>
            <div class="p-6 space-y-4">
                <dl class="grid grid-cols-2 gap-3 text-sm">
                    <div class="rounded-xl bg-slate-50 dark:bg-slate-900/40 border border-slate-200 dark:border-slate-700/60 p-3">
                        <dt class="text-[11px] uppercase text-slate-500">Snapshot</dt>
                        <dd class="font-semibold text-slate-800 dark:text-slate-100" x-text="status.snapshot_ada ? 'Tersedia' : 'Belum ada'"></dd>
                    </div>
                    <div class="rounded-xl bg-slate-50 dark:bg-slate-900/40 border border-slate-200 dark:border-slate-700/60 p-3">
                        <dt class="text-[11px] uppercase text-slate-500">Tahun Aktif KARSA</dt>
                        <dd class="font-semibold text-slate-800 dark:text-slate-100" x-text="status.tahun_aktif_karsa || '-' "></dd>
                    </div>
                    <div class="rounded-xl bg-slate-50 dark:bg-slate-900/40 border border-slate-200 dark:border-slate-700/60 p-3">
                        <dt class="text-[11px] uppercase text-slate-500">Tahun Referensi ARKAS</dt>
                        <dd class="font-semibold text-slate-800 dark:text-slate-100" x-text="status.tahun_referensi_terdeteksi || '-' "></dd>
                    </div>
                    <div class="rounded-xl bg-slate-50 dark:bg-slate-900/40 border border-slate-200 dark:border-slate-700/60 p-3">
                        <dt class="text-[11px] uppercase text-slate-500">Ukuran Snapshot</dt>
                        <dd class="font-semibold text-slate-800 dark:text-slate-100" x-text="formatBytes(status.snapshot_size)"></dd>
                    </div>
                </dl>

                <div class="flex flex-wrap gap-2">
                    <button type="button" @click="buatSnapshot()" :disabled="loadingSnapshot" class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold disabled:opacity-50">
                        <span x-text="loadingSnapshot ? 'Membuat snapshot...' : 'Buat/Perbarui Snapshot ARKAS'"></span>
                    </button>
                    <button type="button" @click="muatStatus()" :disabled="loadingStatus" class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl border border-slate-300 dark:border-slate-600 text-sm font-semibold text-slate-700 dark:text-slate-200 disabled:opacity-50">
                        <span x-text="loadingStatus ? 'Memuat...' : 'Muat Ulang Status'"></span>
                    </button>
                </div>

                <p class="text-xs text-slate-500 dark:text-slate-400">Snapshot dibuat dari ARKAS terpasang di komputer ini. Jika ARKAS baru di-update, buat snapshot ulang sebelum sinkron.</p>
            </div>
        </div>

        <div class="card overflow-hidden">
            <div class="px-6 py-4 border-b border-slate-200 dark:border-slate-700/60">
                <h2 class="text-sm font-bold text-slate-700 dark:text-slate-200">Pratinjau & Terapkan</h2>
                <p class="text-[11px] text-slate-400 dark:text-slate-500">Pilih tahun referensi ARKAS. Data yang sudah diinput sekolah tidak dihapus.</p>
            </div>
            <div class="p-6 space-y-4">
                <div>
                    <label class="label">Tahun Referensi ARKAS</label>
                    <select class="input" x-model.number="tahunDipilih" @change="pratinjau()">
                        <template x-for="t in status.tahun_tersedia || []" :key="t">
                            <option :value="t" x-text="t"></option>
                        </template>
                    </select>
                    <p class="text-[11px] text-slate-400 mt-1" x-show="!(status.tahun_tersedia||[]).length">Buat snapshot terlebih dahulu untuk melihat tahun referensi.</p>
                </div>

                <div class="rounded-xl border p-3 text-sm" :class="peringatanTahunClass" x-show="status.snapshot_ada">
                    <div class="font-semibold" x-text="peringatanTahunTitle"></div>
                    <div class="mt-1" x-text="peringatanTahunText"></div>
                </div>

                <div class="grid grid-cols-3 gap-3 text-sm">
                    <div class="rounded-xl bg-slate-50 dark:bg-slate-900/40 border border-slate-200 dark:border-slate-700/60 p-3"><div class="text-[11px] uppercase text-slate-500">Program</div><div class="font-bold" x-text="ringkasan.program ?? 0"></div></div>
                    <div class="rounded-xl bg-slate-50 dark:bg-slate-900/40 border border-slate-200 dark:border-slate-700/60 p-3"><div class="text-[11px] uppercase text-slate-500">Rekening</div><div class="font-bold" x-text="ringkasan.rekening ?? 0"></div></div>
                    <div class="rounded-xl bg-slate-50 dark:bg-slate-900/40 border border-slate-200 dark:border-slate-700/60 p-3"><div class="text-[11px] uppercase text-slate-500">Barang Sekolah</div><div class="font-bold" x-text="ringkasan.barang ?? 0"></div></div>
                </div>
                <p class="text-[11px] text-slate-500 dark:text-slate-400">Barang dihitung hanya yang kode rekeningnya ada di master sekolah ini (katalog ARKAS juga memuat kebutuhan OPD lain seperti kendaraan dan konstruksi, yang tidak ikut disinkronkan).</p>

                <label class="flex items-start gap-2 text-sm" x-show="butuhKonfirmasi">
                    <input type="checkbox" class="mt-1" x-model="konfirmasiTahun">
                    <span>Saya sudah memeriksa Tahun Anggaran aktif dan tetap ingin menerapkan referensi tahun <b x-text="tahunDipilih"></b>.</span>
                </label>

                <div class="flex flex-wrap gap-2">
                    <button type="button" @click="pratinjau()" :disabled="loadingPratinjau || !status.snapshot_ada" class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl border border-slate-300 dark:border-slate-600 text-sm font-semibold disabled:opacity-50">Pratinjau</button>
                    <button type="button" @click="sinkronkan()" :disabled="loadingSinkron || !status.snapshot_ada || (butuhKonfirmasi && !konfirmasiTahun)" class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-sm font-semibold disabled:opacity-50">
                        <span x-text="loadingSinkron ? 'Menerapkan...' : 'Sinkronkan Master dari ARKAS'"></span>
                    </button>
                </div>

                <div x-show="pesan" x-cloak class="rounded-xl border p-3 text-sm" :class="pesanClass" x-text="pesan"></div>
                <template x-if="hasil">
                    <div class="rounded-xl bg-slate-50 dark:bg-slate-900/40 border border-slate-200 dark:border-slate-700/60 p-3 text-xs space-y-1">
                        <div><b>Program:</b> <span x-text="hasil.program?.baru"></span> baru, <span x-text="hasil.program?.diperbarui"></span> diperbarui, <span x-text="hasil.program?.tidak_berubah"></span> sama.</div>
                        <div><b>Rekening:</b> <span x-text="hasil.rekening?.baru"></span> baru, <span x-text="hasil.rekening?.diperbarui"></span> diperbarui, <span x-text="hasil.rekening?.tidak_berubah"></span> sama.</div>
                        <div><b>Barang Sekolah (rekening ada di master):</b> <span x-text="hasil.barang?.baru"></span> baru, <span x-text="hasil.barang?.diperbarui"></span> diperbarui, <span x-text="hasil.barang?.tidak_berubah"></span> sama.</div>
                        <div><b>Barang di luar rekening sekolah:</b> <span x-text="hasil.barang?.dilewati_rekening"></span> baris dilewati.</div>
                        <div><b>Barang non-ARKAS (custom sekolah / referensi Dinas):</b> <span x-text="hasil.barang?.dilewati_tanpa_id"></span> baris tidak disentuh.</div>
                        <template x-if="bersih">
                            <div class="pt-1 border-t border-slate-200 dark:border-slate-700/60 space-y-1">
                                <div><b>Bersih referensi usang:</b> <span x-text="(Number(bersih.program||0)+Number(bersih.rekening||0)+Number(bersih.barang||0))"></span> dihapus · <span x-text="Number(bersih.dilewati_dipakai||0)"></span> masih dipakai item RKAS (tidak dihapus).</div>
                                <div x-show="bersih.dilewati_sumber" class="text-amber-700 dark:text-amber-300">Pembersihan dilewati karena isi snapshot tidak wajar — tidak ada data yang dihapus.</div>
                                <div><b>Cadangan sebelum pembersihan:</b> <span x-text="backup || 'tidak dibuat'"></span></div>
                            </div>
                        </template>
                    </div>
                </template>
            </div>
        </div>
    </div>

    <div class="card p-5 text-xs text-slate-600 dark:text-slate-300 space-y-2">
        <div class="font-bold text-slate-700 dark:text-slate-100">Aman untuk data sekolah</div>
        <ul class="list-disc pl-4 space-y-1">
            <li>Hanya menambah/memperbarui master referensi. Kegiatan/rekening/barang yang masih dipakai item RKAS tidak pernah dihapus.</li>
            <li>Referensi yang sudah tidak ada di ARKAS dan tidak dipakai item RKAS dibersihkan otomatis (dicatat di Audit Log).</li>
            <li>Sebelum pembersihan, KARSA membuat cadangan database `.zip` lebih dulu sehingga hasilnya bisa dibatalkan.</li>
            <li>Tidak mengubah `rkas_item` dan alokasi bulan yang sudah diinput operator.</li>
            <li>Barang custom sekolah (tanpa ID ARKAS) tidak dihapus dan tidak ditimpa.</li>
            <li>Katalog tahun lama tetap disimpan karena menjadi dasar penilaian SSH/KONTROL RKAS tahun tersebut.</li>
            <li>Hanya barang yang kode rekeningnya sudah ada di master sekolah yang disinkronkan, sehingga katalog tidak dipenuhi kebutuhan OPD lain.</li>
            <li>Bila tahun referensi ARKAS lebih baru dari Tahun Anggaran aktif, data tidak diterapkan otomatis — operator diberi peringatan lebih dulu.</li>
        </ul>
    </div>
</div>

<script>
function arkasSyncPage() {
    return {
        status: @json($status),
        tahunDipilih: {{ (int) (($status['tahun_referensi_terdeteksi'] ?? $status['tahun_aktif_karsa'] ?? date('Y'))) }},
        ringkasan: @json($status['ringkasan_sumber'] ?? []),
        loadingStatus: false,
        loadingSnapshot: false,
        loadingPratinjau: false,
        loadingSinkron: false,
        konfirmasiTahun: false,
        pesan: '',
        pesanClass: 'bg-slate-50 border-slate-200 text-slate-700',
        hasil: null,
        bersih: null,
        backup: null,
        get autoAktif() {
            return this.status.auto ? !!this.status.auto.aktif : true;
        },
        get autoClass() {
            const kode = this.status.auto?.status;
            if (kode === 'perlu_perhatian') return 'bg-amber-50 border-amber-200 text-amber-800 dark:bg-amber-500/10 dark:border-amber-500/30 dark:text-amber-300';
            if (kode === 'gagal') return 'bg-red-50 border-red-200 text-red-800 dark:bg-red-500/10 dark:border-red-500/30 dark:text-red-300';
            if (kode === 'sukses') return 'bg-emerald-50 border-emerald-200 text-emerald-800 dark:bg-emerald-500/10 dark:border-emerald-500/30 dark:text-emerald-300';
            return 'bg-slate-50 border-slate-200 text-slate-700 dark:bg-slate-900/40 dark:border-slate-700/60 dark:text-slate-300';
        },
        get autoJudul() {
            const kode = this.status.auto?.status;
            if (kode === 'sukses') return 'Referensi ARKAS sudah diterapkan otomatis';
            if (kode === 'perlu_perhatian') return 'Perlu perhatian: tahun referensi berbeda';
            if (kode === 'gagal') return 'Sinkron otomatis gagal';
            if (kode === 'dilewati') return 'Sinkron otomatis dilewati';
            return 'Sinkron otomatis belum pernah berjalan';
        },
        get ringkasAutoBersih() {
            const b = this.status.auto?.bersih;
            if (!b) return '-';
            const hapus = Number(b.program || 0) + Number(b.rekening || 0) + Number(b.barang || 0);
            return hapus + ' dihapus · ' + Number(b.dilewati_dipakai || 0) + ' masih dipakai';
        },
        async ubahAuto(aktif) {
            try {
                const r = await fetch('{{ route('pengaturan.arkas.auto') }}', {
                    method: 'POST',
                    headers: { 'Accept':'application/json', 'Content-Type':'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '' },
                    body: JSON.stringify({ aktif: aktif ? 1 : 0 })
                });
                const j = await r.json();
                if (!r.ok || !j.ok) throw new Error(j.message || 'Gagal mengubah pengaturan.');
                this.status.auto = j.auto;
                if (window.karsaToast) window.karsaToast(j.message, 'success', 8000);
            } catch (e) {
                if (window.karsaToast) window.karsaToast(e.message || 'Gagal mengubah pengaturan.', 'error', 10000);
                await this.muatStatus();
            }
        },
        get butuhKonfirmasi() {
            return !!this.status.tahun_aktif_karsa && Number(this.tahunDipilih) !== Number(this.status.tahun_aktif_karsa);
        },
        get bannerClass() {
            if (!this.status.snapshot_ada) return 'bg-amber-50 border-amber-200 text-amber-800 dark:bg-amber-500/10 dark:border-amber-500/30 dark:text-amber-300';
            if (this.status.tahun_referensi_terdeteksi && this.status.tahun_aktif_karsa && Number(this.status.tahun_referensi_terdeteksi) > Number(this.status.tahun_aktif_karsa)) return 'bg-amber-50 border-amber-200 text-amber-800 dark:bg-amber-500/10 dark:border-amber-500/30 dark:text-amber-300';
            return 'bg-blue-50 border-blue-200 text-blue-800 dark:bg-blue-500/10 dark:border-blue-500/30 dark:text-blue-300';
        },
        get bannerTitle() {
            if (!this.status.snapshot_ada) return 'Snapshot ARKAS belum ada';
            if (this.status.tahun_referensi_terdeteksi && this.status.tahun_aktif_karsa && Number(this.status.tahun_referensi_terdeteksi) > Number(this.status.tahun_aktif_karsa)) return 'Referensi ARKAS lebih baru terdeteksi';
            return 'Siap memeriksa referensi ARKAS';
        },
        get bannerText() {
            if (!this.status.snapshot_ada) return 'Buat snapshot dari ARKAS di komputer ini. Setelah snapshot ada, Anda bisa memilih tahun referensi dan menerapkannya.';
            if (this.status.tahun_referensi_terdeteksi && this.status.tahun_aktif_karsa && Number(this.status.tahun_referensi_terdeteksi) > Number(this.status.tahun_aktif_karsa)) {
                return `ARKAS memiliki referensi tahun ${this.status.tahun_referensi_terdeteksi}, sedangkan Tahun Anggaran aktif KARSA masih ${this.status.tahun_aktif_karsa}. Periksa/aktifkan Tahun Anggaran yang sesuai sebelum menerapkan.`;
            }
            return 'Pilih tahun referensi, lalu klik Pratinjau atau Sinkronkan. RKAS yang sudah diinput tidak akan dihapus.';
        },
        get peringatanTahunClass() {
            if (this.butuhKonfirmasi) return 'bg-amber-50 border-amber-200 text-amber-800 dark:bg-amber-500/10 dark:border-amber-500/30 dark:text-amber-300';
            return 'bg-emerald-50 border-emerald-200 text-emerald-800 dark:bg-emerald-500/10 dark:border-emerald-500/30 dark:text-emerald-300';
        },
        get peringatanTahunTitle() {
            return this.butuhKonfirmasi ? 'Perlu konfirmasi tahun' : 'Tahun referensi sesuai';
        },
        get peringatanTahunText() {
            if (this.butuhKonfirmasi) return `Tahun referensi ARKAS (${this.tahunDipilih}) berbeda dengan Tahun Anggaran aktif KARSA (${this.status.tahun_aktif_karsa}). Data RKAS tidak diubah otomatis, tetapi Anda perlu memastikan konteks tahun sebelum menerapkan.`;
            return 'Tahun referensi ARKAS sama dengan Tahun Anggaran aktif KARSA.';
        },
        formatBytes(bytes) {
            const b = Number(bytes || 0);
            if (!b) return '-';
            if (b < 1048576) return (b/1024).toFixed(1) + ' KB';
            return (b/1048576).toFixed(1) + ' MB';
        },
        async muatStatus() {
            this.loadingStatus = true;
            try {
                const r = await fetch('{{ route('pengaturan.arkas.status') }}', { headers: { 'Accept': 'application/json' }});
                this.status = await r.json();
                if (!this.tahunDipilih && (this.status.tahun_referensi_terdeteksi || this.status.tahun_aktif_karsa)) {
                    this.tahunDipilih = this.status.tahun_referensi_terdeteksi || this.status.tahun_aktif_karsa;
                }
                if (this.status.ringkasan_sumber) this.ringkasan = this.status.ringkasan_sumber;
            } finally { this.loadingStatus = false; }
        },
        async buatSnapshot() {
            const inv = window.__TAURI_INTERNALS__ && window.__TAURI_INTERNALS__.invoke;
            if (typeof inv !== 'function') {
                this.pesan = 'Pembuatan snapshot ARKAS hanya tersedia dari aplikasi desktop KARSA. Mode browser/dev server tidak dapat membaca ARKAS terpasang.';
                this.pesanClass = 'bg-amber-50 border-amber-200 text-amber-800';
                return;
            }
            this.loadingSnapshot = true;
            this.pesan = '';
            try {
                await inv('siapkan_snapshot_arkas');
                await this.muatStatus();
                this.pesan = 'Snapshot ARKAS berhasil dibuat. Silakan pratinjau atau sinkronkan.';
                this.pesanClass = 'bg-emerald-50 border-emerald-200 text-emerald-800';
                if (window.karsaToast) window.karsaToast(this.pesan, 'success', 8000);
            } catch (e) {
                this.pesan = String(e?.message || e || 'Gagal membuat snapshot ARKAS.');
                this.pesanClass = 'bg-red-50 border-red-200 text-red-800';
                if (window.karsaToast) window.karsaToast(this.pesan, 'error', 10000);
            } finally { this.loadingSnapshot = false; }
        },
        async pratinjau() {
            if (!this.status.snapshot_ada) return;
            this.loadingPratinjau = true;
            this.pesan = '';
            try {
                const r = await fetch('{{ route('pengaturan.arkas.pratinjau') }}', {
                    method: 'POST',
                    headers: { 'Accept':'application/json', 'Content-Type':'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '' },
                    body: JSON.stringify({ tahun: this.tahunDipilih, sumber_dana_id: 1 })
                });
                const j = await r.json();
                if (!r.ok || !j.ok) throw new Error(j.message || 'Pratinjau gagal.');
                this.ringkasan = j.data.ringkasan_sumber || {};
                this.status.tahun_referensi_terdeteksi = j.data.tahun_referensi_terdeteksi;
                this.status.tahun_aktif_karsa = j.data.tahun_aktif_karsa;
                this.pesan = 'Pratinjau berhasil dimuat. Periksa tahun dan ringkasan sebelum menerapkan.';
                this.pesanClass = 'bg-blue-50 border-blue-200 text-blue-800';
            } catch (e) {
                this.pesan = e.message || 'Gagal memuat pratinjau.';
                this.pesanClass = 'bg-red-50 border-red-200 text-red-800';
            } finally { this.loadingPratinjau = false; }
        },
        async sinkronkan() {
            if (this.butuhKonfirmasi && !this.konfirmasiTahun) return;
            this.loadingSinkron = true;
            this.pesan = '';
            this.hasil = null;
            this.bersih = null;
            this.backup = null;
            try {
                const r = await fetch('{{ route('pengaturan.arkas.sinkron') }}', {
                    method: 'POST',
                    headers: { 'Accept':'application/json', 'Content-Type':'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '' },
                    body: JSON.stringify({ tahun: this.tahunDipilih, sumber_dana_id: 1, konfirmasi_tahun: this.konfirmasiTahun ? 1 : 0 })
                });
                const j = await r.json();
                if (!r.ok || !j.ok) throw new Error(j.message || 'Sinkronisasi gagal.');
                this.hasil = j.hasil;
                this.bersih = j.bersih || null;
                this.backup = j.backup || null;
                this.pesan = j.message;
                this.pesanClass = 'bg-emerald-50 border-emerald-200 text-emerald-800';
                if (window.karsaToast) window.karsaToast(this.pesan, 'success', 10000);
                await this.muatStatus();
            } catch (e) {
                this.pesan = e.message || 'Sinkronisasi gagal.';
                this.pesanClass = 'bg-red-50 border-red-200 text-red-800';
                if (window.karsaToast) window.karsaToast(this.pesan, 'error', 12000);
            } finally { this.loadingSinkron = false; }
        },
    };
}
</script>
@endsection
