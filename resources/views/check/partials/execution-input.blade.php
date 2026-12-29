<div class="mt-4 grid gap-3 sm:grid-cols-3">
    <label class="text-sm font-semibold">Jam pelaksanaan (WIB)
        <input class="execution-time input input-bordered mt-2 w-full font-normal" type="time"
            value="{{ substr($item->execution_time ?? '', 0, 5) }}" {{ $locked ?? '' }}>
    </label>
    <label class="text-sm font-semibold sm:col-span-2">Tempat pelaksanaan
        <input class="execution-place input input-bordered mt-2 w-full font-normal" maxlength="200"
            placeholder="Contoh: Lobi kantor pusat" value="{{ $item->execution_place ?? '' }}" {{ $locked ?? '' }}>
    </label>
</div>
