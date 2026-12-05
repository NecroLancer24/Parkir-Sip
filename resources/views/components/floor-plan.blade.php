@props(['floors', 'activeFloorIndex' => 0, 'selectedId' => null])

@php
    // Ambil 3 slot untuk area parkir utama (A-01 sampai A-03)
    $slotList = $floors->pluck('slots')->flatten(1)->sortBy('nomer_slot')->take(3)->values();
    $slotOccupied = $slotList->where('status_slot', true)->count();
    $slotAvailable = max($slotList->count() - $slotOccupied, 0);

    // Tampilkan 3 slot dalam satu baris
    $bands = $slotList->chunk(3)->values()->map(fn ($bandSlots, $bandIndex) => [
        'noseDown' => $bandIndex % 2 === 0,
        'slots' => $bandSlots->values(),
    ]);
@endphp

@if ($slotList->isNotEmpty())
    <div class="flex flex-col gap-[14px]">
        {{-- Denah Parkir 1 Area (3 Slot) --}}
        <div class="mx-auto w-full max-w-[640px] rounded-[8px] border border-line bg-subtle p-[12px]">
            <div aria-label="Denah parkir" class="rounded-[6px] border-2 border-ink bg-surface p-[12px]">
                @foreach ($bands as $bandIndex => $band)
                    <div class="flex gap-[6px]">
                        @foreach ($band['slots'] as $slotModel)
                            @php
                                $noseDown = $band['noseDown'];
                                $isOccupied = $slotModel->status_slot;
                                $activeLog = $isOccupied
                                    ? $slotModel->parkingLogs->firstWhere('waktu_keluar', null)
                                    : null;
                                $plate = $activeLog?->plateText();
                                $bayClasses = $isOccupied
                                    ? 'border-slot-line-occupied bg-slot-bg-occupied hover:bg-slot-bg-occupied-hover'
                                    : 'border-slot-line bg-brand-soft hover:bg-slot-hover';
                            @endphp

                            <a
                                href="{{ route('dashboard', ['slot' => $slotModel->id_slot]) }}#slot-detail"
                                title="{{ $isOccupied ? 'Terisi' : 'Tersedia' }}{{ $plate ? ' · '.$plate : '' }}"
                                @class([
                                    'relative flex h-[88px] min-w-0 flex-1 items-center justify-center rounded-[5px] border px-[5px] py-[6px] transition-colors',
                                    $bayClasses,
                                ])
                            >
                                {{-- Detail kecil seperti tiang di pinggir slot --}}
                                <span aria-hidden="true"
                                    class="absolute left-[4px] top-[4px] size-[8px] rounded-[1px] border border-slot-pillar-line bg-slot-pillar"></span>

                                @if ($isOccupied)
                                    {{-- Ikon mobil merah jika slot terisi --}}
                                    <div @class([
                                        'flex h-[40px] w-[26px] flex-col gap-[6px] rounded-[6px] bg-car px-[4px] pb-[4px] pt-[6px]',
                                        'rotate-180' => $noseDown,
                                    ])>
                                        <div class="h-[7px] w-[18px] rounded-[1px] bg-car-window"></div>
                                        <div class="h-[6px] w-[18px] rounded-[1px] bg-car-window-soft"></div>
                                    </div>
                                @else
                                    {{-- Huruf P hijau jika slot kosong --}}
                                    <p class="text-[22px] font-semibold leading-none text-brand">P</p>
                                @endif

                                {{-- Nomor slot di bagian bawah kotak --}}
                                <span @class([
                                    'absolute bottom-[4px] left-1/2 -translate-x-1/2 text-[11px] font-semibold leading-none tracking-[0.03em]',
                                    $isOccupied ? 'text-slot-number-occupied' : 'text-slot-number',
                                ])>{{ $slotModel->nomer_slot }}</span>
                            </a>
                        @endforeach
                    </div>
                @endforeach
            </div>
        </div>

        {{-- Keterangan Warna --}}
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div class="flex items-center gap-[14px]">
                <span class="inline-flex items-center gap-[5px]">
                    <span class="size-[7px] rounded-[2px] bg-car"></span>
                    <span class="text-[10px] text-legend">Terisi</span>
                </span>
                <span class="inline-flex items-center gap-[5px]">
                    <span class="size-[7px] rounded-[2px] bg-brand"></span>
                    <span class="text-[10px] text-legend">Tersedia</span>
                </span>
            </div>

            <p class="text-[10px] text-legend">
                <span class="font-medium text-brand">{{ $slotAvailable }} tersedia</span> dari {{ $slotList->count() }} slot
            </p>
        </div>

        <p class="flex items-center gap-1.5 text-[10px] text-timestamp">
            <x-icon name="refresh" class="size-3" />
            Terakhir Diperbarui pada: {{ now()->format('H:i:s') }} WIB
        </p>
    </div>
@else
    <div class="flex h-[120px] items-center justify-center text-[11.5px] text-ink-muted">
        Belum ada data slot parkir.
    </div>
@endif