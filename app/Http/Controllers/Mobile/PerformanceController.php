<?php

namespace App\Http\Controllers\Mobile;

use App\Http\Controllers\CheckPointMessageController;
use App\Http\Controllers\Controller;
use App\Models\CheckPoint;
use App\Models\CheckPointItem;
use App\Models\CheckPointImage;
use App\Models\CheckPointMessage;
use App\Models\PekerjaanCp;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\CheckPointCalendarService;
use App\Services\CheckPointImageUploader;
use App\Services\CheckPointReportWindow;
use App\Services\CheckPointSyncService;
use App\Services\ExecutionStamp;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class PerformanceController extends Controller
{
    public function __construct(
        private readonly CheckPointCalendarService $calendarService,
        private readonly CheckPointReportWindow $window,
        private readonly CheckPointImageUploader $uploader,
        private readonly CheckPointMessageController $messages,
    ) {}

    public function calendar(Request $request)
    {
        $query = $request->validate(['month' => 'nullable|date_format:Y-m', 'history' => 'sometimes|boolean']);
        $user = $request->user();
        $latest = null;
        if (! isset($query['month']) && ($query['history'] ?? false)) {
            $latest = CheckPointItem::query()
                ->whereNotNull('tanggal')
                ->whereHas('checkPoint', fn ($q) => $this->accessible($q, $user))
                ->max('tanggal');
        }
        $start = Carbon::createFromFormat('!Y-m', $query['month'] ?? ($latest ? Carbon::parse($latest)->format('Y-m') : now()->format('Y-m')));
        $locked = $this->window->blocks($user);
        $last = $this->window->deadlineForWeek();
        $week = $this->window->weekStart();
        $today = today();
        $days = $this->calendarService->forMonth($user->id, $start, $start->copy()->endOfMonth())
            ->map(function ($day) use ($locked, $week, $last, $today) {
                $date = $day['date'];
                $day['date'] = $date->toDateString();
                $day['canCreate'] = ! $locked && $date->betweenIncluded($week, $today) && $date->lte($last);
                $day['canCompleteOrder'] = $day['hasWorkOrder'] && ! $day['workOrderComplete'] && $date->lte($today);
                return $day;
            });
        return response()->json(['days' => $days, 'month' => $start->format('Y-m'),
            'pending_orders' => ($query['history'] ?? false) ? [] : WorkOrder::pendingFor($user->id)
                ->map(fn ($order) => ['order_id' => $order->id, 'date' => $order->tanggal->toDateString(),
                    'description' => $order->deskripsi]),
            'today' => $today->toDateString(), 'locked' => $locked,
            'lockMessage' => $locked ? $this->window->lockMessage() : null]);
    }

    private function accessible($query, User $user)
    {
        return $query->where(fn ($q) => $q->where('user_id', $user->id)
            ->orWhereHas('participants', fn ($p) => $p->whereKey($user->id)));
    }

    private function participants(User $user)
    {
        return User::query()->whereKeyNot($user->id)->where('name', '!=', 'admin')
            ->where(fn ($q) => $q->where('kerjasama_id', 1)
                ->orWhereHas('divisi', fn ($d) => $d->where('name', 'SPV-W')));
    }

    private function revision(CheckPointItem $item): string
    {
        // withCount() adds messages_count to the model returned by day(), but
        // the locked model used by update() has no such query-only attribute.
        // Hash only persisted fields so both paths agree on the same revision.
        $attributes = array_intersect_key(
            $item->getAttributes(),
            array_flip(['id', ...$item->getFillable(), 'created_at', 'updated_at']),
        );
        ksort($attributes);

        return hash('sha256', json_encode([$attributes, $item->images->pluck('id')->all()], JSON_THROW_ON_ERROR));
    }

    public function target(Request $request)
    {
        $data = $request->validate(['checkpoint_id' => 'required_without:work_order_id|nullable|integer', 'work_order_id' => 'nullable|integer']);
        $user = $request->user();
        if (! empty($data['checkpoint_id'])) {
            $checkpoint = $this->accessible(CheckPoint::query(), $user)->with('items')->findOrFail($data['checkpoint_id']);
            $date = $checkpoint->items->first()?->tanggal ?? $checkpoint->created_at;
        } else {
            $date = WorkOrder::where('user_id', $user->id)->findOrFail($data['work_order_id'])->tanggal;
        }
        return response()->json(['date' => $date->toDateString()]);
    }

    public function day(Request $request)
    {
        $date = $request->validate(['date' => 'required|date_format:Y-m-d'])['date'];
        $user = $request->user();
        $locked = $this->window->blocks($user);
        $selectedDate = Carbon::parse($date)->startOfDay();
        $canCreate = ! $locked && $this->window->acceptsDate($selectedDate);
        $formStatus = $canCreate ? 'open' : (
            $selectedDate->lt($this->window->weekStart()) ? 'past' : (
                $selectedDate->gt(today()) ? 'future' : 'closed'
            )
        );
        $formMessage = match ($formStatus) {
            'past' => 'Periode pengisian tanggal ini telah berakhir. Bukti baru tidak dapat ditambahkan.',
            'future' => 'Tanggal ini belum dapat diisi. Form akan tersedia saat tanggalnya tiba.',
            'closed' => $this->window->lockMessage(),
            default => null,
        };
        $items = CheckPointItem::query()
            ->whereHas('checkPoint', fn ($q) => $this->accessible($q, $user))
            ->where(fn ($q) => $q->whereDate('tanggal', $date)->orWhere(fn ($q) =>
                $q->whereNull('tanggal')->whereHas('checkPoint', fn ($batch) => $batch->whereDate('created_at', $date))))
            ->with(['checkPoint' => fn ($q) => $q->withCount('participants'), 'pekerjaanCp', 'images'])
            ->withCount('messages')->orderBy('check_point_id')->orderBy('urutan')->get();
        $jobs = $items->map(function ($item) use ($user, $locked) {
            $owned = (int) $item->checkPoint->user_id === (int) $user->id;
            return [
                'id' => $item->id, 'name' => $item->pekerjaanCp?->name ?? $item->input_manual ?? 'Pekerjaan',
                ...$item->executionDetails(), 'job_id' => $item->pekerjaan_cp_id, 'description' => $item->deskripsi, 'status' => $item->approve_status,
                'note' => $item->note, 'owned' => $owned, 'shared' => $item->checkPoint->participants_count > 0,
                'editable' => $owned && ! $item->isApproved() && (! $locked || $item->hasEvaluationNote()),
                'deletable' => $owned && ! $item->isApproved() && ! $locked,
                'revision' => $this->revision($item), 'message_count' => $item->messages_count,
                'images' => $item->images->map(fn ($i) => ['id' => $i->id, 'url' => asset('storage/images/'.$i->path)]),
            ];
        });
        $orders = WorkOrder::with(['creator', 'images'])->where('user_id', $user->id)->whereDate('tanggal', $date)->get();
        return response()->json([
            'date' => $date, 'items' => $jobs, 'can_create' => $canCreate,
            'form_status' => $formStatus, 'form_message' => $formMessage,
            'options' => PekerjaanCp::where('user_id', $user->id)->orderBy('name')->get(['id', 'name']),
            'people' => (int) $user->devisi_id === 3 ? $this->participants($user)->orderBy('nama_lengkap')->get(['id','nama_lengkap']) : [],
            'orders' => $orders->map(fn($o) => ['id' => $o->id, 'description' => $o->deskripsi, 'complete' => $o->has_complete,
                'can_complete' => $o->canComplete(),
                'creator' => $o->creator_name, 'files' => $o->images->map(fn($i) => ['name' => basename($i->path), 'url' => asset('storage/'.$i->path)])]),
        ]);
    }

    public function image(Request $request, CheckPointImage $image)
    {
        $item = $image->item;
        abort_unless($item && $this->accessible(CheckPoint::query(), $request->user())
            ->whereKey($item->check_point_id)->exists(), 403);
        $path = 'images/'.$image->path;
        abort_unless(Storage::disk('public')->exists($path), 404);

        return response()->file(Storage::disk('public')->path($path), [
            'Content-Type' => Storage::disk('public')->mimeType($path) ?: 'application/octet-stream',
        ]);
    }

    public function create(Request $request) { return $this->saveTask($request, null); }
    public function update(Request $request, int $id) { return $this->saveTask($request, $id); }

    private function saveTask(Request $request, ?int $id)
    {
        $user = $request->user();
        $maxImages = CheckPointSyncService::MAX_IMAGES_PER_ITEM;
        $data = $request->validate([
            'date' => 'required|date_format:Y-m-d', 'revision' => $id ? 'required|string' : 'nullable',
            'job_id' => ['nullable','integer',Rule::exists('pekerjaan_cps','id')->where('user_id',$user->id)],
            'name' => ($id ? 'required_without:job_id' : 'required_without_all:job_id,order_id').'|nullable|string|max:2000', 'description' => 'nullable|string|max:10000',
            'latitude' => 'nullable|numeric|between:-90,90','longitude' => 'nullable|numeric|between:-180,180',
            'people' => 'nullable|array','people.*' => 'distinct|integer', 'order_id' => 'nullable|integer',
            'remove_images' => 'nullable|array','remove_images.*' => 'integer|distinct',
            'photos' => 'nullable|array|max:'.$maxImages,'photos.*' => 'required|image|mimes:jpeg,jpg,png,webp,gif|extensions:jpg,jpeg,png,webp,gif',
            'photo_tokens' => 'nullable|array|max:'.$maxImages,
            'photo_tokens.*' => 'required|uuid|distinct',
        ]);
        $files = $request->file('photos', []);
        $tokens = $data['photo_tokens'] ?? [];
        $tokenBytes = 0;
        foreach ($tokens as $token) {
            $metaPath = 'checkpoint-complete/'.$user->id.'/'.$token.'.json';
            abort_unless(Storage::disk('local')->exists($metaPath), 422, 'Foto upload tidak ditemukan.');
            $meta = json_decode(Storage::disk('local')->get($metaPath), true);
            abort_unless(is_array($meta) && is_file($meta['path'] ?? '') && ($meta['size'] ?? 0) > 0, 422, 'Foto upload tidak lengkap.');
            $tokenBytes += (int) $meta['size'];
        }
        abort_if(count($files) + count($tokens) > $maxImages, 422, 'Jumlah foto melebihi batas.');
        abort_if(collect($files)->sum(fn ($f) => $f->getSize()) + $tokenBytes > CheckPointSyncService::MAX_UPLOAD_BYTES, 422, 'Total foto maksimal 20 MB.');
        $newPaths = [];
        $retired = [];
        try {
            $item = DB::transaction(function () use ($data,$user,$id,$files,$tokens,$maxImages,&$newPaths,&$retired) {
                if ($id !== null) {
                    $item = CheckPointItem::whereHas('checkPoint', fn ($q) => $q->where('user_id',$user->id))
                        ->with('images')->lockForUpdate()->findOrFail($id);
                    abort_if($item->isApproved() || ($this->window->blocks($user) && ! $item->hasEvaluationNote()),403,'Bukti ini hanya dapat dibaca.');
                    abort_unless(hash_equals($this->revision($item), $data['revision']),409,'Bukti telah berubah. Muat ulang sebelum menyimpan.');
                    $removeIds = $data['remove_images'] ?? [];
                    abort_if(collect($removeIds)->diff($item->images->pluck('id'))->isNotEmpty(),422,'Foto bukan milik bukti ini.');
                    $removed = $item->images->whereIn('id',$removeIds);
                    abort_if($item->images->count()-$removed->count()+count($files)+count($tokens)>$maxImages,422,'Jumlah foto melebihi batas.');
                    $retired = $removed->pluck('path')->all();
                    $item->images()->whereIn('id',$removeIds)->delete();
                } else {
                    $order = ! isset($data['order_id']) ? null : WorkOrder::where('user_id',$user->id)
                        ->whereDate('tanggal',$data['date'])->lockForUpdate()->findOrFail($data['order_id']);
                    abort_if($order?->has_complete,409,'Perintah kerja sudah diselesaikan.');
                    $outsideWindow = $this->window->blocks($user) || ! $this->window->acceptsDate($data['date']);
                    if ($outsideWindow) {
                        abort_unless($order?->canComplete(),403,'Tanggal di luar periode pelaporan.');
                        abort_if(! empty($data['people']) || isset($data['job_id']),422,'Hanya perintah kerja yang dapat diisi.');
                    }
                    if ($order && ($outsideWindow || empty($data['name']))) {
                        $data['name'] = $order->deskripsi;
                    }
                    $people = $data['people'] ?? [];
                    if ($people) {
                        abort_unless((int)$user->devisi_id===3 && $this->participants($user)->whereKey($people)->count()===count($people),422,'Peserta tidak tersedia.');
                    }
                    $batch = CheckPoint::create(['user_id'=>$user->id,'divisi_id'=>$user->devisi_id,
                        'type_check'=>'dikerjakan','work_order_id'=>$order?->id]);
                    if ($people) $batch->participants()->sync([...$people,$user->id]);
                    $order?->update(['has_complete'=>true]);
                    $item = $batch->items()->make(['tanggal'=>$data['date'],'urutan'=>0]);
                }
                $item->fill(['pekerjaan_cp_id'=>$data['job_id']??null, 'input_manual'=>empty($data['job_id']) ? $data['name'] : null,
                    ...($item->exists ? [] : ExecutionStamp::capture($user, $data['latitude'] ?? null, $data['longitude'] ?? null)),
                    'deskripsi'=>$data['description']??null,'approve_status'=>'proccess',
                ])->save();
                $order = (int)$item->images()->max('urutan');
                foreach ($files as $file) {
                    $path = $this->uploader->store($file);
                    $newPaths[] = $path;
                    $item->images()->create(['urutan'=>++$order,'path'=>$path]);
                }
                foreach ($tokens as $token) {
                    $path = $this->uploader->storeToken($token, (int) $user->id, false);
                    $newPaths[] = $path;
                    $item->images()->create(['urutan'=>++$order,'path'=>$path]);
                }
                return $item;
            });
        } catch (\Throwable $error) {
            foreach ($newPaths as $path) Storage::disk('public')->delete('images/'.$path);
            throw $error;
        }
        foreach ($retired as $path) Storage::disk('public')->delete('images/'.$path);
        foreach ($tokens as $token) $this->uploader->discardToken($token, (int) $user->id);
        $this->calendarService->forget($user->id);
        return response()->json(['id'=>$item->id], $id ? 200 : 201);
    }

    public function remove(Request $request, int $id)
    {
        $user = $request->user();
        abort_if($this->window->blocks($user),403,'Pekan laporan sudah ditutup.');
        $paths = DB::transaction(function () use ($user,$id) {
            $item = CheckPointItem::whereHas('checkPoint',fn($q)=>$q->where('user_id',$user->id))->lockForUpdate()->findOrFail($id);
            abort_if($item->isApproved(),403,'Pekerjaan sudah disetujui.');
            $paths = $item->images()->pluck('path');
            $batch = $item->checkPoint;
            $item->delete();
            if (!$batch->items()->exists()) $batch->delete();
            return $paths;
        });
        foreach($paths as $path) Storage::disk('public')->delete('images/'.$path);
        $this->calendarService->forget($user->id);
        return response()->json(['ok'=>true]);
    }

    private function item(Request $request, int $id, bool $owner = true): CheckPointItem
    {
        $user = $request->user();
        return CheckPointItem::whereHas('checkPoint', fn ($q) => $owner ? $q->where('user_id',$user->id)
            : $this->accessible($q,$user))->findOrFail($id);
    }

    public function thread(Request $request, int $id)
    {
        $item = $this->item($request,$id,false);
        $rows = $item->messages()->with(['user','images','acknowledgement'])->get();
        return response()->json(['choices'=>CheckPointMessage::CONFIRM_CHOICES,'messages'=>$rows->map(fn($m)=>[
            'id'=>$m->id,'author'=>$m->user?->nama_lengkap,'body'=>$m->body,'time'=>$m->created_at?->toIso8601String(),
            'mine'=>(int)$m->user_id===(int)$request->user()->id, 'retracted'=>$m->isRetracted(),
            'read'=>$m->sender_role===CheckPointMessage::ROLE_EMPLOYEE && $m->management_read_at!==null,
            'pending'=>$m->awaitsConfirmation(),'images'=>$m->images->map(fn($i)=>asset('storage/images/'.$i->path)),
            'audio'=>$m->audio_path ? asset('storage/'.CheckPointMessage::VOICE_DIRECTORY.'/'.$m->audio_path) : null,
            'confirmed'=>$m->acknowledgement?->isConfirmed() ?? false,
        ])]);
    }

    public function read(Request $request,int $id) { return $this->messages->read($request,$this->item($request,$id)); }
    public function reply(Request $request,int $id) {
        $request->validate(['images.*'=>'image|mimes:jpeg,jpg,png,gif,webp|extensions:jpg,jpeg,png,gif,webp']);
        return $this->messages->store($request,$this->item($request,$id));
    }
    public function confirm(Request $request,int $id,int $messageId) {
        $item = $this->item($request,$id);
        return $this->messages->confirm($request,$item,$item->messages()->findOrFail($messageId));
    }
    public function retract(Request $request,int $id,int $messageId) {
        $item = $this->item($request,$id);
        return $this->messages->destroy($request,$item->messages()->findOrFail($messageId));
    }
}

