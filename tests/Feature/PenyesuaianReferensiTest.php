<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\KodeBarang;
use App\Models\MasterKodeRekening;
use App\Models\MasterProgram;
use App\Models\RkasItem;
use App\Models\RkasItemBulan;
use App\Models\TahunAnggaran;
use App\Models\User;
use App\Services\KesiapanRkasService;
use App\Services\PenyesuaianReferensiService;
use Database\Seeders\DataUjiSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Penyesuaian Referensi Katalog (Lapis 2, 2026-12-03).
 *
 * Aturan yang dikunci di sini:
 *  - pemadanan otomatis hanya bila nama + rekening sama DAN tunggal,
 *  - harga anggaran operator tidak pernah berubah tanpa tombol "Pakai acuan",
 *  - item tanpa katalog tidak ditebak,
 *  - tidak ada penghapusan, hanya penandaan,
 *  - RKAS yang sudah disahkan tidak bisa diubah.
 */
class PenyesuaianReferensiTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;

    protected TahunAnggaran $ta;

    protected MasterProgram $program;

    protected MasterKodeRekening $rekening;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DataUjiSeeder::class);
        $this->user = User::first();
        $this->actingAs($this->user);

        $this->ta = TahunAnggaran::where('tahun', 2026)->firstOrFail();
        $this->ta->update(['status_pengesahan' => 'Draft', 'referensi_tahun' => 2026]);

        $this->program = MasterProgram::firstOrFail();
        $this->rekening = MasterKodeRekening::firstOrFail();
    }

    private function barang(string $nama, ?int $tahun, float $acuan, string $rekening, float $maks = 0): KodeBarang
    {
        return KodeBarang::create([
            'kode' => 'T-'.substr(md5($nama.(string) $tahun), 0, 8),
            'id_barang_arkas' => null,
            'tahun' => $tahun,
            'nama' => $nama,
            'satuan_default' => 'unit',
            'kode_rekening' => $rekening,
            'harga_acuan' => $acuan,
            'harga_max' => $maks,
        ]);
    }

    private function item(string $uraian, float $harga, ?KodeBarang $barang = null, float $volume = 2): RkasItem
    {
        $item = RkasItem::create([
            'tahun_anggaran_id' => $this->ta->id,
            'master_program_id' => $this->program->id,
            'master_kode_rekening_id' => $this->rekening->id,
            'kode_barang_id' => $barang?->id,
            'uraian' => $uraian,
            'volume' => $volume,
            'satuan' => 'unit',
            'harga_satuan' => $harga,
            'harga_satuan_arkas' => $barang ? (float) $barang->harga_acuan : 0,
            'jumlah' => $volume * $harga,
            'no_urut' => ((int) RkasItem::where('tahun_anggaran_id', $this->ta->id)->max('no_urut')) + 1,
        ]);

        $item->alokasiBulan()->create([
            'bulan' => 1,
            'volume' => $volume,
            'satuan' => 'unit',
            'jumlah' => $volume * $harga,
        ]);

        return $item;
    }

    public function test_halaman_penyesuaian_menampilkan_tahun_referensi_dan_ringkasan(): void
    {
        $lama = $this->barang('Kertas HVS A4', 2027, 50000, $this->rekening->kode);
        $this->item('Kertas HVS A4', 55000, $lama);

        $res = $this->get(route('penyesuaian.index'));
        $res->assertOk();
        $res->assertSee('Penyesuaian Referensi Katalog');
        $res->assertSee('2026');
        $res->assertSee('Katalog tahun lain');
        $res->assertSee('Sesuaikan juga uraian');
        $res->assertSee('sesuaikan_uraian', false);
    }

    public function test_padanan_massal_hanya_untuk_nama_dan_rekening_sama_dan_tidak_mengubah_harga_anggaran(): void
    {
        $lama = $this->barang('Kertas HVS A4', 2027, 50000, $this->rekening->kode);
        $baru = $this->barang('Kertas HVS A4', 2026, 52500, $this->rekening->kode);

        $item = $this->item('Kertas HVS A4', 60000, $lama);

        // Nama sama tetapi rekening katalog berbeda -> tidak boleh dipadankan.
        $this->barang('Kertas HVS A4', 2026, 99000, '5.9.99.99.99.9999');

        $service = new PenyesuaianReferensiService($this->ta);
        $pratinjau = $service->pratinjauPadananMassal();

        $this->assertSame(1, $pratinjau['jumlah']);
        $this->assertSame($baru->id, $pratinjau['baris'][0]['kode_barang_id']);

        $res = $this->postJson(route('penyesuaian.terapkan'), ['tahun' => 2026]);
        $res->assertOk();
        $res->assertJsonPath('data.jumlah', 1);

        $item->refresh();
        $this->assertSame($baru->id, $item->kode_barang_id);
        $this->assertSame(52500.0, (float) $item->harga_satuan_arkas);
        // Harga anggaran operator TIDAK diubah.
        $this->assertSame(60000.0, (float) $item->harga_satuan);
        $this->assertSame(120000.0, (float) $item->jumlah);

        $this->assertDatabaseHas('audit_logs', ['action' => 'rkas.penyesuaian-referensi']);
    }

    public function test_item_tanpa_tautan_katalog_tidak_dipadankan_otomatis(): void
    {
        $this->barang('Kertas HVS A4', 2026, 52500, $this->rekening->kode);
        $item = $this->item('Kertas HVS A4', 60000, null);

        $service = new PenyesuaianReferensiService($this->ta);
        $this->assertSame(0, $service->pratinjauPadananMassal()['jumlah']);

        $data = $service->evaluasi();
        $baris = collect($data['baris'])->firstWhere('id', $item->id);
        $this->assertNotNull($baris);
        $this->assertSame(PenyesuaianReferensiService::TANPA_KATALOG, $baris['status']);
        $this->assertNull($baris['padanan_otomatis_id']);

        $item->refresh();
        $this->assertNull($item->kode_barang_id);
    }

    public function test_padankan_manual_dengan_pakai_acuan_menyesuaikan_harga_dan_alokasi_bulan(): void
    {
        $lama = $this->barang('Kertas HVS A4', 2027, 50000, $this->rekening->kode);
        $baru = $this->barang('Kertas HVS A4', 2026, 45000, $this->rekening->kode);
        $item = $this->item('Kertas HVS A4', 70000, $lama, 2);

        $res = $this->postJson(route('penyesuaian.padankan', $item->id), [
            'kode_barang_id' => $baru->id,
            'sesuaikan_harga' => 1,
        ]);
        $res->assertOk();

        $item->refresh();
        $this->assertSame($baru->id, $item->kode_barang_id);
        $this->assertSame(45000.0, (float) $item->harga_satuan);
        $this->assertSame(90000.0, (float) $item->jumlah);
        $this->assertSame(90000.0, (float) $item->alokasiBulan()->first()->jumlah);
    }

    public function test_padankan_default_tidak_mengubah_uraian_dan_satuan_operator(): void
    {
        $lama = $this->barang('Kertas HVS A4', 2027, 50000, $this->rekening->kode);
        $baru = $this->barang('Kertas HVS A4 80 gram', 2026, 52500, $this->rekening->kode);
        $baru->update(['satuan_default' => 'rim']);

        $item = $this->item('Kertas HVS A4 untuk Ruang TU', 60000, $lama);
        $item->update(['keterangan_kustom' => 'Pemeliharaan Ruang Kelas 1']);

        $this->postJson(route('penyesuaian.padankan', $item->id), [
            'kode_barang_id' => $baru->id,
        ])->assertOk();

        $item->refresh();
        $this->assertSame($baru->id, $item->kode_barang_id);
        // Default mati: tulisan operator tidak boleh tersentuh.
        $this->assertSame('Kertas HVS A4 untuk Ruang TU', $item->uraian);
        $this->assertSame('unit', $item->satuan);
        $this->assertSame('Pemeliharaan Ruang Kelas 1', $item->keterangan_kustom);
        $this->assertSame(60000.0, (float) $item->harga_satuan);
        $this->assertSame('unit', $item->alokasiBulan()->first()->satuan);
    }

    public function test_padankan_dengan_sesuaikan_uraian_mengganti_uraian_dan_satuan_termasuk_alokasi_bulan(): void
    {
        $lama = $this->barang('Kertas HVS A4', 2027, 50000, $this->rekening->kode);
        $baru = $this->barang('Kertas HVS A4 80 gram', 2026, 52500, $this->rekening->kode);
        $baru->update(['satuan_default' => 'rim']);

        $item = $this->item('Kertas HVS A4 untuk Ruang TU', 60000, $lama, 2);
        $item->update(['keterangan_kustom' => 'Pemeliharaan Ruang Kelas 1']);

        $res = $this->postJson(route('penyesuaian.padankan', $item->id), [
            'kode_barang_id' => $baru->id,
            'sesuaikan_harga' => 0,
            'sesuaikan_uraian' => 1,
        ]);
        $res->assertOk();
        $this->assertStringContainsString('Uraian & satuan disesuaikan', (string) $res->json('message'));

        $item->refresh();
        $this->assertSame('Kertas HVS A4 80 gram', $item->uraian);
        $this->assertSame('rim', $item->satuan);
        // Keterangan khusus, volume, dan harga anggaran tetap seperti tulisan operator.
        $this->assertSame('Pemeliharaan Ruang Kelas 1', $item->keterangan_kustom);
        $this->assertSame(2.0, (float) $item->volume);
        $this->assertSame(60000.0, (float) $item->harga_satuan);
        $this->assertSame(120000.0, (float) $item->jumlah);
        $this->assertSame('rim', $item->alokasiBulan()->first()->satuan);
        $this->assertSame(120000.0, (float) $item->alokasiBulan()->first()->jumlah);
        $this->assertFalse((bool) $item->perlu_tinjau);

        $audit = AuditLog::where('action', 'rkas.penyesuaian-referensi')
            ->where('auditable_id', $item->id)->latest('id')->first();
        $this->assertNotNull($audit);
        // Audit menyimpan uraian lama agar jejak perubahan jelas.
        $this->assertSame('Kertas HVS A4 untuk Ruang TU', $audit->old_values['uraian']);
        $this->assertSame('Kertas HVS A4 80 gram', $audit->new_values['uraian']);
    }

    public function test_tandai_dan_lepas_tidak_menghapus_item_serta_harga_tetap(): void
    {
        $lama = $this->barang('Kertas HVS A4', 2027, 50000, $this->rekening->kode);
        $item = $this->item('Kertas HVS A4', 60000, $lama);

        $this->postJson(route('penyesuaian.tandai', $item->id), ['catatan' => 'Sesuai kertas kerja'])->assertOk();
        $item->refresh();
        $this->assertTrue((bool) $item->perlu_tinjau);
        $this->assertSame('Sesuai kertas kerja', $item->catatan_referensi);

        // Setelah ditandai, padanan otomatis tidak lagi menyentuhnya.
        $this->barang('Kertas HVS A4', 2026, 52500, $this->rekening->kode);
        $this->assertSame(0, (new PenyesuaianReferensiService($this->ta))->pratinjauPadananMassal()['jumlah']);

        $this->postJson(route('penyesuaian.lepas', $item->id))->assertOk();
        $item->refresh();
        $this->assertNull($item->kode_barang_id);
        $this->assertSame(0.0, (float) $item->harga_satuan_arkas);
        $this->assertSame(60000.0, (float) $item->harga_satuan);
        $this->assertSame(1, RkasItem::whereKey($item->id)->count());
    }

    public function test_kandidat_katalog_hanya_tahun_referensi(): void
    {
        $lama = $this->barang('Kertas HVS A4', 2027, 50000, $this->rekening->kode);
        $baru = $this->barang('Kertas HVS A4', 2026, 52500, $this->rekening->kode);
        $item = $this->item('Kertas HVS A4', 60000, $lama);

        $res = $this->getJson(route('penyesuaian.kandidat', $item->id));
        $res->assertOk();
        $res->assertJsonPath('tahun_referensi', 2026);

        $ids = collect($res->json('hasil'))->pluck('id')->all();
        $this->assertContains($baru->id, $ids);
        $this->assertNotContains($lama->id, $ids);
    }

    public function test_kandidat_bisa_dicari_bebas_dan_disaring_kode_rekening(): void
    {
        $rekItem = $this->rekening->kode;
        $rekLain = '5.1.99.99.0001';

        $spidolRekItem = $this->barang('Spidol Whiteboard Snowman', 2026, 12000, $rekItem);
        $spidolRekLain = $this->barang('Spidol Whiteboard Boardmarker', 2026, 15000, $rekLain);
        $kertas = $this->barang('Kertas HVS A4 80 gram', 2026, 55000, $rekItem);
        $lama = $this->barang('Spidol Whiteboard Snowman', 2027, 11000, $rekItem);

        $item = $this->item('Spidol Whiteboard Snowman', 12000, $lama);

        // Saringan "hanya rekening item": kandidat rekening lain tidak muncul.
        $res = $this->getJson(route('penyesuaian.kandidat', $item->id).'?hanya_rekening=1');
        $res->assertOk();
        $res->assertJsonPath('rekening', $rekItem);
        $ids = collect($res->json('hasil'))->pluck('id')->all();
        $this->assertContains($spidolRekItem->id, $ids);
        $this->assertNotContains($spidolRekLain->id, $ids);
        $this->assertNotContains($lama->id, $ids);

        // Tanpa saringan rekening, kata kunci bebas menemukan rekening lain.
        $res = $this->getJson(route('penyesuaian.kandidat', $item->id).'?q=boardmarker&hanya_rekening=0');
        $ids = collect($res->json('hasil'))->pluck('id')->all();
        $this->assertContains($spidolRekLain->id, $ids);
        $this->assertNotContains($spidolRekItem->id, $ids);
        $this->assertNotContains($lama->id, $ids);

        // Kata kunci boleh berupa potongan kode rekening (pola pencarian form tambah).
        $res = $this->getJson(route('penyesuaian.kandidat', $item->id).'?q=5.1.99.99&hanya_rekening=0');
        $ids = collect($res->json('hasil'))->pluck('id')->all();
        $this->assertSame([$spidolRekLain->id], $ids);

        // Beberapa kata, urutan bebas.
        $res = $this->getJson(route('penyesuaian.kandidat', $item->id).'?q=a4%20kertas');
        $ids = collect($res->json('hasil'))->pluck('id')->all();
        $this->assertContains($kertas->id, $ids);
        $this->assertNotContains($spidolRekItem->id, $ids);
        $this->assertNotContains($spidolRekLain->id, $ids);

        // Tidak ada hasil: jumlah 0 dan daftar kosong.
        $res = $this->getJson(route('penyesuaian.kandidat', $item->id).'?q=tidakadayangcocok');
        $res->assertJsonPath('total', 0);
        $this->assertSame([], $res->json('hasil'));
    }

    public function test_kandidat_mengutamakan_rekening_item_di_urutan_atas(): void
    {
        $rekItem = $this->rekening->kode;
        $rekLain = '5.1.99.99.0002';

        // Nama sama; yang rekeningnya sama harus tampil lebih dulu.
        $this->barang('Map Plastik Bening', 2026, 5000, $rekLain);
        $sama = $this->barang('Map Plastik Bening', 2026, 4500, $rekItem);
        $item = $this->item('Map Plastik Bening', 5000);

        $res = $this->getJson(route('penyesuaian.kandidat', $item->id).'?q=map%20plastik&hanya_rekening=0');
        $hasil = $res->json('hasil');

        $this->assertNotEmpty($hasil);
        $this->assertSame($sama->id, $hasil[0]['id']);
        $this->assertTrue($hasil[0]['rekening_sama']);
        $this->assertSame($rekLain, $hasil[1]['kode_rekening']);
        $this->assertFalse($hasil[1]['rekening_sama']);
    }

    public function test_rkas_disahkan_menolak_perubahan_referensi(): void
    {
        $lama = $this->barang('Kertas HVS A4', 2027, 50000, $this->rekening->kode);
        $baru = $this->barang('Kertas HVS A4', 2026, 52500, $this->rekening->kode);
        $item = $this->item('Kertas HVS A4', 60000, $lama);

        $this->ta->update(['status_pengesahan' => 'Disahkan']);

        $this->postJson(route('penyesuaian.padankan', $item->id), ['kode_barang_id' => $baru->id])
            ->assertStatus(403);

        $item->refresh();
        $this->assertSame($lama->id, $item->kode_barang_id);
        $this->assertSame(0, AuditLog::where('action', 'rkas.penyesuaian-referensi')->count());
    }

    public function test_laporan_pdf_dan_excel_bisa_diunduh(): void
    {
        $lama = $this->barang('Kertas HVS A4', 2027, 50000, $this->rekening->kode);
        $this->item('Kertas HVS A4', 60000, $lama);

        $pdf = $this->get(route('penyesuaian.pdf'));
        $pdf->assertOk();
        $this->assertSame('application/pdf', $pdf->headers->get('content-type'));

        $xlsx = $this->get(route('penyesuaian.excel'));
        $xlsx->assertOk();
        $this->assertStringContainsString('spreadsheetml', (string) $xlsx->headers->get('content-type'));
    }

    public function test_kesiapan_memberi_peringatan_referensi_tanpa_memblokir_pengesahan(): void
    {
        $lama = $this->barang('Kertas HVS A4', 2027, 50000, $this->rekening->kode);
        $this->item('Kertas HVS A4', 60000, $lama);
        $this->item('Uraian tanpa katalog', 10000, null);

        $kesiapan = (new KesiapanRkasService($this->ta))->evaluasi();

        $this->assertSame(2, $kesiapan['peringatan_referensi']['belum_ditinjau']);
        $this->assertSame(1, $kesiapan['peringatan_referensi']['katalog_tahun_lain']);
        $this->assertSame(1, $kesiapan['peringatan_referensi']['tanpa_katalog']);
        // Peringatan tidak menjadi syarat wajib: tidak ada check "referensi" di skor.
        $this->assertNotContains('referensi', collect($kesiapan['checks'])->pluck('kunci')->all());
        $this->assertSame(count($kesiapan['gagal']) + $kesiapan['ok_count'], $kesiapan['total']);

        $this->get(route('kesiapan.index'))->assertOk()->assertSee('Referensi katalog perlu ditinjau');
    }

    public function test_acuan_efektif_memakai_batas_atas_bila_harga_acuan_nol(): void
    {
        $barang = $this->barang('Kertas HVS A4', 2026, 0, $this->rekening->kode, 48000);

        $this->assertSame(48000.0, (float) $barang->acuan_efektif);

        // Bila harga acuan terisi, acuan efektif memakai harga acuan.
        $barang->update(['harga_acuan' => 46000]);
        $this->assertSame(46000.0, (float) $barang->fresh()->acuan_efektif);
    }

    public function test_lembar_kerja_menampilkan_status_referensi_per_baris_dan_ringkasan(): void
    {
        // Bersihkan item bawaan seeder agar hitungan ringkasan pasti.
        RkasItemBulan::whereIn('rkas_item_id', RkasItem::where('tahun_anggaran_id', $this->ta->id)->pluck('id'))->delete();
        RkasItem::where('tahun_anggaran_id', $this->ta->id)->delete();

        $terbaru = $this->barang('Spidol Whiteboard', 2026, 12000, $this->rekening->kode);
        $lama = $this->barang('Kertas HVS A4', 2027, 50000, $this->rekening->kode);
        $manual = $this->barang('Lemari Kayu Sekolah', null, 900000, $this->rekening->kode);

        $this->item('Spidol Whiteboard', 12000, $terbaru);
        $this->item('Kertas HVS A4', 55000, $lama);
        $this->item('Lemari Kayu Sekolah', 900000, $manual);
        $this->item('Uraian tanpa katalog', 10000, null);

        $res = $this->get(route('rkas.index'));
        $res->assertOk();

        // Ringkasan kepala tabel (4 item: 1 terbaru, 1 referensi lama, 1 manual, 1 tanpa katalog).
        $res->assertSee('Status referensi 2026');
        $res->assertSee('Terbaru 1');
        $res->assertSee('Referensi lama 1');
        $res->assertSee('Tanpa katalog 1');
        $res->assertSee('Manual 1');
        $res->assertSee('2 item perlu ditinjau'); // referensi lama + tanpa katalog

        // Badge per baris.
        $res->assertSee('Referensi terbaru 2026');
        $res->assertSee('Referensi lama 2027');
        $res->assertSee('Entri manual');
        $res->assertSee('Tanpa katalog');

        // Tautan ke halaman Penyesuaian Referensi membawa tahun anggaran.
        $res->assertSee(e(route('penyesuaian.index', ['tahun' => $this->ta->tahun, 'status' => 'perlu_tindakan'])), false);
    }

    public function test_lembar_kerja_tahun_tanpa_item_tidak_menyatakan_semua_sesuai(): void
    {
        $this->item('Spidol Whiteboard', 12000, $this->barang('Spidol Whiteboard', 2026, 12000, $this->rekening->kode));

        $lain = TahunAnggaran::create([
            'tahun' => 2028,
            'sumber_dana' => 'BOSP REGULER',
            'pagu_total' => 0,
            'pagu_tahap1' => 0,
            'pagu_tahap2' => 0,
            'is_active' => false,
            'status_pengesahan' => 'Draft',
            'referensi_tahun' => 2028,
        ]);

        $res = $this->get(route('rkas.index', ['tahun' => $lain->tahun]));
        $res->assertOk();
        $res->assertSee('Belum ada anggaran diinput pada tahun ini');
        $res->assertDontSee('Semua kode sudah sesuai referensi');
    }
}
