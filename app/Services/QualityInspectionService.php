<?php

namespace App\Services;

use App\Enums\RoleName;
use App\Exceptions\DomainException;
use App\Models\Batch;
use App\Models\QualityInspection;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class QualityInspectionService
{
    public function recordQualityInspection(int $batchId, int $actorId, array $data): QualityInspection
    {
        return DB::transaction(function () use ($batchId, $actorId, $data) {
            /** @var User $actor */
            $actor = User::query()->findOrFail($actorId);
            /** @var Batch $batch */
            $batch = Batch::query()->findOrFail($batchId);

            if ($actor->isSuspended() || ($batch->supplier_id !== $actorId && ! $actor->hasRole(RoleName::Admin))) {
                throw new DomainException('Only the batch owner or an administrator may record quality inspections.');
            }

            return QualityInspection::query()->create([
                'batch_id' => $batch->id,
                'recorded_by_user_id' => $actorId,
                'composition' => trim($data['composition']),
                'fabric_type' => trim($data['fabric_type']),
                'color' => trim($data['color']),
                'condition' => trim($data['condition']),
                'grade' => trim($data['grade']),
                'contamination_notes' => $data['contamination_notes'] ?? null,
                'inspection_notes' => $data['inspection_notes'] ?? null,
            ]);
        });
    }
}
