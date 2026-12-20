<?php

namespace App\Models;

use App\Enums\Role;
use App\Notifications\Account\ResetPasswordLink;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\HasApiTokens;
use SensitiveParameter;

/**
 * `role` is intentionally not fillable: privilege changes must go through
 * an explicit call (see promoteToAdmin and demoteToCustomer, used by the user:* commands), never
 * through request data.
 *
 * @property Role $role
 * @property Carbon|null $email_verified_at
 */
#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'role' => Role::Customer->value,
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => Role::class,
        ];
    }

    /**
     * @return HasOne<Cart, $this>
     */
    public function cart(): HasOne
    {
        return $this->hasOne(Cart::class);
    }

    /**
     * @return HasMany<Order, $this>
     */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    /**
     * Called by the password broker with the plain token, the only time it exists.
     *
     * @param  string  $token
     */
    public function sendPasswordResetNotification(#[SensitiveParameter] $token): void
    {
        $this->notify(new ResetPasswordLink($token));
    }

    public function isAdmin(): bool
    {
        return $this->role === Role::Admin;
    }

    public function promoteToAdmin(): void
    {
        $this->forceFill(['role' => Role::Admin])->save();
    }

    public function demoteToCustomer(): void
    {
        $this->forceFill(['role' => Role::Customer])->save();
    }

    /** As typed on a terminal: any case, spaces around. */
    public static function findByEmail(string $email): ?self
    {
        return self::query()->whereRaw('lower(email) = ?', [mb_strtolower(trim($email))])->first();
    }
}
