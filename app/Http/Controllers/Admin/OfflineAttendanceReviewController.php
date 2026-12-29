<?php

namespace App\Http\Controllers\Admin;

use App\Models\MobileAttendanceEvent;
use App\Services\OfflineAttendanceService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class OfflineAttendanceReviewController
{
    public function index(Request $request)
    {
        $this->ensureAdmin($request);
        $events = MobileAttendanceEvent::query()
            ->with('user')
            ->where('status', 'needs_review')
            ->orderBy('received_at')
            ->paginate(25);

        return view('admin.attendance.offline-review', compact('events'));
    }

    public function photo(Request $request, MobileAttendanceEvent $event)
    {
        $this->ensureAdmin($request);
        abort_unless($event->status === 'needs_review', 404);
        $path = $event->payload['private_photo_path'] ?? null;
        abort_unless($path && str_starts_with($path, 'offline-attendance/')
            && Storage::disk('local')->exists($path), 404);

        return response()->file(Storage::disk('local')->path($path), [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function approve(Request $request, MobileAttendanceEvent $event, OfflineAttendanceService $service)
    {
        $this->ensureAdmin($request);
        $service->review($event, $request->user(), true);
        return redirect()->route('admin.attendance.offline-review')->with('status', 'Event absensi disetujui.');
    }

    public function reject(Request $request, MobileAttendanceEvent $event, OfflineAttendanceService $service)
    {
        $this->ensureAdmin($request);
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:1000']]);
        $service->review($event, $request->user(), false, $data['reason']);
        return redirect()->route('admin.attendance.offline-review')->with('status', 'Event absensi ditolak.');
    }

    private function ensureAdmin(Request $request): void
    {
        abort_unless((int) $request->user()?->role_id === 2, 403, 'Hanya admin yang dapat meninjau event absensi.');
    }
}
