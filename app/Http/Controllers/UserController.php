<?php

namespace App\Http\Controllers;

use App\Http\Requests\UserRequest;
use App\Models\Client;
use App\Models\Absensi;
use App\Models\Divisi;
use App\Models\Kerjasama;
use App\Models\User;
use App\Models\TempUser;
use App\Models\Jabatan;
use App\Notifications\OtpNotif;
use App\Notifications\RegSukses;
use App\Services\KerjasamaStaffCapacity;
use App\Services\UserService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use SadiqSalau\LaravelOtp\Facades\Otp;

class UserController extends Controller
{
    public function __construct(
        private UserService $userService
    ) {}

    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {

        $kerjasama = Kerjasama::all();
        $client = Client::all();
        $dev = Divisi::all();
        $user = User::with('kerjasama')->orderBy('name', 'desc');
        $user->when($request->filterKerjasama, function ($query) use ($request) {
            return $query->where('kerjasama_id', $request->filterKerjasama);
        });
        $user->when($request->search, function ($query) use ($request) {
            $search = trim($request->search);
            return $query->where(function ($q) use ($search) {
                $q->where('name', 'like', '%' . $search . '%')
                    ->orWhere('nama_lengkap', 'like', '%' . $search . '%')
                    ->orWhere('email', 'like', '%' . $search . '%');
            });
        });

        $user = $user->paginate(100);
        $user->appends($request->only(['filterKerjasama', 'search']));

        if ($request->boolean('ajax')) {
            $items = $user->getCollection()->map(function ($item) {
                $defaultImg = asset('/logo/person.png');
                if ($item->image === 'no-image.jpg') {
                    $imageUrl = $defaultImg;
                } elseif (Storage::disk('public')->exists('images/' . $item->image)) {
                    $imageUrl = asset('storage/images/' . $item->image);
                } elseif (Storage::disk('public')->exists('user/' . $item->image)) {
                    $imageUrl = asset('storage/user/' . $item->image);
                } else {
                    $imageUrl = $defaultImg;
                }

                $nik = '---';
                if ($item->nik) {
                    try {
                        $nik = Crypt::decryptString($item->nik);
                    } catch (\Throwable $th) {
                        $nik = '---';
                    }
                }

                $kerjasamaName = optional(optional($item->kerjasama)->client)->panggilan
                    ? optional(optional($item->kerjasama)->client)->panggilan
                    : (optional(optional($item->kerjasama)->client)->name ?? 'kosong');

                return [
                    'id' => $item->id,
                    'name' => $item->name,
                    'nama_lengkap' => $item->nama_lengkap,
                    'email' => $item->email,
                    'nik' => $nik,
                    'no_hp' => $item->no_hp ? '+62' . $item->no_hp : '---',
                    'kerjasama_id' => $item->kerjasama_id,
                    'kerjasama_name' => $kerjasamaName,
                    'image_url' => $imageUrl,
                    'edit_url' => url('users/' . $item->id . '/edit'),
                ];
            });

            return response()->json([
                'data' => $items,
                'pagination' => [
                    'current_page' => $user->currentPage(),
                    'last_page' => $user->lastPage(),
                    'per_page' => $user->perPage(),
                    'total' => $user->total(),
                    'from' => $user->firstItem() ?? 0,
                    'to' => $user->lastItem() ?? 0,
                ],
            ]);
        }

        return view('admin.user.index', ['user' => $user, 'kerjasama' => $kerjasama, 'client' => $client, 'dev' => $dev, 'filterKerjasama' => $request->filterKerjasama, 'search' => $request->search]);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        $dev = Divisi::all();
        $data = Kerjasama::all();
        $jabatan = Jabatan::all();

        $lastUser = $this->userService->generateSacUsername(); 

        return view('admin.user.create', compact('data', 'dev', 'lastUser', 'jabatan'));
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(UserRequest $request)
    {
        $user = new User();
        $user = [
            'kerjasama_id' => $request->kerjasama_id,
            'devisi_id' => $request->devisi_id,
            'jabatan_id' => $request->jabatan_id,
            'name' => $request->name,
            'email' => $request->email,
            'image' => $request->image,
            'nama_lengkap' => $request->nama_lengkap,
            'password' => Hash::make($request->password),
            'nik' => Crypt::encryptString($request->nik),
            'no_hp' => normalizePhone($request->no_hp)
        ];

        $uploadedImage = $request->hasFile('image') ? UploadImageV2($request, 'image') : null;
        if ($uploadedImage !== null) {
            $user['image'] = $uploadedImage;
        }
        try {
            User::create($user);
        } catch (ValidationException|\Illuminate\Database\QueryException $e) {
            if ($uploadedImage !== null) {
                Storage::disk('public')->delete('images/'.$uploadedImage);
            }
            if ($e instanceof ValidationException) {
                throw $e;
            }
            toastError('Data Sudah Ada');
            return redirect()->back();
        }
        toastSuccess('User Berhasil Ditambahkan');
        return redirect()->back();
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(string $id)
    {
        $dev = Divisi::all();
        $kerjasama = Kerjasama::all();
        $user = User::find($id);
        $dataUser = User::findOrFail($id);
        $jabatan = Jabatan::all();
        $tempUserPw = TempUser::get()
           ->map(fn ($temp) => json_decode($temp->data, true))
           ->firstWhere('email', $user->email)['pw'] ?? null;

        if ($user != null) {
            return view('admin.user.edit', compact('user', 'kerjasama', 'dev', 'dataUser', 'jabatan', 'tempUserPw'));
        }
        toastError('Data tidak tidak ditemukan');
        return redirect()->back();
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        $assignment = $request->validate([
            'kerjasama_id' => 'required|integer|exists:kerjasamas,id',
            'jabatan_id' => 'required|integer|exists:jabatans,id',
        ]);
        $user = [
            'kerjasama_id' => (int) $assignment['kerjasama_id'],
            'name' => $request->name,
            'password' => Hash::make($request->password),
            'devisi_id' => $request->devisi_id,
            'jabatan_id' => (int) $assignment['jabatan_id'],
            'email' => $request->email,
            'image' => $request->image,
            'nama_lengkap' => $request->nama_lengkap,
            'nik' => Crypt::encryptString($request->nik),
            'no_hp' => normalizePhone($request->no_hp)
        ];

        if ($request->password == null) {
            unset($user['password']);
        }

        $employee = User::findOrFail($id);
        $oldImage = $employee->image;
        $uploadedImage = $request->hasFile('image') ? UploadImageV2($request, 'image') : null;
        $user['image'] = $uploadedImage ?? $oldImage;
        try {
            $employee->update($user);
        } catch (ValidationException|\Illuminate\Database\QueryException $e) {
            if ($uploadedImage !== null) {
                Storage::disk('public')->delete('images/'.$uploadedImage);
            }
            if ($e instanceof ValidationException) {
                throw $e;
            }
            toastError($e);
            return redirect()->back();
        }
        if ($uploadedImage !== null && $oldImage && $oldImage !== $uploadedImage) {
            Storage::disk('public')->delete('images/'.$oldImage);
        }

        toastSuccess('Data Berhasil diupdate');
        return to_route('admin.user.index');
        // return redirect()->back();
    }

    public function massUpdate(Request $request, KerjasamaStaffCapacity $capacity)
    {
        $kerjasama = $request->input('kerjasama');
        $devisi = $request->input('devisi');
        $field = $request->validate(['field' => ['required', 'string', Rule::in([
            ...KerjasamaStaffCapacity::MEMBERSHIP_FIELDS, 'devisi_id', 'role_id',
            'name', 'nama_lengkap', 'email', 'no_hp', 'alamat', 'temp_ban',
        ])]])['field'];
        $oldValue = $request->input('old_value');
        $newValue = $request->input('new_value');
        $assignmentRule = match ($field) {
            'kerjasama_id' => 'required|integer|exists:kerjasamas,id',
            'jabatan_id' => 'required|integer|exists:jabatans,id',
            'status_id' => 'nullable|integer|min:0',
            default => null,
        };
        if ($assignmentRule !== null) {
            $request->validate(['new_value' => $assignmentRule]);
            $newValue = $newValue === null ? null : (int) $newValue;
        }

        $users = User::where($field, $oldValue)->where('devisi_id', $devisi)
            ->when($kerjasama, fn ($query) => $query->where('kerjasama_id', $kerjasama));

        if (in_array($field, KerjasamaStaffCapacity::MEMBERSHIP_FIELDS, true)) {
            $capacity->synchronized($users->getModel()->getConnection(), function () use ($users, $field, $newValue, $capacity): void {
                $employees = (clone $users)->orderBy('id')->lockForUpdate()->get();
                foreach ($employees as $employee) {
                    $employee->setAttribute($field, $newValue);
                }
                $capacity->assertSlotsFor($employees);
                $users->whereKey($employees->modelKeys())->update([$field => $newValue]);
            });
        } else {
            $users->update([$field => $newValue]);
        }

        toastSuccess('Data ' . $field . ' Berhasil diupdate');
        return redirect()->back();
    }

    public function show($id) {}

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        $user = User::find($id);
        $absen = Absensi::firstWhere('user_id', $id);
        // dd($user, $id);

        if ($user != null) {
            if ($user->image == null) {
                toastError('Image Tidak Ditemukan');
            }
            if ($user->image) {
                Storage::disk('public')->delete('images/' . $user->image);
            }
            if ($absen != null) {
                if ($absen->image) {
                    Storage::disk('public')->delete('images/' . $absen->image);
                }
                $absen->delete();
            }

            $user->delete();
            toastWarning('Data User Telah Dihapus');
            return to_route('admin.user.index');
        } else {
            toastError('Data Tidak Ditemukan');
            return redirect()->back();
        }
    }

    public function addKaryawanIndex()
    {
        $kerjasama = Kerjasama::whereNotIn('id', [1])->get();
        $devisi = Divisi::whereNotIn('id', [2, 3, 4, 7, 8, 9, 10, 11, 12, 14, 18, 20, 24, 26])->get();
        // sendOtpReg('syafimq00@gmail.com');
        return view('admin.user.addKaryawan.index', compact('kerjasama', 'devisi'));
    }

    public function addKaryawanStore(Request $request)
    {
        try {
            $newUsername = $this->userService->generateSacUsername();
        } catch (\Throwable $th) {
            Log::error('Username generation failed. Ensure your cache driver supports atomic operations (e.g., Redis). ' . $th->getMessage());
            toastError('System is busy, please try again in a moment.');
            return redirect()->back();
        }

        try {
            $imagePath = $request->hasFile('image') ? UploadImageUser($request, 'image') : null;
            $ktpPath = $request->hasFile('ktp') ? UploadImageUser($request, 'ktp') : null;

            $userData = [
                'username'      => $newUsername,
                'nama_lengkap'  => $request->nama_lengkap,
                'password'      => Hash::make($request->password),
                'pw'            => $request->password,
                'email'         => $request->email,
                'alamat'        => $request->alamat,
                'image'         => $imagePath,
                'img_ktp_dpn'   => $ktpPath,
                'ttl'           => $request->tpt . ', ' . $request->tgl,
                'nik'           => Crypt::encryptString($request->nik),
                'no_kk'         => Crypt::encryptString($request->kk),
                'no_hp'         => normalizePhone($request->no_hp),
                'client_id'     => $request->client_id,
                'devisi_id'     => $request->devisi_id,
                'jabatan_id'    => Divisi::find($request->devisi_id)->jabatan_id,
            ];

            TempUser::create([
                'data'   => json_encode($userData),
                'status' => 0,
            ]);

            Notification::route('mail', $request->email)
                ->notify(new RegSukses($newUsername, $request->password));

            Cache::forget("otp_{$request->email}");
            return view('admin.user.addKaryawan.wait');
        } catch (\Throwable $th) {
            Log::error('Failed to create temp user: ' . $th->getMessage());
            toastError('An error occurred while saving your data. Please try again.');
            return redirect()->back();
        }
    }

    public function addKaryawanAdminIndex()
    {
        $kerjasama = Kerjasama::all();
        $devisi = Divisi::whereNotIn('id', [2, 3, 4, 7, 8, 9, 10, 11, 12, 14, 18, 20, 24, 26])->get();
        return view('admin.user.addKaryawan.adminIndex', compact('kerjasama', 'devisi'));
    }

    public function addKaryawanStatus(Request $request)
    {
        $kerjasama = Kerjasama::all();
        $devisi = Divisi::whereNotIn('id', [2, 3, 4, 7, 8, 9, 10, 11, 12, 14, 18, 20, 24, 26])->get();
        return view('admin.user.addKaryawan.adminIndex', compact('kerjasama', 'devisi'));
    }
}
