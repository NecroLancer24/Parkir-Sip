<?php

namespace App\Http\Controllers;

use App\Exports\ParkingLogExport;
use App\Models\parking_log;
use App\Models\sensor;
use App\Models\slot;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DashboardController extends Controller
{
    /**
     * Menampilkan halaman utama Ringkasan Parkir (Overview).
     */
    public function index(Request $request): View
    {
        return view('dashboard', $this->overviewData($request));
    }

    /**
     * Data yang dipakai halaman ringkasan dan auto-refresh tiap 5 detik.
     *
     * @return array<string, mixed>
     */
    private function overviewData(Request $request): array
    {
        // 1. Ambil 3 slot untuk area parkir utama
        $slots = slot::with([
            'sensor',
            'parkingLogs' => fn ($query) => $query->whereNull('waktu_keluar')->latest('waktu_masuk'),
        ])->orderBy('nomer_slot')->limit(3)->get();
        $totalSlots = $slots->count();
        $occupiedSlots = $slots->where('status_slot', true)->count();
        $availableSlots = max($totalSlots - $occupiedSlots, 0);

        $slotTerpilih = $request->filled('slot')
            ? slot::with('sensor')->find($request->integer('slot'))
            : null;

        $riwayatSlot = $slotTerpilih
            ? $slotTerpilih->parkingLogs()
                ->with(['pengguna', 'sensor'])
                ->orderByDesc('waktu_masuk')
                ->get()
            : collect();

        // 2. Hitung kendaraan masuk & keluar hari ini
        $entriesToday = parking_log::whereDate('waktu_masuk', today())->count();
        $exitsToday = parking_log::whereDate('waktu_keluar', today())->count();

        // 3. Data grafik Aktivitas Kendaraan per 2 jam (00:00 - 22:00)
        $hourlyBuckets = [0, 2, 4, 6, 8, 10, 12, 14, 16, 18, 20, 22];
        $entriesSeries = [];
        $exitsSeries = [];

        foreach ($hourlyBuckets as $startHour) {
            $endHour = $startHour + 1;
            $entriesSeries[] = parking_log::whereDate('waktu_masuk', today())
                ->whereRaw('HOUR(waktu_masuk) BETWEEN ? AND ?', [$startHour, $endHour])
                ->count();
            $exitsSeries[] = parking_log::whereDate('waktu_keluar', today())
                ->whereRaw('HOUR(waktu_keluar) BETWEEN ? AND ?', [$startHour, $endHour])
                ->count();
        }

        $maxChartVal = max(10, (int) ceil(max(array_merge($entriesSeries, $exitsSeries, [1])) / 10) * 10);
        $entriesPath = $this->buildSvgLinePath($entriesSeries, $maxChartVal);
        $exitsPath = $this->buildSvgLinePath($exitsSeries, $maxChartVal);

        // 4. Kelompokkan slot untuk komponen denah parkir
        $floors = collect([
            [
                'label' => 'Area Parkir',
                'number' => 1,
                'slots' => $slots->values(),
            ],
        ]);

        // 5. Aktivitas Terbaru (tanpa nomor slot agar selaras dengan denah sederhana)
        $recentLogs = parking_log::orderByDesc('updated_at')
            ->limit(8)
            ->get();

        $recentActivities = collect();
        foreach ($recentLogs as $log) {
            if ($log->waktu_keluar !== null) {
                $recentActivities->push([
                    'icon' => 'gate',
                    'title' => 'Kendaraan keluar',
                    'meta' => 'Gerbang Keluar · Area Parkir',
                    'time' => $log->waktu_keluar->format('H:i'),
                    'timestamp' => $log->waktu_keluar->timestamp,
                    'tone' => 'muted',
                ]);
                $recentActivities->push([
                    'icon' => 'parking',
                    'title' => 'Slot parkir kembali kosong',
                    'meta' => 'Sensor Ultrasonik · Area Parkir',
                    'time' => $log->waktu_keluar->format('H:i'),
                    'timestamp' => $log->waktu_keluar->timestamp - 1,
                    'tone' => 'muted',
                ]);
            }

            if ($log->waktu_masuk !== null) {
                $recentActivities->push([
                    'icon' => 'entry',
                    'title' => 'Kendaraan masuk',
                    'meta' => $log->id_slot === null
                        ? 'Menunggu update slot dari sensor'
                        : 'Gerbang Masuk · Area Parkir',
                    'time' => $log->waktu_masuk->format('H:i'),
                    'timestamp' => $log->waktu_masuk->timestamp,
                    'tone' => 'brand',
                ]);

                if ($log->id_slot !== null) {
                    $recentActivities->push([
                        'icon' => 'parking',
                        'title' => 'Slot parkir terisi',
                        'meta' => 'Sensor Ultrasonik · Area Parkir',
                        'time' => $log->waktu_masuk->format('H:i'),
                        'timestamp' => $log->waktu_masuk->timestamp - 1,
                        'tone' => 'brand',
                    ]);
                }
            }
        }

        $recentActivities = $recentActivities
            ->sortByDesc('timestamp')
            ->take(5)
            ->values();

        return [
            'statistik' => [
                'total_slot' => $totalSlots,
                'slot_terisi' => $occupiedSlots,
                'slot_tersedia' => $availableSlots,
                'persen_terisi' => $totalSlots > 0
                    ? round(($occupiedSlots / $totalSlots) * 100)
                    : 0,
                'entries_hari_ini' => $entriesToday,
                'exits_hari_ini' => $exitsToday,
            ],
            'chart' => [
                'max_y' => $maxChartVal,
                'entries_path' => $entriesPath,
                'exits_path' => $exitsPath,
                'labels' => ['00:00', '04:00', '08:00', '12:00', '16:00', '20:00'],
            ],
            'slots' => $slots,
            'floors' => $floors,
            'activeFloor' => $floors->first(),
            'activeFloorIndex' => 0,
            'recentActivities' => $recentActivities,
            'slotTerpilih' => $slotTerpilih,
            'riwayatSlot' => $riwayatSlot,
            'logAktifSlot' => $riwayatSlot->firstWhere('waktu_keluar', null),
        ];
    }

    /**
     * Endpoint JSON untuk auto-refresh seluruh isi dashboard tiap 5 detik.
     */
    public function liveData(Request $request): JsonResponse
    {
        $data = $this->overviewData($request);

        $overviewHtml = view('dashboard.overview', $data)->render();
        $floorHtml = view('components.floor-plan', [
            'floors' => $data['floors'],
            'activeFloorIndex' => 0,
            'selectedId' => $data['slotTerpilih']?->id_slot,
        ])->render();

        return response()->json([
            'available' => $data['statistik']['slot_tersedia'],
            'occupied' => $data['statistik']['slot_terisi'],
            'total' => $data['statistik']['total_slot'],
            'percent' => $data['statistik']['persen_terisi'],
            'floor_html' => $floorHtml,
            'overview_html' => $overviewHtml,
        ]);
    }

    /**
     * Mengubah deretan angka masuk/keluar per jam menjadi koordinat garis SVG.
     *
     * @param  array<int, int>  $values
     */
    private function buildSvgLinePath(array $values, int $maxVal): string
    {
        $count = count($values);
        if ($count === 0) {
            return 'M 0,130 L 640,130';
        }

        $points = [];
        foreach ($values as $idx => $val) {
            $x = round(($idx / max($count - 1, 1)) * 640, 1);
            $ratio = min(max($val / max($maxVal, 1), 0), 1);
            $y = round(126 - ($ratio * 116), 1);
            $points[] = "{$x},{$y}";
        }

        return 'M '.implode(' L ', $points);
    }

    public function parkingLog(Request $request): View
    {
        $cari = $request->string('q')->trim()->toString();

        return view('parking-log', [
            'riwayatParkir' => $this->parkingLogQuery($cari)
                ->paginate(15)
                ->withQueryString(),
            'cari' => $cari,
        ]);
    }

    public function exportParkingLog(Request $request): StreamedResponse
    {
        $cari = $request->string('q')->trim()->toString();

        return (new ParkingLogExport($this->parkingLogQuery($cari)->get()))
            ->download('parking-log-'.now()->format('Y-m-d').'.xlsx');
    }

    private function parkingLogQuery(string $cari): Builder
    {
        return parking_log::query()
            ->with('sensor')
            ->when($cari !== '', function (Builder $query) use ($cari) {
                $query->where(function (Builder $subQuery) use ($cari) {
                    $subQuery
                        ->where('slots.nomer_slot', 'like', "%{$cari}%")
                        ->orWhere('pengguna.nama', 'like', "%{$cari}%")
                        ->orWhere('pengguna.username', 'like', "%{$cari}%")
                        ->orWhereRaw(
                            'CONVERT(sensors.plat_nomer USING utf8mb4) LIKE ?',
                            ["%{$cari}%"]
                        );
                });
            })
            ->leftJoin('slots', 'slots.id_slot', '=', 'parking_log.id_slot')
            ->join('pengguna', 'pengguna.uuid_pengguna', '=', 'parking_log.uuid_pengguna')
            ->leftJoin('sensors', 'sensors.id_sensor', '=', 'parking_log.id_sensor')
            ->select([
                'parking_log.*',
                'slots.nomer_slot',
                'pengguna.nama as nama_pengguna',
            ])
            ->orderByRaw('parking_log.waktu_keluar IS NULL DESC')
            ->orderByDesc('parking_log.waktu_masuk')
            ->orderByDesc('parking_log.id_log');
    }

    public function show(parking_log $log): View
    {
        $log->load(['pengguna', 'slot', 'sensor']);

        return view('parking-log-show', [
            'log' => $log,
        ]);
    }

    public function slotShow(slot $slot): View
    {
        $slot->load('sensor');

        $logs = $slot->parkingLogs()
            ->with(['pengguna', 'sensor'])
            ->orderByDesc('waktu_masuk')
            ->get();

        return view('slot-show', [
            'slot' => $slot,
            'riwayatSlot' => $logs,
            'logAktif' => $logs->firstWhere('waktu_keluar', null),
        ]);
    }

    public function plateFile(string $path): StreamedResponse
    {
        $disk = Storage::disk('public');

        abort_unless($disk->exists($path), 404);

        return $disk->response($path);
    }

    public function plateCapture(sensor $sensor): Response
    {
        abort_unless($sensor->hasPlateImage(), 404);

        $image = getimagesizefromstring($sensor->plat_nomer);

        return response($sensor->plat_nomer, 200, [
            'Content-Type' => $image['mime'] ?? 'image/jpeg',
            'Content-Length' => (string) strlen($sensor->plat_nomer),
            'Cache-Control' => 'private, max-age=300',
        ]);
    }

    public function storePlateCapture(Request $request, parking_log $log): JsonResponse
    {
        $validated = $request->validate([
            'image' => ['required', 'image', 'max:5120'],
            'plat_nomer' => ['nullable', 'string', 'max:16'],
        ]);

        $path = $request->file('image')->store('plate-captures', 'public');

        abort_if($path === false, 500, 'Unable to store the plate capture.');

        $log->update(['plat_image' => $path]);

        if (isset($validated['plat_nomer'])) {
            $log->sensor?->update(['plat_nomer' => $validated['plat_nomer']]);
        }

        return response()->json([
            'message' => 'Plate capture stored.',
            'id_log' => $log->id_log,
            'plat_image' => $log->fresh()->plateImageUrl(),
        ], 201);
    }
}
