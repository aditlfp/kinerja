<x-admin-layout :fullWidth="true">
    @section('title', 'Tambah User Instant')

    <section class="mx-auto max-w-4xl space-y-5" aria-labelledby="bulk-title">
        <a href="{{ route('admin.user.index') }}" class="inline-flex items-center gap-2 text-sm font-semibold text-gray-600 hover:text-blue-700">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                <path d="M20 12H4m7-7-7 7 7 7"/>
            </svg>
            Daftar user
        </a>

        @if ($credentials)
            <section class="rounded-2xl border border-gray-200 bg-white p-4 shadow-sm sm:p-6" x-data="{ visible: false }">
                <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                    <div role="status">
                        <h2 class="text-lg font-semibold text-green-800">{{ count($credentials) }} akun berhasil dibuat</h2>
                    </div>
                    <form method="POST" action="{{ route('admin.user.bulkExport') }}">
                        @csrf
                        <input type="hidden" name="batch_id" value="{{ $batchId }}">
                        <button type="submit" class="inline-flex w-full items-center justify-center gap-2 whitespace-nowrap rounded-xl px-4 py-3 text-sm font-semibold text-white hover:opacity-90" style="background:#08734f">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                <path d="M12 3v12m-5-5 5 5 5-5M4 15v5h16v-5"/>
                            </svg>
                            Export Excel
                        </button>
                    </form>
                </div>
                <div class="mt-4 overflow-auto rounded-xl border border-gray-200" style="max-height: min(40vh, 22rem)">
                    <table class="w-full text-left text-sm" style="overflow:visible">
                        <thead class="sticky top-0 bg-gray-100">
                            <tr>
                                <th class="px-4 py-3">Username</th>
                                <th class="px-4 py-3">
                                    <div class="flex flex-wrap items-center justify-between gap-2">
                                        Password
                                        <button type="button" @click="visible = !visible" :aria-pressed="visible"
                                            class="text-xs font-semibold text-blue-700 hover:underline"
                                            x-text="visible ? 'Sembunyikan' : 'Tampilkan'">Tampilkan</button>
                                    </div>
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($credentials as $account)
                                <tr class="border-t border-gray-100 hover:bg-gray-50">
                                    <td class="px-4 py-2 font-mono">{{ $account['name'] }}</td>
                                    <td class="px-4 py-2 font-mono">
                                        <span x-show="!visible">&bull;&bull;&bull;&bull;&bull;&bull;</span>
                                        <span x-cloak x-show="visible">{{ $initialPassword }}</span>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <p class="mt-3 text-xs text-gray-600">File berisi password awal semua akun. Simpan di tempat aman dan minta pengguna mengganti password saat pertama masuk.</p>
            </section>
        @endif

        <form method="POST" action="{{ route('admin.user.bulkStore') }}" x-data="{ saving: false }"
            @submit="saving = true" @pageshow.window="saving = false"
            class="rounded-2xl border border-gray-200 bg-white shadow-sm">
            @csrf
            <header class="flex items-center gap-4 border-b border-gray-100 p-4 sm:p-6">
                <span class="hidden rounded-xl bg-blue-50 p-3 text-blue-700 sm:block">
                    <svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" aria-hidden="true">
                        <circle cx="9" cy="7" r="4"/><path d="M2 21v-2a6 6 0 0 1 6-6h2a6 6 0 0 1 6 6v2m3-15v8m-4-4h8"/>
                    </svg>
                </span>
                <h1 id="bulk-title" class="text-2xl font-semibold tracking-tight">Tambah User Instant</h1>
            </header>
            <div class="grid gap-5 p-4 sm:grid-cols-2 sm:p-6">
                @foreach ([
                    ['kerjasama_id', 'Mitra', $mitra, 'client.name'],
                    ['devisi_id', 'Divisi', $divisi, 'name'],
                    ['jabatan_id', 'Jabatan', $jabatan, 'name_jabatan'],
                ] as [$field, $label, $items, $attribute])
                    <div>
                        <label for="{{ $field }}" class="mb-1 block text-sm font-semibold">{{ $label }}</label>
                        <select required id="{{ $field }}" name="{{ $field }}" class="select select-bordered w-full border-gray-200 bg-white">
                            <option value="">Pilih {{ $label }}</option>
                            @foreach ($items as $item)
                                <option value="{{ $item->id }}" @selected(old($field) == $item->id)>{{ data_get($item, $attribute) }}</option>
                            @endforeach
                        </select>
                        <x-input-error :messages="$errors->get($field)" class="mt-1" />
                    </div>
                @endforeach
                <div>
                    <label for="jumlah" class="mb-1 block text-sm font-semibold">Jumlah Generate Akun</label>
                    <input required type="number" name="jumlah" id="jumlah" min="1" max="299" value="{{ old('jumlah', 1) }}"
                        class="input input-bordered w-full border-gray-200 bg-white" style="height:46px">
                    <p class="mt-1 text-xs text-gray-600">1 sampai 299 akun per proses.</p>
                    <x-input-error :messages="$errors->get('jumlah')" class="mt-1" />
                </div>
            </div>
            <footer class="flex flex-col gap-4 rounded-b-2xl border-t border-gray-100 bg-gray-50 p-4 sm:flex-row sm:items-center sm:justify-end sm:px-6">
                <button type="submit" :disabled="saving" x-text="saving ? 'Memproses...' : 'Generate Akun'"
                    class="whitespace-nowrap rounded-xl bg-blue-600 px-5 py-3 text-sm font-semibold text-white hover:bg-blue-700 disabled:opacity-50">Generate Akun</button>
            </footer>
        </form>

        <section id="riwayat" class="rounded-2xl border border-gray-200 bg-white shadow-sm">
            <header class="border-b border-gray-100 p-4 sm:p-6">
                <h2 class="text-lg font-semibold">Riwayat generate akun</h2>
            </header>
            <ul class="divide-y divide-gray-100">
                @forelse ($history as $entry)
                    @php($accounts = $entry->accounts)
                    <li class="flex flex-col gap-3 p-4 sm:flex-row sm:items-center sm:justify-between sm:px-6">
                        <div class="min-w-0 space-y-1 text-sm">
                            <div class="flex flex-wrap items-center gap-2">
                                <strong class="text-gray-900">{{ $entry->mitra ?? 'Hasil dari sesi sebelumnya' }}</strong>
                                <span class="rounded-lg bg-blue-50 px-2 py-1 text-xs font-semibold text-blue-700">{{ count($accounts) }} akun</span>
                            </div>
                            @if ($entry->divisi || $entry->jabatan)
                                <p class="text-gray-600">{{ $entry->divisi }} &middot; {{ $entry->jabatan }}</p>
                            @endif
                            <p class="text-xs text-gray-600">
                                @if (!$entry->divisi) Diimpor @endif
                                {{ $entry->created_at->format('d/m/Y H:i') }} &middot;
                                <span class="font-mono">{{ $accounts[0]['name'] }}@if(count($accounts) > 1) &ndash; {{ last($accounts)['name'] }}@endif</span>
                            </p>
                        </div>
                        <form method="POST" action="{{ route('admin.user.bulkExport') }}">
                            @csrf
                            <input type="hidden" name="batch_id" value="{{ $entry->id }}">
                            <button type="submit" aria-label="Export Excel mulai {{ $accounts[0]['name'] }}"
                                class="inline-flex w-full items-center justify-center gap-2 whitespace-nowrap rounded-xl border border-gray-200 px-4 py-2 text-sm font-semibold text-green-800 hover:bg-green-50">
                                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                                    <path d="M12 3v12m-5-5 5 5 5-5M4 15v5h16v-5"/>
                                </svg>
                                Export Excel
                            </button>
                        </form>
                    </li>
                @empty
                    <li class="p-6 text-center text-sm text-gray-600">Belum ada akun yang Anda buat melalui form ini.</li>
                @endforelse
            </ul>
            @if ($history->hasPages())
                <div class="border-t border-gray-100 p-4">{{ $history->fragment('riwayat')->links() }}</div>
            @endif
        </section>
    </section>
</x-admin-layout>
