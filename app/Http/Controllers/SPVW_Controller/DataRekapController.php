<?php

namespace App\Http\Controllers\SPVW_Controller;

use App\Http\Controllers\Concerns\LocksRekapByDueDate;
use App\Http\Controllers\Controller;
use App\Services\SpvwRecapAccess;
use App\Models\RekapDueDateSetting;

class DataRekapController extends Controller
{
    use LocksRekapByDueDate;

    public function index()
    {
        $sessionKey = 'spvw.selected_client_id';
        $modeSessionKey = 'spvw.rekap_mode';
        $hasClientParam = request()->has('client_id');
        $isResetFilter = request()->boolean('reset_filter');
        $selectedClientId = $hasClientParam
            ? (int) request('client_id', 0)
            : (int) session($sessionKey, 0);

        $clients = SpvwRecapAccess::clients(auth()->user())->get();

        if ($isResetFilter) {
            $selectedClientId = 0;
            session()->forget($sessionKey);
        }

        if ($selectedClientId <= 0 || !$clients->contains('id', $selectedClientId)) {
            $selectedClientId = 0;
            session()->forget($sessionKey);
        } else {
            session()->put($sessionKey, $selectedClientId);
        }

        $selectedMode = (string) request('mode', (string) session($modeSessionKey, 'pengajuan'));
        if (!in_array($selectedMode, ['pengajuan', 'riwayat'], true)) {
            $selectedMode = 'pengajuan';
        }
        session()->put($modeSessionKey, $selectedMode);

        $dueDate = RekapDueDateSetting::latest()->first();
        $isAfterDueDate = $this->isSubmissionLockedByDueDate();

        return view('spv_w_view.index', [
            'clients' => $clients,
            'selectedClientId' => $selectedClientId,
            'selectedMode' => $selectedMode,
            'dueDate' => $dueDate,
            'isAfterDueDate' => $isAfterDueDate,
            'isSubmissionLocked' => $isAfterDueDate,
        ]);
    }
}
