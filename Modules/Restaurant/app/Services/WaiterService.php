<?php

namespace Modules\Restaurant\Services;

use Modules\Business\Models\Business;
use Modules\Business\Models\BusinessMember;
use Modules\HRManagement\Models\Employee;
use Modules\Pos\Models\PosCashier;

/** Who can be picked as the waiter of an order. */
class WaiterService
{
    /**
     * The owner, staff who may take orders, cashier logins and the employees in
     * HR (many waiters have no login of their own).
     *
     * @return list<string>
     */
    public function names(Business $business): array
    {
        $members = BusinessMember::where('business_id', $business->id)->where('status', 'active')->with('user')->get()
            ->filter(fn (BusinessMember $m) => ! $m->isDeactivated() && ($m->hasPermission('rst_pos') || $m->hasPermission('rst_orders')))
            ->map(fn (BusinessMember $m) => $m->user?->name);

        return collect([$business->user?->name])
            ->concat($members)
            ->concat(PosCashier::where('business_id', $business->id)->where('is_active', true)->pluck('name'))
            ->concat(Employee::where('business_id', $business->id)->pluck('full_name'))
            ->map(fn ($name) => mb_substr(trim((string) $name), 0, 100))
            ->filter()
            ->unique(fn (string $name) => mb_strtolower($name))
            ->sort(SORT_NATURAL | SORT_FLAG_CASE)
            ->values()
            ->all();
    }
}
