<?php

namespace App\Http\Controllers;

use App\Exports\PenyesuaianReferensiExport;
use App\Models\AuditLog;
use App\Models\PengaturanSekolah;
use App\Models\RkasItem;
use App\Models\TahunAnggaran;
use App\Services\BackupService;
use App\Services\PenyesuaianReferensiService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Penyesuaian Referensi Katalog (Lapis 2, 2026-12-03).
 *
 * Alat audit & pemadanan item anggaran terhadap katalog tahun referensi TA
 * yang dipilih. Tidak pernah menghapus item dan tidak mengubah harga anggaran
 * kecuali operator menekan "Pakai acuan" pada baris yang melampaui SSH.
 */
class PenyesuaianReferensiController extends Controller
{
    private function tahun(Request $request): TahunAnggaran
    {
        $tahun = (int) ($request->query('tahun') ?? $request->input('tahun') ?? 0);

        if ($tahun > 0) {
            $ta = TahunAnggaran::where('tahun', $tahun)->first();
            if ($ta) {
                return $ta;
            }
        }

        return TahunAnggaran::where('is_active', true)->first()
            ?? TahunAnggaran::orderByDesc('tahun')->firstOrFail();
    }

    /**
     * RKAS yang sudah disahkan tidak boleh diubah.
     */
    private function assertEditable(Request $request, TahunAnggaran $ta): ?JsonResponse
    {
        if ($ta->status_pengesahan === 'Disahkan') {
            return response()->json([
                'ok' => false,
                'message' => 'RKAS TA ini sudah disahkan. Buka kembali dari halaman Pengaturan bila perlu revisi referensi.',
            ], 403);
        }

        return null;
    }

    public function index(Request $request)
    {
        $ta = $this->tahun($request);
        $service = new PenyesuaianReferensiService($ta);

        $status = $request->query('status');
        $cari = $request->query('q');

        $data = $service->evaluasi(is_string($status) ? $status : null, is_string($cari) ? $cari : null);
        $maskal = $service->pratinjauPadananMassal();
        $daftarTahun = TahunAnggaran::orderByDesc('tahun')->get();

        $statusValid = [null, 'perlu_tindakan', 'di_atas_ssh', 'ditandai'];

        return view('penyesuaian.index', [
            'tahunAnggaran' => $ta,
            'daftarTahun' => $daftarTahun,
            'data' => $data,
            'maskal' => $maskal,
            'status' => in_array($status, $statusValid, true) ? $status : null,
            'cari' => $cari,
        ]);
    }

    public function kandidat(Request $request, int $id)
    {
        $item = RkasItem::with(['barang', 'kodeRekening'])->findOrFail($id);
        $ta = $item->tahunAnggaran ?? $this->tahun($request);
        $service = new PenyesuaianReferensiService($ta);

        $cari = trim((string) $request->query('q', ''));
        $hanyaRekening = $request->boolean('hanya_rekening');

        return response()->json([
            'ok' => true,
            'tahun_referensi' => $service->tahunReferensi(),
            'rekening' => trim((string) ($item->kodeRekening->kode ?? '')),
            'total' => $service->jumlahKandidat($item, $cari !== '' ? $cari : null, $hanyaRekening),
            'hasil' => $service->kandidat($item, 20, $cari !== '' ? $cari : null, $hanyaRekening),
        ]);
    }

    public function padankan(Request $request, int $id)
    {
        $item = RkasItem::with(['barang', 'kodeRekening', 'tahunAnggaran'])->findOrFail($id);
        $ta = $item->tahunAnggaran ?? $this->tahun($request);
        if ($gagal = $this->assertEditable($request, $ta)) {
            return $gagal;
        }

        $validated = $request->validate([
            'kode_barang_id' => 'required|integer|exists:kode_barang,id',
            'sesuaikan_harga' => 'nullable|boolean',
            'sesuaikan_uraian' => 'nullable|boolean',
        ]);

        $service = new PenyesuaianReferensiService($ta);
        $hasil = $service->padankan(
            $item,
            (int) $validated['kode_barang_id'],
            (bool) ($validated['sesuaikan_harga'] ?? false),
            (bool) ($validated['sesuaikan_uraian'] ?? false),
        );

        AuditLog::create([
            'user_id' => auth()->id(),
            'action' => 'rkas.penyesuaian-referensi',
            'auditable_type' => RkasItem::class,
            'auditable_id' => $item->id,
            'description' => 'Padankan item dengan katalog '.$hasil['sesudah']['kode_barang_tahun'].': '.mb_substr((string) $item->uraian, 0, 80),
            'old_values' => $hasil['sebelum'],
            'new_values' => $hasil['sesudah'],
        ]);

        $pesan = $hasil['sesuaikan_uraian']
            ? 'Item berhasil dipadankan. Uraian & satuan disesuaikan dengan katalog tahun referensi.'
            : 'Item berhasil dipadankan dengan katalog tahun referensi.';

        return response()->json(['ok' => true, 'message' => $pesan, 'hasil' => $hasil]);
    }

