<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\KodeBarang;
use App\Models\PengaturanSekolah;
use App\Models\RkasItem;
use App\Models\TahunAnggaran;
use App\Models\User;
use App\Rules\MaksimalSetengahPagu;
use App\Services\BackupService;
use App\Services\KesiapanRkasService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;

class PengaturanController extends Controller
{
    private function resolveTahun(Request $request, bool $allowQuery = false): ?TahunAnggaran
    {
        if ($allowQuery && $request->filled('tahun')) {
            $ta = TahunAnggaran::where('tahun', (int) $request->tahun)->first();
            if ($ta) {
                return $ta;
            }
        }

        $active = TahunAnggaran::where('is_active', true)->first();
        if ($active) {
            return $active;
        }

        // Self-healing: 0 TA aktif ditemukan tapi ada data — aktifkan TA terbaru (tahun terbesar)
        $latest = TahunAnggaran::orderBy('tahun', 'desc')->first();
        if ($latest) {
            DB::transaction(function () use ($latest) {
                TahunAnggaran::where('id', '!=', $latest->id)->update(['is_active' => false]);
                $latest->update(['is_active' => true]);
            });
            AuditLog::create([
                'user_id' => auth()->id(),
                'action' => 'tahun.auto-fix',
                'auditable_type' => TahunAnggaran::class,
                'auditable_id' => $latest->id,
                'description' => "Auto-fix: tidak ada TA aktif, aktifkan TA {$latest->tahun} otomatis (tahun terbaru)",
                'old_values' => ['is_active' => false],
                'new_values' => ['tahun' => $latest->tahun, 'is_active' => true],
            ]);

            return $latest->fresh();
        }

        return TahunAnggaran::where('tahun', 2026)->first()
            ?? TahunAnggaran::first();
    }

    public function index(Request $request)
    {
        return redirect()->route('pengaturan.profil');
    }

    public function indexProfil(Request $request)
    {
        $sekolah = PengaturanSekolah::first() ?? new PengaturanSekolah;
        $tahunAnggaran = $this->resolveTahun($request, true) ?? new TahunAnggaran(['tahun' => 2026]);
        $daftarTahun = TahunAnggaran::orderBy('tahun', 'desc')->get();
        $user = auth()->user();

        return view('pengaturan.profil', compact('sekolah', 'tahunAnggaran', 'daftarTahun', 'user'));
    }

    public function indexAkun(Request $request)
    {
        $sekolah = PengaturanSekolah::first() ?? new PengaturanSekolah;
        $tahunAnggaran = $this->resolveTahun($request, true) ?? new TahunAnggaran(['tahun' => 2026]);
        $daftarTahun = TahunAnggaran::orderBy('tahun', 'desc')->get();
        $user = auth()->user();

        return view('pengaturan.akun', compact('sekolah', 'tahunAnggaran', 'daftarTahun', 'user'));
    }

    public function indexPagu(Request $request)
    {
        $sekolah = PengaturanSekolah::first() ?? new PengaturanSekolah;
        $tahunAnggaran = $this->resolveTahun($request, true) ?? new TahunAnggaran(['tahun' => 2026]);
        $daftarTahun = TahunAnggaran::orderBy('tahun', 'desc')->get();
        $user = auth()->user();
        $kesiapan = (new KesiapanRkasService($tahunAnggaran))->evaluasi();

        return view('pengaturan.pagu', compact('sekolah', 'tahunAnggaran', 'daftarTahun', 'user', 'kesiapan'));
    }

    public function indexStatus(Request $request)
    {
        // Halaman Status RKAS sudah digabung ke tab "Pagu & Status RKAS".
        return redirect()->route('pengaturan.pagu', array_filter(['tahun' => $request->input('tahun')]));
    }

    public function indexTahun(Request $request)
    {
        $sekolah = PengaturanSekolah::first() ?? new PengaturanSekolah;
        $tahunAnggaran = $this->resolveTahun($request, true) ?? new TahunAnggaran(['tahun' => 2026]);
        $daftarTahun = TahunAnggaran::orderBy('tahun', 'desc')->get();
        $user = auth()->user();

        // Jumlah katalog per tahun referensi: dipakai halaman Tahun Anggaran
        // untuk menandai TA yang katalognya belum disinkronkan dari ARKAS.
        $katalogTahun = KodeBarang::query()
            ->whereNotNull('tahun')
            ->selectRaw('tahun, count(*) as jumlah')
            ->groupBy('tahun')
            ->pluck('jumlah', 'tahun');

        return view('pengaturan.tahun', compact('sekolah', 'tahunAnggaran', 'daftarTahun', 'user', 'katalogTahun'));
    }

