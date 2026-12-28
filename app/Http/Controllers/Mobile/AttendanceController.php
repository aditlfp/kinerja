<?php

namespace App\Http\Controllers\Mobile;

use App\Http\Controllers\AbsensiController;
use App\Http\Controllers\Controller;
use App\Http\Controllers\DashboardController;
use App\Models\Absensi;
use App\Models\Izin;
use App\Models\Lokasi;
use App\Models\Shift;
use App\Models\User;
use App\Services\AbsensiService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Intervention\Image\ImageManagerStatic as Image;

class AttendanceController extends Controller
{
    private const COORDINATES = [
        'lat_user' => 'required|numeric|between:-90,90',
        'long_user' => 'required|numeric|between:-180,180',
    ];

    public function __construct(private AbsensiController $web) {}

    private function active(User $user, ?Carbon $at = null)
    {
        $reference = $at?->copy() ?? now();
        return $user->absensi()->with('shift')->whereNull('absensi_type_pulang')
            ->whereBetween('created_at', [$reference->copy()->subHours(16), $reference->copy()->endOfSecond()])
            ->latest('created_at')->latest('id');
    }

    private function formData(Request $request, ?Carbon $at = null): array
    {
        $user = $request->user();
        $at = $at?->copy()->setTimezone(config('app.timezone')) ?? now();
        abort_unless($user->kerjasama?->client && $user->divisi?->jabatan, 422, 'Data penempatan atau jabatan belum lengkap.');
        $data = $this->web->schedule($user, $at, true);
        $shifts = $data['shift'];
        $active = $this->active($user, $at)->first();
        $today = $user->absensi()->whereDate('tanggal_absen', $at->toDateString())->latest('id')->limit(2)->get(['masuk', 'terus']);
        $blocked = null;
        if ($active) {
            $blocked = 'Sudah absen masuk.';
        } elseif ($data['afaLib'] && (int) $user->divisi->jabatan_id !== 35) {
            $blocked = 'Jadwal tidak ada pada hari libur.';
        } elseif ($today->count() >= 2 || $today->first()?->terus) {
            $blocked = 'Sudah absen dua kali hari ini.';
        }
        $location = Lokasi::where('client_id', $user->kerjasama->client_id)->first();
        $checkoutWindow = $active ? \App\Services\AttendanceWindows::checkout($active, $user) : null;
        return [
            'user_id' => $user->id, 'server_time' => now()->toIso8601String(),
            'name' => $user->nama_lengkap, 'placement' => $user->kerjasama->client->name,
            'shifts' => $shifts->map(fn ($s) => $this->shiftOption($s))->values(),
            'equipment' => $user->divisi->perlengkapan->pluck('name')->values(),
            'requires_photo' => $user->kerjasama_id != 1 || !in_array((int)$user->devisi_id, [2, 3, 7, 8, 12, 14, 18], true),
            'kind' => $user->kerjasama_id != 1 && $today->first()?->masuk ? 'Meneruskan shift' : 'Masuk',
            'blocked' => $blocked,
            'location' => $location?->only(['latitude', 'longtitude', 'radius']),
            'active' => $active ? ['id' => $active->id, 'shift' => $active->shift?->shift_name,
                'start' => $active->absensi_type_masuk, 'end' => $active->shift?->jam_end,
                'started_at' => $active->created_at->toIso8601String(),
                'checkout_allowed' => $this->canCheckOut($active, $user),
                'checkout_window' => $checkoutWindow ? [
                    'opens_at' => $checkoutWindow[0]->toIso8601String(),
                    'closes_at' => $checkoutWindow[1]->toIso8601String(),
                ] : null] : null,
        ];
    }

    private function shiftOption(Shift $shift): array
    {
        return ['id' => $shift->id, 'label' => trim($shift->shift_name.' · '.$shift->jam_start.' – '.$shift->jam_end)];
    }

    public function attendance(Request $request)
    {
        return response()->json($this->formData($request));
    }

    private function canCheckOut(Absensi $entry, User $user, ?Carbon $at = null): bool
    {
        return \App\Services\AttendanceWindows::canCheckout($entry, $user, $at);
    }

    private function saveImage(Request $request, string $field, string $folder, bool $thumbnail = false): string
    {
        $name = Str::uuid().'.jpg';
        \Illuminate\Support\Facades\File::ensureDirectoryExists($folder);
        $image = Image::make($request->file($field)->getRealPath())->orientate();
        if ($thumbnail) $image->resize(450, 450);
        $image->save($folder.DIRECTORY_SEPARATOR.$name, 75, 'jpg');
        return $name;
    }

