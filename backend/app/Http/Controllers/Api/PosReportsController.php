<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CashDrawer;
use App\Services\PosReportsService;
use App\Traits\ApiResponse;
use App\Traits\ResolvesBusinessDay;
use App\Traits\ResolvesReportBranchAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * Backs the POS Reports page's 5 non-schema tabs (Overview/Sales/Products/
 * Payments/Inventory) — Shift & cash drawer ships in Phase 6 alongside the
 * schema changes it needs (KHR columns, review status, threshold setting).
 *
 * Every method: validates from/to/branch_id, resolves branch access
 * (ResolvesReportBranchAccess — staff forced to their own branch, owners
 * get an explicit branch or every branch they own), then serves from cache
 * — 60s when the range includes today (figures are still moving), longer
 * for a fully-closed past range (nothing will change those numbers again).
 */
class PosReportsController extends Controller
{
    use ApiResponse;
    use ResolvesBusinessDay;
    use ResolvesReportBranchAccess;

    public function __construct(private PosReportsService $reports)
    {
    }

    private function cacheTtl(string $to): int
    {
        return $this->isTodayIncluded($to) ? 60 : 3600;
    }

    private function cacheKey(string $tab, array $branchIds, array $extra = []): string
    {
        $tenantId = auth()->user()->staff?->tenant_id ?? auth()->user()->ownedTenant?->id;

        return 'reports:pos:'.$tab.':'.$tenantId.':'.implode(',', $branchIds).':'.http_build_query($extra);
    }

    private function validatePeriod(Request $request): array
    {
        return $request->validate([
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
            'branch_id' => ['nullable', 'uuid'],
        ]);
    }

    public function overview(Request $request): JsonResponse
    {
        $data = $this->validatePeriod($request);
        $branchIds = $this->resolveReportBranchIds($request);
        $key = $this->cacheKey('overview', $branchIds, $data);

        return $this->success(Cache::remember($key, $this->cacheTtl($data['to']), fn () => $this->reports->overview($branchIds, $data['from'], $data['to'])));
    }

    public function sales(Request $request): JsonResponse
    {
        $data = $this->validatePeriod($request);
        $branchIds = $this->resolveReportBranchIds($request);
        $key = $this->cacheKey('sales', $branchIds, $data);

        return $this->success(Cache::remember($key, $this->cacheTtl($data['to']), fn () => $this->reports->sales($branchIds, $data['from'], $data['to'])));
    }

    public function products(Request $request): JsonResponse
    {
        $data = $this->validatePeriod($request);
        $request->validate(['search' => ['nullable', 'string', 'max:200'], 'category_id' => ['nullable', 'uuid']]);
        $branchIds = $this->resolveReportBranchIds($request);
        $extra = $data + ['search' => $request->search, 'category_id' => $request->category_id];
        $key = $this->cacheKey('products', $branchIds, $extra);

        return $this->success(Cache::remember($key, $this->cacheTtl($data['to']), fn () => $this->reports->products($branchIds, $data['from'], $data['to'], $request->search, $request->category_id)));
    }

    public function payments(Request $request): JsonResponse
    {
        $data = $this->validatePeriod($request);
        $branchIds = $this->resolveReportBranchIds($request);
        $key = $this->cacheKey('payments', $branchIds, $data);

        return $this->success(Cache::remember($key, $this->cacheTtl($data['to']), fn () => $this->reports->payments($branchIds, $data['from'], $data['to'])));
    }

    public function inventory(Request $request): JsonResponse
    {
        $data = $this->validatePeriod($request);
        $branchIds = $this->resolveReportBranchIds($request);
        $key = $this->cacheKey('inventory', $branchIds, $data);

        return $this->success(Cache::remember($key, $this->cacheTtl($data['to']), fn () => $this->reports->inventory($branchIds, $data['from'], $data['to'])));
    }

    // ── Shift & cash drawer (gated on cash_drawers.manage, not
    //    reports.view — see routes/api.php) ───────────────────────────────

    public function shift(Request $request): JsonResponse
    {
        $data = $this->validatePeriod($request);
        $branchIds = $this->resolveReportBranchIds($request);
        [$exchangeRate, $thresholdKhr] = $this->resolveTenantMoneySettings();
        $key = $this->cacheKey('shift', $branchIds, $data);

        return $this->success(Cache::remember(
            $key,
            $this->cacheTtl($data['to']),
            fn () => $this->reports->shift($branchIds, $data['from'], $data['to'], $exchangeRate, $thresholdKhr)
        ));
    }

    // Not cached — this is the drill-down a user opens right after acting
    // on the list (cash in/out, close, review), so it should always read
    // fresh rather than show a stale 60s-old snapshot of what they just
    // changed.
    public function shiftDetail(Request $request, CashDrawer $drawer): JsonResponse
    {
        $branchIds = $this->resolveReportBranchIds($request);
        abort_unless(in_array($drawer->branch_id, $branchIds, true), 403);

        return $this->success($this->reports->shiftDetail($drawer));
    }

    private function resolveTenantMoneySettings(): array
    {
        $user = auth()->user();
        $tenant = $user->staff?->tenant ?? $user->ownedTenant;
        $settings = $tenant?->pos_settings ?? [];

        return [
            (float) ($settings['khr_exchange_rate'] ?? 4100),
            (float) ($settings['cash_shortage_threshold_khr'] ?? 2000),
        ];
    }
}
