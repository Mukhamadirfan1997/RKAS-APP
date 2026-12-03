<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Laporan Kesesuaian Referensi {{ $tahunAnggaran->tahun }}</title>
    <style>
        @page { margin: 18px 16px 24px 16px; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 8.5px; color: #1e293b; }
        h1 { font-size: 13px; margin: 0; text-align: center; letter-spacing: .5px; }
        .sub { text-align: center; font-size: 9px; margin: 2px 0 0; color: #334155; }
        .meta { text-align: center; font-size: 7.5px; color: #475569; margin: 3px 0 8px; }
        table { width: 100%; border-collapse: collapse; table-layout: fixed; }
        th, td { border: 1px solid #cbd5e1; padding: 2.5px 3px; vertical-align: top; }
        th { background: #e2e8f0; font-size: 7.5px; text-transform: uppercase; letter-spacing: .3px; }
        td.num { text-align: right; white-space: nowrap; }
        td.center { text-align: center; }
        .badge { font-weight: bold; }
        .ok { color: #047857; }
        .warn { color: #b45309; }
        .bad { color: #b91c1c; }
        .muted { color: #64748b; }
        .ttd { margin-top: 14px; width: 100%; font-size: 8.5px; }
        .ttd td { border: 0; text-align: center; padding-top: 6px; }
        .ttd .nama { margin-top: 38px; font-weight: bold; text-decoration: underline; }
    </style>
</head>
<body>
    <h1>LAPORAN KESESUAIAN REFERENSI KATALOG</h1>
    <p class="sub">{{ $sekolah->nama_sekolah ?? 'Sekolah' }} &mdash; Tahun Anggaran {{ $tahunAnggaran->tahun }}</p>
    <p class="meta">
        Referensi katalog tahun {{ $data['tahun_referensi'] }} &middot; Status RKAS: {{ $tahunAnggaran->status_pengesahan ?? 'Draft' }}
        &middot; Total item {{ $data['total_item'] }}
        &middot; Cocok {{ $data['ringkasan']['cocok'] }}
        &middot; Katalog tahun lain {{ $data['ringkasan']['katalog_tahun_lain'] }}
        &middot; Tanpa katalog {{ $data['ringkasan']['tanpa_katalog'] }}
        &middot; Di atas batas atas SSH {{ $data['ringkasan']['di_atas_ssh'] }}
        &middot; Ditandai tinjau {{ $data['ringkasan']['ditandai_tinjau'] }}
    </p>

    <table>
        <colgroup>
            <col style="width:3.5%">
            <col style="width:27%">
            <col style="width:13%">
            <col style="width:11%">
            <col style="width:6%">
            <col style="width:6%">
            <col style="width:9%">
            <col style="width:9%">
            <col style="width:9%">
            <col style="width:12%">
        </colgroup>
        <thead>
            <tr>
                <th>No</th>
                <th>Uraian</th>
                <th>Rekening</th>
                <th>Katalog</th>
                <th>Vol</th>
                <th>Sat</th>
                <th>Harga</th>
                <th>Acuan {{ $data['tahun_referensi'] }}</th>
                <th>Batas Atas</th>
                <th>Status</th>
            </tr>
        </thead>
        <tbody>
            @foreach($data['baris'] as $i => $row)
                <tr>
                    <td class="center">{{ $i + 1 }}</td>
                    <td>
                        {{ $row['uraian'] }}
                        @if($row['keterangan_kustom'])<br><span class="muted">{{ $row['keterangan_kustom'] }}</span>@endif
                    </td>
                    <td>{{ $row['rekening'] }}</td>
                    <td>
                        {{ $row['kode_barang_nama'] ?: '-' }}
                        @if($row['kode_barang_tahun'])<br><span class="muted">({{ $row['kode_barang_tahun'] }})</span>@endif
                    </td>
                    <td class="num">{{ rtrim(rtrim(number_format($row['volume'], 2, ',', '.'), '0'), ',') }}</td>
                    <td>{{ $row['satuan'] }}</td>
                    <td class="num">{{ number_format($row['harga_satuan'], 0, ',', '.') }}</td>
                    <td class="num">{{ $row['harga_acuan'] > 0 ? number_format($row['harga_acuan'], 0, ',', '.') : '-' }}</td>
                    <td class="num">{{ $row['batas_atas'] > 0 ? number_format($row['batas_atas'], 0, ',', '.') : '-' }}</td>
                    <td>
                        @switch($row['status'])
                            @case('cocok') <span class="badge ok">Cocok</span> @break
                            @case('katalog_tahun_lain') <span class="badge warn">Katalog tahun lain</span> @break
                            @case('tanpa_katalog') <span class="badge muted">Tanpa katalog</span> @break
                            @default <span class="badge">Entri manual</span>
                        @endswitch
                        @if($row['di_atas_ssh'])<br><span class="badge bad">Di atas batas atas</span>@endif
                        @if($row['perlu_tinjau'])<br><span class="muted">sudah ditinjau</span>@endif
                    </td>
                </tr>
            @endforeach
            @if(empty($data['baris']))
                <tr><td colspan="10" class="center muted">Tidak ada data pada filter ini.</td></tr>
            @endif
        </tbody>
    </table>

    <table class="ttd">
        <tr>
            <td style="width:50%">
                Mengetahui,<br>Bendahara Sekolah
                <div class="nama">{{ $sekolah->nama_bendahara ?? '..........................' }}</div>
            </td>
            <td style="width:50%">
                {{ $sekolah->kabupaten_kota ?? '' }}, {{ now()->translatedFormat('d F Y') }}<br>Kepala Sekolah
                <div class="nama">{{ $sekolah->nama_kepala_sekolah ?? '..........................' }}</div>
            </td>
        </tr>
    </table>
</body>
</html>
