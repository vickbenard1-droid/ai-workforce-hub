<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Role extends Model
{
    protected $fillable = ['name', 'display_name', 'scope', 'description'];

    public function permissions(): BelongsToMany
    {
        return $this->belongsToMany(Permission::class, 'role_permission');
    }

    public function hasPermission(string $permissionName): bool
    {
        if ($this->name === 'owner' || $this->name === 'super_admin') {
            return true;
        }

        return $this->permissions->contains('name', $permissionName);
    }
}
