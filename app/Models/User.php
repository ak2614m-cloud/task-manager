<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use PHPOpenSourceSaver\JWTAuth\Contracts\JWTSubject;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property int $role_id
 * @property Role|null $role
 */
class User extends Authenticatable implements JWTSubject
{
    use HasFactory;

    protected $fillable = ['name', 'email', 'password', 'role_id'];

    protected $hidden = ['password', 'remember_token'];

    protected $casts = [
        'email_verified_at' => 'datetime',
        'password' => 'hashed', // Laravel hashes it with bcrypt when we save
    ];

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class);
    }

    public function isAdmin(): bool
    {
        return $this->role?->name === 'admin';
    }

    // --- Needed by the JWT package ---

    // The value saved in the token's "sub" claim
    public function getJWTIdentifier()
    {
        return $this->getKey();
    }

    // Extra data we put inside the token. The Node API reads "role" from here.
    public function getJWTCustomClaims(): array
    {
        return ['role' => $this->role?->name];
    }
}
