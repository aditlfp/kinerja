<?php

namespace App\Http\Controllers;

use App\Models\Kerjasama;
use App\Services\DashboardMenus;
use Illuminate\Http\Request;

final class DireksiMitraController extends Controller
{
    public function __invoke(Request $request)
    {
        abort_unless(DashboardMenus::isDireksi($request->user()), 403);
        $input = $request->validate(['q' => 'nullable|string|max:80', 'page' => 'nullable|integer|min:1']);
        $search = trim($input['q'] ?? '');
        $mobile = $request->routeIs('mobile.direksi.mitra');
        $today = today('Asia/Jakarta');
        $start = $today->toDateString();
        $end = $today->copy()->addDays(30)->toDateString();
        $query = Kerjasama::query()
            ->when($search !== '', fn ($query) => $query->whereHas('client',
                fn ($client) => $client->where('name', 'like', '%'.$search.'%')));

        $filter = $request->validate(['status' => 'nullable|in:all,active,soon,expired'])['status'] ?? 'all';
        $counts = (clone $query)->selectRaw(
            'COUNT(*) AS total, COUNT(CASE WHEN experied >= ? THEN 1 END) AS current_count,
             COUNT(CASE WHEN experied BETWEEN ? AND ? THEN 1 END) AS soon,
             COUNT(CASE WHEN experied < ? THEN 1 END) AS expired',
            [$start, $start, $end, $start]
        )->first();
        match ($filter) {
            'active' => $query->where('experied', '>=', $start),
            'soon' => $query->whereBetween('experied', [$start, $end]),
            'expired' => $query->where('experied', '<', $start),
            default => null,
        };

        $contracts = $query->with('client:id,name')
            ->orderBy('experied')->orderBy('id')
            ->paginate(15, ['id', 'client_id', 'value', 'experied', 'cleaning_service_capacity', 'security_capacity'])
            ->withQueryString()
            ->through(function (Kerjasama $row) use ($today) {
                $date = date_create_immutable($row->experied ?: 'invalid', $today->getTimezone());
                $value = trim((string) $row->value);

                return (object) [
                    'days' => $date ? (int) $today->diff($date)->format('%r%a') : null,
                    'name' => $row->client?->name ?? '—',
                    'value' => preg_match('/^[0-9.]+$/', $value) ? toRupiah($value) : ($value ?: '—'),
                    'expiry' => $date ? \Carbon\Carbon::instance($date)->locale('id')->translatedFormat('d F Y') : '—',
                    'cleaning_service_capacity' => $row->cleaning_service_capacity,
                    'security_capacity' => $row->security_capacity,
                ];
            });

        if ($mobile) {
            return response()->json(['counts' => [
                'all' => (int) $counts->total, 'active' => (int) $counts->current_count,
                'soon' => (int) $counts->soon, 'expired' => (int) $counts->expired,
            ], 'items' => $contracts->items(), 'total' => $contracts->total(),
                'last_page' => $contracts->lastPage()])->header('Cache-Control', 'private, no-store');
        }

        $view = $request->ajax() ? 'direksi.mitra-results' : 'direksi.mitra';

        return response()->view($view, compact('contracts', 'search', 'filter', 'counts'))
            ->header('Cache-Control', 'private, no-store');
    }
}
