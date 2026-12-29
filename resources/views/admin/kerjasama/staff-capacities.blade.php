<fieldset class="space-y-3 border-t border-gray-100 pt-4">
    <legend class="px-1 text-sm font-semibold text-gray-800">Kuota karyawan aktif</legend>
    <p id="staff-capacity-help" class="text-sm text-gray-600">Kosongkan untuk tanpa batas. Isi 0 jika tidak boleh ada penambahan.</p>

    <div class="grid gap-4 md:grid-cols-2">
        @foreach (['cleaning_service_capacity' => 'Cleaning Service', 'security_capacity' => 'Security'] as $field => $label)
            <div>
                <label for="{{ $field }}" class="mb-1.5 block text-xs font-semibold uppercase tracking-wide text-gray-600">{{ $label }}</label>
                <input type="number" inputmode="numeric" min="0" max="2147483647" step="1"
                    name="{{ $field }}" id="{{ $field }}" value="{{ old($field, $agreement?->{$field}) }}"
                    aria-describedby="staff-capacity-help{{ $errors->has($field) ? ' '.$field.'-error' : '' }}"
                    @if ($errors->has($field)) aria-invalid="true" @endif
                    class="h-10 w-full rounded-xl border border-gray-200 bg-gray-50 px-3 text-sm text-gray-800 focus:border-blue-300 focus:bg-white focus:outline-hidden" />
                @error($field)
                    <p id="{{ $field }}-error" class="mt-2 text-sm text-red-600">{{ $message }}</p>
                @enderror
            </div>
        @endforeach
    </div>
</fieldset>