    public function tandai(Request $request, int $id)
    {
        $item = RkasItem::with('tahunAnggaran')->findOrFail($id);
        $ta = $item->tahunAnggaran ?? $this->tahun($request);
        if ($gagal = $this->assertEditable($request, $ta)) {
            return $gagal;
        }

        $validated = $request->validate(['catatan' => 'nullable|string|max:255']);

        (new PenyesuaianReferensiService($ta))->tandaiTinjau($item, $validated['catatan'] ?? null);

        AuditLog::create([
            'user_id' => auth()->id(),
            'action' => 'rkas.penyesuaian-referensi',
            'auditable_type' => RkasItem::class,
            'auditable_id' => $item->id,
            'description' => 'Tandai item diperiksa & dipertahankan: '.mb_substr((string) $item->uraian, 0, 80),
            'old_values' => null,
            'new_values' => ['perlu_tinjau' => true, 'catatan_referensi' => $item->catatan_referensi],
        ]);

        return response()->json(['ok' => true, 'message' => 'Item ditandai sudah diperiksa.']);
    }

    public function lepas(Request $request, int $id)
    {
        $item = RkasItem::with('tahunAnggaran')->findOrFail($id);
        $ta = $item->tahunAnggaran ?? $this->tahun($request);
        if ($gagal = $this->assertEditable($request, $ta)) {
            return $gagal;
        }

        $lama = ['kode_barang_id' => $item->kode_barang_id, 'harga_satuan_arkas' => (float) $item->harga_satuan_arkas];
        (new PenyesuaianReferensiService($ta))->lepaskanKatalog($item);

        AuditLog::create([
            'user_id' => auth()->id(),
            'action' => 'rkas.penyesuaian-referensi',
            'auditable_type' => RkasItem::class,
            'auditable_id' => $item->id,
            'description' => 'Lepas tautan katalog: '.mb_substr((string) $item->uraian, 0, 80),
            'old_values' => $lama,
            'new_values' => ['kode_barang_id' => null, 'harga_satuan_arkas' => 0],
        ]);

        return response()->json(['ok' => true, 'message' => 'Tautan katalog dilepas. Harga anggaran tidak berubah.']);
    }

    /**
     * Laporan Kesesuaian Referensi (Lapis 3) — PDF.
     */
    public function pdf(Request $request)
    {
        $ta = $this->tahun($request);
        $data = (new PenyesuaianReferensiService($ta))->evaluasi();

        return Pdf::loadView('penyesuaian.pdf', [
            'sekolah' => PengaturanSekolah::first() ?? new PengaturanSekolah,
            'tahunAnggaran' => $ta,
            'data' => $data,
        ])->setPaper('a4', 'landscape')
            ->download($this->namaFile($ta, 'pdf'));
    }

    /**
     * Laporan Kesesuaian Referensi (Lapis 3) — Excel.
     */
    public function excel(Request $request)
    {
        $ta = $this->tahun($request);
        $data = (new PenyesuaianReferensiService($ta))->evaluasi();

        return Excel::download(
            new PenyesuaianReferensiExport(PengaturanSekolah::first() ?? new PengaturanSekolah, $ta, $data),
            $this->namaFile($ta, 'xlsx')
        );
    }

    private function namaFile(TahunAnggaran $ta, string $ext): string
    {
        $sekolah = PengaturanSekolah::first();
        $slug = trim((string) preg_replace('/[^A-Za-z0-9\-]/', '', preg_replace('/\s+/', '-', (string) ($sekolah->nama_sekolah ?? ''))), '-');
        $slug = $slug !== '' ? $slug : 'Sekolah';
        $status = trim((string) ($ta->status_pengesahan ?? 'Draft')) ?: 'Draft';

        return "{$ta->tahun}-RKAS-KesesuaianReferensi-{$status}-{$slug}.{$ext}";
    }

    public function pratinjauMassal(Request $request)
    {
        $ta = $this->tahun($request);
        $hasil = (new PenyesuaianReferensiService($ta))->pratinjauPadananMassal();

        return response()->json(['ok' => true, 'data' => $hasil]);
    }

    public function terapkanMassal(Request $request)
    {
        $ta = $this->tahun($request);
        if ($gagal = $this->assertEditable($request, $ta)) {
            return $gagal;
        }

        $pratinjau = (new PenyesuaianReferensiService($ta))->pratinjauPadananMassal();

        if ($pratinjau['jumlah'] === 0) {
            return response()->json(['ok' => true, 'message' => 'Tidak ada item yang bisa dipadankan otomatis.', 'data' => $pratinjau]);
        }

        // Backup dulu (VACUUM INTO), jangan pernah menerapkan tanpa cadangan.
        $zip = BackupService::dir().'/rkas-pre-penyesuaian-'.now()->format('Y-m-d_H-i-s').'.zip';
        try {
            BackupService::snapshotDbZip($zip);
        } catch (\Throwable $e) {
            return response()->json(['ok' => false, 'message' => 'Gagal membuat backup sebelum menerapkan: '.$e->getMessage()], 500);
        }

        $hasil = (new PenyesuaianReferensiService($ta))->terapkanPadananMassal();

        AuditLog::create([
            'user_id' => auth()->id(),
            'action' => 'rkas.penyesuaian-referensi',
            'auditable_type' => 'rkas_penyesuaian',
            'auditable_id' => $ta->id,
            'description' => "Padanan massal TA {$ta->tahun}: {$hasil['jumlah']} item",
            'old_values' => null,
            'new_values' => ['tahun' => $ta->tahun, 'jumlah' => $hasil['jumlah'], 'backup' => basename($zip)],
        ]);

        return response()->json([
            'ok' => true,
            'message' => "{$hasil['jumlah']} item dipadankan ke katalog tahun referensi. Harga anggaran tidak diubah.",
            'backup' => basename($zip),
            'data' => $hasil,
        ]);
    }
}
