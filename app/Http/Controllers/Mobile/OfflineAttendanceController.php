<?php

namespace App\Http\Controllers\Mobile;

use App\Http\Controllers\Controller;
use App\Services\OfflineAttendanceService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class OfflineAttendanceController extends Controller
{
    public function store(Request $request, OfflineAttendanceService $service)
    {
        $data = $request->validate([
            'client_event_id' => ['required', 'uuid'],
            'local_session_id' => ['required', 'uuid'],
            'attendance_id' => ['nullable', 'integer'],
            'type' => ['required', Rule::in(['check_in', 'prayer', 'check_out'])],
            'occurred_at' => ['nullable', 'date'],
            'device_time_candidate' => ['nullable', 'date'],
            'time_confidence' => ['required', Rule::in(['anchored', 'uncertain'])],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'accuracy_m' => ['required', 'numeric', 'min:0', 'max:10000'],
            'location_captured_at' => ['required', 'date'],
            'shift_id' => ['required_if:type,check_in', 'nullable', 'integer'],
            'equipment' => ['required_if:type,check_in', 'nullable', 'array', 'min:1'],
            'equipment.*' => ['string', 'distinct'],
            'description' => ['nullable', 'string', 'max:2000'],
            'prayer' => ['required_if:type,prayer', 'nullable', Rule::in(['Subuh', 'Zuhur', 'Ashar', 'Maghrib', 'Isya'])],
            'image' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
            'camera_photo' => ['required_if:type,prayer', 'nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
        ]);
        if (($data['time_confidence'] === 'anchored' && empty($data['occurred_at']))
            || ($data['time_confidence'] === 'uncertain' && empty($data['device_time_candidate']))) {
            return response()->json(['message' => 'Data waktu event tidak lengkap.'], 422);
        }

        $photo = $data['type'] === 'prayer'
            ? $request->file('camera_photo')
            : $request->file('image');
        unset($data['image'], $data['camera_photo']);
        return response()->json($service->submit($request->user(), $data, $photo));
    }
}
