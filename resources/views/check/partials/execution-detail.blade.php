@php($details = $item->executionDetails())
<dl class="my-3 space-y-1 rounded-xl bg-slate-50 p-3 text-sm text-slate-700">
    <div><dt class="inline font-semibold">Pelaksanaan</dt> <dd class="inline">{{ $details['execution_label'] }}</dd></div>
    <div><dt class="inline font-semibold">Tempat</dt> <dd class="inline break-words">{{ $details['execution_place'] ?: 'Tidak tercatat' }}</dd></div>
    <div><dt class="inline font-semibold">Dilaporkan</dt> <dd class="inline">{{ $details['reported_label'] }}</dd></div>
    @if($details['map_url'])
        <a class="inline-block text-blue-700 underline" href="{{ $details['map_url'] }}" target="_blank" rel="noopener">Lokasi pelaporan</a>
    @endif
</dl>
