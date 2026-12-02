<?php

namespace App\Http\Controllers;

use App\Services\ArkasMasterSyncService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class ArkasSyncController extends Controller
{
    public function __construct(private ArkasMasterSyncService $service) {}

    public function index()
    {
        $status = $this->service->status();

        return view('pengaturan.arkas', compact('status'));
    }

    public function status(): JsonResponse
    {
        return response()->json($this->service->status());
    }

    public function pratinjau(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'tahun' => 'required|integer|min:2000|max:2100',
            'sumber_dana_id' => 'nullable|integer|min:1',
        ]);

        try {
            $data = $this->service->pratinjau(
                (int) $validated['tahun'],
                (int) ($validated['sumber_dana_id'] ?? ArkasMasterSyncService::SUMBER_DANA_DEFAULT),
            );

            return response()->json(['ok' => true, 'data' => $data]);
        } catch (\Throwable $e) {
            Log::warning('Pratinjau sinkron ARKAS gagal', ['error' => $e->getMessage()]);

            return response()->json([
                'ok' => false,
                'message' => 'Tidak dapat membaca snapshot ARKAS. Pastikan snapshot dibuat dari ARKAS lalu coba lagi.',
            ], 422);
        }
    }

    public function sinkronkan(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'tahun' => 'required|integer|min:2000|max:2100',
            'sumber_dana_id' => 'nullable|integer|min:1',
            'konfirmasi_tahun' => 'nullable|boolean',
        ]);

        try {
            $hasil = $this->service->sinkronkan(
                (int) $validated['tahun'],
                (int) ($validated['sumber_dana_id'] ?? ArkasMasterSyncService::SUMBER_DANA_DEFAULT),
                (bool) ($validated['konfirmasi_tahun'] ?? false),
            );

            return response()->json([
                'ok' => true,
                'message' => 'Sinkronisasi master dari ARKAS selesai.',
                'hasil' => $hasil,
            ]);
        } catch (\RuntimeException $e) {
            return response()->json(['ok' => false, 'message' => $e->getMessage()], 422);
        } catch (\Throwable $e) {
            Log::warning('Sinkron ARKAS gagal', ['error' => $e->getMessage()]);

            return response()->json([
                'ok' => false,
                'message' => 'Sinkronisasi ARKAS gagal. Data RKAS tidak diubah. Coba buat ulang snapshot lalu ulangi.',
            ], 500);
        }
    }
}
