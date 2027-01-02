<?php

namespace App\Policies;

use App\Models\DndReportBulkPack;
use App\Models\User;

class DndReportBulkPackPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isSystemAdministrator() || $user->isDnd();
    }

    public function view(User $user, DndReportBulkPack $bulkPack): bool
    {
        if ($user->isSystemAdministrator()) {
            return true;
        }

        if (! $user->isDnd()) {
            return false;
        }

        return $bulkPack->scope === DndReportBulkPack::SCOPE_SHARED
            || (int) $bulkPack->owner_user_id === (int) $user->id;
    }

    public function create(User $user, string $scope = DndReportBulkPack::SCOPE_PERSONAL): bool
    {
        if ($user->isSystemAdministrator()) {
            return true;
        }

        if (! $user->isDnd()) {
            return false;
        }

        return $scope === DndReportBulkPack::SCOPE_PERSONAL;
    }

    public function update(User $user, DndReportBulkPack $bulkPack): bool
    {
        if ($user->isSystemAdministrator()) {
            return true;
        }

        if (! $user->isDnd()) {
            return false;
        }

        return $bulkPack->scope === DndReportBulkPack::SCOPE_PERSONAL
            && (int) $bulkPack->owner_user_id === (int) $user->id;
    }

    public function delete(User $user, DndReportBulkPack $bulkPack): bool
    {
        return $this->update($user, $bulkPack);
    }
}
