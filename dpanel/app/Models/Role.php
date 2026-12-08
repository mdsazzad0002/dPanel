<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** The name of a kind of account. Permissions are per user: App\Support\RolePermissions. */
class Role extends Model
{
    protected $fillable = [
        'name',
    ];

    public function users(): HasMany
    {
        return $this->hasMany(User::class, 'role', 'name');
    }

    public static function findOrCreate(string $name): self
    {
        return static::firstOrCreate(['name' => $name]);
    }
}
