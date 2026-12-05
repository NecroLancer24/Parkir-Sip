<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ParkingDeviceController extends Controller
{
    /**
     * Menerima data kendaraan (foto) dari ESP32-CAM.
     *
     * Slot sengaja dikosongkan dulu dan baru diisi saat ESP32 mengirim update slot.
     */
    public function uploadPhoto(Request $request): JsonResponse
    {
        $dataGambar = $request->getContent();

        if (empty($dataGambar)) {
            $dataGambar = file_get_contents('php://input');
        }

        if (empty($dataGambar)) {
            return response()->json(['status' => 'error', 'message' => 'Data gambar 0 byte'], 400);
        }

        Cache::put('heartbeat_esp32cam', now(), now()->addMinutes(15));

        $namaFile = 'plat_'.now()->format('Ymd_His').'_'.Str::lower(Str::random(6)).'.jpg';
        Storage::disk('public')->put('parkir/'.$namaFile, $dataGambar);

        $uuidPengguna = DB::table('pengguna')->value('uuid_pengguna');

        if ($uuidPengguna === null) {
            $uuidPengguna = (string) Str::uuid();

            DB::table('pengguna')->insert([
                'uuid_pengguna' => $uuidPengguna,
                'nama' => 'Pengunjung Umum',
                'username' => 'guest_parkir',
                'password' => bcrypt('password'),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $jenisKendaraan = 'mobil';

        $idLog = DB::table('parking_log')->insertGetId([
            'uuid_pengguna' => $uuidPengguna,
            'id_slot' => null,
            'id_sensor' => null,
            'jenis_kendaraan' => $jenisKendaraan,
            'plat_image' => 'parkir/'.$namaFile,
            'waktu_masuk' => now(),
            'waktu_keluar' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return response()->json([
            'status' => 'success',
            'file' => 'parkir/'.$namaFile,
            'id_log' => $idLog,
            'slot' => null,
            'message' => 'Data kendaraan diterima. Menunggu update slot dari ESP32.',
        ]);
    }

    /**
     * Menerima status 3 sensor ultrasonik dari ESP32-A (?s1=1&s2=0&s3=0).
     *
     * Pemetaan sensor ke slot diatur di config/parking.php (default:
     * s1 = A-01, s2 = A-02, s3 = A-03).
     */
    public function updateSlot(Request $request): JsonResponse
    {
        $statusSensor = [
            's1' => (int) $request->input('s1', 0) > 0,
            's2' => (int) $request->input('s2', 0) > 0,
            's3' => (int) $request->input('s3', 0) > 0,
        ];

        /** @var array<string, string> $pemetaan */
        $pemetaan = config('parking.sensor_slots', [
            's1' => 'A-01',
            's2' => 'A-02',
            's3' => 'A-03',
        ]);

        // Catatan diagnostik untuk mencocokkan urutan kabel sensor dengan slot.
        Log::debug('ESP32 update-slot', [
            'sensor' => $statusSensor,
            'pemetaan' => $pemetaan,
        ]);

        $slotArea = DB::table('slots')
            ->whereIn('nomer_slot', array_values($pemetaan))
            ->get(['id_slot', 'id_sensor', 'nomer_slot', 'status_slot'])
            ->keyBy('nomer_slot');

        $jumlahSensorAktif = count(array_filter($statusSensor));

        foreach ($statusSensor as $namaSensor => $aktif) {
            $slot = $slotArea->get($pemetaan[$namaSensor] ?? '');

            if ($slot === null) {
                continue;
            }

            $slotTerisi = (bool) $slot->status_slot;

            if ($aktif) {
                // Jangan pernah menimpa slot yang masih ditempati kendaraan lain.
                if ($slotTerisi) {
                    continue;
                }

                // Hanya kendaraan yang belum punya slot yang boleh dipasangkan.
                $logMenunggu = DB::table('parking_log')
                    ->whereNull('id_slot')
                    ->whereNull('waktu_keluar')
                    ->orderBy('waktu_masuk')
                    ->orderBy('id_log')
                    ->first();

                if ($logMenunggu === null) {
                    continue;
                }

                DB::transaction(function () use ($slot, $logMenunggu): void {
                    DB::table('parking_log')
                        ->where('id_log', $logMenunggu->id_log)
                        ->update([
                            'id_slot' => $slot->id_slot,
                            'id_sensor' => $slot->id_sensor,
                            'updated_at' => now(),
                        ]);

                    DB::table('slots')
                        ->where('id_slot', $slot->id_slot)
                        ->update(['status_slot' => true, 'updated_at' => now()]);
                });

                continue;
            }

            if (! $slotTerisi) {
                continue;
            }

            DB::transaction(function () use ($slot): void {
                DB::table('parking_log')
                    ->where('id_slot', $slot->id_slot)
                    ->whereNull('waktu_keluar')
                    ->update(['waktu_keluar' => now(), 'updated_at' => now()]);

                DB::table('slots')
                    ->where('id_slot', $slot->id_slot)
                    ->update(['status_slot' => false, 'updated_at' => now()]);
            });
        }

        $jumlahTerisiSekarang = DB::table('slots')
            ->whereIn('id_slot', $slotArea->pluck('id_slot'))
            ->where('status_slot', true)
            ->count();

        $jumlahMenungguSlot = DB::table('parking_log')
            ->whereNull('id_slot')
            ->whereNull('waktu_keluar')
            ->count();

        return response()->json([
            'status' => 'success',
            'sensor_aktif' => $jumlahSensorAktif,
            'terisi' => $jumlahTerisiSekarang,
            'menunggu_slot' => $jumlahMenungguSlot,
            'mapping' => $pemetaan,
        ]);
    }
}
