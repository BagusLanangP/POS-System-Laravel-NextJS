<?php

namespace App\Policies;

use App\Models\User;

/**
 * Log aktivitas: admin dan owner boleh melihat dan mengunduh; hanya owner
 * yang boleh membersihkan. Tidak ada edit atau hapus per baris.
 */
class AuditLogPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin();
    }

    public function export(User $user): bool
    {
        return $user->isAdmin();
    }

    public function purge(User $user): bool
    {
        return $user->isOwner();
    }
}
