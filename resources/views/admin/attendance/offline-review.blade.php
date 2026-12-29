<x-admin-layout :fullWidth="true">
    @section('title', 'Tinjauan Absensi Offline')

    <main class="w-full px-3 py-5 mx-auto space-y-4 max-w-[90vw] sm:px-5">
        <header class="p-5 bg-white border border-gray-100 shadow-xs rounded-2xl">
            <h1 class="text-2xl font-bold tracking-tight text-gray-900">Tinjauan Absensi Offline</h1>
            <p class="mt-1 text-sm text-gray-600">Periksa waktu, lokasi, dan bukti sebelum memutuskan event yang ditandai.</p>
        </header>

        @if (session('status'))
            <p role="status" class="p-3 text-sm text-green-900 bg-green-50 border border-green-200 rounded-xl">{{ session('status') }}</p>
        @endif

        <section aria-labelledby="review-queue-heading" class="space-y-3">
            <h2 id="review-queue-heading" class="sr-only">Antrean event yang perlu ditinjau</h2>
            @forelse ($events as $event)
                @php
                    $payload = $event->payload ?? [];
                    $candidateTime = $payload['occurred_at'] ?? $payload['device_time_candidate'] ?? null;
                    $typeLabel = match ($event->event_type) {
                        'check_in' => 'Absen masuk',
                        'check_out' => 'Absen pulang',
                        'prayer' => 'Absen sholat',
                        default => $event->event_type,
                    };
                @endphp
                <article class="p-4 space-y-4 bg-white border border-gray-200 shadow-xs rounded-2xl sm:p-5" aria-labelledby="event-{{ $event->id }}-heading">
                    <header class="flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <h3 id="event-{{ $event->id }}-heading" class="text-lg font-semibold text-gray-900">{{ $event->user?->nama_lengkap ?? 'Karyawan tidak ditemukan' }} · {{ $typeLabel }}</h3>
                            <p class="mt-1 text-sm text-gray-600">Diterima server {{ $event->received_at?->format('d M Y H:i:s T') }} · Event {{ $event->client_event_id }}</p>
                        </div>
                        <span class="px-3 py-1 text-xs font-semibold text-amber-900 bg-amber-100 rounded-full">Perlu ditinjau</span>
                    </header>

                    <dl class="grid gap-x-6 gap-y-3 text-sm sm:grid-cols-2 lg:grid-cols-3">
                        <div><dt class="font-medium text-gray-500">Waktu kejadian</dt><dd class="mt-0.5 text-gray-900">{{ $candidateTime ? \Carbon\Carbon::parse($candidateTime)->setTimezone(config('app.timezone'))->format('d M Y H:i:s T') : 'Tidak tersedia' }}</dd></div>
                        <div><dt class="font-medium text-gray-500">Kepastian waktu</dt><dd class="mt-0.5 text-gray-900">{{ $payload['time_confidence'] ?? 'Tidak diketahui' }}</dd></div>
                        <div><dt class="font-medium text-gray-500">Lokasi saat event</dt><dd class="mt-0.5 text-gray-900">{{ $payload['latitude'] ?? '—' }}, {{ $payload['longitude'] ?? '—' }} (akurasi {{ $payload['accuracy_m'] ?? '—' }} m)</dd></div>
                        <div><dt class="font-medium text-gray-500">Lokasi diambil</dt><dd class="mt-0.5 text-gray-900">{{ $payload['location_captured_at'] ?? 'Tidak tersedia' }}</dd></div>
                        <div><dt class="font-medium text-gray-500">Sesi lokal</dt><dd class="mt-0.5 break-all text-gray-900">{{ $event->local_session_id }}</dd></div>
                        <div><dt class="font-medium text-gray-500">Alasan ditandai</dt><dd class="mt-0.5 text-gray-900">{{ $event->review_reason ?: 'Perlu pemeriksaan manual.' }}</dd></div>
                    </dl>

                    @if (!empty($payload['private_photo_path']))
                        <figure class="space-y-2">
                            <img src="{{ route('admin.attendance.offline-review.photo', $event) }}" alt="Bukti foto untuk {{ $typeLabel }} oleh {{ $event->user?->nama_lengkap ?? 'karyawan' }}" class="max-h-96 max-w-full rounded-xl border border-gray-200 object-contain">
                            <figcaption class="text-xs text-gray-500">Foto bukti disimpan privat dan hanya dapat dilihat admin.</figcaption>
                        </figure>
                    @endif

                    <div class="grid gap-4 border-t border-gray-100 pt-4 md:grid-cols-2">
                        <form method="POST" action="{{ route('admin.attendance.offline-review.approve', $event) }}" class="flex items-end">
                            @csrf
                            <button type="submit" class="min-h-11 px-4 py-2 text-sm font-semibold text-white bg-green-700 rounded-lg hover:bg-green-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-green-700">Setujui event</button>
                        </form>
                        <form method="POST" action="{{ route('admin.attendance.offline-review.reject', $event) }}" class="space-y-2">
                            @csrf
                            <label for="reason-{{ $event->id }}" class="block text-sm font-medium text-gray-800">Alasan penolakan</label>
                            <textarea id="reason-{{ $event->id }}" name="reason" rows="2" minlength="3" maxlength="1000" required aria-describedby="reason-hint-{{ $event->id }}" class="w-full rounded-lg border border-gray-300 p-2.5 text-sm focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-700">{{ old('reason') }}</textarea>
                            <p id="reason-hint-{{ $event->id }}" class="text-xs text-gray-500">Catatan ini disimpan bersama keputusan admin.</p>
                            <button type="submit" class="min-h-11 px-4 py-2 text-sm font-semibold text-white bg-red-700 rounded-lg hover:bg-red-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-red-700">Tolak event</button>
                        </form>
                    </div>
                </article>
            @empty
                <p class="p-6 text-center text-sm text-gray-600 bg-white border border-gray-200 rounded-2xl">Tidak ada event absensi yang menunggu tinjauan.</p>
            @endforelse
        </section>

        <nav aria-label="Halaman antrean tinjauan" class="pt-2">
            {{ $events->links() }}
        </nav>
    </main>
</x-admin-layout>
