<table>
    <thead>
        <tr>
            <th colspan="11" style="text-align:center; font-size:14px; font-weight:bold;">
                LAPORAN KESESUAIAN REFERENSI KATALOG
            </th>
        </tr>
        <tr>
            <th colspan="11" style="text-align:center; font-size:11px;">
                {{ $sekolah->nama_sekolah ?? 'Sekolah' }} &mdash; Tahun Anggaran {{ $tahunAnggaran->tahun }}
                &middot; Referensi katalog {{ $data['tahun_referensi'] }} &middot; Status RKAS: {{ $tahunAnggaran->status_pengesahan ?? 'Draft' }}
            </th>
        </tr>
        <tr>
            <th colspan="11" style="text-align:center; font-size:10px;">
                Total item: {{ $data['total_item'] }}
                &middot; Cocok: {{ $data['ringkasan']['cocok'] }}
                &middot; Katalog tahun lain: {{ $data['ringkasan']['katalog_tahun_lain'] }}
                &middot; Tanpa katalog: {{ $data['ringkasan']['tanpa_katalog'] }}
                &middot; Di atas batas atas SSH: {{ $data['ringkasan']['di_atas_ssh'] }}
                &middot; Ditandai tinjau: {{ $data['ringkasan']['ditandai_tinjau'] }}
            </th>
        </tr>
        <tr>
            <th style="background:#e2e8f0; font-weight:bold;">No</th>
            <th style="background:#e2e8f0; font-weight:bold;">Uraian</th>
            <th style="background:#e2e8f0; font-weight:bold;">Keterangan Khusus</th>
            <th style="background:#e2e8f0; font-weight:bold;">Kode Rekening</th>
            <th style="background:#e2e8f0; font-weight:bold;">Volume</th>
            <th style="background:#e2e8f0; font-weight:bold;">Satuan</th>
            <th style="background:#e2e8f0; font-weight:bold;">Harga Anggaran</th>
            <th style="background:#e2e8f0; font-weight:bold;">Acuan Referensi</th>
            <th style="background:#e2e8f0; font-weight:bold;">Batas Atas SSH</th>
            <th style="background:#e2e8f0; font-weight:bold;">Status Referensi</th>
            <th style="background:#e2e8f0; font-weight:bold;">Catatan</th>
        </tr>
    </thead>
    <tbody>
        @foreach($data['baris'] as $i => $row)
            <tr>
                <td style="text-align:center;">{{ $i + 1 }}</td>
                <td>{{ $row['uraian'] }}</td>
                <td>{{ $row['keterangan_kustom'] }}</td>
                <td>{{ $row['rekening'] }}</td>
                <td style="text-align:right;">{{ rtrim(rtrim(number_format($row['volume'], 2, ',', '.'), '0'), ',') }}</td>
                <td>{{ $row['satuan'] }}</td>
                <td style="text-align:right;">{{ number_format($row['harga_satuan'], 0, ',', '.') }}</td>
                <td style="text-align:right;">{{ number_format($row['harga_acuan'], 0, ',', '.') }}</td>
                <td style="text-align:right;">{{ $row['batas_atas'] > 0 ? number_format($row['batas_atas'], 0, ',', '.') : '-' }}</td>
                <td>
                    @switch($row['status'])
                        @case('cocok') Cocok @break
                        @case('katalog_tahun_lain') Katalog tahun lain @break
                        @case('tanpa_katalog') Tanpa katalog @break
                        @default Entri manual
                    @endswitch
                    @if($row['di_atas_ssh']) (di atas batas atas SSH) @endif
                </td>
                <td>{{ $row['catatan_referensi'] }}</td>
            </tr>
        @endforeach
    </tbody>
</table>
