<?php

namespace App\Services;

use App\Enums\BusinessVerificationStatus;
use App\Enums\RoleName;
use App\Exceptions\DomainException;
use App\Models\BusinessVerification;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

class BusinessVerificationService
{
    public function verificationStatus(int $userId): string
    {
        $latest = BusinessVerification::query()
            ->where('user_id', $userId)
            ->orderByDesc('id')
            ->first();

        return $latest?->status->value ?? 'unverified';
    }

    public function submitVerification(int $userId, string $businessName, UploadedFile $document, ?string $notes = null): BusinessVerification
    {
        return DB::transaction(function () use ($userId, $businessName, $document, $notes) {
            /** @var User $user */
            $user = User::query()->lockForUpdate()->findOrFail($userId);
            if ($user->isSuspended()) {
                throw new DomainException('Suspended accounts cannot submit verification documents.');
            }
            if (! $user->hasAnyRole([RoleName::Supplier->value, RoleName::BulkBuyer->value])) {
                throw new DomainException('Business verification is only applicable to supplier and bulk buyer accounts.');
            }

            $existingActive = BusinessVerification::query()
                ->where('user_id', $userId)
                ->whereIn('status', [
                    BusinessVerificationStatus::Pending->value,
                    BusinessVerificationStatus::Approved->value,
                ])
                ->exists();

            if ($existingActive) {
                throw new DomainException('You already have a pending or approved business verification record.');
            }

            $storedPath = $document->store('verifications/'.$userId, 'local');
            if ($storedPath === false) {
                throw new DomainException('The private document could not be stored. Please try again.');
            }

            return BusinessVerification::query()->create([
                'user_id' => $userId,
                'business_name' => trim($businessName),
                'private_document_path' => $storedPath,
                'status' => BusinessVerificationStatus::Pending,
                'notes' => $notes,
            ]);
        });
    }

    public function reviewVerification(int $verificationId, int $adminId, bool $approve, ?string $notes = null): BusinessVerification
    {
        return DB::transaction(function () use ($verificationId, $adminId, $approve, $notes) {
            /** @var User $admin */
            $admin = User::query()->findOrFail($adminId);
            if ($admin->isSuspended() || ! $admin->hasRole(RoleName::Admin)) {
                throw new DomainException('Only active administrators can review business verification submissions.');
            }

            /** @var BusinessVerification $verification */
            $verification = BusinessVerification::query()->lockForUpdate()->findOrFail($verificationId);
            if ($verification->status !== BusinessVerificationStatus::Pending) {
                throw new DomainException('Only pending verification requests can be reviewed.');
            }

            $verification->update([
                'status' => $approve ? BusinessVerificationStatus::Approved : BusinessVerificationStatus::Rejected,
                'reviewed_by_user_id' => $adminId,
                'reviewed_at' => now(),
                'notes' => $notes ?? $verification->notes,
            ]);

            if ($approve) {
                User::query()->where('id', $verification->user_id)->update([
                    'business_name' => $verification->business_name,
                ]);
            }

            return $verification->fresh();
        });
    }
}
