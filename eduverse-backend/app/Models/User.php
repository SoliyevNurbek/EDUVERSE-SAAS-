<?php

namespace App\Models;

use App\Modules\Identity\Models\Passkey;
use App\Modules\Learning\Models\Enrollment;
use App\Modules\Parents\Models\ParentChildLink;
use App\Modules\Telegram\Models\TelegramAccount;
use App\Modules\Tenancy\Models\Tenant;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasUuids, Notifiable, SoftDeletes;

    public const ROLE_CENTER_ADMIN = 'center_admin';

    public const ROLE_TEACHER = 'teacher';

    public const ROLE_STUDENT = 'student';

    protected $fillable = ['name', 'phone', 'email', 'locale', 'timezone'];

    protected $hidden = ['id', 'password', 'remember_token', 'google_id'];

    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    protected function casts(): array
    {
        return [
            'phone_verified_at' => 'datetime',
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_platform_admin' => 'boolean',
        ];
    }

    public function tenants(): BelongsToMany
    {
        return $this->belongsToMany(Tenant::class, 'user_tenant_roles')
            ->withPivot('role')
            ->withTimestamps();
    }

    public function hasTenantRole(Tenant $tenant, string ...$roles): bool
    {
        return $this->tenants()
            ->where('tenants.id', $tenant->id)
            ->wherePivotIn('role', $roles)
            ->exists();
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class);
    }

    /** Platforma boti orqali ulangan Telegram hisobi. */
    public function telegramAccount(): HasOne
    {
        return $this->hasOne(TelegramAccount::class)->where('bot_key', TelegramAccount::PLATFORM);
    }

    public function passkeys(): HasMany
    {
        return $this->hasMany(Passkey::class);
    }

    /** Barcha botlar (platforma + markaz botlari) bo'yicha ulanishlar. */
    public function telegramAccounts(): HasMany
    {
        return $this->hasMany(TelegramAccount::class);
    }

    public function activeParents(): BelongsToMany
    {
        return $this->belongsToMany(self::class, 'parent_child_links', 'child_user_id', 'parent_user_id')
            ->wherePivot('status', ParentChildLink::STATUS_ACTIVE);
    }

    public static function normalizeEmail(string $email): string
    {
        return mb_strtolower(trim($email));
    }

    /**
     * Email bo'yicha foydalanuvchini topadi yoki taklif qilingan (parolsiz, tasdiqlanmagan) hisob yaratadi.
     * Taklif qilingan odam keyin shu email bilan ro'yxatdan o'tsa yoki Google bilan kirsa, hisob unga o'tadi.
     */
    public static function findOrInvite(string $email, ?string $name = null): self
    {
        return self::firstOrCreate(['email' => self::normalizeEmail($email)], ['name' => $name ?: 'Foydalanuvchi']);
    }

    public static function normalizePhone(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', $phone) ?? '';

        if (strlen($digits) === 9) {
            $digits = '998'.$digits;
        }

        return '+'.$digits;
    }
}
