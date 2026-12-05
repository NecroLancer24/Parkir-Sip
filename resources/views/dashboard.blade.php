<x-layouts.app title="Ringkasan Parkir">
    {{-- Header Halaman --}}
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <h1 class="text-[26px] font-semibold leading-tight tracking-[-0.02em] text-ink">Ringkasan Parkir</h1>
        </div>

        <div class="flex items-center gap-2.5">
            <div class="inline-flex h-8 items-center gap-2 rounded-lg border border-line bg-surface px-3 text-[12px] font-medium text-ink-soft">
                <x-icon name="calendar" class="size-3.5 text-ink-muted" />
                Hari ini, {{ now()->translatedFormat('d F Y') }}
            </div>
        </div>
    </div>

    <div id="overview-live-wrapper">
        @include('dashboard.overview')
    </div>

    {{-- Auto-refresh seluruh isi dashboard tiap 5 detik --}}
    <script>
        setInterval(async () => {
            if (document.hidden) return;
            try {
                const url = new URL("{{ route('dashboard.live-data') }}", window.location.origin);
                url.search = window.location.search;

                const response = await fetch(url.toString(), {
                    headers: { 'Accept': 'application/json' }
                });
                if (!response.ok) return;
                const data = await response.json();

                const overview = document.querySelector('#overview-live-wrapper');
                if (overview && data.overview_html) {
                    overview.innerHTML = data.overview_html;
                }
            } catch (e) {}
        }, 5000);
    </script>
</x-layouts.app>
