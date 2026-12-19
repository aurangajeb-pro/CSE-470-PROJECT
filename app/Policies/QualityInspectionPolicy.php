<?php

namespace App\Policies;

use App\Enums\RoleName;
use App\Models\Batch;
use App\Models\QualityInspection;
use App\Models\User;

class QualityInspectionPolicy
{
    public function createForBatch(User $user, Batch $batch): bool
    {
        return $user->isActive() && (
            ($user->hasRole(RoleName::Supplier) && $batch->supplier_id === $user->id)
            || $user->hasRole(RoleName::Admin)
        );
    }

    public function view(User $user, QualityInspection $inspection): bool
    {
        return $this->viewHistory($user, $inspection->batch);
    }

    public function viewHistory(User $user, Batch $batch): bool
    {
        return $this->createForBatch($user, $batch);
    }
}
