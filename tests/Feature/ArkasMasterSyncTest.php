<?php

namespace Tests\Feature;

use App\Models\JenisBelanja;
use App\Models\KodeBarang;
use App\Models\MasterKodeRekening;
use App\Models\MasterProgram;
use App\Models\RkasItem;
use App\Models\TahunAnggaran;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ArkasMasterSyncTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = false;

    private string $snapshotPath;

    protected function setUp(): void
    {
        parent::setUp();

        $this->snapshotPath = storage_path('app/testing-arkas-snapshot.sqlite');
        @unlink($this->snapshotPath);
        Config::set('database.connections.arkas.database', $this->snapshotPath);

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

    private function user(): User
    {
        return User::factory()->create();
    }

    public function test_pratinjau_meminta_konfirmasi_bila_tahun_berbeda(): void
    {
        TahunAnggaran::create(['tahun' => 2026, 'pagu_total' => 100, 'is_active' => true, 'status_pengesahan' => 'Draft']);
        $this->buatSnapshot(
            program: [
                ['id_ref_kode' => 1, 'id_kode' => '01', 'parent_kode' => null, 'uraian_kode' => 'Program A', 'id_level_kode' => 1, 'bentuk_pendidikan_id' => 5, 'sumber_dana_id' => 1, 'tahun' => 2027, 'expired_date' => null],
                ['id_ref_kode' => 2, 'id_kode' => '01.01', 'parent_kode' => 1, 'uraian_kode' => 'Sub A', 'id_level_kode' => 2, 'bentuk_pendidikan_id' => 5, 'sumber_dana_id' => 1, 'tahun' => 2027, 'expired_date' => null],
                ['id_ref_kode' => 3, 'id_kode' => '01.01.01.', 'parent_kode' => 2, 'uraian_kode' => 'Kegiatan A', 'id_level_kode' => 3, 'bentuk_pendidikan_id' => 5, 'sumber_dana_id' => 1, 'tahun' => 2027, 'expired_date' => null],
            ],
            rekening: [['kode_rekening' => '5.1.02.01.01.0024', 'rekening' => 'ATK', 'tahun' => 2027]],
            barang: [['id_barang' => 'B001', 'kode_rekening' => '5.1.02.01.01.0024', 'nama_barang' => 'Kertas', 'satuan' => 'Rim', 'kode_belanja' => '', 'harga_barang' => 50000, 'batas_bawah' => 45000, 'batas_atas' => 55000, 'kategori_id' => '1', 'tahun' => 2027]],
        );

        $res = $this->actingAs($this->user())->postJson(route('pengaturan.arkas.pratinjau'), ['tahun' => 2027, 'sumber_dana_id' => 1]);
        $res->assertOk()->assertJsonPath('ok', true);
        $res->assertJsonPath('data.butuh_konfirmasi_tahun', true);
        $res->assertJsonPath('data.referensi_lebih_baru', true);
        $res->assertJsonPath('data.tahun_aktif_karsa', 2026);
    }

    public function test_sinkron_tolak_beda_tahun_tanpa_konfirmasi(): void
    {
        TahunAnggaran::create(['tahun' => 2026, 'pagu_total' => 100, 'is_active' => true, 'status_pengesahan' => 'Draft']);
        $this->buatSnapshot(program: [], rekening: [['kode_rekening' => '5.1.02.01.01.0024', 'rekening' => 'ATK', 'tahun' => 2027]], barang: []);

        $res = $this->actingAs($this->user())->postJson(route('pengaturan.arkas.sinkron'), [
            'tahun' => 2027, 'sumber_dana_id' => 1, 'konfirmasi_tahun' => false,
        ]);

        $res->assertStatus(422);
        $this->assertStringContainsString('berbeda', $res->json('message'));
        $this->assertDatabaseMissing('master_kode_rekening', ['kode' => '5.1.02.01.01.0024']);
        $this->assertDatabaseMissing('audit_logs', ['action' => 'arkas.sinkron']);
    }

    public function test_sinkron_tambah_update_tanpa_hapus_dan_jaga_custom_barang_rkas(): void
    {
        $ta = TahunAnggaran::create(['tahun' => 2027, 'pagu_total' => 100, 'is_active' => true, 'status_pengesahan' => 'Draft']);
        $prog = MasterProgram::create(['kode' => '01.01.01', 'nama' => 'Lama', 'program' => 'P', 'sub_program' => 'S', 'standar_snp' => 'P', 'level' => 4]);
        $rek = MasterKodeRekening::create(['kode' => '5.1.02.01.01.0024', 'nama' => 'Lama ATK', 'kategori_belanja' => 'BARANG_JASA']);
        $barangCustom = KodeBarang::create(['kode' => 'CUST1', 'id_barang_arkas' => null, 'nama' => 'Barang Custom Sekolah', 'satuan_default' => 'Pcs', 'harga_acuan' => 1000, 'sumber' => 'custom']);
        $barangArkas = KodeBarang::create(['kode' => 'B001', 'id_barang_arkas' => 'B001', 'nama' => 'Kertas Lama', 'satuan_default' => 'Rim', 'harga_acuan' => 1000, 'sumber' => 'arkas']);

        RkasItem::create([
            'tahun_anggaran_id' => $ta->id,
            'master_program_id' => $prog->id,
            'master_kode_rekening_id' => $rek->id,
            'kode_barang_id' => $barangCustom->id,
            'uraian' => 'Uraian tetap',
            'volume' => 1,
            'satuan' => 'Pcs',
            'harga_satuan' => 1000,
            'jumlah' => 1000,
        ]);

        $this->buatSnapshot(
            program: [
                ['id_ref_kode' => 1, 'id_kode' => '01', 'parent_kode' => null, 'uraian_kode' => 'Program Baru', 'id_level_kode' => 1, 'bentuk_pendidikan_id' => 5, 'sumber_dana_id' => 1, 'tahun' => 2027, 'expired_date' => null],
                ['id_ref_kode' => 2, 'id_kode' => '01.01', 'parent_kode' => 1, 'uraian_kode' => 'Sub Baru', 'id_level_kode' => 2, 'bentuk_pendidikan_id' => 5, 'sumber_dana_id' => 1, 'tahun' => 2027, 'expired_date' => null],
                ['id_ref_kode' => 3, 'id_kode' => '01.01.01.', 'parent_kode' => 2, 'uraian_kode' => 'Kegiatan Baru', 'id_level_kode' => 3, 'bentuk_pendidikan_id' => 5, 'sumber_dana_id' => 1, 'tahun' => 2027, 'expired_date' => null],
                ['id_ref_kode' => 4, 'id_kode' => '01.01.02.', 'parent_kode' => 2, 'uraian_kode' => 'Kegiatan Tambahan', 'id_level_kode' => 3, 'bentuk_pendidikan_id' => 5, 'sumber_dana_id' => 1, 'tahun' => 2027, 'expired_date' => null],
            ],
            rekening: [
                ['kode_rekening' => '5.1.02.01.01.0024', 'rekening' => 'ATK Baru', 'tahun' => 2027],
                ['kode_rekening' => '5.1.02.02.01.0001', 'rekening' => 'Honor Baru', 'tahun' => 2027],
            ],
            barang: [
                ['id_barang' => 'B001', 'kode_rekening' => '5.1.02.01.01.0024', 'nama_barang' => 'Kertas Baru', 'satuan' => 'Rim', 'kode_belanja' => 'KB', 'harga_barang' => 55000, 'batas_bawah' => 50000, 'batas_atas' => 60000, 'kategori_id' => '1', 'tahun' => 2027],
                ['id_barang' => 'B002', 'kode_rekening' => '5.1.02.01.01.0024', 'nama_barang' => 'Pulpen', 'satuan' => 'Pcs', 'kode_belanja' => 'KB', 'harga_barang' => 5000, 'batas_bawah' => 4000, 'batas_atas' => 6000, 'kategori_id' => '1', 'tahun' => 2027],
            ],
        );

        $res = $this->actingAs($this->user())->postJson(route('pengaturan.arkas.sinkron'), [
            'tahun' => 2027, 'sumber_dana_id' => 1, 'konfirmasi_tahun' => false,
        ]);

        $this->getJson(route('pengaturan.arkas.status'))->assertOk();
        $res->assertOk();
        $res->assertJsonPath('ok', true);
        $this->assertDatabaseHas('master_program', ['kode' => '01.01.01', 'nama' => 'Kegiatan Baru']);
        $this->assertDatabaseHas('master_program', ['kode' => '01.01.02', 'nama' => 'Kegiatan Tambahan']);
        $this->assertDatabaseHas('master_kode_rekening', ['kode' => '5.1.02.01.01.0024', 'nama' => 'ATK Baru']);
        $this->assertDatabaseHas('master_kode_rekening', ['kode' => '5.1.02.02.01.0001']);
        $this->assertDatabaseHas('kode_barang', ['id_barang_arkas' => 'B001', 'nama' => 'Kertas Baru']);
        $this->assertDatabaseHas('kode_barang', ['id_barang_arkas' => 'B002', 'nama' => 'Pulpen']);

        // Custom barang & RKAS tidak disentuh.
        $this->assertDatabaseHas('kode_barang', ['id' => $barangCustom->id, 'nama' => 'Barang Custom Sekolah']);
        $this->assertDatabaseHas('rkas_item', ['uraian' => 'Uraian tetap', 'kode_barang_id' => $barangCustom->id]);
        $this->assertSame(1, $res->json('hasil.barang.dilewati_tanpa_id'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'arkas.sinkron']);
    }

    public function test_baris_kedaluwarsa_sumber_dana_lain_dan_tahun_lain_diabaikan(): void
    {
        TahunAnggaran::create(['tahun' => 2027, 'pagu_total' => 100, 'is_active' => true, 'status_pengesahan' => 'Draft']);

        $this->buatSnapshot(
            program: [
                ['id_ref_kode' => 1, 'id_kode' => '02', 'parent_kode' => null, 'uraian_kode' => 'Standar Proses', 'id_level_kode' => 1, 'bentuk_pendidikan_id' => 5, 'sumber_dana_id' => 1, 'tahun' => 2027, 'expired_date' => null],
                ['id_ref_kode' => 2, 'id_kode' => '02.02', 'parent_kode' => 1, 'uraian_kode' => 'Perpustakaan', 'id_level_kode' => 2, 'bentuk_pendidikan_id' => 5, 'sumber_dana_id' => 1, 'tahun' => 2027, 'expired_date' => null],
                ['id_ref_kode' => 3, 'id_kode' => '02.02.01.', 'parent_kode' => 2, 'uraian_kode' => 'Kegiatan Sah', 'id_level_kode' => 3, 'bentuk_pendidikan_id' => 5, 'sumber_dana_id' => 1, 'tahun' => 2027, 'expired_date' => null],
                ['id_ref_kode' => 4, 'id_kode' => '02.02.98.', 'parent_kode' => 2, 'uraian_kode' => 'Kegiatan Kedaluwarsa', 'id_level_kode' => 3, 'bentuk_pendidikan_id' => 5, 'sumber_dana_id' => 1, 'tahun' => 2027, 'expired_date' => '2025-01-01 00:00:00.000'],
                ['id_ref_kode' => 5, 'id_kode' => '02.02.97.', 'parent_kode' => 2, 'uraian_kode' => 'Kegiatan Sumber Lain', 'id_level_kode' => 3, 'bentuk_pendidikan_id' => 5, 'sumber_dana_id' => 2, 'tahun' => 2027, 'expired_date' => null],
                ['id_ref_kode' => 6, 'id_kode' => '02.02.96.', 'parent_kode' => 2, 'uraian_kode' => 'Kegiatan Tahun Lain', 'id_level_kode' => 3, 'bentuk_pendidikan_id' => 5, 'sumber_dana_id' => 1, 'tahun' => 2026, 'expired_date' => null],
                ['id_ref_kode' => 7, 'id_kode' => '02.02.95.', 'parent_kode' => 2, 'uraian_kode' => 'Kegiatan Jenjang Lain', 'id_level_kode' => 3, 'bentuk_pendidikan_id' => 6, 'sumber_dana_id' => 1, 'tahun' => 2027, 'expired_date' => null],
            ],
            rekening: [
                ['kode_rekening' => '5.1.02.09.99.0001', 'rekening' => 'Rekening Sah', 'tahun' => 2027],
                ['kode_rekening' => '5.1.02.09.99.0002', 'rekening' => 'Rekening Tahun Lain', 'tahun' => 2026],
            ],
            barang: [
                ['id_barang' => 'SAH-1', 'kode_rekening' => '5.1.02.09.99.0001', 'nama_barang' => 'Barang Sah', 'satuan' => 'Rim', 'kode_belanja' => 'KB', 'harga_barang' => 1000, 'batas_bawah' => 900, 'batas_atas' => 1100, 'kategori_id' => '1', 'tahun' => 2027],
                ['id_barang' => 'LAIN-1', 'kode_rekening' => '5.1.02.09.99.0002', 'nama_barang' => 'Barang Tahun Lain', 'satuan' => 'Rim', 'kode_belanja' => 'KB', 'harga_barang' => 1000, 'batas_bawah' => 900, 'batas_atas' => 1100, 'kategori_id' => '1', 'tahun' => 2026],
            ],
        );

        $res = $this->actingAs($this->user())->postJson(route('pengaturan.arkas.sinkron'), [
            'tahun' => 2027, 'sumber_dana_id' => 1,
        ]);

        $res->assertOk()->assertJsonPath('ok', true);
        $this->assertDatabaseHas('master_program', ['kode' => '02.02.01', 'nama' => 'Kegiatan Sah']);
        $this->assertDatabaseMissing('master_program', ['kode' => '02.02.98']);
        $this->assertDatabaseMissing('master_program', ['kode' => '02.02.97']);
        $this->assertDatabaseMissing('master_program', ['kode' => '02.02.96']);
        $this->assertDatabaseMissing('master_program', ['kode' => '02.02.95']);
        $this->assertDatabaseHas('master_kode_rekening', ['kode' => '5.1.02.09.99.0001']);
        $this->assertDatabaseMissing('master_kode_rekening', ['kode' => '5.1.02.09.99.0002']);
        $this->assertDatabaseHas('kode_barang', ['id_barang_arkas' => 'SAH-1']);
        $this->assertDatabaseMissing('kode_barang', ['id_barang_arkas' => 'LAIN-1']);
    }

    public function test_barang_dengan_rekening_di_luar_master_sekolah_dilewati(): void
    {
        TahunAnggaran::create(['tahun' => 2027, 'pagu_total' => 100, 'is_active' => true, 'status_pengesahan' => 'Draft']);
        MasterKodeRekening::create(['kode' => '5.1.02.01.01.0024', 'nama' => 'ATK', 'kategori_belanja' => 'BARANG_JASA']);

        $this->buatSnapshot(
            program: [],
            rekening: [],
            barang: [
                ['id_barang' => 'SEKOLAH-1', 'kode_rekening' => '5.1.02.01.01.0024', 'nama_barang' => 'Kertas HVS A4', 'satuan' => 'Rim', 'kode_belanja' => 'KB', 'harga_barang' => 50000, 'batas_bawah' => 45000, 'batas_atas' => 55000, 'kategori_id' => '1', 'tahun' => 2027],
                ['id_barang' => 'OPD-1', 'kode_rekening' => '5.2.02.02.01.0006', 'nama_barang' => 'Mobil Pemadam Kebakaran', 'satuan' => 'Unit', 'kode_belanja' => 'BM', 'harga_barang' => 900000000, 'batas_bawah' => 0, 'batas_atas' => 950000000, 'kategori_id' => '2', 'tahun' => 2027],
            ],
        );

        $res = $this->actingAs($this->user())->postJson(route('pengaturan.arkas.sinkron'), [
            'tahun' => 2027, 'sumber_dana_id' => 1,
        ]);

        $res->assertOk()->assertJsonPath('ok', true);
        $this->assertDatabaseHas('kode_barang', ['id_barang_arkas' => 'SEKOLAH-1', 'nama' => 'Kertas HVS A4']);
        $this->assertDatabaseMissing('kode_barang', ['id_barang_arkas' => 'OPD-1']);
        $this->assertSame(1, $res->json('hasil.barang.dilewati_rekening'));
    }

    public function test_sinkron_kedua_kali_tidak_mengubah_apa_apa(): void
    {
        TahunAnggaran::create(['tahun' => 2027, 'pagu_total' => 100, 'is_active' => true, 'status_pengesahan' => 'Draft']);
        MasterKodeRekening::create(['kode' => '5.1.02.01.01.0024', 'nama' => 'ATK', 'kategori_belanja' => 'BARANG_JASA']);

        $this->buatSnapshot(
            program: [],
            rekening: [],
            barang: [
                ['id_barang' => 'SEKOLAH-1', 'kode_rekening' => '5.1.02.01.01.0024', 'nama_barang' => 'Kertas HVS A4', 'satuan' => 'Rim', 'kode_belanja' => 'KB', 'harga_barang' => 50000, 'batas_bawah' => 45000, 'batas_atas' => 55000, 'kategori_id' => '1', 'tahun' => 2027],
            ],
        );

        $user = $this->user();
        $this->actingAs($user)->postJson(route('pengaturan.arkas.sinkron'), ['tahun' => 2027, 'sumber_dana_id' => 1])
            ->assertOk()
            ->assertJsonPath('hasil.barang.baru', 1);

        $kedua = $this->actingAs($user)->postJson(route('pengaturan.arkas.sinkron'), ['tahun' => 2027, 'sumber_dana_id' => 1]);
        $kedua->assertOk();
        $kedua->assertJsonPath('hasil.barang.baru', 0);
        $kedua->assertJsonPath('hasil.barang.diperbarui', 0);
        $kedua->assertJsonPath('hasil.barang.tidak_berubah', 1);
    }
}