    public function updateSekolah(Request $request)
    {
        $validated = $request->validate([
            'npsn' => 'nullable|string|max:20',
            'nama_sekolah' => 'required|string|max:150',
            'nama_kepala_sekolah' => 'nullable|string|max:150',
            'nip_kepala_sekolah' => 'nullable|string|max:50',
            'nama_bendahara' => 'nullable|string|max:150',
            'nip_bendahara' => 'nullable|string|max:50',
            'status_sekolah' => 'required|in:negeri,swasta',
            'alamat' => 'nullable|string|max:255',
            'desa_kelurahan' => 'nullable|string|max:100',
            'kecamatan' => 'nullable|string|max:100',
            'kabupaten_kota' => 'nullable|string|max:100',
            'provinsi' => 'nullable|string|max:100',
        ]);

        PengaturanSekolah::updateOrCreate(['id' => 1], $validated);

        return redirect()->route('pengaturan.profil')->with('success', 'Profil sekolah berhasil disimpan.');
    }

    public function updateAkun(Request $request)
    {
        $user = auth()->user();

        $validated = $request->validate([
            'name' => 'required|string|max:150',
            'email' => 'required|email|max:150|unique:users,email,'.$user->id,
            'current_password' => 'required|string|current_password',
            'password' => 'nullable|string|min:8|confirmed',
        ], [
            'current_password.current_password' => 'Password saat ini tidak cocok.',
        ]);

        $old = $user->only(['name', 'email']);
        $user->name = $validated['name'];
        $user->email = $validated['email'];
        if (! empty($validated['password'])) {
            $user->password = Hash::make($validated['password']);
        }
        $user->save();

        AuditLog::create([
            'user_id' => $user->id,
            'action' => 'akun.update',
            'auditable_type' => User::class,
            'auditable_id' => $user->id,
            'description' => 'Akun operator diperbarui',
            'old_values' => $old,
            'new_values' => ['name' => $user->name, 'email' => $user->email, 'password_changed' => ! empty($validated['password'])],
            'ip_address' => $request->ip(),
        ]);

        return redirect()->route('pengaturan.akun')->with('success', 'Akun berhasil diperbarui.');
    }

    public function updatePagu(Request $request)
    {
        $ta = $this->resolveTahun($request, true) ?? TahunAnggaran::where('tahun', 2026)->first() ?? TahunAnggaran::first();

        // Guard: pagu tidak boleh diubah saat Disahkan
        if ($ta && $ta->status_pengesahan === 'Disahkan') {
            return redirect()->back()->withErrors(['error' => "RKAS TA {$ta->tahun} sudah disahkan dan tidak bisa diedit. Buka kembali dari halaman Pengaturan jika perlu revisi."]);
        }

        // Batas 50% per tahap dihitung dari pagu yang dikirim pada request ini.
        // Kalau pagu_total bukan angka, nilainya null → aturan dilewati agar
        // pesan error tetap satu (dari pagu_total).
        $paguTotalInput = is_numeric($request->input('pagu_total'))
            ? (float) $request->input('pagu_total')
            : null;

        // Pagu per tahap dihitung otomatis 50% : 50% bila operator membiarkannya
        // kosong (mis. hanya mengisi pagu 1 tahun). Nilai yang sudah diisi
        // manual TIDAK ditimpa, sehingga operator tetap bisa mengatur sendiri.
        $isBlank = fn ($v) => $v === null || $v === '';
        $tahap1Input = $request->input('pagu_tahap1');
        $tahap2Input = $request->input('pagu_tahap2');
        if ($paguTotalInput !== null) {
            if ($isBlank($tahap1Input) && $isBlank($tahap2Input)) {
                $setengah = floor($paguTotalInput / 2);
                $request->merge([
                    'pagu_tahap1' => $setengah,
                    'pagu_tahap2' => $paguTotalInput - $setengah,
                ]);
            } elseif ($isBlank($tahap1Input) && is_numeric($tahap2Input)) {
                $request->merge(['pagu_tahap1' => max(0, $paguTotalInput - (float) $tahap2Input)]);
            } elseif ($isBlank($tahap2Input) && is_numeric($tahap1Input)) {
                $request->merge(['pagu_tahap2' => max(0, $paguTotalInput - (float) $tahap1Input)]);
            }
        }

        $validated = $request->validate([
            'pagu_total' => 'required|numeric|min:0',
            'pagu_tahap1' => ['required', 'numeric', 'min:0', new MaksimalSetengahPagu($paguTotalInput, 'I')],
            'pagu_tahap2' => ['required', 'numeric', 'min:0', new MaksimalSetengahPagu($paguTotalInput, 'II')],
            'target_barjas' => 'nullable|numeric|min:0',
            'target_modal_mesin' => 'nullable|numeric|min:0',
            'target_modal_aset' => 'nullable|numeric|min:0',
            'sumber_dana' => 'nullable|string|max:50',
            // Status pengesahan SENGAJA tidak bisa diubah lewat form pagu:
            // satu-satunya jalur adalah Sahkan / Buka Kembali (yang membuat
            // backup resmi + audit log). Kalau diizinkan di sini, status bisa
            // "Disahkan" tanpa backup dan tanpa jejak audit.
        ]);

        if ($ta) {
            $ta->update($validated);
        }

        return redirect()->route('pengaturan.pagu', ['tahun' => $ta->tahun ?? 2026])->with('success', 'Pagu anggaran berhasil disimpan.');
    }

