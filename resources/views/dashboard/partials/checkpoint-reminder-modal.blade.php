@if (isset($missingCheckpointEmployees) && $missingCheckpointEmployees->isNotEmpty())
    <div id="checkpoint-reminder" class="fixed inset-0 z-9000 flex items-center justify-center bg-slate-500/10 backdrop-blur-xs">
        <div class="mx-3 flex min-w-0 max-h-[92dvh] w-full flex-col overflow-y-auto sm:mx-4 max-w-2xl rounded-2xl border border-slate-200 bg-white p-4 sm:p-6 shadow-[0_24px_60px_-24px_rgba(15,23,42,.35)]">
            <div class="flex items-start justify-between gap-4">
                <div>
                    <p class="text-xs font-bold uppercase tracking-[.18em] text-sky-600">Informasi</p>
                    <h2 class="mt-1 text-lg font-bold text-slate-900">Belum Upload Bukti Kerja</h2>
                </div>
                <button type="button" aria-label="Tutup" class="closeCheckpointReminder btn btn-sm shrink-0 bg-red-500 text-white border-0 hover:bg-red-400/20 hover:text-red-500 capitalize">&times;</button>
            </div>
            <p class="mt-3 text-sm text-slate-600">
                {{ $missingCheckpointEmployees->count() }} pegawai belum melengkapi bukti kerja minggu ini.
            </p>
            <ul class="mt-3 min-h-20 max-h-[48dvh] overflow-y-auto overscroll-contain space-y-1.5">
                @foreach ($missingCheckpointEmployees as $employee)
                    <li class="flex items-center justify-between gap-3 rounded-lg bg-rose-50 px-3 py-2.5">
                        <span class="min-w-0 flex-1 [overflow-wrap:anywhere] text-sm font-semibold text-slate-800">{{ $employee['name'] }}</span>
                        <div class="flex max-w-[55%] flex-wrap justify-end gap-1">
                            @foreach ($employee['dates'] as $date)
                                <time datetime="{{ $date->toDateString() }}" title="{{ $date->translatedFormat('l, d F Y') }}"
                                    class="whitespace-nowrap rounded-full bg-rose-100 px-2 py-1 text-xs font-semibold text-rose-800">
                                    {{ $date->translatedFormat('d M') }}
                                </time>
                            @endforeach
                        </div>
                    </li>
                @endforeach
            </ul>
            <div class="mt-4 flex flex-col gap-2 sm:flex-row sm:justify-end">
                <button type="button" id="dismissCheckpointReminder" class="btn min-h-10 sm:btn-sm bg-amber-500 text-white border-0 hover:bg-amber-400/20 hover:text-amber-500 capitalize">Jangan tampilkan lagi hari ini</button>
                @if ($missingCheckpointEmployees->has($user->id))
                    <a href="{{ route('checkpoint-user.index', ['month' => $missingCheckpointEmployees->get($user->id)['dates']->first()->format('Y-m')]) }}" class="btn min-h-10 sm:btn-sm bg-sky-500 text-white border-0 hover:bg-sky-400/20 hover:text-sky-500 capitalize">Isi sekarang</a>
                @endif
            </div>
        </div>
    </div>
    <script>
        const reminderKey = 'checkpoint-reminder-dismissed-until-{{ $user->id }}';
        const reminder = document.getElementById('checkpoint-reminder');
        const dismissedUntil = Number(localStorage.getItem(reminderKey) || 0);

        if (dismissedUntil > Date.now()) reminder?.remove();

        document.querySelectorAll('.closeCheckpointReminder').forEach((button) => {
            button.addEventListener('click', () => reminder?.remove());
        });
        document.getElementById('dismissCheckpointReminder')?.addEventListener('click', () => {
            const endOfDay = new Date();
            endOfDay.setHours(23, 59, 59, 999);
            localStorage.setItem(reminderKey, String(endOfDay.getTime()));
            reminder?.remove();
        });
    </script>
@endif
