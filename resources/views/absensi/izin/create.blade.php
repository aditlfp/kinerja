<x-app-layout>
        <div class="pt-5 bg-transparent ring-0 shadow-none"></div>
        <div class="-mx-5 bg-slate-50 px-4 py-5 text-slate-800 sm:-mx-10">
            <div class="mx-auto flex w-full max-w-2xl items-center justify-between">
                <a href="{{ route('dashboard.index') }}">
                    <img src="{{ URL::asset('logo/logo_kinerja.png') }}" alt="Logo Kinerja" class="h-auto w-32">
                </a>
                <p class="flex items-center gap-2 text-sm font-black text-slate-500 sm:text-lg">
                    <i class="ri-calendar-close-line"></i> Halaman Izin
                </p>
            </div>

            <div class="mx-auto w-full max-w-2xl pt-8">
                <p class="mb-5 border-l-4 border-sky-500 pl-3 text-xl font-black uppercase">Ajukan Izin</p>

                <div class="overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-slate-200">
                    <form action="{{ route('izin.store') }}" method="POST" enctype="multipart/form-data" id="form-izin" class="space-y-5 p-4 sm:p-6">
                        @csrf

                        <div>
                            <x-input-label for="nama_lengkap" :value="__('Nama Lengkap')" />
                            <input type="hidden" name="user_id" value="{{ Auth::user()->id }}">
                            <x-text-input id="nama_lengkap" class="mt-1 block w-full bg-slate-50" type="text"
                                value="{{ Auth::user()->nama_lengkap }}" readonly required />
                            <x-input-error :messages="$errors->get('user_id')" class="mt-2" />
                        </div>

                        <div>
                            <x-input-label for="kerjasama_name" :value="__('Bermitra dengan')" />
                            <input type="hidden" name="kerjasama_id" value="{{ Auth::user()->kerjasama_id }}">
                            <x-text-input id="kerjasama_name" class="mt-1 block w-full bg-slate-50" type="text"
                                value="{{ Auth::user()->kerjasama->client->name }}" readonly required />
                            <x-input-error :messages="$errors->get('kerjasama_id')" class="mt-2" />
                        </div>

                        <div>
                            <x-input-label for="shift_id" :value="__('Pilih shift')" />
                            <select name="shift_id" id="shift_id" class="select select-bordered mt-1 w-full font-normal focus:border-sky-500 focus:outline-none" required>
                                <option disabled selected>-- Pilih Shift --</option>
                                @forelse ($shift as $i)
                                    @if (Auth::user()->kerjasama->client_id == $i->client_id && Auth::user()->devisi_id == $i->jabatan->divisi_id)
                                        <option value="{{ $i->id }}">{{ $i->jabatan->name_jabatan }} | {{ $i->shift_name }} | {{ $i->jam_start }}</option>
                                    @endif
                                @empty
                                    <option disabled>~ Tidak ada shift ~</option>
                                @endforelse
                            </select>
                            <x-input-error :messages="$errors->get('shift_id')" class="mt-2" />
                        </div>

                        <div>
                            <x-input-label for="alasan_izin" :value="__('Alasan izin')" />
                            <textarea name="alasan_izin" id="alasan_izin" rows="4" class="textarea textarea-bordered mt-1 w-full focus:border-sky-500 focus:outline-none" placeholder="Masukkan alasan izin..." required>{{ old('alasan_izin') }}</textarea>
                            <x-input-error :messages="$errors->get('alasan_izin')" class="mt-2" />
                        </div>

                        <div>
                            <x-input-label for="img" :value="__('Bukti izin')" />
                            <div class="preview mt-2 hidden w-full">
                                <label for="img" class="flex cursor-pointer justify-center">
                                    <img class="img1 max-h-48 rounded-xl object-contain ring-1 ring-slate-200" src="" alt="Pratinjau bukti izin">
                                </label>
                            </div>
                            <label for="img" class="iImage1 mt-2 flex cursor-pointer flex-col items-center justify-center rounded-xl border-2 border-dashed border-slate-300 bg-slate-50 p-6 transition hover:border-sky-400 hover:bg-sky-50">
                                <i class="ri-image-add-line text-3xl text-slate-500"></i>
                                <span class="mt-1 text-sm font-semibold text-slate-600">Pilih gambar bukti izin</span>
                                <span class="mt-1 text-xs text-slate-400">Format gambar yang didukung</span>
                                <input id="img" class="hidden" type="file" name="img" accept="image/*" required>
                            </label>
                            <x-input-error :messages="$errors->get('img')" class="mt-2" />
                        </div>

                        <div class="flex justify-end gap-2 border-t border-slate-100 pt-4">
                            <a href="{{ route('dashboard.index') }}" class="rounded-lg bg-slate-200 px-4 py-2 text-sm font-semibold text-slate-700 transition hover:bg-slate-300">Kembali</a>
                            <button type="submit" class="rounded-lg bg-sky-500 px-4 py-2 text-sm font-semibold text-white transition hover:bg-sky-600 disabled:cursor-not-allowed disabled:bg-sky-300" id="btnIzin">Ajukan Izin</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <script>
            $(document).ready(function () {
                $('#img').on('change', function (event) {
                    const file = event.target.files[0];
                    if (!file) return;
                    $('.img1').attr('src', URL.createObjectURL(file));
                    $('.preview').removeClass('hidden');
                    $('.iImage1').addClass('hidden');
                });

                $('#form-izin').on('submit', function () {
                    $('#btnIzin').prop('disabled', true).text('Tunggu...');
                });
            });
        </script>
</x-app-layout>
