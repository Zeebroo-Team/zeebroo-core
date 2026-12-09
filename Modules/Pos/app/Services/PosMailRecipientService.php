<?php

namespace Modules\Pos\Services;

use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Modules\Business\Models\Business;
use Modules\Business\Models\BusinessMember;
use Modules\HRManagement\Models\Employee;
use Modules\Pos\Models\Customer;

/**
 * Address book for the desktop Mail compose "To" picker: the business's
 * customers, its users (owner + team members) and, when Human Resources is
 * switched on, its HR staff. Only people with an email address are listed.
 */
class PosMailRecipientService
{
    public const TYPE_CUSTOMERS = 'customers';

    public const TYPE_USERS = 'users';

    public const TYPE_STAFF = 'staff';

    public const TYPES = [self::TYPE_CUSTOMERS, self::TYPE_USERS, self::TYPE_STAFF];

    private const LIMIT = 200;

    /** HR staff are offered only when the business has the HR feature enabled. */
    public function staffEnabled(Business $business): bool
    {
        if (! in_array('human_resources', $business->effectiveFeatureKeys(), true)) {
            return false;
        }

        $stored = $business->getSetting('business.features') ?? [];

        return ! empty($stored['human_resources']) && Schema::hasTable('hr_employees');
    }

    /**
     * @return Collection<int, array{key: string, type: string, id: int, name: string, email: string, sub: string}>
     */
    public function search(Business $business, string $type, string $q = ''): Collection
    {
        return match ($type) {
            self::TYPE_USERS     => $this->users($business, $q),
            self::TYPE_STAFF     => $this->staffEnabled($business) ? $this->staff($business, $q) : collect(),
            default              => $this->customers($business, $q),
        };
    }

    /**
     * Name of the person behind an email (customer, then staff, then user), used
     * for {{first_name}} / {{customer_name}} tokens. Null when unknown.
     */
    public function nameForEmail(Business $business, string $email): ?string
    {
        $email = strtolower(trim($email));
        if ($email === '') {
            return null;
        }

        $name = Customer::where('business_id', $business->id)
            ->whereRaw('LOWER(email) = ?', [$email])
            ->value('name');

        if (blank($name) && $this->staffEnabled($business)) {
            $name = Employee::where('business_id', $business->id)
                ->where(function ($q) use ($email) {
                    $q->whereRaw('LOWER(personal_email) = ?', [$email])
                      ->orWhereHas('user', fn ($u) => $u->whereRaw('LOWER(email) = ?', [$email]));
                })
                ->value('full_name');
        }

        if (blank($name)) {
            $user = $this->userQuery($business)->whereRaw('LOWER(email) = ?', [$email])->first(['name']);
            $name = $user?->name;
        }

        return filled($name) ? trim((string) $name) : null;
    }

    private function customers(Business $business, string $q): Collection
    {
        return Customer::query()
            ->where('business_id', $business->id)
            ->whereNotNull('email')
            ->where('email', '!=', '')
            ->when($q !== '', fn ($query) => $query->where(function ($sq) use ($q) {
                $sq->where('name', 'like', "%{$q}%")
                   ->orWhere('email', 'like', "%{$q}%")
                   ->orWhere('phone', 'like', "%{$q}%");
            }))
            ->orderBy('name')
            ->limit(self::LIMIT)
            ->get(['id', 'name', 'email', 'phone'])
            ->map(fn (Customer $c) => $this->row(self::TYPE_CUSTOMERS, $c->id, $c->name, $c->email, (string) $c->phone));
    }

    private function users(Business $business, string $q): Collection
    {
        $roles = BusinessMember::where('business_id', $business->id)
            ->whereNull('deactivated_at')
            ->pluck('role', 'user_id');

        return $this->userQuery($business)
            ->when($q !== '', fn ($query) => $query->where(function ($sq) use ($q) {
                $sq->where('name', 'like', "%{$q}%")->orWhere('email', 'like', "%{$q}%");
            }))
            ->orderBy('name')
            ->limit(self::LIMIT)
            ->get(['id', 'name', 'email'])
            ->map(fn (User $u) => $this->row(
                self::TYPE_USERS,
                $u->id,
                $u->name,
                $u->email,
                (int) $u->id === (int) $business->user_id ? 'Owner' : ucfirst((string) ($roles[$u->id] ?? 'Member')),
            ));
    }

    private function staff(Business $business, string $q): Collection
    {
        return Employee::query()
            ->with(['user:id,email', 'jobTitle'])
            ->where('business_id', $business->id)
            ->when($q !== '', fn ($query) => $query->where(function ($sq) use ($q) {
                $sq->where('full_name', 'like', "%{$q}%")
                   ->orWhere('personal_email', 'like', "%{$q}%")
                   ->orWhere('employee_id', 'like', "%{$q}%")
                   ->orWhereHas('user', fn ($u) => $u->where('email', 'like', "%{$q}%"));
            }))
            ->orderBy('full_name')
            ->limit(self::LIMIT)
            ->get()
            ->map(function (Employee $e) {
                $email = filled($e->personal_email) ? $e->personal_email : $e->user?->email;
                if (blank($email)) {
                    return null;
                }

                return $this->row(self::TYPE_STAFF, $e->id, $e->full_name, $email, (string) ($e->jobTitle?->name ?? ''));
            })
            ->filter()
            ->values();
    }

    /** Business owner + active team members. */
    private function userQuery(Business $business)
    {
        $memberIds = BusinessMember::where('business_id', $business->id)
            ->whereNull('deactivated_at')
            ->pluck('user_id')
            ->push($business->user_id)
            ->filter()
            ->unique()
            ->values();

        return User::query()->whereIn('id', $memberIds)->whereNotNull('email');
    }

    private function row(string $type, int $id, ?string $name, string $email, string $sub): array
    {
        return [
            'key'   => $type . ':' . $id,
            'type'  => $type,
            'id'    => $id,
            'name'  => filled($name) ? $name : $email,
            'email' => $email,
            'sub'   => $sub,
        ];
    }
}
