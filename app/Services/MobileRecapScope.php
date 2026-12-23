<?php

namespace App\Services;

use App\Models\Jabatan;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

final class MobileRecapScope
{
    public function __construct(
        public readonly User $user,
        public readonly ?int $clientId = null,
        public readonly bool $supervisor = false,
        public readonly ?int $reviewPlacement = null,
    ) {}

    public function positions(): Builder
    {
        if ($this->reviewPlacement) return Jabatan::whereIn('id', SpvwRecapAccess::visiblePositions(4));
        return $this->supervisor
            ? Jabatan::whereIn('id', SpvwRecapAccess::visiblePositions((int) $this->user->jabatan_id))
            : Jabatan::where('type_jabatan', $this->user->jabatan->type_jabatan);
    }

    public function staff(?Builder $query = null, bool $cutHistory = false): Builder
    {
        $query ??= User::query();
        if ($this->reviewPlacement) {
            return $query->where('kerjasama_id', $this->reviewPlacement)
                ->whereIn('jabatan_id', SpvwRecapAccess::visiblePositions(4));
        }
        if (!$this->supervisor) {
            return $query->where('kerjasama_id', $this->user->kerjasama_id)
                ->whereHas('jabatan', fn ($q) => $q->where('type_jabatan', $this->user->jabatan->type_jabatan));
        }
        abort_unless($this->clientId, 422);
        $position = (int) $this->user->jabatan_id;
        return $query->where('role_id', '!=', 2)
            ->whereIn('jabatan_id', $cutHistory ? SpvwRecapAccess::visiblePositions($position) : SpvwRecapAccess::targets($position))
            ->whereHas('kerjasama', fn ($q) => $q->where('client_id', $this->clientId));
    }
}
