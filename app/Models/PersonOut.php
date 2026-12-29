<?php

namespace App\Models;

use App\Services\KerjasamaStaffCapacity;
use Closure;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PersonOut extends Model
{
    use HasFactory;

    protected $casts = [
        'out_date' => 'date:Y-m-d',
    ];

    protected $fillable = [
        'user_id',
        'total_mk',
        'out_date',
        'reason',
        'reason_manual',
        'img',
        'status',
        'created_by_user_id',
    ];

    public function save(array $options = []): bool
    {
        if (!$this->exists || !$this->isDirty('status')) {
            return parent::save($options);
        }

        $submitted = strcasecmp(trim((string) $this->status), 'Di Ajukan') === 0;

        return $this->syncEmployee(fn () => parent::save($options), $submitted);
    }

    public function delete()
    {
        return $this->syncEmployee(fn () => parent::delete(), false, deleting: true);
    }

    private function syncEmployee(Closure $write, bool $submitted, bool $deleting = false): ?bool
    {
        $capacity = app(KerjasamaStaffCapacity::class);

        return $capacity->synchronized($this->getConnection(), function () use ($write, $submitted, $deleting, $capacity): ?bool {
            $employee = User::withTrashed()->lockForUpdate();
            $user = $deleting ? $employee->find($this->user_id) : $employee->findOrFail($this->user_id);
            $restore = !$submitted && $user?->trashed();
            if ($submitted && $user->trashed()) {
                throw new \Exception('User already inactive');
            }
            if ($restore) {
                $candidate = clone $user;
                $candidate->setAttribute($candidate->getDeletedAtColumn(), null);
                $capacity->assertSlotsFor([$candidate]);
            }

            // Write the offboarding record first: the legacy users table cannot roll back a change.
            $result = $write();
            if ($result && $submitted) {
                $user->delete();
            } elseif ($result && $restore) {
                $user->restore();
            }

            return $result;
        });
    }

    public function user()
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function createdBy()
    {
        return $this->belongsTo(User::class, 'created_by_user_id')->withTrashed();
    }

    public function inputBy()
    {
        return $this->belongsTo(User::class, 'created_by_user_id')->withTrashed();
    }

    /** True kalau user hard-deleted (relasi null, bukan soft-deleted) */
    public function getUserDeletedPermanentlyAttribute(): bool
    {
        return is_null($this->getRelationValue('user')) && !is_null($this->user_id);
    }
}
