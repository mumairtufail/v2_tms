<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use App\Models\Traits\HasActivityLog;

class Company extends Model
{
    use HasFactory, HasActivityLog;

    protected string $activityLabel = 'company';
    protected string $activityLabelKey = 'name';
    protected $fillable = [
        'name',
        'slug',
        'shortcode',
        'address',
        'is_active',
        'phone',
        'logo_light',
        'logo_dark',
        'logo_icon',
        'is_deleted'
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'is_deleted' => 'boolean',
    ];

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function roles(): HasMany
    {
        return $this->hasMany(Role::class);
    }

    public function smtpSettings(): HasMany
    {
        return $this->hasMany(SmtpSetting::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function customers(): HasMany
    {
        return $this->hasMany(Customer::class);
    }

    public function activeUsers(): HasMany
    {
        return $this->hasMany(User::class)->active();
    }

    public function activeRoles(): HasMany
    {
        return $this->hasMany(Role::class)->where('is_active', true);
    }

    /** The platform's own company, and the actor's, must stay usable. */
    public function canBeDeactivatedBy(User $actor): bool
    {
        return $this->id !== $actor->company_id
            && ! $this->roles()->where('name', 'super_admin')->exists();
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true)->where('is_deleted', false);
    }

    public function getRouteKeyName()
    {
        return 'slug';
    }
}