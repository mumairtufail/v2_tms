<?php

namespace App\Models\Traits;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Active / inactive instead of deleting. An inactive record keeps its history
 * but is not offered for anything new.
 *
 * Each model names the permission module whose "delete" grant (shown as
 * Activate / Deactivate) controls the flag.
 */
trait HasActiveState
{
    public function initializeHasActiveState(): void
    {
        $this->mergeCasts(['is_active' => 'boolean']);
    }

    public static function bootHasActiveState(): void
    {
        // Edit forms only need "update", so a change to the flag made without
        // the activate permission is dropped here, whichever screen sent it.
        static::updating(function ($model) {
            $user = auth()->user();

            if ($model->isDirty('is_active') && $user instanceof User
                && ! $user->hasPermission($model->activeModule(), 'delete')) {
                $model->is_active = $model->getOriginal('is_active');
            }
        });
    }

    public function isInactive(): bool
    {
        return ! ($this->is_active ?? true);
    }

    /** Active records, plus any already chosen, so editing never drops them. */
    public function scopeSelectable(Builder $query, iterable $keepIds = []): Builder
    {
        $keepIds = collect($keepIds)->filter()->all();
        $table = $query->getModel()->getTable();

        return $query->where(fn (Builder $q) => $q
            ->where("{$table}.is_active", true)
            ->orWhereIn("{$table}.id", $keepIds));
    }
}
