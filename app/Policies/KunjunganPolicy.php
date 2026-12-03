<?php

namespace App\Policies;

use App\Models\Kunjungan;
use App\Models\Prospek;
use App\Models\User;

class KunjunganPolicy
{
    /**
     * Determine whether the user can view the visit listing.
     */
    public function viewAny(User $user): bool
    {
        return in_array(strtolower($user->role), [
            'sales', 'spv', 'hm', 'admin', 'cs', 'eo', 'data analyst', 'data-analyst',
        ]);
    }

    /**
     * Determine whether the user can view a specific visit record.
     */
    public function view(User $user, Kunjungan $kunjungan): bool
    {
        $role = strtolower($user->role);

        if (in_array($role, ['admin', 'data analyst', 'data-analyst'])) {
            return true;
        }

        if ($this->isOwnVisit($user, $kunjungan)) {
            return true;
        }

        if ($role === 'cs' && $this->isParticipant($user, $kunjungan)) {
            return true;
        }

        if ($role === 'hm') {
            if ($user->wilayah_id === null) {
                return true;
            }
            if ($this->isOfficerInSet($kunjungan, $user->hmMemberIds())) {
                return true;
            }
            if ($kunjungan->prospek_id && $kunjungan->prospek) {
                return $user->isWithinWilayahScope($kunjungan->prospek->wilayah_id);
            }
            return false;
        }

        if ($role === 'spv') {
            if ($this->isOfficerInSet($kunjungan, $user->teamMemberIds())) {
                return true;
            }
            if ($kunjungan->prospek_id && $kunjungan->prospek) {
                return $this->isProspekAccessibleBySpv($user, $kunjungan->prospek);
            }
            return false;
        }

        if (in_array($role, ['sales', 'cs', 'eo'])) {
            if ($kunjungan->prospek_id && $kunjungan->prospek) {
                return $user->can('view', $kunjungan->prospek);
            }
            return false;
        }

        return false;
    }

    /**
     * Determine whether the user can create a visit record.
     * Data Analyst is strictly read-only.
     */
    public function create(User $user): bool
    {
        return in_array(strtolower($user->role), ['sales', 'spv', 'hm', 'admin', 'cs', 'eo']);
    }

    /**
     * Determine whether the user can update a visit record.
     * Petugas hanya dapat mengubah miliknya sendiri, kecuali Admin / HM (wilayah) / SPV (tim),
     * serta anggota kolaborasi CS yang ditandai pada kunjungan tersebut.
     */
    public function update(User $user, Kunjungan $kunjungan): bool
    {
        $role = strtolower($user->role);

        if ($role === 'admin') {
            return true;
        }

        if (in_array($role, ['data analyst', 'data-analyst'])) {
            return false;
        }

        if ($this->isOwnVisit($user, $kunjungan)) {
            return true;
        }

        if ($role === 'cs' && $this->isParticipant($user, $kunjungan)) {
            return true;
        }

        if ($role === 'hm') {
            return $user->wilayah_id === null
                || $this->isOfficerInSet($kunjungan, $user->hmMemberIds());
        }

        if ($role === 'spv') {
            return $this->isOfficerInSet($kunjungan, $user->teamMemberIds());
        }

        return false;
    }

    /**
     * Determine whether the user can delete a visit record.
     * Petugas hanya dapat menghapus miliknya sendiri, kecuali Admin / HM (wilayah) / SPV (tim).
     */
    public function delete(User $user, Kunjungan $kunjungan): bool
    {
        $role = strtolower($user->role);

        if ($role === 'admin') {
            return true;
        }

        if (in_array($role, ['data analyst', 'data-analyst'])) {
            return false;
        }

        if ($this->isOwnVisit($user, $kunjungan)) {
            return true;
        }

        if ($role === 'hm') {
            return $user->wilayah_id === null
                || $this->isOfficerInSet($kunjungan, $user->hmMemberIds());
        }

        if ($role === 'spv') {
            return $this->isOfficerInSet($kunjungan, $user->teamMemberIds());
        }

        return false;
    }

    protected function isOwnVisit(User $user, Kunjungan $kunjungan): bool
    {
        $ownerId = $kunjungan->user_id ?? $kunjungan->sales_id;
        return (int) $ownerId === (int) $user->id;
    }

    protected function isParticipant(User $user, Kunjungan $kunjungan): bool
    {
        if ($kunjungan->relationLoaded('participants')) {
            return $kunjungan->participants->contains('id', $user->id);
        }

        return $kunjungan->participants()->where('users.id', $user->id)->exists();
    }

    protected function isOfficerInSet(Kunjungan $kunjungan, array $allowedUserIds): bool
    {
        $ownerId = $kunjungan->user_id ?? $kunjungan->sales_id;
        return in_array((int) $ownerId, array_map('intval', $allowedUserIds), true)
            || in_array((int) $kunjungan->sales_id, array_map('intval', $allowedUserIds), true);
    }

    protected function isProspekAccessibleBySpv(User $user, Prospek $prospek): bool
    {
        $teamIds = array_map('intval', $user->teamMemberIds());
        return in_array((int) $prospek->sales_id, $teamIds, true)
            || in_array((int) $prospek->owner_id, $teamIds, true)
            || in_array((int) $prospek->cs_id, $teamIds, true)
            || $user->isWithinWilayahScope($prospek->wilayah_id);
    }
}
