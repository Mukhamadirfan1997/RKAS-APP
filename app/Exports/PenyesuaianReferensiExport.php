<?php

namespace App\Exports;

use Illuminate\Contracts\View\View;
use Maatwebsite\Excel\Concerns\FromView;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;

/**
 * Laporan Kesesuaian Referensi (Lapis 3, 2026-12-03).
 *
 * Cetakan audit: item anggaran vs katalog referensi tahun anggaran yang dipilih.
 * Hanya membaca data — tidak pernah mengubah apa pun.
 */
class PenyesuaianReferensiExport implements FromView, WithEvents
{
    public function __construct(
        protected $sekolah,
        protected $tahunAnggaran,
        protected array $data
    ) {}

    public function view(): View
    {
        return view('penyesuaian.excel', [
            'sekolah' => $this->sekolah,
            'tahunAnggaran' => $this->tahunAnggaran,
            'data' => $this->data,
        ]);
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $sheet = $event->sheet->getDelegate();
                $highestRow = $sheet->getHighestRow();
                $highestColumn = $sheet->getHighestColumn();

                $sheet->getPageSetup()->setOrientation(PageSetup::ORIENTATION_LANDSCAPE);
                $sheet->getPageSetup()->setFitToWidth(1);
                $sheet->getPageSetup()->setFitToHeight(0);
                $sheet->getPageSetup()->setFitToPage(true);
                $sheet->getPageSetup()->setPrintArea("A1:{$highestColumn}{$highestRow}");

                foreach (['A' => 6, 'B' => 42, 'C' => 22, 'D' => 16, 'E' => 9, 'F' => 10, 'G' => 14, 'H' => 14, 'I' => 14, 'J' => 18, 'K' => 30] as $col => $w) {
                    $sheet->getColumnDimension($col)->setWidth($w);
                }

                // Bekukan baris header (dicari dari sel "No" + "Uraian").
                for ($r = 1; $r <= min(10, $highestRow); $r++) {
                    $a = trim((string) ($sheet->getCell("A{$r}")->getValue() ?? ''));
                    $b = trim((string) ($sheet->getCell("B{$r}")->getValue() ?? ''));
                    if ($a === 'No' && str_starts_with($b, 'Uraian')) {
                        $sheet->freezePane('A'.($r + 1));

                        break;
                    }
                }
            },
        ];
    }
}
