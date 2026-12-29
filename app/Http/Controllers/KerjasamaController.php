<?php

namespace App\Http\Controllers;

use App\Http\Requests\KerjasamaRequest;
use App\Models\Client;
use App\Models\Kerjasama;
use App\Services\KerjasamaStaffCapacity;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\ValidationException;

class KerjasamaController extends Controller
{
    public function index()
    {
        $kerjasama = Kerjasama::with('client')->orderBy('experied')->paginate(10);
        $allKerjasama = Kerjasama::with('client')->orderBy('experied')->get();
        return view('admin.kerjasama.index', compact('kerjasama', 'allKerjasama'));
    }

    public function create()
    {
        $client = Client::all();
        $kerjasama = Kerjasama::all();
        return view('admin.kerjasama.create', compact('client', 'kerjasama'));
    }

    public function store(KerjasamaRequest $request, KerjasamaStaffCapacity $capacity)
    {
        return $this->saveAgreement($request, new Kerjasama(), $capacity);
    }

    public function show($id)
    {
        $kerjasama = Kerjasama::find($id);
        if ($kerjasama != null) {
            return view('admin.kerjasama.show', ['kerjasama' => $kerjasama]);
        }
        toastError('Data Tidak Ditemukan');
        return view('admin.kerjasama.index');
    }

    public function edit($id)
    {
        $client = Client::all();
        $kerjasama = Kerjasama::find($id);
        if ($kerjasama != null) {
            return view('admin.kerjasama.edit', ['kerjasama' => $kerjasama, 'client' => $client]);
        }
            toastError('Data Tidak Ditemukan');
            return view('admin.kerjasama.index');

    }

    public function update(KerjasamaRequest $request, Kerjasama $kerjasama, KerjasamaStaffCapacity $capacity)
    {
        return $this->saveAgreement($request, $kerjasama, $capacity);
    }

    private function saveAgreement(KerjasamaRequest $request, Kerjasama $agreement, KerjasamaStaffCapacity $capacity)
    {
        $editing = $agreement->exists;
        $agreement->fill($request->validated());

        try {
            $capacity->synchronized($agreement->getConnection(), fn () => $agreement->save());
        } catch (UniqueConstraintViolationException $e) {
            throw ValidationException::withMessages(['client_id' => $request->messages()['client_id.unique']]);
        } catch (QueryException $e) {
            report($e);
            toastError('Kerja sama gagal disimpan. Silakan coba lagi atau hubungi admin.');

            return back()->withInput();
        }

        toastSuccess($editing ? 'Kerja sama berhasil diperbarui.' : 'Kerja sama berhasil dibuat.');

        return $editing ? redirect()->route('admin.kerjasama.index') : back();
    }

    public function destroy($id)
    {
        $kerjasama = Kerjasama::find($id);
        if ($kerjasama != null) {
            $kerjasama->delete();
            toastWarning('Data Telah Dihapus');
            return redirect()->back();
        }
            toastError('Data Tidak Ditemukan');
            return view('admin.kerjasama.index');
    }
}
