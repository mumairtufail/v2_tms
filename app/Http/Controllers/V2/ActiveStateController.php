<?php

namespace App\Http\Controllers\V2;

use App\Http\Controllers\Controller;
use App\Models;
use App\Support\Toast;
use Illuminate\Http\Request;

/** Activates or deactivates a record. This replaces deleting. */
class ActiveStateController extends Controller
{
    public const TYPES = [
        'orders' => Models\Order::class,
        'manifests' => Models\Manifest::class,
        'customers' => Models\Customer::class,
        'carriers' => Models\Carrier::class,
        'equipment' => Models\Equipment::class,
        'addresses' => Models\CustomerAddress::class,
        'commodities' => Models\CustomerCommodity::class,
        'contacts' => Models\CustomerContact::class,
        'roles' => Models\Role::class,
    ];

    public function update(Request $request, Models\Company $company, int $id)
    {
        $type = $request->route()->defaults['type'];
        $active = $request->validate(['active' => 'required|boolean'])['active'];

        $query = self::TYPES[$type]::query()->whereKey($id);

        // Addresses and contacts belong to a company through their customer.
        in_array($type, ['addresses', 'contacts'], true)
            ? $query->whereIn('customer_id', Models\Customer::where('company_id', $company->id)->select('id'))
            : $query->where('company_id', $company->id);

        $record = $query->firstOrFail();

        if (! $active && $record instanceof Models\Role && $record->isProtectedAdmin()) {
            Toast::error('The Admin role cannot be made inactive.');

            return back();
        }

        if (! $active && $record instanceof Models\CustomerAddress && $record->is_billing) {
            Toast::error('This is the billing address. Make another address the billing address first.');

            return back();
        }

        $record->is_active = (bool) $active;
        $record->save();

        Toast::success($active ? 'Marked active.' : 'Marked inactive.');

        return back();
    }
}
