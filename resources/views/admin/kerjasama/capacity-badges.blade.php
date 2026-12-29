<div class="flex flex-wrap items-center gap-2">
    <span class="inline-flex items-center gap-1.5 whitespace-nowrap rounded-md bg-emerald-50 px-2 py-1 ring-1 ring-inset ring-emerald-200/70" title="Cleaning Service">
        <span class="text-[11px] font-medium text-emerald-600">OCS</span>
        <span class="text-xs font-semibold tabular-nums text-emerald-800">{{ $agreement->cleaning_service_capacity ?? 'Tanpa batas' }}</span>
    </span>
    <span class="inline-flex items-center gap-1.5 whitespace-nowrap rounded-md bg-blue-50 px-2 py-1 ring-1 ring-inset ring-blue-200/70" title="Security">
        <span class="text-[11px] font-medium text-blue-600">SCR</span>
        <span class="text-xs font-semibold tabular-nums text-blue-800">{{ $agreement->security_capacity ?? 'Tanpa batas' }}</span>
    </span>
</div>
