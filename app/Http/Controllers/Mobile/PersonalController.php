<?php

namespace App\Http\Controllers\Mobile;

use App\Http\Controllers\Controller;
use App\Models\Absensi;
use App\Models\Kontrak;
use App\Models\Laporan;
use App\Models\Rating;
use App\Models\SlipGaji;
use App\Models\User;
use Carbon\Carbon;
use Dompdf\Dompdf;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class PersonalController extends Controller
{
    public function rating(Request $request)
    {
        $rating = Rating::firstWhere('user_id', $request->user()->id);
        return response()->json(['score' => (($rating?->rate_mitra ?? 0) + ($rating?->rate_leader ?? 0)) / 2]);
    }

    public function history(Request $request)
    {
        $user = $request->user();
        $input = $request->validate(['month' => 'sometimes|date_format:Y-m']);
        $month = $input['month'] ?? now()->format('Y-m');
        $start = Carbon::createFromFormat('!Y-m', $month);
        $from = $start->toDateString();
        $until = $start->copy()->addMonth()->toDateString();
        $attendance = Absensi::with('shift')->where('user_id', $user->id)
            ->where('tanggal_absen', '>=', $from)->where('tanggal_absen', '<', $until)->orderByDesc('tanggal_absen')->orderByDesc('id')
            ->paginate(100, ['*'], 'attendance_page')
            ->through(fn ($a) => ['date' => substr((string) $a->getRawOriginal('tanggal_absen'), 0, 10), 'shift' => $a->shift?->shift_name,
                'in' => $a->absensi_type_masuk, 'out' => $a->absensi_type_pulang, 'status' => $a->keterangan]);
        $reports = Laporan::with('ruangan')->where('user_id', $user->id)->where('created_at', '>=', $from)->where('created_at', '<', $until)
            ->latest('id')->paginate(200, ['*'], 'reports_page')->through(fn ($r) => [
                'room' => $r->ruangan?->nama_ruangan, 'date' => $r->created_at?->format('Y-m-d'), 'note' => $r->keterangan,
                'photos' => collect([$r->image1, $r->image2, $r->image3])->map(fn ($file) =>
                    $file && $file !== 'no-image.jpg' ? asset('storage/images/'.rawurlencode(basename($file))) : null),
            ]);
        return response()->json(compact('month', 'attendance', 'reports'));
    }

    private function ownedContracts(User $user)
    {
        // Legacy contracts use the full employee name instead of a foreign key.
        // Ambiguous names must be resolved before disclosing a contract.
        abort_if(!$user->nama_lengkap || User::withTrashed()->where('nama_lengkap', $user->nama_lengkap)
            ->whereKeyNot($user->id)->exists(), 409, 'Identitas kontrak perlu dikonfirmasi oleh HRD.');
        return Kontrak::where('nama_pk_kda', $user->nama_lengkap);
    }

    public function profile(Request $request)
    {
        $user = $request->user();
        $photo = null;
        if ($user->image && $user->image !== 'no-image.jpg') {
            foreach (['images', 'user'] as $directory) {
                $path = $directory.'/'.basename($user->image);
                if (Storage::disk('public')->exists($path)) {
                    $photo = asset('storage/'.$path);
                    break;
                }
            }
        }
        try {
            $nik = $user->nik ? Crypt::decryptString($user->nik) : null;
        } catch (DecryptException) {
            $nik = preg_match('/^\d{1,16}$/D', (string) $user->nik) ? $user->nik : null;
        }
        $hasContract = false;
        try {
            if ($user->nama_lengkap && !User::withTrashed()->where('nama_lengkap', $user->nama_lengkap)->whereKeyNot($user->id)->exists()) {
                $current = Kontrak::where('nama_pk_kda', $user->nama_lengkap)->whereDate('tgl_selesai_kontrak', '>=', today())->latest()->first();
                $hasContract = $current && !$current->send_to_atasan && $current->ttd && $current->ttd_atasan;
            }
        } catch (\Illuminate\Database\QueryException) {
            // Match the profile screen when the secondary payroll database is offline.
        }
        return response()->json(['has_contract' => (bool) $hasContract, 'username' => $user->name, 'full_name' => $user->nama_lengkap, 'email' => $user->email,
            'nik' => $nik, 'phone' => $user->no_hp, 'photo' => $photo, 'position' => $user->divisi?->jabatan?->name_jabatan,
            'placement' => $user->kerjasama?->client?->name]);
    }

    public function updateProfile(Request $request)
    {
        $user = $request->user();
        $values = $request->validate(['email' => ['required','email','max:255',Rule::unique('users','email')->ignore($user->id)],
            'nik' => ['nullable','regex:/^\d{1,16}$/D'], 'no_hp' => ['nullable','string','max:14'],
            'image' => ['nullable','image','mimes:jpg,jpeg,png,webp','max:8192']]);
        $newPath = $request->hasFile('image') ? $request->file('image')->store('images', 'public') : null;
        try {
            $user->email = $values['email'];
            if (array_key_exists('nik', $values)) {
                $user->nik = $values['nik'] ? Crypt::encryptString($values['nik']) : null;
            }
            if (array_key_exists('no_hp', $values)) {
                $user->no_hp = $values['no_hp'];
            }
            if ($newPath) {
                $user->image = basename($newPath);
            }
            if ($user->isDirty('email')) {
                $user->email_verified_at = null;
            }
            $user->saveOrFail();
        } catch (\Throwable $error) {
            if ($newPath) Storage::disk('public')->delete($newPath);
            throw $error;
        }
        return response()->json(['message' => 'Profil berhasil diperbarui.']);
    }

    private function payslip(Request $request)
    {
        $data = $request->validate(['bulan' => ['sometimes', 'date_format:Y-m']]);
        $month = $data['bulan'] ?? now()->format('Y-m');
        return [$month, SlipGaji::where('user_id', $request->user()->id)->where('bulan_tahun', $month)->latest()->first()];
    }

    public function slip(Request $request)
    {
        [$month, $slip] = $this->payslip($request);
        if (!$slip) return response()->json(['month' => $month, 'slip' => null]);
        $earnings = $slip->only(['gaji_pokok','gaji_lembur','tj_jabatan','tj_kehadiran','tj_kinerja','tj_lain']);
        $deductions = $slip->only(['bpjs','pinjaman','absen','lain_lain']);
        $net = array_sum($earnings) - abs(array_sum($deductions));
        return response()->json(['month' => $month, 'slip' => ['employee' => $request->user()->nama_lengkap,
            'issued' => $slip->created_at?->format('Y-m-d'), 'status' => $slip->status ? 'Kontrak' : 'Training',
            'earnings' => $earnings, 'deductions' => $deductions, 'net' => $net]]);
    }

    public function slipPdf(Request $request)
    {
        [$month, $slip] = $this->payslip($request);
        abort_unless($slip, 404, 'Slip tidak tersedia.');
        $html = view('slip.export', compact('slip'))->render();
        $html = str_replace(asset('logo/desain_slip.png'), $this->embeddedLogo('desain_slip.png'), $html);
        return $this->pdf($html, [0,0,2481 / 96 * 72,2883 / 96 * 72], "Slip-$month.pdf");
    }

    private function embeddedLogo(string $name): string
    {
        return 'data:image/png;base64,'.base64_encode(file_get_contents(public_path('logo/'.$name)));
    }

    private function pdf(string $html, array|string $paper, string $filename)
    {
        $pdf = new Dompdf();
        $pdf->loadHtml($html);
        $pdf->setPaper($paper, 'portrait');
        $pdf->render();
        return response($pdf->output(), 200, ['Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"', 'Cache-Control' => 'private, no-store']);
    }

    private function signable(Kontrak $contract): bool
    {
        return $contract->send_to_operator == 1 && !$contract->send_to_atasan && !$contract->ttd &&
            $contract->tgl_dibuat && $contract->tgl_mulai_kontrak && $contract->tgl_selesai_kontrak >= today()->toDateString();
    }

    public function contract(Request $request)
    {
        $user = $request->user();
        $history = $this->ownedContracts($user)->orderByDesc('created_at')->orderByDesc('id')->get();
        $latest = $history->first();
        $items = $history->map(function (Kontrak $contract) {
            return [
                'id' => $contract->id,
                'number' => $contract->no_srt,
                'submitted_at' => $contract->created_at?->toDateString(),
                'start' => $contract->tgl_mulai_kontrak,
                'end' => $contract->tgl_selesai_kontrak,
                'status' => $contract->isActive() ? 'Pengajuan disetujui' : ($contract->isPending() ? 'Menunggu persetujuan' : ($contract->isProses() ? 'Sedang diproses' : $contract->status_pk_kda)),
                'status_type' => $contract->isActive() ? 'approved' : ($contract->isPending() ? 'pending' : ($contract->isProses() ? 'processing' : 'other')),
                'can_preview' => (bool) ($contract->tgl_dibuat && $contract->tgl_mulai_kontrak && $contract->tgl_selesai_kontrak && ($contract->isActive() || $this->signable($contract) || ($contract->ttd && $contract->ttd_atasan))),
                'can_sign' => $this->signable($contract),
            ];
        })->values();
        return response()->json([
            'name' => $user->nama_lengkap,
            'last_birth_date' => now()->subYears(17)->toDateString(),
            'can_apply' => !$latest || !($latest->isPending() || $latest->isActive() || $latest->isProses()),
            'contract' => $items->first(),
            'history' => $items,
        ]);
    }

    public function apply(Request $request)
    {
        $data = $request->validate(['tempat_lhr' => ['required','string','max:255'],
            'tgl_lhr' => ['required','date','before_or_equal:'.now()->subYears(17)->toDateString()],
            'nik' => ['required','digits:16'], 'alamat_pk_kda' => ['required','string','max:500']]);
        $user = $request->user();
        DB::connection((new Kontrak)->getConnectionName())->transaction(function () use ($user, $data) {
            $last = Kontrak::latest('id')->lockForUpdate()->first(['id','no_srt']);
            $latest = $this->ownedContracts($user)->latest()->lockForUpdate()->first();
            abort_if($latest && ($latest->isPending() || $latest->isActive() || $latest->isProses()), 409, 'Pengajuan kontrak belum tersedia.');
            $serial = preg_match('/^(\d+)\//', (string) $last?->no_srt, $matches) ? ((int) $matches[1]) + 1 : 1;
            $months = [1=>'I','II','III','IV','V','VI','VII','VIII','IX','X','XI','XII'];
            Kontrak::create(['no_srt' => sprintf('%03d/SAC/%s/%d', $serial, $months[now()->month], now()->year),
                'send_to_operator' => 0, 'send_to_atasan' => 0, 'status_pk_kda' => 'Pengajuan', 'nama_pk_kda' => $user->nama_lengkap,
                'tempat_lahir_pk_kda' => $data['tempat_lhr'], 'tgl_lahir_pk_kda' => $data['tgl_lhr'], 'nik_pk_kda' => Crypt::encryptString((string) $data['nik']),
                'alamat_pk_kda' => $data['alamat_pk_kda'], 'jabatan_pk_kda' => $user->divisi?->jabatan?->name_jabatan, 'unit_pk_kda' => $user->kerjasama?->client?->name]);
        }, 3);
        Cache::forget('navbar.kontrak.'.$user->id);
        return response()->json(['message' => 'Form pengajuan berhasil dikirim.'], 201);
    }

    public function contractPdf(Request $request)
    {
        $c = $this->ownedContracts($request->user())->latest()->firstOrFail();
        abort_unless($c->tgl_dibuat && $c->tgl_mulai_kontrak && $c->tgl_selesai_kontrak &&
            ($c->isActive() || $this->signable($c) || ($c->ttd && $c->ttd_atasan)), 403, 'Dokumen belum tersedia.');
        $html = view('profile.previewKontrak', ['kontrak' => $c, 'Stampel' => $this->embeddedLogo('Stampel.png'),
            'Tapak' => $this->embeddedLogo('tapak.png'), 'Header' => $this->embeddedLogo('headerSurat.png')])->render();
        return $this->pdf($html, 'Letter', 'Kontrak.pdf');
    }

    public function sign(Request $request)
    {
        $data = $request->validate(['id' => 'required|integer', 'strokes' => 'required|array|min:1|max:64',
            'strokes.*' => 'required|array|min:2|max:2048','strokes.*.*' => 'required|array|size:2',
            'strokes.*.*.0' => 'required|numeric|between:0,1', 'strokes.*.*.1' => 'required|numeric|between:0,1']);
        $contract = $this->ownedContracts($request->user())->whereKey($data['id'])->firstOrFail();
        abort_unless($this->signable($contract), 409, 'Kontrak tidak dapat ditandatangani.');
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 400 180" width="400" height="180">';
        foreach ($data['strokes'] as $stroke) {
            $points = array_map(fn ($p) => round(400*(float)$p[0],1).','.round(180*(float)$p[1],1), $stroke);
            $svg .= '<polyline fill="none" stroke="black" stroke-width="2" points="'.implode(' ', $points).'"/>';
        }
        $changed = $this->ownedContracts($request->user())->whereKey($contract->id)->where('send_to_operator', 1)
            ->where('send_to_atasan', 0)->whereNull('ttd')->whereDate('tgl_selesai_kontrak', '>=', today())
            ->update(['ttd' => $svg.'</svg>', 'send_to_atasan' => 1]);
        abort_unless($changed, 409, 'Status kontrak telah berubah.');
        Cache::forget('navbar.kontrak.'.$request->user()->id);
        return response()->json(['message' => 'Tanda tangan berhasil dikirim.']);
    }
}

