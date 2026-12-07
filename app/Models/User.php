<?php

namespace App\Models;

use App\Services\AccountUsernames;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory;

    use Notifiable;

    public const ROLE_SYSTEM_ADMIN = 'system_admin';

    public const ROLE_DND = 'dnd';

    public const ROLE_PERMITS_LICENSES = 'permits_licenses';

    public const ROLE_BIR = 'bir';

    public const ROLE_SALES_SUPPORT = 'sales_support';

    public const ROLE_INVENTORY = 'inventory';

    /**
     * Active roles currently supported by GW-CMS.
     * Additional compliance roles can be added here as business rules are defined.
     */
    public const ROLES = [
        self::ROLE_SYSTEM_ADMIN => 'System Administrator',
        self::ROLE_DND => 'DND (Dealers Network Development)',
        self::ROLE_PERMITS_LICENSES => 'Permits & Licenses',
        self::ROLE_BIR => 'BIR Team',
        self::ROLE_SALES_SUPPORT => 'Sales Support',
        self::ROLE_INVENTORY => 'Inventory',
    ];

    public static function defaultDepartmentForRole(string $role): string
    {
        return match ($role) {
            self::ROLE_DND => 'Dealers Network Development',
            self::ROLE_PERMITS_LICENSES => 'Permits And Licenses',
            self::ROLE_BIR => 'Financial Reporting And Bir Compliance Department',
            self::ROLE_SALES_SUPPORT => 'Sales Support',
            self::ROLE_INVENTORY => 'Inventory Division',
            default => 'Information Technology Department',
        };
    }

    public const STATUS_ACTIVE = 'active';

    public const STATUS_INACTIVE = 'inactive';

    public const STATUS_SUSPENDED = 'suspended';

    public const STATUSES = [
        self::STATUS_ACTIVE => 'Active',
        self::STATUS_SUSPENDED => 'Suspended',
        self::STATUS_INACTIVE => 'Inactive',
    ];

    public const USERNAME_RULES = ['required', 'string', 'min:3', 'max:40', 'regex:/^[a-z0-9][a-z0-9._-]*$/'];

    protected $fillable = [
        'name',
        'username',
        'email',
        'profile_photo_path',
        'password',
        'area_id',
        'branch_id',
        'system_role',
        'department',
        'account_status',
        'must_change_password',
        'password_changed_at',
        'temporary_password_generated_at',
        'imported_default_password',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected static function booted(): void
    {
        static::creating(function (User $user): void {
            if (blank($user->username)) {
                $user->username = AccountUsernames::generate($user->name, $user->system_role ?? self::ROLE_DND);
            }
            if (blank($user->email)) {
                $user->email = self::unconfiguredRecoveryAddress();
            }
        });
    }

    public static function unconfiguredRecoveryAddress(): string
    {
        return Str::uuid().'@accounts.invalid';
    }

    public function recoveryEmail(): ?string
    {
        return blank($this->email) || Str::endsWith(Str::lower($this->email), '@accounts.invalid') ? null : $this->email;
    }

    public function requiresLegacyPasswordReplacement(): bool
    {
        return $this->must_change_password && $this->imported_default_password;
    }

    public function signInBlockReason(): ?string
    {
        return match (true) {
            ! $this->isActive() => 'Your account is currently inactive or suspended. Please contact the system administrator.',
            $this->requiresLegacyPasswordReplacement() => 'Your temporary password needs to be replaced. Use Forgot Password or contact your administrator.',
            default => null,
        };
    }

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'must_change_password' => 'boolean',
            'password_changed_at' => 'datetime',
            'temporary_password_generated_at' => 'datetime',
            'imported_default_password' => 'boolean',
        ];
    }

    public function area(): BelongsTo
    {
        return $this->belongsTo(Area::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function assignedBranches(): BelongsToMany
    {
        return $this->belongsToMany(Branch::class, 'user_branch_assignments')
            ->withTimestamps();
    }

    public function departmentDetails(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'department', 'name');
    }

    public function profilePhotoUrl(): ?string
    {
        if (! $this->profile_photo_path) {
            return null;
        }

        $cleanPath = ltrim(str_replace('\\', '/', $this->profile_photo_path), '/');
        $cleanPath = preg_replace('#^(public|storage)/+#i', '', $cleanPath);

        return asset('storage/'.$cleanPath);
    }

    public function hasRole(string ...$roles): bool
    {
        return in_array($this->system_role, $roles, true);
    }

    public function isSystemAdministrator(): bool
    {
        return $this->hasRole(self::ROLE_SYSTEM_ADMIN);
    }

    public function hasFullAccess(): bool
    {
        return $this->isSystemAdministrator();
    }

    public function isDnd(): bool
    {
        return $this->hasRole(self::ROLE_DND);
    }

    public function isPermitsLicenses(): bool
    {
        return $this->hasRole(self::ROLE_PERMITS_LICENSES);
    }

    public function isBir(): bool
    {
        return $this->hasRole(self::ROLE_BIR);
    }

    public function isSalesSupport(): bool
    {
        return $this->hasRole(self::ROLE_SALES_SUPPORT);
    }

    public function isInventory(): bool
    {
        return $this->hasRole(self::ROLE_INVENTORY);
    }

    public function isActive(): bool
    {
        return $this->account_status === self::STATUS_ACTIVE;
    }

    public function getRoleDisplayNameAttribute(): string
    {
        return self::ROLES[$this->system_role]
            ?? ucwords(str_replace('_', ' ', (string) $this->system_role));
    }

    public function getAccessScopeLabelAttribute(): string
    {
        if ($this->isSystemAdministrator()) {
            return 'Full Access — All Areas';
        }

        if ($this->isPermitsLicenses()) {
            return 'Permits & Licenses — Network-Wide';
        }

        if ($this->isBir()) {
            return 'BIR — Network-Wide';
        }

        if ($this->isSalesSupport()) {
            return 'Sales Support — LTO Workspace';
        }

        if ($this->isInventory()) {
            return 'Inventory — Renewal Queue';
        }

        if ($this->isDnd()) {
            $areaName = $this->relationLoaded('area')
                ? $this->area?->name
                : $this->loadMissing('area:id,name')->area?->name;

            return $areaName ? "DND — {$areaName}" : 'DND — Dealer Network';
        }

        return 'Scoped Access';
    }
}
