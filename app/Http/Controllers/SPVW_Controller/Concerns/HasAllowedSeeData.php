<?php

namespace App\Http\Controllers\SPVW_Controller\Concerns;

trait HasAllowedSeeData
{
    protected function allowedSeeData(): array
    {
        $authJabatan = (int) (auth()->user()->jabatan_id ?? 0);

        return \App\Services\SpvwRecapAccess::visiblePositions($authJabatan);
    }
}
