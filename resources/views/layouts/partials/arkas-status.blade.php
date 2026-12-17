@inject('arkasAutoService', 'App\Services\ArkasAutoSyncService')
@php($arkasAuto = $arkasAutoService->status())
@if($arkasAuto['status'] === 'perlu_perhatian')
    <div class="px-4 py-3 rounded-xl bg-amber-50 border border-amber-200 text-amber-800 text-sm dark:bg-amber-500/10 dark:border-amber-500/30 dark:text-amber-300">
        <div class="font-semibold">Referensi ARKAS lebih baru terdeteksi</div>
        <div class="mt-1">{{ $arkasAuto['pesan'] }}</div>
        <a href="{{ route('pengaturan.arkas') }}" class="inline-block mt-2 font-semibold underline">Buka Sinkron ARKAS →</a>
    </div>
@elseif($arkasAuto['status'] === 'gagal')
    <div class="px-4 py-3 rounded-xl bg-red-50 border border-red-200 text-red-800 text-sm dark:bg-red-500/10 dark:border-red-500/30 dark:text-red-300">
        <div class="font-semibold">Sinkron otomatis ARKAS gagal</div>
        <div class="mt-1 font-semibold">Data RKAS Anda tidak diubah.</div>
        <div class="mt-1">{{ $arkasAuto['pesan'] }}</div>
        @if(!empty($arkasAuto['penyebab_ringkas']))
            <div class="mt-2">Penyebab: {{ $arkasAuto['penyebab_ringkas'] }}</div>
        @endif
        @if(!empty($arkasAuto['langkah_ringkas']))
            <ol class="mt-2 ml-4 list-decimal space-y-0.5">
                @foreach($arkasAuto['langkah_ringkas'] as $langkah)
                    <li>{{ $langkah }}</li>
                @endforeach
            </ol>
        @endif
        {{-- Detail teknis sudah disanitasi; pesan mentah tetap hanya di laravel.log. --}}
        @if(!empty($arkasAuto['error_ringkas']))
            <details class="mt-2 text-xs opacity-90">
                <summary class="cursor-pointer font-semibold">Detail teknis (untuk teknisi)</summary>
                <code class="block mt-1 break-words font-mono">{{ $arkasAuto['error_ringkas'] }}</code>
            </details>
        @endif
        <a href="{{ route('pengaturan.arkas') }}" class="inline-block mt-2 font-semibold underline">Buka Sinkron ARKAS →</a>
    </div>
@elseif($arkasAuto['status'] === 'sukses')
    <div class="card px-4 py-2.5 flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-slate-600 dark:text-slate-300">
        <span class="inline-flex items-center gap-1.5">
            <span class="w-2 h-2 rounded-full bg-emerald-500"></span>
            <b>Referensi ARKAS {{ $arkasAuto['tahun_referensi'] ?? '-' }}</b>
        </span>
        <span class="text-slate-500 dark:text-slate-400">Sinkron otomatis {{ $arkasAuto['terakhir_sukses'] ?? '-' }}</span>
        @if(!empty($arkasAuto['bersih']))
            @php($jumlahBersih = (int) ($arkasAuto['bersih']['program'] ?? 0) + (int) ($arkasAuto['bersih']['rekening'] ?? 0) + (int) ($arkasAuto['bersih']['barang'] ?? 0))
            @if($jumlahBersih > 0)
                <span class="text-slate-500 dark:text-slate-400">Referensi usang dibersihkan: {{ $jumlahBersih }} baris</span>
            @endif
        @endif
        <a href="{{ route('pengaturan.arkas') }}" class="ml-auto font-semibold text-blue-600 dark:text-blue-400 hover:underline">Detail →</a>
    </div>
@endif
