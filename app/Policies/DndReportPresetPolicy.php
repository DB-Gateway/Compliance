<?php

namespace App\Policies;

use App\Models\DndReportPreset;
use App\Models\User;

class DndReportPresetPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isSystemAdministrator() || $user->isDnd();
    }

    public function view(User $user, DndReportPreset $preset): bool
    {
        if ($user->isSystemAdministrator()) {
            return true;
        }

        if (! $user->isDnd()) {
            return false;
        }

        return $preset->scope === DndReportPreset::SCOPE_SHARED
            || (int) $preset->owner_user_id === (int) $user->id;
    }

    public function create(User $user, string $scope = DndReportPreset::SCOPE_PERSONAL): bool
    {
        if ($user->isSystemAdministrator()) {
            return true;
        }

        if (! $user->isDnd()) {
            return false;
        }

        return $scope === DndReportPreset::SCOPE_PERSONAL;
    }

    public function update(User $user, DndReportPreset $preset): bool
    {
        if ($user->isSystemAdministrator()) {
            return true;
        }

        if (! $user->isDnd()) {
            return false;
        }

        return $preset->scope === DndReportPreset::SCOPE_PERSONAL
            && (int) $preset->owner_user_id === (int) $user->id;
    }

    public function delete(User $user, DndReportPreset $preset): bool
    {
        return $this->update($user, $preset);
    }
}
