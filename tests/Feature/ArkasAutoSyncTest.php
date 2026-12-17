<?php

namespace Tests\Feature;

use App\Models\JenisBelanja;
use App\Models\KodeBarang;
use App\Models\MasterKodeRekening;
use App\Models\MasterProgram;
use App\Models\RkasItem;
use App\Models\TahunAnggaran;
use App\Models\User;
use App\Services\ArkasAutoSyncService;
use App\Services\ArkasMasterSyncService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

/**
 * Sinkronisasi master dari ARKAS otomatis saat aplikasi dibuka, pembersihan
 * referensi usang yang aman, serta tampilan master yang mengikuti referensi
 * tahun anggaran aktif.
 */
class ArkasAutoSyncTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = false;

    private string $snapshotPath;

    private string $berkasStatus;

    protected function setUp(): void
    {
        parent::setUp();

        $this->snapshotPath = storage_path('app/testing-arkas-auto-snapshot.sqlite');
        $this->berkasStatus = storage_path('app/testing-arkas-auto.json');
        @unlink($this->snapshotPath);
        @unlink($this->berkasStatus);

        Config::set('database.connections.arkas.database', $this->snapshotPath);
        Config::set('karsa.arkas_auto.berkas', $this->berkasStatus);

        foreach ([
            'Belanja Gaji',
            'Belanja Barang dan Jasa',
            'Belanja Jasa',
            'Belanja Pemeliharaan',
            'Belanja Perjalanan Dinas',
            'Belanja Modal Peralatan dan Mesin',
            'Belanja Modal Aset Tetap Lainnya',
            'Belanja Modal Buku',
        ] as $nama) {
            JenisBelanja::firstOrCreate(['nama' => $nama]);
        }
    }

    protected function tearDown(): void
    {
        DB::disconnect('arkas');
        @unlink($this->snapshotPath);
        @unlink($this->berkasStatus);
        parent::tearDown();
    }

    private function buatSnapshot(array $program = [], array $rekening = [], array $barang = [], int $bentuk = 5): void
    {
        @unlink($this->snapshotPath);
        Config::set('database.connections.arkas.database', $this->snapshotPath);
        Config::set('database.connections.arkas.read_only', false);
        DB::purge('arkas');
        touch($this->snapshotPath);

        Schema::connection('arkas')->create('mst_sekolah', function (Blueprint $table) {
            $table->string('sekolah_id')->nullable();
            $table->integer('bentuk_pendidikan_id')->nullable();
        });
        DB::connection('arkas')->table('mst_sekolah')->insert(['sekolah_id' => '1', 'bentuk_pendidikan_id' => $bentuk]);

        Schema::connection('arkas')->create('ref_kode', function (Blueprint $table) {
            $table->integer('id_ref_kode')->nullable();
            $table->string('id_kode')->nullable();
            $table->integer('parent_kode')->nullable();
            $table->text('uraian_kode')->nullable();
            $table->integer('id_level_kode')->nullable();
            $table->integer('bentuk_pendidikan_id')->nullable();
            $table->integer('sumber_dana_id')->nullable();
            $table->integer('tahun')->nullable();
            $table->string('expired_date')->nullable();
        });
        foreach ($program as $row) {
            DB::connection('arkas')->table('ref_kode')->insert($row);
        }

        Schema::connection('arkas')->create('ref_rekening', function (Blueprint $table) {
            $table->string('kode_rekening')->nullable();
            $table->text('rekening')->nullable();
            $table->integer('tahun')->nullable();
        });
        foreach ($rekening as $row) {
            DB::connection('arkas')->table('ref_rekening')->insert($row);
        }

        Schema::connection('arkas')->create('ref_acuan_barang', function (Blueprint $table) {
            $table->string('id_barang')->nullable();
            $table->string('kode_rekening')->nullable();
            $table->text('nama_barang')->nullable();
            $table->string('satuan')->nullable();
            $table->string('kode_belanja')->nullable();
            $table->float('harga_barang')->nullable();
            $table->float('batas_bawah')->nullable();
            $table->float('batas_atas')->nullable();
            $table->string('kategori_id')->nullable();
            $table->integer('tahun')->nullable();
        });
        foreach ($barang as $row) {
            DB::connection('arkas')->table('ref_acuan_barang')->insert($row);
        }
    }

    /**
     * Snapshot wajar: 1 kegiatan + 1 rekening + 1 barang pada tahun tertentu.
     */
    private function snapshotSederhana(int $tahun): void
    {
        $this->buatSnapshot(
            program: [
                ['id_ref_kode' => 1, 'id_kode' => '01', 'parent_kode' => null, 'uraian_kode' => 'Standar Isi', 'id_level_kode' => 1, 'bentuk_pendidikan_id' => 5, 'sumber_dana_id' => 1, 'tahun' => $tahun, 'expired_date' => null],
                ['id_ref_kode' => 2, 'id_kode' => '01.01', 'parent_kode' => 1, 'uraian_kode' => 'Sub Isi', 'id_level_kode' => 2, 'bentuk_pendidikan_id' => 5, 'sumber_dana_id' => 1, 'tahun' => $tahun, 'expired_date' => null],
                ['id_ref_kode' => 3, 'id_kode' => '01.01.01.', 'parent_kode' => 2, 'uraian_kode' => 'Kegiatan Terbaru', 'id_level_kode' => 3, 'bentuk_pendidikan_id' => 5, 'sumber_dana_id' => 1, 'tahun' => $tahun, 'expired_date' => null],
            ],
            rekening: [
                ['kode_rekening' => '5.1.02.01.01.0024', 'rekening' => 'ATK Terbaru', 'tahun' => $tahun],
            ],
            barang: [
                ['id_barang' => 'B001', 'kode_rekening' => '5.1.02.01.01.0024', 'nama_barang' => 'Kertas Terbaru', 'satuan' => 'Rim', 'kode_belanja' => 'KB', 'harga_barang' => 55000, 'batas_bawah' => 50000, 'batas_atas' => 60000, 'kategori_id' => '1', 'tahun' => $tahun],
            ],
        );
    }

    /**
     * Snapshot "wajar": berisi referensi lengkap secukupnya (25 kegiatan,
     * 25 rekening, 60 barang) supaya pembersihan referensi usang dijalankan.
     *
     * @return array{0:array<int,array<string,mixed>>,1:array<int,array<string,mixed>>,2:array<int,array<string,mixed>>}
     */
    private function dataWajar(int $tahun): array
    {
        $program = [];
        $rekening = [];
        $barang = [];
        $id = 1;

        for ($i = 1; $i <= 25; $i++) {
            $kode = sprintf('90.%02d', $i);
            $program[] = ['id_ref_kode' => $id, 'id_kode' => $kode, 'parent_kode' => null, 'uraian_kode' => 'Program '.$i, 'id_level_kode' => 1, 'bentuk_pendidikan_id' => 5, 'sumber_dana_id' => 1, 'tahun' => $tahun, 'expired_date' => null];
            $id++;
            $program[] = ['id_ref_kode' => $id, 'id_kode' => $kode.'.01', 'parent_kode' => $id - 1, 'uraian_kode' => 'Sub '.$i, 'id_level_kode' => 2, 'bentuk_pendidikan_id' => 5, 'sumber_dana_id' => 1, 'tahun' => $tahun, 'expired_date' => null];
            $id++;
            $program[] = ['id_ref_kode' => $id, 'id_kode' => $kode.'.01.01.', 'parent_kode' => $id - 1, 'uraian_kode' => 'Kegiatan '.$i, 'id_level_kode' => 3, 'bentuk_pendidikan_id' => 5, 'sumber_dana_id' => 1, 'tahun' => $tahun, 'expired_date' => null];
            $id++;

            $kodeRek = sprintf('5.1.02.09.%02d.0001', $i);
            $rekening[] = ['kode_rekening' => $kodeRek, 'rekening' => 'Rekening '.$i, 'tahun' => $tahun];
        }

        for ($i = 1; $i <= 60; $i++) {
            $barang[] = ['id_barang' => sprintf('DUMMY-%02d', $i), 'kode_rekening' => sprintf('5.1.02.09.%02d.0001', ($i % 25) + 1), 'nama_barang' => 'Barang '.$i, 'satuan' => 'Pcs', 'kode_belanja' => 'KB', 'harga_barang' => 1000, 'batas_bawah' => 900, 'batas_atas' => 1100, 'kategori_id' => '1', 'tahun' => $tahun];
        }

        return [$program, $rekening, $barang];
    }

    private function user(): User
    {
        return User::factory()->create();
    }

    private function item(TahunAnggaran $ta, ?MasterProgram $program = null, ?MasterKodeRekening $rekening = null, ?KodeBarang $barang = null, string $uraian = 'Item uji'): RkasItem
    {
        return RkasItem::create([
            'tahun_anggaran_id' => $ta->id,
            'master_program_id' => $program?->id,
            'master_kode_rekening_id' => $rekening?->id,
            'kode_barang_id' => $barang?->id,
            'uraian' => $uraian,
            'volume' => 1,
            'satuan' => 'Pcs',
            'harga_satuan' => 1000,
            'jumlah' => 1000,
        ]);
    }

    public function test_sinkron_otomatis_menerapkan_referensi_bila_tahun_sama(): void
    {
        TahunAnggaran::create(['tahun' => 2027, 'pagu_total' => 100, 'is_active' => true, 'status_pengesahan' => 'Draft']);
        $this->snapshotSederhana(2027);
        file_put_contents($this->berkasStatus, json_encode([
            'status' => 'gagal',
            'penyebab_ringkas' => 'Penyebab lama',
            'langkah_ringkas' => ['Langkah lama'],
            'error_ringkas' => 'Detail lama',
        ]));

        $status = app(ArkasAutoSyncService::class)->jalankan();

        $this->assertSame(ArkasAutoSyncService::STATUS_SUKSES, $status['status'], $status['pesan']);
        // Detail kegagalan lama harus hilang setelah putaran berikutnya sukses.
        $this->assertNull($status['penyebab_ringkas']);
        $this->assertSame([], $status['langkah_ringkas']);
        $this->assertNull($status['error_ringkas']);
        $this->assertSame(2027, $status['tahun_referensi']);
        $this->assertDatabaseHas('master_program', ['kode' => '01.01.01', 'nama' => 'Kegiatan Terbaru']);
        $this->assertDatabaseHas('master_kode_rekening', ['kode' => '5.1.02.01.01.0024', 'nama' => 'ATK Terbaru']);
        $this->assertDatabaseHas('kode_barang', ['id_barang_arkas' => 'B001', 'nama' => 'Kertas Terbaru', 'tahun' => 2027]);

        // Status tersimpan ke berkas agar bisa ditampilkan di halaman Pengaturan.
        $this->assertFileExists($this->berkasStatus);
        $tersimpan = json_decode((string) file_get_contents($this->berkasStatus), true);
        $this->assertSame('sukses', $tersimpan['status']);
        $this->assertSame(2027, app(ArkasAutoSyncService::class)->status()['tahun_referensi']);
    }

    public function test_sinkron_otomatis_tidak_menimpa_saat_referensi_arkas_lebih_baru(): void
    {
        TahunAnggaran::create(['tahun' => 2026, 'pagu_total' => 100, 'is_active' => true, 'status_pengesahan' => 'Draft']);
        MasterProgram::create(['kode' => '99.99.99', 'nama' => 'Kegiatan Lama Sekolah', 'program' => 'P', 'sub_program' => 'S', 'standar_snp' => 'P', 'level' => 4]);
        $this->snapshotSederhana(2027);

        $status = app(ArkasAutoSyncService::class)->jalankan();

        $this->assertSame(ArkasAutoSyncService::STATUS_PERHATIAN, $status['status']);
        $this->assertStringContainsString('2027', $status['pesan']);
        $this->assertDatabaseMissing('master_program', ['kode' => '01.01.01']);
        $this->assertDatabaseHas('master_program', ['kode' => '99.99.99']);
        $this->assertStringContainsString('Data tidak diubah', $status['pesan']);
    }

    public function test_sinkron_otomatis_dilewati_saat_dimatikan_operator(): void
    {
        TahunAnggaran::create(['tahun' => 2027, 'pagu_total' => 100, 'is_active' => true, 'status_pengesahan' => 'Draft']);
        $this->snapshotSederhana(2027);

        $auto = app(ArkasAutoSyncService::class);
        $auto->setAktif(false);
        $this->assertFalse($auto->aktif());

        $status = $auto->jalankan();

        $this->assertSame(ArkasAutoSyncService::STATUS_DILEWATI, $status['status']);
        $this->assertDatabaseMissing('master_program', ['kode' => '01.01.01']);

        // Paksa tetap boleh (tombol manual tetap berfungsi).
        $paksa = $auto->jalankan(paksa: true);
        $this->assertSame(ArkasAutoSyncService::STATUS_SUKSES, $paksa['status']);
        $this->assertDatabaseHas('master_program', ['kode' => '01.01.01']);
    }

    public function test_pembersihan_hanya_menghapus_referensi_tidak_dipakai_dan_menandai_yang_dipakai(): void
    {
        $ta = TahunAnggaran::create(['tahun' => 2027, 'pagu_total' => 100, 'is_active' => true, 'status_pengesahan' => 'Draft']);
        [$program, $rekening, $barang] = $this->dataWajar(2027);
        $this->buatSnapshot(program: $program, rekening: $rekening, barang: $barang);

        // Program usang: satu dipakai item, satu tidak.
        $programUsangDipakai = MasterProgram::create(['kode' => '98.98.98', 'nama' => 'Usang Dipakai', 'program' => 'P', 'sub_program' => 'S', 'standar_snp' => 'P', 'level' => 4]);
        $programUsangKosong = MasterProgram::create(['kode' => '97.97.97', 'nama' => 'Usang Kosong', 'program' => 'P', 'sub_program' => 'S', 'standar_snp' => 'P', 'level' => 4]);

        // Rekening usang: satu dipakai, satu tidak (yang tidak dipakai juga
        // tidak punya katalog yang menunjuknya).
        $rekeningUsangDipakai = MasterKodeRekening::create(['kode' => '5.1.02.09.98.0001', 'nama' => 'Rek Usang Dipakai', 'kategori_belanja' => 'BARANG_JASA']);
        $rekeningUsangKosong = MasterKodeRekening::create(['kode' => '5.1.02.09.98.0002', 'nama' => 'Rek Usang Kosong', 'kategori_belanja' => 'BARANG_JASA']);

        // Katalog: satu usang dipakai, satu usang kosong, satu tahun lama.
        $barangUsangDipakai = KodeBarang::create(['kode' => 'OLD-1', 'id_barang_arkas' => 'OLD-1', 'nama' => 'Barang Usang Dipakai', 'satuan_default' => 'Pcs', 'harga_acuan' => 1000, 'tahun' => 2027, 'sumber' => 'arkas']);
        $barangUsangKosong = KodeBarang::create(['kode' => 'OLD-2', 'id_barang_arkas' => 'OLD-2', 'nama' => 'Barang Usang Kosong', 'satuan_default' => 'Pcs', 'harga_acuan' => 1000, 'tahun' => 2027, 'sumber' => 'arkas']);
        $barangTahunLama = KodeBarang::create(['kode' => 'OLD-2026', 'id_barang_arkas' => 'OLD-2026', 'nama' => 'Barang Katalog 2026', 'satuan_default' => 'Pcs', 'harga_acuan' => 1000, 'tahun' => 2026, 'sumber' => 'arkas']);

        $item = $this->item($ta, $programUsangDipakai, $rekeningUsangDipakai, $barangUsangDipakai);

        $status = app(ArkasAutoSyncService::class)->jalankan();

        $this->assertSame(ArkasAutoSyncService::STATUS_SUKSES, $status['status']);
        $hasil = $status['bersih'];
        $this->assertFalse($hasil['dilewati_sumber'], 'snapshot dianggap wajar');
        $this->assertGreaterThanOrEqual(1, $hasil['program'], 'program usang kosong dihapus');
        $this->assertGreaterThanOrEqual(1, $hasil['rekening'], 'rekening usang kosong dihapus');
        $this->assertGreaterThanOrEqual(1, $hasil['barang'], 'barang usang kosong dihapus');
        $this->assertSame(3, $hasil['dilewati_dipakai'], 'program, rekening, dan barang yang dipakai tidak dihapus');

        // Referensi yang masih ada di ARKAS tetap ada.
        $this->assertDatabaseHas('master_program', ['kode' => '90.01.01.01']);
        $this->assertDatabaseHas('kode_barang', ['id_barang_arkas' => 'DUMMY-01']);

        $this->assertDatabaseMissing('master_program', ['id' => $programUsangKosong->id]);
        $this->assertDatabaseHas('master_program', ['id' => $programUsangDipakai->id]);
        $this->assertDatabaseMissing('master_kode_rekening', ['id' => $rekeningUsangKosong->id]);
        $this->assertDatabaseHas('master_kode_rekening', ['id' => $rekeningUsangDipakai->id]);
        $this->assertDatabaseMissing('kode_barang', ['id' => $barangUsangKosong->id]);
        $this->assertDatabaseHas('kode_barang', ['id' => $barangUsangDipakai->id]);
        $this->assertDatabaseHas('kode_barang', ['id' => $barangTahunLama->id]);

        // Item RKAS tetap utuh dan ditandai untuk ditinjau (harga tidak berubah).
        $item->refresh();
        $this->assertTrue((bool) $item->perlu_tinjau);
        $this->assertNotEmpty($item->catatan_referensi);
        $this->assertSame('Item uji', $item->uraian);
        $this->assertSame(1000.0, (float) $item->jumlah);
        $this->assertDatabaseHas('audit_logs', ['action' => 'arkas.bersih-referensi']);
    }

    public function test_master_barang_default_menampilkan_tahun_referensi_aktif(): void
    {
        TahunAnggaran::create(['tahun' => 2027, 'referensi_tahun' => 2027, 'pagu_total' => 100, 'is_active' => true, 'status_pengesahan' => 'Draft']);
        KodeBarang::create(['kode' => 'LAMA', 'nama' => 'Barang Katalog Lama', 'satuan_default' => 'Pcs', 'harga_acuan' => 1000, 'tahun' => 2026, 'sumber' => 'arkas']);
        KodeBarang::create(['kode' => 'BARU', 'nama' => 'Barang Katalog Terbaru', 'satuan_default' => 'Pcs', 'harga_acuan' => 1000, 'tahun' => 2027, 'sumber' => 'arkas']);
        KodeBarang::create(['kode' => 'MANUAL', 'nama' => 'Barang Entri Manual', 'satuan_default' => 'Pcs', 'harga_acuan' => 1000, 'tahun' => null, 'sumber' => 'custom']);

        $user = $this->user();

        $this->actingAs($user)->get(route('master.barang'))
            ->assertOk()
            ->assertSee('Barang Katalog Terbaru')
            ->assertDontSee('Barang Katalog Lama')
            ->assertSee('Barang Entri Manual');

        $this->actingAs($user)->get(route('master.barang', ['tahun' => 'semua']))
            ->assertOk()
            ->assertSee('Barang Katalog Terbaru')
            ->assertSee('Barang Katalog Lama')
            ->assertSee('Barang Entri Manual');

        $this->actingAs($user)->get(route('master.barang', ['tahun' => 'manual']))
            ->assertOk()
            ->assertSee('Barang Entri Manual')
            ->assertDontSee('Barang Katalog Terbaru');
    }

    public function test_status_endpoint_memuat_blok_auto_dan_toggle_tersimpan(): void
    {
        TahunAnggaran::create(['tahun' => 2027, 'pagu_total' => 100, 'is_active' => true, 'status_pengesahan' => 'Draft']);
        $this->snapshotSederhana(2027);
        $user = $this->user();

        $this->actingAs($user)->getJson(route('pengaturan.arkas.status'))
            ->assertOk()
            ->assertJsonPath('auto.aktif', true);

        $this->actingAs($user)->postJson(route('pengaturan.arkas.auto'), ['aktif' => 0])
            ->assertOk()
            ->assertJsonPath('auto.aktif', false);

        $this->assertFalse(app(ArkasAutoSyncService::class)->aktif());

        $this->actingAs($user)->getJson(route('pengaturan.arkas.status'))
            ->assertOk()
            ->assertJsonPath('auto.aktif', false);

        $this->actingAs($user)->postJson(route('pengaturan.arkas.auto'), ['aktif' => 1])
            ->assertOk()
            ->assertJsonPath('auto.aktif', true);
    }

    public function test_perintah_artisan_sinkron_otomatis_menulis_status_dan_menerapkan(): void
    {
        TahunAnggaran::create(['tahun' => 2027, 'pagu_total' => 100, 'is_active' => true, 'status_pengesahan' => 'Draft']);
        $this->snapshotSederhana(2027);

        $this->artisan('arkas:sinkron-otomatis', [
            '--sumber-mtime' => '1700000000',
            '--sumber-size' => '123456',
        ])->assertExitCode(0);

        $status = json_decode((string) file_get_contents($this->berkasStatus), true);
        $this->assertSame('sukses', $status['status']);
        $this->assertSame(1700000000, $status['sumber_mtime']);
        $this->assertSame(123456, $status['sumber_size']);
        $this->assertDatabaseHas('master_program', ['kode' => '01.01.01']);
    }

    public function test_sinkron_manual_menjalankan_pembersihan_dengan_cadangan(): void
    {
        TahunAnggaran::create(['tahun' => 2027, 'pagu_total' => 100, 'is_active' => true, 'status_pengesahan' => 'Draft']);
        [$program, $rekening, $barang] = $this->dataWajar(2027);
        $this->buatSnapshot(program: $program, rekening: $rekening, barang: $barang);

        $usang = MasterProgram::create(['kode' => '96.96.96', 'nama' => 'Usang Kosong', 'program' => 'P', 'sub_program' => 'S', 'standar_snp' => 'P', 'level' => 4]);
        $user = $this->user();

        $this->actingAs($user)->postJson(route('pengaturan.arkas.sinkron'), [
            'tahun' => 2027,
            'konfirmasi_tahun' => 1,
        ])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonStructure(['hasil', 'bersih', 'backup'])
            ->assertJsonPath('bersih.dilewati_sumber', false);

        $this->assertDatabaseMissing('master_program', ['id' => $usang->id]);
        $this->assertDatabaseHas('master_program', ['kode' => '90.01.01.01']);
    }

    public function test_hapus_master_yang_masih_dipakai_item_ditolak(): void
    {
        $ta = TahunAnggaran::create(['tahun' => 2027, 'pagu_total' => 100, 'is_active' => true, 'status_pengesahan' => 'Draft']);
        $program = MasterProgram::create(['kode' => '01.01.01', 'nama' => 'Dipakai', 'program' => 'P', 'sub_program' => 'S', 'standar_snp' => 'P', 'level' => 4]);
        $rekening = MasterKodeRekening::create(['kode' => '5.1.02.01.01.0024', 'nama' => 'Rek Dipakai', 'kategori_belanja' => 'BARANG_JASA']);
        $barang = KodeBarang::create(['kode' => 'B001', 'nama' => 'Barang Dipakai', 'satuan_default' => 'Pcs', 'harga_acuan' => 1000, 'tahun' => 2027, 'sumber' => 'arkas']);
        $this->item($ta, $program, $rekening, $barang);

        $user = $this->user();
        $this->actingAs($user);

        $this->delete(route('master.program.destroy', $program->id))->assertSessionHasErrors('error');
        $this->delete(route('master.rekening.destroy', $rekening->id))->assertSessionHasErrors('error');
        $this->delete(route('master.barang.destroy', $barang->id))->assertSessionHasErrors('error');

        $this->assertDatabaseHas('master_program', ['id' => $program->id]);
        $this->assertDatabaseHas('master_kode_rekening', ['id' => $rekening->id]);
        $this->assertDatabaseHas('kode_barang', ['id' => $barang->id]);
    }

    public function test_galat_sinkron_disanitasi_dan_pesan_mentah_tetap_di_log(): void
    {
        $mentah = <<<'ERR'
SQLSTATE[HY000]: General error: 1 no such column: batas_atas (SQL: select "id", "nama" from "ref_acuan_barang" where "batas_atas" > 0 and PRAGMA key = "rahasia123")
Stack trace:
#0 C:\Users\yudhi\AppData\Local\KARSA\vendor\arkas.php(12): throw new Exception()
Dikirim ke operator@sekolah.id
ERR;

        $sinkron = $this->createMock(ArkasMasterSyncService::class);
        $sinkron->method('snapshotAda')->willReturn(true);
        $sinkron->method('tahunReferensiTerdeteksi')->willThrowException(new RuntimeException($mentah));
        $this->app->instance(ArkasMasterSyncService::class, $sinkron);

        Log::spy();
        $status = app(ArkasAutoSyncService::class)->jalankan();

        $this->assertSame(ArkasAutoSyncService::STATUS_GAGAL, $status['status']);
        $this->assertMatchesRegularExpression('/data RKAS tidak diubah/i', $status['pesan']);
        $this->assertSame('no such column: batas_atas', $status['error_ringkas']);
        $this->assertStringContainsString('Versi KARSA', $status['penyebab_ringkas']);
        $this->assertGreaterThanOrEqual(2, count($status['langkah_ringkas']));

        $tersimpan = json_encode(app(ArkasAutoSyncService::class)->status(), JSON_UNESCAPED_UNICODE);
        $this->assertStringNotContainsString('rahasia123', $tersimpan);
        $this->assertStringNotContainsString('PRAGMA key', $tersimpan);
        $this->assertStringNotContainsString('C:\\\\Users', $tersimpan);
        $this->assertStringNotContainsString('operator@sekolah.id', $tersimpan);
        $this->assertStringNotContainsString('Stack trace', $tersimpan);

        Log::shouldHaveReceived('warning')
            ->once()
            ->withArgs(static function ($pesan, $konteks): bool {
                $mentahDiLog = $konteks['error'] ?? '';

                return $pesan === 'Sinkron otomatis ARKAS gagal'
                    && str_contains($mentahDiLog, 'no such column: batas_atas')
                    && str_contains($mentahDiLog, 'rahasia123')
                    && str_contains($mentahDiLog, 'C:\\Users\\yudhi');
            });
    }

    public function test_galat_snapshot_agak_pesan_bersih_dan_status_endpoint_membawanya(): void
    {
        $mentah = 'SQLSTATE[HY000]: General error: 5 database is locked (file: C:\\Users\\yudhi\\AppData\\Local\\KARSA\\composer.json)';

        $status = app(ArkasAutoSyncService::class)->jalankan(jejak: ['snapshot_gagal' => $mentah]);

        $this->assertSame(ArkasAutoSyncService::STATUS_GAGAL, $status['status']);
        $this->assertSame('database is locked', $status['error_ringkas']);
        $this->assertStringContainsString('sedang dipakai aplikasi lain', $status['penyebab_ringkas']);

        $tersimpan = json_encode(app(ArkasAutoSyncService::class)->status(), JSON_UNESCAPED_UNICODE);
        $this->assertStringNotContainsString('C:\\\\Users', $tersimpan);
        $this->assertStringNotContainsString('composer.json', $tersimpan);

        $user = $this->user();
        $this->actingAs($user)->getJson(route('pengaturan.arkas.status'))
            ->assertOk()
            ->assertJsonPath('auto.status', 'gagal')
            ->assertJsonPath('auto.error_ringkas', 'database is locked');
    }

    public function test_banner_gagal_menampilkan_penjelasan_awam_tanpa_detail_mentah(): void
    {
        $mentah = 'no such column: batas_atas di C:\\Users\\yudhi\\AppData\\Local\\KARSA\\app.php untuk operator@sekolah.id';
        file_put_contents($this->berkasStatus, json_encode([
            'aktif' => true,
            'status' => 'gagal',
            'pesan' => 'Sinkron otomatis gagal dan data RKAS tidak diubah. Buka Pengaturan → Sinkron ARKAS untuk mencoba manual.',
            'penyebab_ringkas' => 'Versi KARSA dan salinan referensi ARKAS belum cocok.',
            'langkah_ringkas' => ['Tutup KARSA sepenuhnya, lalu buka kembali.', 'Buka Pengaturan → Sinkron ARKAS.'],
            'error_ringkas' => 'no such column: batas_atas',
        ], JSON_UNESCAPED_UNICODE));

        $user = $this->user();
        $this->actingAs($user)->get(route('dashboard.index'))
            ->assertOk()
            ->assertSee('Sinkron otomatis ARKAS gagal')
            ->assertSee('Data RKAS Anda tidak diubah.')
            ->assertSee('Penyebab:')
            ->assertSee('Detail teknis (untuk teknisi)')
            ->assertSee('no such column: batas_atas')
            ->assertDontSee($mentah)
            ->assertDontSee('operator@sekolah.id');

        // Halaman Sinkron ARKAS menyematkan status lengkap lewat @json;
        // pastikan detail mentah tidak ikut terbawa ke dalam halaman ini.
        $this->actingAs($user)->get(route('pengaturan.arkas'))
            ->assertOk()
            ->assertSee('Sinkron Otomatis Saat Aplikasi Dibuka')
            ->assertSee('Data RKAS Anda tidak diubah.')
            ->assertSee('no such column: batas_atas')
            ->assertDontSee($mentah)
            ->assertDontSee('operator@sekolah.id');
    }
}
