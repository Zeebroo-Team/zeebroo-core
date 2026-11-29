<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Modules\Account\Models\Account;
use Modules\AppConnection\Models\UserAppConnection;
use Modules\Auth\Models\AffiliateCode;
use Modules\Auth\Models\AffiliateReferral;
use Modules\Business\Models\Business;
use Modules\HRManagement\Models\Employee;
use Modules\Settings\Concerns\HasSettings;
use Spatie\Permission\Traits\HasRoles;

#[Fillable(['name', 'email', 'password', 'google_id'])]
#[Hidden(['password', 'remember_token', 'email_verification_code'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasRoles, HasSettings, Notifiable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'trial_used_at' => 'datetime',
            'email_verification_required' => 'boolean',
            'email_verification_sent_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'deletion_requested_at' => 'datetime',
            'marketing_opt_out_at' => 'datetime',
            'last_seen_at' => 'datetime',
        ];
    }

    /** Profile photo URL (uploaded from the desktop "My Profile" modal), or null. */
    public function avatarUrl(): ?string
    {
        if (! $this->avatar_path) {
            return null;
        }

        return route('api.media.user-avatar', ['user' => $this->id, 'filename' => basename($this->avatar_path)]);
    }

    public function businesses(): HasMany
    {
        return $this->hasMany(Business::class);
    }

    public function accounts(): HasMany
    {
        return $this->hasMany(Account::class);
    }

    /**
     * Third-party app connections (OAuth) for this user.
     *
     * @return HasMany<UserAppConnection, $this>
     */
    public function appConnections(): HasMany
    {
        return $this->hasMany(UserAppConnection::class);
    }

    /** HR employee rows linked to this login (same person may work for multiple businesses). */
    public function hrEmployees(): HasMany
    {
        return $this->hasMany(Employee::class);
    }

    /** Referral codes this user generated (affiliate marketers only). */
    public function affiliateCodes(): HasMany
    {
        return $this->hasMany(AffiliateCode::class);
    }

    /** Accounts that signed up with one of this affiliate's codes. */
    public function affiliateReferrals(): HasMany
    {
        return $this->hasMany(AffiliateReferral::class, 'affiliate_user_id');
    }

    /** Register/login history across the web platform and the pos-desktop software. */
    public function activityLogs(): HasMany
    {
        return $this->hasMany(UserActivityLog::class);
    }

    /**
     * Employee-only account: has a linked HR employee row and does not own any business (admins always get full app access).
     */
    public function isHrPortalOnlyUser(): bool
    {
        if ($this->hasRole('admin') || $this->hasRole('user')) {
            return false;
        }

        if (! $this->hrEmployees()->exists()) {
            return false;
        }

        return ! $this->businesses()->exists();
    }
}
