<?php

namespace App\Http\Controllers\Mobile;

use App\Services\WorkOrderInbox;
use App\Models\SlipGaji;
use App\Services\MobileRejectedNotices;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class EmployeeDashboard
{
    private static function menu(array $item): array
    {
        return [
            'key' => $item['key'] ?? Str::slug($item['label']),
            'label' => $item['label'], 'color' => $item['color'],
            'enabled' => !($item['disabled'] ?? false),
            'external_url' => isset($item['url']) && in_array(parse_url($item['url'], PHP_URL_HOST),
                ['laporan-sac.sac-po.com', 'sppd-online.sac-po.com', 'baca-alquran.sac-po.com'], true) ? $item['url'] : null,
        ];
    }

    public static function response(array $data)
    {
        $user = $data['user'];
        $contract = $data['kontrak'];
        $slipPeriod = $data['showSlipNotification'] ? SlipGaji::recentPeriod($user, now('Asia/Jakarta')) : null;
        $internal = (int) $user->kerjasama_id === 1;
        $active = $data['absenP'] ?? null;
        $status = $active ? 'working' : ($data['hasRecentAbsensi'] ? 'finished' : 'absent');
        $window = $active ? \App\Services\AttendanceWindows::checkout($active, $user) : null;
        $contractStatus = $contract?->isActive() ? 'active' : ($contract?->isPending() ? 'pending' : ($contract?->isProses() ? 'processing' : null));
        return response()->json([
            'name' => $user->nama_lengkap, 'server_time' => now()->toIso8601String(),
            'checkout' => $window ? [
                'id' => $active->id,
                'opens_at' => $window[0]->toIso8601String(),
                'closes_at' => $window[1]->toIso8601String(),
            ] : null,
            'attendance_status' => $status, 'leave_status' => $data['izin'] ? $data['statusMessage'] : null,
            'show_slip_notice' => $slipPeriod !== null, 'slip_period' => $slipPeriod,
            'contract_status' => $contractStatus,
            'main' => $data['dashboardMenus']->map(self::menu(...))->values(),
            'extra' => $data['dashboardAddMenus']->map(self::menu(...))->values(),
            'history' => $data['historyMenus']->where('show', true)->map(self::menu(...))->values(),
            'recap_reminder' => $data['recapReminder'] ?? null,
            'missing_dates' => $data['missingCheckpointDates']->values(),
            'rejected' => app(MobileRejectedNotices::class)->visible($data['rejectedCheckpoints'], $user->id),
            'news' => $data['hitungNews']->map(fn ($item) => ['id' => $item->id, 'image' => asset('storage/images/'.$item->image)])->values(),
            'notifications' => WorkOrderInbox::feed($user, $internal ? 30 : 0)->map(fn ($n) => [
                'id' => $n->id, 'title' => $n->data['title'] ?? 'Notifikasi', 'message' => $n->data['message'] ?? '',
                'pending_evidence' => (bool) $n->pending_evidence, 'read' => !$n->pending_evidence && $n->read_at !== null, 'checkpoint_id' => $n->data['check_point_id'] ?? null,
                'work_order_id' => $n->data['work_order_id'] ?? null,
            ]),
        ])->header('Cache-Control', 'private, no-store');
    }

    private function owner(Request $request)
    {
        abort_unless((int) $request->user()->kerjasama_id === 1, 403);
        return $request->user();
    }

    public function openRejected(Request $request, int $itemId, MobileRejectedNotices $notices)
    {
        $expiresAt = $notices->open($request->user(), $itemId);
        return response()->json(['expires_at' => $expiresAt->toIso8601String()]);
    }

    public function read(Request $request, string $id)
    {
        $notification = $this->owner($request)->notifications()->whereKey($id)->first();
        if (! $notification) {
            return response()->json(['read' => false, 'missing' => true]);
        }

        if (WorkOrderInbox::protected($request->user(), $notification)) {
            return response()->json(['read' => false, 'pending_evidence' => true]);
        }
        $notification->markAsRead();
        return response()->json(['read' => true]);
    }

    public function readAll(Request $request)
    {
        $remaining = WorkOrderInbox::readAll($this->owner($request));
        return response()->json(['read' => !$remaining, 'remaining' => $remaining]);
    }

    public function dismiss(Request $request, string $id)
    {
        $notice = $this->owner($request)->notifications()->whereKey($id)->first();
        if ($notice && WorkOrderInbox::protected($request->user(), $notice)) {
            return response()->json(['deleted' => false, 'pending_evidence' => true]);
        }
        $deleted = $notice?->delete() ?? false;
        return response()->json(['deleted' => $deleted, 'missing' => ! $deleted]);
    }
}
