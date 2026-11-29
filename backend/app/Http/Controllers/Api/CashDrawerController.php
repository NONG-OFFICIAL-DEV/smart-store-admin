<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\CashInRequest;
use App\Http\Requests\CashOutRequest;
use App\Http\Requests\CloseCashDrawerRequest;
use App\Http\Requests\OpenCashDrawerRequest;
use App\Http\Requests\UpdateCashDrawerRequest;
use App\Http\Resources\CashDrawerResource;
use App\Http\Resources\CashTransactionResource;
use App\Models\CashDrawer;
use App\Services\CashDrawerService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CashDrawerController extends Controller
{
    use ApiResponse;

    public function __construct(private CashDrawerService $cashDrawers)
    {
    }

    public function index(Request $request): JsonResponse
    {
        $paginator = $this->cashDrawers->list($request->only([
            'search', 'sortBy', 'sortDesc', 'perPage', 'branch_id', 'staff_id', 'is_open',
        ]));

        return $this->success(
            CashDrawerResource::collection($paginator->items()),
            meta: [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ]
        );
    }

    public function store(OpenCashDrawerRequest $request): JsonResponse
    {
        return $this->open($request);
    }

    public function open(OpenCashDrawerRequest $request): JsonResponse
    {
        // Resolved server-side from the authenticated user (null for an
        // owner, who has no Staff row) rather than trusted from the request
        // body — same reasoning as CoffeePOSorderController/MartPosController
        // resolving $cashier->staff for orders, and closes a minor
        // spoofing concern (a client claiming to be a different staff
        // member when opening a shift).
        $data = $request->validated();
        $data['staff_id'] = auth()->user()->staff?->id;

        $drawer = $this->cashDrawers->open($data);

        return $this->created(new CashDrawerResource($drawer), 'Cash drawer opened successfully.');
    }

    public function show(CashDrawer $cash_drawer): JsonResponse
    {
        return $this->success(new CashDrawerResource($cash_drawer));
    }

    public function update(UpdateCashDrawerRequest $request, CashDrawer $cash_drawer): JsonResponse
    {
        $cash_drawer = $this->cashDrawers->update($cash_drawer, $request->validated());

        return $this->success(new CashDrawerResource($cash_drawer), 'Cash drawer updated successfully.');
    }

    public function close(CloseCashDrawerRequest $request, CashDrawer $drawer): JsonResponse
    {
        $drawer = $this->cashDrawers->close(
            $drawer,
            (float) $request->validated('actual_cash'),
            (float) ($request->validated('actual_cash_khr') ?? 0),
            $request->validated('notes')
        );

        return $this->success(new CashDrawerResource($drawer), 'Cash drawer closed successfully.');
    }

    // Owner-only — cash_drawers.manage alone isn't a strong enough signal
    // here (any role can be granted it, and the permission system's owner
    // bypass means the route middleware can't express "owner but no one
    // else"), so this is checked explicitly rather than via a permission
    // string. Acknowledges a closed shift's variance without changing it;
    // purely an audit trail (reviewed_at/reviewed_by), not a correction.
    public function review(CashDrawer $drawer): JsonResponse
    {
        $user = auth()->user();
        abort_unless($user->is_super_admin || $user->isTenantOwnerCached(), 403, 'Only the tenant owner can mark a shift as reviewed.');

        $drawer = $this->cashDrawers->markReviewed($drawer, $user);

        return $this->success(new CashDrawerResource($drawer), 'Shift marked as reviewed.');
    }

    // Live reconciliation figures — the "Active Shift" panel's data source,
    // readable at any point during an open shift (close() computes the
    // exact same numbers but also persists/finalizes them).
    public function status(CashDrawer $drawer): JsonResponse
    {
        return $this->success($this->cashDrawers->status($drawer));
    }

    public function cashIn(CashInRequest $request, CashDrawer $drawer): JsonResponse
    {
        // null for an owner recording their own cash movement — owners
        // have no Staff row at all, same as open()/cashOut() below.
        $staff = auth()->user()->staff;

        $transaction = $this->cashDrawers->cashIn($drawer, (float) $request->validated('amount'), $request->validated('reason'), $staff, $request->validated('currency') ?? 'USD');

        return $this->created(new CashTransactionResource($transaction), 'Cash in recorded successfully.');
    }

    public function cashOut(CashOutRequest $request, CashDrawer $drawer): JsonResponse
    {
        $staff = auth()->user()->staff;

        $transaction = $this->cashDrawers->cashOut($drawer, (float) $request->validated('amount'), $request->validated('reason'), $staff, $request->validated('currency') ?? 'USD');

        return $this->created(new CashTransactionResource($transaction), 'Cash out recorded successfully.');
    }

    public function destroy(CashDrawer $cash_drawer): JsonResponse
    {
        $this->cashDrawers->delete($cash_drawer);

        return $this->noContent('Cash drawer deleted successfully.');
    }
}
