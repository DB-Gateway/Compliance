<?php

namespace App\Policies;

use App\Models\DndReportExportJob;
use App\Models\User;

class DndReportExportJobPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isSystemAdministrator() || $user->isDnd();
    }

    public function create(User $user): bool
    {
        return $user->isSystemAdministrator() || $user->isDnd();
    }

    public function view(User $user, DndReportExportJob $exportJob): bool
    {
        if ($user->isSystemAdministrator()) {
            return true;
        }

        return $user->isDnd() && (int) $exportJob->requested_by === (int) $user->id;
    }

    public function download(User $user, DndReportExportJob $exportJob): bool
    {
        return $this->view($user, $exportJob);
    }
}
