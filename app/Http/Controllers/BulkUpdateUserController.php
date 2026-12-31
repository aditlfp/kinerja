<?php

namespace App\Http\Controllers;

use App\Services\BulkUserNames;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class BulkUpdateUserController extends Controller
{
    public function __construct(private BulkUserNames $names) {}

    private function key(Request $request): string
    {
        abort_unless((int) $request->user()?->role_id === 2, 403);

        $scope = $request->session()->remember('bulk_name_scope', fn () => (string) Str::uuid());

        return 'bulk-user-names:v2:'.$request->user()->getKey().':'.$scope;
    }

    private function load(string $key): array
    {
        $value = Cache::get($key);

        return $value ? Crypt::decrypt($value) : [];
    }

    private function save(string $key, array $state): void
    {
        if (! Cache::put($key, Crypt::encrypt($state), now()->addMinutes(15))) {
            throw ValidationException::withMessages(['excel' => 'Data sementara gagal disimpan. Coba berkas yang lebih kecil.']);
        }
    }

    public function index(Request $request)
    {
        $state = $this->load($this->key($request));

        return response()->view('admin.user.bulk-update', compact('state'))->header('Cache-Control', 'private, no-store');
    }

    public function upload(Request $request)
    {
        $key = $this->key($request);
        $data = $request->validate([
            'excel' => 'required|file|mimes:xlsx,xls|max:5120',
        ], ['excel.mimes' => 'Pilih berkas Excel .xlsx atau .xls.', 'excel.max' => 'Ukuran maksimal 5 MB.']);
        $state = $this->names->read($data['excel']);
        $state['file'] = $data['excel']->getClientOriginalName();
        $state['token'] = (string) Str::uuid();
        $this->save($key, $state);

        return to_route('admin.user.bulkUpdate');
    }

    public function preview(Request $request)
    {
        $key = $this->key($request);
        $state = $this->load($key);
        $this->verify($request, $state);
        $allowed = Rule::in(array_keys($state['columns']));
        $data = $request->validate([
            'header' => ['sometimes', 'integer', 'between:0,100', Rule::in([0, ...array_keys($state['rows'])])],
            'username' => ['required', 'string', $allowed],
            'full_name' => ['required', 'string', 'different:username', $allowed],
        ], ['full_name.different' => 'Kolom username dan nama lengkap harus berbeda.']);
        $state['header'] = (int) ($data['header'] ?? $state['header']);
        $rows = array_filter($state['rows'], fn ($number) => $number > $state['header'], ARRAY_FILTER_USE_KEY);
        if (! $rows || count($rows) > 5000) {
            throw ValidationException::withMessages(['header' => 'Pilih baris yang menyisakan 1 hingga 5.000 baris data.']);
        }
        $items = $this->names->preview($rows, $data['username'], $data['full_name']);
        $state['items'] = $items;
        $state['ready'] = count(array_column($items, 'id'));
        $state['mapping'] = $data;
        $state['token'] = (string) Str::uuid();
        $this->save($key, $state);

        return to_route('admin.user.bulkUpdate');
    }

    public function apply(Request $request)
    {
        $key = $this->key($request);
        $state = $this->load($key);
        $this->verify($request, $state);
        abort_unless(! empty($state['ready']), 422);
        $request->validate(['confirm' => 'accepted'], ['confirm.accepted' => 'Konfirmasi pratinjau terlebih dahulu.']);
        // Only the server-side snapshot is trusted. A double submit cannot claim it twice.
        if (! Cache::add($key.':used:'.$state['token'], true, now()->addMinutes(16))) {
            return to_route('admin.user.bulkUpdate')->withErrors(['excel' => 'Pratinjau sudah diproses.']);
        }
        Cache::forget($key);
        $changed = $this->names->apply($state['items']);
        $skipped = count($state['items']) - $changed;
        $stale = $state['ready'] - $changed;

        return to_route('admin.user.bulkUpdate')->with('bulk_result', compact('changed', 'skipped', 'stale'));
    }

    public function cancel(Request $request)
    {
        $key = $this->key($request);
        $this->verify($request, $this->load($key));
        Cache::forget($key);

        return to_route('admin.user.bulkUpdate');
    }

    private function verify(Request $request, array $state): void
    {
        if (! $state || $request->input('token') !== $state['token']) {
            throw ValidationException::withMessages(['excel' => 'Sesi impor kedaluwarsa atau berubah. Periksa berkas dan ulangi pratinjau.'])
                ->redirectTo(route('admin.user.bulkUpdate'));
        }
    }
}