    public function checkIn(Request $request, AbsensiService $service, ?Carbon $occurredAt = null, bool $adminApproved = false)
    {
        $now = $occurredAt?->copy()->setTimezone(config('app.timezone')) ?? now();
        $data = $this->formData($request, $now);
        $allowedShiftIds = $adminApproved
            ? $this->leaveShifts($request->user())->pluck('id')->all()
            : $data['shifts']->pluck('id')->all();
        $input = $request->validate(self::COORDINATES + [
            'shift_id' => ['required', Rule::in($allowedShiftIds)],
            'equipment' => 'required|array|min:1', 'equipment.*' => ['string', 'distinct', Rule::in($data['equipment']->all())],
            'description' => 'nullable|string|max:2000',
            'image' => [($data['requires_photo'] ? 'required' : 'nullable'), 'image', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
        ]);
        $user = $request->user();
        abort_if($data['blocked'] && !$adminApproved, 422, $data['blocked'] ?? '');
        $shift = Shift::findOrFail($input['shift_id']);
        $start = $now->copy()->setTimeFromTimeString($shift->jam_start);
        $minutesEarly = ($start->timestamp - $now->copy()->startOfMinute()->timestamp) / 60;
        abort_if(!$adminApproved && (int)$user->devisi_id !== 12 && $minutesEarly > 90 && !in_array($user->jabatan?->code_jabatan, ['MCS','SPV','SPV-W'], true),
            422, 'Absensi dibuka 90 menit sebelum shift.');
        $location = $data['location'];
        abort_unless($location || $adminApproved, 422, 'Lokasi penempatan belum tersedia.');
        if (!$adminApproved && $location && (int)$user->devisi_id !== 12 && !in_array((int)$user->kerjasama_id, [29, 32], true)) {
            $distance = $this->web->distance($location['latitude'], $location['longtitude'], $input['lat_user'], $input['long_user']);
            abort_if(round($distance['meters']) > $location['radius'], 422, 'Kamu berada di luar radius penempatan.');
        }
        $office = (int)$user->kerjasama->client_id === 1;
        $grace = $office ? 32 : ((int)$user->kerjasama_id === 11 ? 15 : 5);
        $late = (int)$user->devisi_id !== 12 && $minutesEarly < -$grace && !($office && in_array($user->name, ['DIREKTUR','DIRUT','WAHYUDI'], true));
        $folder = public_path('storage/images');
        $saved = null;
        $attendanceId = null;
        try {
            DB::transaction(function () use ($user, $input, $shift, $now, $late, $service, $folder, $request, &$saved, &$attendanceId) {
                User::whereKey($user->id)->lockForUpdate()->firstOrFail();
                $existing = $user->absensi()->whereDate('tanggal_absen', $now)->latest('id')->limit(2)
                    ->lockForUpdate()->get(['id', 'masuk', 'terus']);
                $overlap = $user->absensi()->whereNull('absensi_type_pulang')
                    ->whereBetween('created_at', [$now->copy()->subHours(16), $now->copy()->addHours(16)])
                    ->lockForUpdate()->first(['id']);
                abort_if($overlap || $existing->count() >= 2 || $existing->first()?->terus,
                    409, 'Presensi bertumpang tindih atau sudah tercatat. Muat ulang data.');
                $saved = $request->hasFile('image') ? $this->saveImage($request, 'image', $folder) : null;
                $continue = $user->kerjasama_id != 1 && $existing->first()?->masuk;
                $attendance = $service->create(['user_id' => $user->id, 'kerjasama_id' => $user->kerjasama_id, 'shift_id' => $shift->id,
                    'perlengkapan' => json_encode($input['equipment']), 'keterangan' => $late ? 'telat' : 'masuk',
                    'absensi_type_masuk' => $now->format('H:i:s'), 'tanggal_absen' => $now->toDateString(), 'tipe_id' => 1,
                    'image' => $saved ?? 'no-image.jpg', 'deskripsi' => $input['description'] ?? null,
                    'msk_lat' => $input['lat_user'], 'msk_long' => $input['long_user'], 'masuk' => $continue ? null : 1, 'terus' => $continue ? 1 : null,
                    'created_at' => $now]);
                $attendanceId = $attendance->id;
                DB::table('attendance_location_points')->insert([
                    'attendance_id' => $attendanceId, 'user_id' => $user->id,
                    'latitude' => $input['lat_user'], 'longitude' => $input['long_user'],
                    'recorded_at' => $now,
                ]);
            });
        } catch (\Throwable $e) {
            if ($saved) \Illuminate\Support\Facades\File::delete($folder.DIRECTORY_SEPARATOR.$saved);
            throw $e;
        }
        return response()->json(['message' => 'Absen masuk berhasil disimpan.',
            'attendance_id' => $attendanceId], 201);
    }

    public function checkOut(Request $request, int $id, ?Carbon $occurredAt = null, bool $adminApproved = false)
    {
        $input = $request->validate(self::COORDINATES);
        $user = $request->user();
        $eventAt = $occurredAt?->copy()->setTimezone(config('app.timezone')) ?? now();
        return DB::transaction(function () use ($user, $id, $input, $eventAt, $adminApproved) {
            $entry = $this->active($user, $eventAt)->whereKey($id)->lockForUpdate()->firstOrFail();
            abort_unless($adminApproved || $this->canCheckOut($entry, $user, $eventAt), 422, 'Belum masuk waktu absen pulang.');
            $locations = Lokasi::where('client_id', $entry->kerjasama?->client_id)->get();
            abort_if(!$adminApproved && $locations->isEmpty(), 422, 'Lokasi mitra belum tersedia.');
            if (!$adminApproved && (int)$user->kerjasama_id !== 1) {
                abort_unless($locations->contains(fn ($l) => $this->web->distance($l->latitude, $l->longtitude, $input['lat_user'], $input['long_user'])['meters'] <= $l->radius),
                    422, 'Kamu berada di luar radius penempatan.');
            } elseif ((int)$user->kerjasama_id === 1) {
                $delta = Carbon::parse($entry->absensi_type_masuk)->diffInMinutes(Carbon::parse('08:15:00'));
                $entry->point_id = $entry->keterangan === 'telat' ? ($delta <= 15 ? 2 : null) : 1;
            }
            $entry->absensi_type_pulang = $eventAt->format('H:i:s');
            $entry->plg_lat = $input['lat_user'];
            $entry->plg_long = $input['long_user'];
            $entry->save();
            DB::table('attendance_location_points')->insert([
                'attendance_id' => $entry->id, 'user_id' => $user->id,
                'latitude' => $input['lat_user'], 'longitude' => $input['long_user'],
                'recorded_at' => $eventAt,
            ]);
            \Illuminate\Support\Facades\Cache::forget('attendance-watch:'.$entry->id);
            \Illuminate\Support\Facades\Cache::forget('attendance-live:'.$entry->id);
            return response()->json(['message' => 'Absen pulang berhasil disimpan.']);
        });
    }

    public function prayerTime(Request $request, DashboardController $dashboard)
    {
        $request->validate(['lat' => 'required|numeric|between:-90,90', 'lng' => 'required|numeric|between:-180,180']);
        return $dashboard->waktuSholat($request);
    }

    public function pray(Request $request, int $id, DashboardController $dashboard, ?Carbon $occurredAt = null, bool $adminApproved = false)
    {
        $input = $request->validate(self::COORDINATES + ['camera_photo' => 'required|image|mimes:jpg,jpeg,png,webp|max:10240',
            'prayer' => ['required', Rule::in(['Subuh','Zuhur','Ashar','Maghrib','Isya'])]]);
        $user = $request->user();
        $eventAt = $occurredAt?->copy()->setTimezone(config('app.timezone')) ?? now();
        $this->active($user, $eventAt)->whereKey($id)->firstOrFail();
        $request->merge(['lat' => $input['lat_user'], 'lng' => $input['long_user']]);
        if (!$adminApproved) {
            $valid = $dashboard->waktuSholat($request, $eventAt)->getData(true);
            abort_unless(($valid['sholat_sekarang'] ?? null) === $input['prayer'], 422, 'Waktu sholat sudah berubah atau sudah tercatat.');
        }
        [$field, $photo] = match($input['prayer']) {
            'Subuh' => ['subuh','fotoSubuh'], 'Zuhur' => ['dzuhur','fotoDzuhur'], 'Ashar' => ['asar','fotoAsar'],
            'Maghrib' => ['maghrib','fotoMaghrib'], 'Isya' => ['isya','fotoIsya'],
        };
        $folder = public_path('storage/sholat');
        $saved = null;
        try {
            DB::transaction(function () use ($id, $user, $field, $photo, $request, $input, $folder, $eventAt, &$saved) {
                $entry = $this->active($user, $eventAt)->whereKey($id)->lockForUpdate()->firstOrFail();
                abort_if($entry->$field, 409, 'Sholat sudah tercatat.');
                $saved = $this->saveImage($request, 'camera_photo', $folder);
                $entry->fill([$field => 1, $photo => $saved, $field.'_lat' => $input['lat_user'], $field.'_long' => $input['long_user']])->save();
            });
        } catch (\Throwable $e) {
            if ($saved) \Illuminate\Support\Facades\File::delete($folder.DIRECTORY_SEPARATOR.$saved);
            throw $e;
        }
        return response()->json(['message' => 'Absen sholat berhasil disimpan.']);
    }

    public function history(Request $request)
    {
        $request->validate(['search' => 'nullable|date_format:Y-m', 'page' => 'nullable|integer|min:1']);
        $view = $this->web->historyAbsensi($request)->getData();
        $page = $view['absen'];
        $rows = $page->getCollection()->map(fn ($a) => [
            'date' => $a->tanggal_absen, 'shift' => $a->shift?->shift_name, 'start' => $a->absensi_type_masuk,
            'end' => $a->absensi_type_pulang, 'description' => $a->deskripsi, 'status' => $a->keterangan,
            'late_minutes' => $this->lateMinutes($a),
            'equipment' => json_decode($a->perlengkapan ?? '[]', true), 'point' => $a->point?->sac_point,
        ]);
        return response()->json(['items' => $rows, 'last_page' => $page->lastPage(),
            'percent' => round($view['persentase']), 'status' => $view['status'], 'late' => $view['telat']]);
    }

    private function lateMinutes(Absensi $entry): ?int
    {
        if ($entry->keterangan !== 'telat' || !$entry->shift?->jam_start || !$entry->absensi_type_masuk) {
            return null;
        }

        $date = $entry->tanggal_absen;
        if (!$date) return null;

        $scheduled = Carbon::parse($date.' '.$entry->shift->jam_start);
        $checkedIn = Carbon::parse($date.' '.$entry->absensi_type_masuk);
        if ($entry->shift->is_overnight && $checkedIn->lt($scheduled)) {
            $checkedIn->addDay();
        }

        return max(0, intdiv($checkedIn->timestamp - $scheduled->timestamp, 60));
    }

    private function leaveShifts(User $user)
    {
        return Shift::where('client_id', $user->kerjasama?->client_id)
            ->whereHas('jabatan', fn ($q) => $q->where('divisi_id', $user->devisi_id))->orderBy('jam_start');
    }

    public function leaveForm(Request $request)
    {
        $user = $request->user();
        return response()->json(['name' => $user->nama_lengkap, 'placement' => $user->kerjasama?->client?->name,
            'shifts' => $this->leaveShifts($user)->get()->map(fn ($s) => $this->shiftOption($s))]);
    }

    public function submitLeave(Request $request)
    {
        $user = $request->user();
        $input = $request->validate(['shift_id' => 'required|integer', 'alasan_izin' => 'required|string|max:3000',
            'img' => 'required|image|mimes:jpg,jpeg,png,gif,webp|max:10240']);
        if (!$this->leaveShifts($user)->whereKey($input['shift_id'])->exists()) {
            throw ValidationException::withMessages(['shift_id' => 'Shift tidak tersedia untuk penempatan dan divisi Anda.']);
        }
        $folder = storage_path('app/public/images');
        $name = $this->saveImage($request, 'img', $folder, true);
        try {
            Izin::create(['user_id' => $user->id, 'kerjasama_id' => $user->kerjasama_id, 'shift_id' => $input['shift_id'],
                'alasan_izin' => $input['alasan_izin'], 'img' => $name]);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\File::delete($folder.DIRECTORY_SEPARATOR.$name);
            throw $e;
        }
        return response()->json(['message' => 'Pengajuan izin berhasil disimpan.'], 201);
    }

    public function leaveHistory(Request $request)
    {
        $request->validate(['page' => 'nullable|integer|min:1']);
        $page = Izin::where('user_id', $request->user()->id)->with('shift')->latest('id')->paginate(30);
        return response()->json(['items' => $page->getCollection()->map(fn ($i) => [
            'date' => $i->created_at?->toDateString(), 'shift' => $i->shift?->shift_name,
            'description' => $i->alasan_izin, 'status' => $i->approve_status, 'image' => $i->img && $i->img !== 'no-image.jpg'
                ? asset('storage/images/'.rawurlencode(basename($i->img))) : null,
        ]), 'last_page' => $page->lastPage()]);
    }
}