    public function sahkan(Request $request)
    {
        $ta = $this->resolveTahun($request, true) ?? TahunAnggaran::where('tahun', 2026)->first() ?? TahunAnggaran::first();
        if (! $ta) {
            return redirect()->back()->withErrors(['error' => 'Tahun anggaran tidak ditemukan.']);
        }

        // Hanya dari Draft atau Pergeseran boleh disahkan
        if ($ta->status_pengesahan === 'Disahkan') {
            return redirect()->back()->withErrors(['error' => 'RKAS sudah dalam status Disahkan. Tidak perlu disahkan lagi.']);
        }
        if (! in_array($ta->status_pengesahan, ['Draft', 'Pergeseran'], true)) {
            return redirect()->back()->withErrors(['error' => 'Hanya RKAS dengan status Draft atau Pergeseran yang bisa disahkan. Status saat ini: '.$ta->status_pengesahan]);
        }

        // Gerbang kesiapan: RKAS tidak boleh disahkan bila masih ada syarat yang
        // gagal. Operator tetap bisa melanjutkan lewat "pengesahan dengan alasan"
        // (wajib mengisi alasan) — keputusan itu tercatat di audit log sehingga
        // tetap bisa dipertanggungjawabkan saat pemeriksaan Dinas.
        $kesiapan = (new KesiapanRkasService($ta))->evaluasi();
        $paksa = $request->boolean('konfirmasi_paksa');
        $alasanPaksa = trim((string) $request->input('alasan_paksa', ''));

        if (! $kesiapan['siap']) {
            if (! $paksa) {
                $gagal = implode('; ', $kesiapan['gagal']);
                $catatanBelum = $kesiapan['belum_ada_item']
                    ? ' Belum ada uraian anggaran di lembar kerja.'
                    : (count($kesiapan['belum_dinilai']) > 0
                        ? ' '.count($kesiapan['belum_dinilai']).' syarat lain menunggu data.'
                        : '');

                return redirect()->back()->withErrors([
                    'error' => 'RKAS belum siap disahkan (skor '.$kesiapan['skor'].'%, '
                        .$kesiapan['ok_count'].'/'.$kesiapan['total'].' syarat). Yang belum terpenuhi: '.$gagal.'.'
                        .$catatanBelum
                        .' Perbaiki lewat halaman Kesiapan RKAS, atau sahkan dengan menuliskan alasan bila memang kondisi khusus.',
                ]);
            }

            if (mb_strlen($alasanPaksa) < 10) {
                return redirect()->back()->withErrors([
                    'error' => 'Alasan pengesahan paksa wajib diisi minimal 10 karakter agar dapat diaudit.',
                ]);
            }
        }

        // Buat snapshot resmi sebelum mengubah status — jika gagal, batalkan pengesahan
        $stamp = now()->format('Y-m-d_H-i-s');
        $filename = 'rkas-pengesahan-'.$ta->tahun.'-'.$stamp.'.zip';
        $zipPath = BackupService::dir().'/'.$filename;

        try {
            File::ensureDirectoryExists(BackupService::dir());
            BackupService::snapshotDbZip($zipPath);
        } catch (\Throwable $e) {
            Log::error('Gagal membuat backup pengesahan: '.$e->getMessage());

            return redirect()->back()->withErrors(['error' => 'Gagal membuat backup pengesahan: '.$e->getMessage().' — pengesahan dibatalkan, silakan coba lagi.']);
        }

        $oldStatus = $ta->status_pengesahan;
        $ta->update(['status_pengesahan' => 'Disahkan']);
        BackupService::pruneAllSafety();

        AuditLog::create([
            'user_id' => auth()->id(),
            'action' => 'rkas.sahkan',
            'auditable_type' => 'TahunAnggaran',
            'auditable_id' => $ta->id,
            'description' => "Pengesahan RKAS TA {$ta->tahun} ({$oldStatus} → Disahkan)"
                .($kesiapan['siap'] ? '' : ' — paksa dengan alasan: '.$alasanPaksa),
            'old_values' => ['status_pengesahan' => $oldStatus],
            'new_values' => [
                'status_pengesahan' => 'Disahkan',
                'pagu_total' => $ta->pagu_total,
                'jumlah_item' => RkasItem::where('tahun_anggaran_id', $ta->id)->count(),
                'backup_file' => $filename,
                'kesiapan' => [
                    'skor' => $kesiapan['skor'],
                    'syarat_lulus' => $kesiapan['ok_count'].'/'.$kesiapan['total'],
                    'paksa' => ! $kesiapan['siap'],
                    'alasan' => $kesiapan['siap'] ? null : $alasanPaksa,
                    'belum_terpenuhi' => $kesiapan['gagal'],
                    'belum_dinilai' => $kesiapan['belum_dinilai'],
                ],
            ],
        ]);

        return redirect()->route('pengaturan.pagu', ['tahun' => $ta->tahun])->with('success', 'RKAS TA '.$ta->tahun.' berhasil disahkan. Backup resmi dibuat: '.$filename.' — data kini terkunci.'
            .($kesiapan['siap'] ? '' : ' Catatan: pengesahan dilakukan meski ada '.count($kesiapan['gagal']).' syarat belum terpenuhi (alasan tercatat di audit log).'));
    }

