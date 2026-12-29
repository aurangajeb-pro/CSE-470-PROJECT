<?php

namespace App\Models;

use App\Enums\BusinessVerificationStatus;
use App\Enums\RoleName;
use App\Enums\UserStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use HasFactory;
    use Notifiable;

    protected $fillable = [
        'name',
        'email',
        'password',
        'status',
        'phone',
        'business_name',
        'location',
    ];

    protected $hidden = [
        'password',
    ];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'status' => UserStatus::class,
        ];
    }

    public function getRememberTokenName(): ?string
    {
        return null;
    }

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'role_user', 'user_id', 'role_id');
    }

    public function hasRole(string|RoleName $role): bool
    {
        $roleValue = $role instanceof RoleName ? $role->value : $role;

        if ($this->relationLoaded('roles')) {
            return $this->roles->contains('name', $roleValue);
        }

        return $this->roles()->where('name', $roleValue)->exists();
    }

    public function hasAnyRole(array $roles): bool
    {
        foreach ($roles as $role) {
            if ($this->hasRole($role)) {
                return true;
            }
        }

        return false;
    }

    public function isActive(): bool
    {
        return $this->status === UserStatus::Active;
    }

    public function isSuspended(): bool
    {
        return $this->status === UserStatus::Suspended;
    }

    public function batches(): HasMany
    {
        return $this->hasMany(Batch::class, 'supplier_id');
    }

    public function listings(): HasMany
    {
        return $this->hasMany(Listing::class, 'supplier_id');
    }

    public function buyerRfqs(): HasMany
    {
        return $this->hasMany(Rfq::class, 'buyer_id');
    }

    public function supplierRfqs(): HasMany
    {
        return $this->hasMany(Rfq::class, 'supplier_id');
    }

    public function buyerOrders(): HasMany
    {
        return $this->hasMany(Order::class, 'buyer_id');
    }

    public function supplierOrders(): HasMany
    {
        return $this->hasMany(Order::class, 'supplier_id');
    }

    public function businessVerifications(): HasMany
    {
        return $this->hasMany(BusinessVerification::class, 'user_id');
    }

    public function notifications(): MorphMany
    {
        return $this->morphMany(Notification::class, 'notifiable')->orderByDesc('created_at');
    }

    public function unreadNotifications(): MorphMany
    {
        return $this->notifications()->whereNull('read_at');
    }

    public function isBusinessVerified(): bool
    {
        return $this->businessVerifications()
            ->where('status', BusinessVerificationStatus::Approved->value)
            ->exists();
    }
}
