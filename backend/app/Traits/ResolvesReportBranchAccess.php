<?php

namespace App\Traits;

use App\Models\Branch;
use Illuminate\Http\Request;

/**
 * Branch access for the POS Reports page — distinct from
 * ResolvesBranchContext (which always needs exactly ONE branch and throws
 * on ambiguity). Reports support an explicit "All branches" aggregate mode,
 * so this returns a LIST of branch ids to scope a query to (whereIn), not a
 * single id. Staff are always forced onto their own one branch regardless
 * of what's requested — a cashier changing the branch_id query param must
 * never see another branch's figures.
 */
trait ResolvesReportBranchAccess
{
    /**
     * @return string[] branch ids the current request's queries must be
     *                   scoped to (whereIn('branch_id', $ids))
     */
    protected function resolveReportBranchIds(Request $request): array
    {
        $user = auth()->user();

        if ($user->staff) {
            return [$user->staff->branch_id];
        }

        $tenant = $user->ownedTenant;
        $tenantBranchIds = $tenant
            ? Branch::where('tenant_id', $tenant->id)->pluck('id')->all()
            : [];

        if ($request->filled('branch_id')) {
            abort_unless(in_array($request->branch_id, $tenantBranchIds, true), 403, 'This branch does not belong to your tenant.');

            return [$request->branch_id];
        }

        return $tenantBranchIds;
    }
}