    public function bukaKembali(Request $request)
    {
        $ta = $this->resolveTahun($request, true) ?? TahunAnggaran::where('tahun', 2026)->first() ?? TahunAnggaran::first();
        if (! $ta) {
            return redirect()->back()->withErrors(['error' => 'Tahun anggaran tidak ditemukan.']);
        }

        if ($ta->status_pengesahan !== 'Disahkan') {
            return redirect()->back()->withErrors(['error' => 'Hanya RKAS dengan status Disahkan yang bisa dibuka kembali untuk revisi. Status saat ini: '.$ta->status_pengesahan]);
        }

        $oldStatus = $ta->status_pengesahan;
        $ta->update(['status_pengesahan' => 'Pergeseran']);

        AuditLog::create([
            'user_id' => auth()->id(),
            'action' => 'rkas.buka-kembali',
            'auditable_type' => 'TahunAnggaran',
            'auditable_id' => $ta->id,
            'description' => "Buka kembali RKAS TA {$ta->tahun} untuk revisi (Disahkan → Pergeseran)",
            'old_values' => ['status_pengesahan' => $oldStatus],
            'new_values' => ['status_pengesahan' => 'Pergeseran'],
        ]);

        return redirect()->route('pengaturan.pagu', ['tahun' => $ta->tahun])->with('success', 'RKAS TA '.$ta->tahun.' dibuka kembali untuk revisi (status: Pergeseran). Perubahan akan tercatat di audit log.');
    }

