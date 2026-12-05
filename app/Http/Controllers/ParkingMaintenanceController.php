<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ParkingMaintenanceController extends Controller
{
    /**
     * Generate denah penuh 3 lantai (24 slot/lantai = 72 slot) tanpa menghapus riwayat foto.
     */
    public function setupFloors(): RedirectResponse
    {
        if (DB::table('pengguna')->count() === 0) {
            DB::table('pengguna')->insert([
                'uuid_pengguna' => (string) Str::uuid(),
                'nama' => 'Pengunjung Umum',
                'username' => 'guest_parkir',
                'password' => bcrypt('password'),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $kodeLantai = ['A', 'B', 'C'];

        foreach ($kodeLantai as $kodeHuruf) {
            for ($i = 1; $i <= 24; $i++) {
                $nomerSlot = $kodeHuruf.'-'.str_pad((string) $i, 2, '0', STR_PAD_LEFT);
                $existing = DB::table('slots')->where('nomer_slot', $nomerSlot)->first();

                if (! $existing) {
                    $idSensor = DB::table('sensors')->insertGetId([
                        'plat_nomer' => '-',
                        'status' => false,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);

                    DB::table('slots')->insert([
                        'id_sensor' => $idSensor,
                        'nomer_slot' => $nomerSlot,
                        'status_slot' => false,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            }
        }

        return redirect()->route('dashboard');
    }

    /**
     * Menghapus data & file foto uji coba.
     */
    public function clearTestData(): string
    {
        $jumlahLog = DB::table('parking_log')
            ->where('plat_image', 'like', 'parkir/%')
            ->delete();

        $files = glob(storage_path('app/public/parkir/*'));
        $jumlahFile = 0;

        if ($files) {
            foreach ($files as $file) {
                if (is_file($file)) {
                    unlink($file);
                    $jumlahFile++;
                }
            }
        }

        DB::table('slots')->update(['status_slot' => false]);

        return "BERSIH! Berhasil menghapus {$jumlahLog} baris uji coba dan {$jumlahFile} file foto.";
    }
}
