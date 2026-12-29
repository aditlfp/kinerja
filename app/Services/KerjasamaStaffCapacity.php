<?php

namespace App\Services;

use App\Models\Jabatan;
use App\Models\Kerjasama;
use App\Models\User;
use Closure;
use Illuminate\Database\Connection;
use Illuminate\Validation\ValidationException;

final class KerjasamaStaffCapacity
{
    public const MEMBERSHIP_FIELDS = ['kerjasama_id', 'jabatan_id', 'status_id', 'deleted_at'];

    private const GROUPS = [
        'cleaning_service_capacity' => ['label' => 'Cleaning Service', 'codes' => ['OCS', 'CO-CS']],
        'security_capacity' => ['label' => 'Security', 'codes' => ['SCR', 'CO-SCR']],
    ];

    public function synchronized(Connection $connection, Closure $work): mixed
    {
        if (!in_array($connection->getDriverName(), ['mysql', 'mariadb'], true)) {
            return $connection->transaction($work, 3);
        }

        // Production still has MyISAM tables, where FOR UPDATE alone cannot reserve a slot.
        $lock = 'staff-quota:'.substr(hash('sha256', $connection->getDatabaseName()), 0, 48);
        $acquired = $connection->selectOne('SELECT GET_LOCK(?, 5) AS acquired', [$lock], false);
        if ((int) $acquired?->acquired !== 1) {
            throw ValidationException::withMessages([
                'kerjasama_id' => 'Kuota sedang diperbarui. Silakan coba beberapa saat lagi.',
            ]);
        }

        try {
            return $connection->transaction($work, 3);
        } finally {
            $connection->selectOne('SELECT RELEASE_LOCK(?)', [$lock], false);
        }
    }

    public function save(User $user, Closure $save): bool
    {
        if (($user->exists && !$user->isDirty(self::MEMBERSHIP_FIELDS))
            || (!$user->exists && (!$user->kerjasama_id || !$user->jabatan_id))) {
            return $save();
        }

        return $this->synchronized($user->getConnection(), function () use ($user, $save): bool {
            $reserved = [];
            $this->assertSlot($user, $reserved);

            return $save();
        });
    }

    /** Preflight the entire batch while holding the lock, before writing to any legacy table. */
    public function assertSlotsFor(iterable $users): void
    {
        $reserved = [];
        foreach ($users as $user) {
            $this->assertSlot($user, $reserved);
        }
    }

    public function assertPositionCanChange(Jabatan $position, ?string $newCode): void
    {
        if ($this->group($position->code_jabatan) !== $this->group($newCode)
            && User::withTrashed()->where('jabatan_id', $position->id)->lockForUpdate()->first(['id'])) {
            throw ValidationException::withMessages([
                'code_jabatan' => 'Kategori kuota jabatan yang sudah dipakai tidak bisa diubah. Buat jabatan baru lalu pindahkan karyawan sesuai kuota.',
            ]);
        }
    }

    private function assertSlot(User $user, array &$reserved): void
    {
        foreach (['kerjasama_id', 'jabatan_id', 'status_id'] as $field) {
            if (!$user->isDirty($field) || $user->getAttribute($field) === null) {
                continue;
            }
            $value = filter_var($user->getAttribute($field), FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
            if ($value === false) {
                throw ValidationException::withMessages([$field => 'Pilihan harus berupa ID yang valid.']);
            }
            $user->setAttribute($field, $value);
        }

        $previous = $user->exists
            ? $user->newQuery()->withTrashed()->whereKey($user->getKey())->lockForUpdate()->first()
            : null;
        $next = $previous
            ? array_replace($previous->getAttributes(), $user->getDirty())
            : $user->getAttributes();
        $agreementId = (int) ($next['kerjasama_id'] ?? 0);
        $positionId = (int) ($next['jabatan_id'] ?? 0);
        if (!$agreementId || !$positionId || !$this->active($next)) {
            return;
        }

        $connection = $user->getConnectionName();
        $positions = Jabatan::on($connection)->whereKey(array_unique(array_filter([
            $positionId, $previous?->jabatan_id,
        ])))->orderBy('id')->sharedLock()->pluck('code_jabatan', 'id');
        $group = $this->group($positions[$positionId] ?? null);
        if ($group === null || ($previous && $this->active($previous->getAttributes())
            && (int) $previous->kerjasama_id === $agreementId
            && $this->group($positions[$previous->jabatan_id] ?? null) === $group)) {
            return;
        }

        $agreement = Kerjasama::on($connection)->lockForUpdate()->find($agreementId);
        $capacity = $agreement?->getAttribute($group);
        if ($capacity === null) {
            return;
        }

        $key = $agreementId.':'.$group;
        if ($capacity === 0 || ($reserved[$key] ??= $this->occupied($user, $agreementId, $group, $capacity)) >= $capacity) {
            $label = self::GROUPS[$group]['label'];
            throw ValidationException::withMessages([
                'kerjasama_id' => "Kuota {$label} pada kerjasama ini sudah penuh (maksimal {$capacity} karyawan aktif).",
            ]);
        }
        $reserved[$key]++;
    }

    private function occupied(User $user, int $agreementId, string $group, int $capacity): int
    {
        $positions = Jabatan::on($user->getConnectionName())->sharedLock()->pluck('code_jabatan', 'id')
            ->filter(fn ($code) => $this->group($code) === $group)->keys();
        $employees = $user->newQuery()->where('kerjasama_id', $agreementId)->whereIn('jabatan_id', $positions);
        // Some installations have only soft deletion; others also use status 6 for inactive accounts.
        if ($user->getConnection()->getSchemaBuilder()->hasColumn($user->getTable(), 'status_id')) {
            $employees->where(fn ($query) => $query->whereNull('status_id')->orWhere('status_id', '!=', 6));
        }

        // A locking read sees rows committed since an outer transaction began.
        return $employees->limit($capacity)->lockForUpdate()->pluck('id')->count();
    }

    private function active(array $attributes): bool
    {
        return ($attributes['deleted_at'] ?? null) === null && (int) ($attributes['status_id'] ?? 0) !== 6;
    }

    private function group(?string $code): ?string
    {
        $code = strtoupper(trim($code ?? ''));
        foreach (self::GROUPS as $key => $group) {
            if (in_array($code, $group['codes'], true)) {
                return $key;
            }
        }

        return null;
    }
}