    public function storeTahun(Request $request)
    {
        // Pagu efektif dipakai untuk menilai batas 50% per tahap. Bila kolom
        // pagu_total dikosongkan, nilai bawaan 180.320.000 tetap berlaku
        // (sama dengan nilai yang benar-benar disimpan di bawah).
        $paguEfektif = $request->filled('pagu_total') && is_numeric($request->input('pagu_total'))
            ? (float) $request->input('pagu_total')
            : 180320000.0;

        $validated = $request->validate([
            'tahun' => 'required|integer|min:2020|max:2100|unique:tahun_anggaran,tahun',
            'sumber_dana' => 'nullable|string|max:50',
            'pagu_total' => 'nullable|numeric|min:0',
            'pagu_tahap1' => ['nullable', 'numeric', 'min:0', new MaksimalSetengahPagu($paguEfektif, 'I')],
            'pagu_tahap2' => ['nullable', 'numeric', 'min:0', new MaksimalSetengahPagu($paguEfektif, 'II')],
            'copy_from' => 'nullable|integer|exists:tahun_anggaran,tahun',
        ]);

        $paguTotal = $validated['pagu_total'] ?? 180320000;
        $paguT1 = $validated['pagu_tahap1'] ?? (int) ($paguTotal / 2);
        $paguT2 = $validated['pagu_tahap2'] ?? ($paguTotal - $paguT1);

        $ta = TahunAnggaran::create([
            'tahun' => $validated['tahun'],
            'sumber_dana' => $validated['sumber_dana'] ?? 'BOSP REGULER',
            'pagu_total' => $paguTotal,
            'pagu_tahap1' => $paguT1,
            'pagu_tahap2' => $paguT2,
            'is_active' => false,
            'status_pengesahan' => 'Draft',
            // Referensi katalog yang dipakai TA ini. Bila master belum punya
            // katalog tahun tersebut, operator diarahkan sinkron dari ARKAS
            // (halaman Sinkron ARKAS) sebelum mengisi anggaran.
            'referensi_tahun' => (int) $validated['tahun'],
            'referensi_sumber' => 'arkas',
        ]);

        if (! empty($validated['copy_from'])) {
            $src = TahunAnggaran::where('tahun', $validated['copy_from'])->first();
            if ($src) {
                $items = RkasItem::where('tahun_anggaran_id', $src->id)->with('alokasiBulan')->get();
                foreach ($items as $srcItem) {
                    $new = $srcItem->replicate();
                    $new->tahun_anggaran_id = $ta->id;
                    $new->no_urut = $srcItem->no_urut;
                    $new->save();
                    foreach ($srcItem->alokasiBulan as $ab) {
                        $new->alokasiBulan()->create([
                            'bulan' => $ab->bulan,
                            'volume' => $ab->volume,
                            'satuan' => $ab->satuan,
                            'jumlah' => $ab->jumlah,
                        ]);
                    }
                }
            }
        }

        AuditLog::create([
            'user_id' => auth()->id(),
            'action' => 'tahun.create',
            'auditable_type' => TahunAnggaran::class,
            'auditable_id' => $ta->id,
            'description' => "Buat TA {$ta->tahun} (copy dari ".($validated['copy_from'] ?? 'kosong').')',
            'new_values' => ['tahun' => $ta->tahun, 'pagu_total' => $ta->pagu_total],
        ]);

        return redirect()->route('pengaturan.tahun.index', ['tahun' => $ta->tahun])->with('success', "TA {$ta->tahun} berhasil dibuat (Draft).");
    }

    public function activateTahun(Request $request, $id)
    {
        $ta = TahunAnggaran::findOrFail($id);
        DB::transaction(function () use ($ta) {
            TahunAnggaran::query()->update(['is_active' => false]);
            $ta->update(['is_active' => true]);
        });

        AuditLog::create([
            'user_id' => auth()->id(),
            'action' => 'tahun.aktifkan',
            'auditable_type' => TahunAnggaran::class,
            'auditable_id' => $ta->id,
            'description' => "Aktifkan TA {$ta->tahun} sebagai tahun aktif",
            'new_values' => ['tahun' => $ta->tahun],
        ]);

        return redirect()->route('pengaturan.tahun.index', ['tahun' => $ta->tahun])->with('success', "TA {$ta->tahun} diaktifkan. Lembar kerja sekarang menampilkan TA {$ta->tahun}.");
    }

    public function destroyTahun(Request $request, $id)
    {
        $ta = TahunAnggaran::findOrFail($id);

        if ($ta->is_active) {
            return redirect()->back()->withErrors(['error' => 'Tidak bisa menghapus tahun yang sedang aktif. Aktifkan tahun lain dulu.']);
        }

        $count = RkasItem::where('tahun_anggaran_id', $ta->id)->count();
        if ($count > 0) {
            return redirect()->back()->withErrors(['error' => "Tidak bisa menghapus tahun yang sudah punya {$count} item RKAS. Hapus item-itemnya dulu, atau gunakan tahun ini sebagai arsip saja."]);
        }

        $tahun = $ta->tahun;
        $ta->delete();

        AuditLog::create([
            'user_id' => auth()->id(),
            'action' => 'tahun.hapus',
            'auditable_type' => TahunAnggaran::class,
            'auditable_id' => $ta->id,
            'description' => "Hapus TA {$tahun}",
            'old_values' => ['tahun' => $tahun],
            'new_values' => null,
        ]);

        return redirect()->route('pengaturan.tahun.index')->with('success', "TA {$tahun} berhasil dihapus.");
    }
}
