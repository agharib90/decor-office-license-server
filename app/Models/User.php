<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    public const ROLE_ADMIN = 'admin';

    public const ROLE_SUPER_ADMIN = 'super_admin';

    public const PERMISSION_LICENSE_VIEW = 'license_view';

    public const PERMISSION_CUSTOMER_MANAGE = 'customer_manage';

    public const PERMISSION_CATALOG_MANAGE = 'catalog_manage';

    public const PERMISSION_LICENSE_CREATE = 'license_create';

    public const PERMISSION_LICENSE_EDIT = 'license_edit';

    public const PERMISSION_LICENSE_ISSUE = 'license_issue';

    public const PERMISSION_LICENSE_ARTIFACT_DOWNLOAD = 'license_artifact_download';

    public const PERMISSION_LICENSE_ARTIFACT_REISSUE = 'license_artifact_reissue';

    public const PERMISSION_SAME_DEVICE_REBIND_REVIEW = 'same_device_rebind_review';

    public const PERMISSION_SAME_DEVICE_REBIND_APPROVE = 'same_device_rebind_approve';

    public const PERMISSION_INSTALLATION_MANAGE = 'installation_manage';

    public const PERMISSION_LICENSE_SUSPEND = 'license_suspend';

    public const PERMISSION_LICENSE_REACTIVATE = 'license_reactivate';

    public const PERMISSION_LICENSE_REVOKE = 'license_revoke';

    public const PERMISSION_TRANSFER_REVIEW = 'transfer_review';

    public const PERMISSION_TRANSFER_APPROVE = 'transfer_approve';

    public const PERMISSION_AUDIT_VIEW = 'audit_view';

    public const PERMISSION_SYSTEM_ADMIN = 'system_admin';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'role',
        'vendor_permissions',
        'is_active',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'vendor_permissions' => 'array',
            'is_active' => 'boolean',
            'last_login_at' => 'datetime',
        ];
    }

    public function canAccessVendorPortal(): bool
    {
        return $this->is_active
            && in_array($this->role, [
                self::ROLE_ADMIN,
                self::ROLE_SUPER_ADMIN,
            ], true);
    }

    public function isSuperAdmin(): bool
    {
        return $this->role === self::ROLE_SUPER_ADMIN;
    }

    /** @return list<string> */
    public static function vendorPermissionCatalog(): array
    {
        return [
            self::PERMISSION_LICENSE_VIEW,
            self::PERMISSION_CUSTOMER_MANAGE,
            self::PERMISSION_CATALOG_MANAGE,
            self::PERMISSION_LICENSE_CREATE,
            self::PERMISSION_LICENSE_EDIT,
            self::PERMISSION_LICENSE_ISSUE,
            self::PERMISSION_LICENSE_ARTIFACT_DOWNLOAD,
            self::PERMISSION_LICENSE_ARTIFACT_REISSUE,
            self::PERMISSION_SAME_DEVICE_REBIND_REVIEW,
            self::PERMISSION_SAME_DEVICE_REBIND_APPROVE,
            self::PERMISSION_INSTALLATION_MANAGE,
            self::PERMISSION_LICENSE_SUSPEND,
            self::PERMISSION_LICENSE_REACTIVATE,
            self::PERMISSION_LICENSE_REVOKE,
            self::PERMISSION_TRANSFER_REVIEW,
            self::PERMISSION_TRANSFER_APPROVE,
            self::PERMISSION_AUDIT_VIEW,
            self::PERMISSION_SYSTEM_ADMIN,
        ];
    }

    public function hasVendorPermission(string $permission): bool
    {
        if (! in_array($permission, self::vendorPermissionCatalog(), true)) {
            return false;
        }

        $permissions = $this->vendor_permissions;
        if (is_array($permissions)) {
            return in_array(self::PERMISSION_SYSTEM_ADMIN, $permissions, true)
                || in_array($permission, $permissions, true);
        }

        // Compatibility applies only to pre-migration accounts. New accounts
        // are always provisioned with an explicit permission array.
        return $this->canAccessVendorPortal();
    }
}
