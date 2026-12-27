<?php

namespace App\Services;

use App\Enums\RoleName;
use App\Enums\UserStatus;
use App\Exceptions\DomainException;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class AccountManagementService
{
    public function setAccountStatus(int $targetUserId, int $adminId, UserStatus $newStatus, string $reason): User
    {
        return DB::transaction(function () use ($targetUserId, $adminId, $newStatus, $reason) {
            /** @var User $admin */
            $admin = User::query()->findOrFail($adminId);
            if ($admin->isSuspended() || ! $admin->hasRole(RoleName::Admin)) {
                throw new DomainException('Only active administrators can change user account status.');
            }
            if ($targetUserId === $adminId) {
                throw new DomainException('Administrators cannot suspend their own account.');
            }

            /** @var User $target */
            $target = User::query()->lockForUpdate()->findOrFail($targetUserId);
            if ($target->status === $newStatus) {
                return $target;
            }
            $this->recordAccountChange($targetUserId, $adminId, 'status', [$target->status->value], [$newStatus->value], $reason);
            $target->update(['status' => $newStatus]);

            return $target->fresh();
        });
    }

    public function setBusinessRoles(int $targetUserId, int $adminId, array $roles, string $reason): void
    {
        DB::transaction(function () use ($targetUserId, $adminId, $roles, $reason): void {
            $actor = User::query()->findOrFail($adminId);
            $target = User::query()->lockForUpdate()->findOrFail($targetUserId);
            if (! $actor->isActive() || ! $actor->hasRole(RoleName::Admin) || $target->hasRole(RoleName::Admin)
                || $roles === [] || array_diff($roles, RoleName::selfAssignable()) !== []) {
                throw new DomainException('An administrator may change only ordinary business accounts and roles.');
            }
            $previous = $target->roles()->orderBy('name')->pluck('name')->all();
            sort($roles);
            if ($previous === $roles) {
                return;
            }
            $target->roles()->sync(Role::query()->whereIn('name', $roles)->pluck('id')->all());
            $this->recordAccountChange($targetUserId, $adminId, 'roles', $previous, $roles, $reason);
        });
    }

    private function recordAccountChange(int $userId, int $actorId, string $type, array $previous, array $current, string $reason): void
    {
        if (trim($reason) === '') {
            throw new DomainException('An audit reason is required.');
        }
        DB::table('account_changes')->insert([
            'user_id' => $userId, 'actor_id' => $actorId, 'type' => $type,
            'previous' => json_encode($previous, JSON_THROW_ON_ERROR), 'current' => json_encode($current, JSON_THROW_ON_ERROR),
            'reason' => trim($reason), 'created_at' => now(),
        ]);
    }
}
