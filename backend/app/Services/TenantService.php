<?php

namespace App\Services;

use App\Http\Resources\PlanResource;
use App\Models\Branch;
use App\Models\BranchType;
use App\Models\Category;
use App\Models\CategoryTemplate;
use App\Models\PurchaseOrder;
use App\Models\Order;
use App\Models\Plan;
use App\Models\Role;
use App\Models\Staff;
use App\Models\Tenant;
use App\Models\User;
use App\Repositories\Contracts\TenantRepositoryInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tymon\JWTAuth\Facades\JWTAuth;

class TenantService extends BaseService
{
    public function __construct(
        TenantRepositoryInterface $repository,
        private PasswordService $passwordService,
        private OwnerRoleProvisioner $ownerRoleProvisioner,
        private TenantSubscriptionService $subscriptions,
        private RefreshTokenService $refreshTokenService,
    ) {
        parent::__construct($repository);
    }

    public function list(array $filters): LengthAwarePaginator
    {
        return $this->repository->paginateServer($filters);
    }

    public function isVisibleTo(Tenant $tenant, User $user): bool
    {
        if ($user->is_super_admin) {
            return true;
        }

        return $tenant->owner_user_id === $user->id
            || $user->staff()->withoutGlobalScopes()->where('tenant_id', $tenant->id)->exists();
    }

    /**
     * Backs GET /tenants/{tenant} — shared by TenantDetails.vue, the
     * Profile page's tenant card, and TenantBilling.vue's incidental
     * refresh call. invoices/plan_history/billing_cycles were dropped:
     * none of those three consumers ever read them from this endpoint
     * (TenantBilling.vue gets its own invoices/plan_history from
     * subscriptionDetail() below, via a separate route) — invoices in
     * particular was being eager-loaded and serialized on every call
     * without a single consumer ever rendering it. billing_cycles was
     * also silently N+1'ing (billingCycles was never actually
     * eager-loaded on the subscriptions.plan relation above it).
     *
     * @return array{tenant: Tenant, subscription: mixed, plan: mixed, active_billing_cycle: mixed}
     */
    public function detail(Tenant $tenant): array
    {
        $tenant->load([
            'owner',
            'businessType',
            'branches',
            'subscriptions.plan',
            'subscriptions.billingCycle',
        ]);

        $activeSubscription = $tenant->subscriptions
            ->whereIn('status', ['active', 'trial'])
            ->sortByDesc('created_at')
            ->first();

        return [
            'tenant' => $tenant,
            'subscription' => $activeSubscription,
            'plan' => $activeSubscription?->plan,
            'active_billing_cycle' => $activeSubscription?->billingCycle,
        ];
    }

    public function editShape(Tenant $tenant): array
    {
        $tenant->load(['owner', 'businessType']);

        return [
            'id' => $tenant->id,
            'name' => $tenant->name,
            'slug' => $tenant->slug,
            'business_type_id' => $tenant->business_type_id,
            'logo_url' => $tenant->logo_url,
            'primary_color' => $tenant->primary_color,
            'currency' => $tenant->currency,
            'owner' => [
                'first_name' => $tenant->owner?->first_name,
                'last_name' => $tenant->owner?->last_name,
                'email' => $tenant->owner?->email,
                'phone' => $tenant->owner?->phone,
            ],
        ];
    }

    public function toggleActive(Tenant $tenant): Tenant
    {
        $tenant->is_active = ! $tenant->is_active;
        $tenant->save();

        return $tenant->load('owner');
    }

    public function resetOwnerPassword(Tenant $tenant): string
    {
        $tenant->loadMissing('owner');

        if (! $tenant->owner) {
            throw ValidationException::withMessages([
                'owner' => 'Tenant has no owner account',
            ]);
        }

        return $this->passwordService->adminReset($tenant->owner);
    }

    /**
     * This is the ONLY other place (besides create()) allowed to write
     * tenants.owner_user_id — no normal user-management path may touch it.
     */
    public function transferOwnership(Tenant $tenant, array $validated): Tenant
    {
        if ($validated['new_owner_user_id'] === $tenant->owner_user_id) {
            throw ValidationException::withMessages([
                'new_owner_user_id' => 'This user is already the owner.',
            ]);
        }

        return DB::transaction(function () use ($tenant, $validated) {
            $oldOwnerId = $tenant->owner_user_id;
            $newOwnerId = $validated['new_owner_user_id'];

            if (! empty($validated['demote_role_id'])) {
                $demoteRole = Role::withoutGlobalScopes()
                    ->where('id', $validated['demote_role_id'])
                    ->where('tenant_id', $tenant->id)
                    ->first();

                if (! $demoteRole || $demoteRole->isOwnerRole()) {
                    throw ValidationException::withMessages([
                        'demote_role_id' => 'Invalid demotion role.',
                    ]);
                }

                Staff::withoutGlobalScopes()->updateOrCreate(
                    ['tenant_id' => $tenant->id, 'user_id' => $oldOwnerId],
                    [
                        'branch_id' => $validated['demote_branch_id'],
                        'role_id' => $demoteRole->id,
                        'is_active' => true,
                        'employee_code' => Staff::generateEmployeeCode($tenant->id),
                    ]
                );
            }

            $tenant->update(['owner_user_id' => $newOwnerId]);

            // The old owner's Staff record (if just created above) no
            // longer needs its own permission cache cleared here —
            // clearPermissionCache only affects the role-based cache,
            // which is what's changing for both users below.
            Cache::forget("user_perms_{$oldOwnerId}");
            Cache::forget("user_owns_tenant_{$oldOwnerId}");
            Cache::forget("user_perms_{$newOwnerId}");
            Cache::forget("user_owns_tenant_{$newOwnerId}");

            return $tenant->fresh()->load('owner');
        });
    }

    /**
     * `products.tenant_id` and `modifier_groups.tenant_id` cascade straight
     * off the tenant, but `order_items.product_id` and
     * `purchase_order_items.product_id` (and
     * `order_item_modifiers.modifier_option_id`) are RESTRICT — so a bare
     * $tenant->delete() races two cascade paths to the same rows and the
     * RESTRICT wins, blocking the whole delete with a FK violation.
     * Explicitly clearing orders/purchase orders first removes those
     * referencing rows (via their own cascades) before the tenant delete
     * ever reaches products/modifier_options. purchase_order_items.
     * ingredient_id is RESTRICT too, but ingredients aren't themselves part
     * of this cascade chain, so clearing PurchaseOrder here covers both
     * target types either way.
     */
    public function delete(Tenant $tenant): void
    {
        DB::transaction(function () use ($tenant) {
            $branchIds = $tenant->branches()->pluck('id');

            Order::whereIn('branch_id', $branchIds)->delete();
            PurchaseOrder::where('tenant_id', $tenant->id)->delete();

            $tenant->delete();
        });
    }

    /**
     * Every tenant — admin-created or self-service — leaves this on the
     * free plan by default, never with zero subscription rows. Previously
     * only self-service signup got a default plan; an admin-created tenant
     * was left with subscription_status=null until someone came back to
     * assign one, and EnsureSubscriptionActive deliberately treats "no
     * subscription record" as a data gap rather than a billing violation
     * — so that tenant could use the app indefinitely with no plan at all.
     *
     * $temporary controls whether the owner's password is flagged for a
     * forced change on first login — true for admin-created tenants
     * (the admin picked the password, not the owner), false for
     * self-registration (the owner chose their own real password).
     *
     * @return array{tenant_id: string, owner_id: string}
     */
    public function create(array $validated, ?string $logoUrl, bool $temporary = true): array
    {
        return DB::transaction(function () use ($validated, $logoUrl, $temporary) {
            $owner = User::create([
                'first_name' => $validated['owner_first_name'],
                'last_name' => $validated['owner_last_name'],
                'email' => $validated['owner_email'],
                'phone' => $validated['owner_phone'] ?? null,
                'is_active' => true,
            ]);

            $this->passwordService->applyPassword($owner, $validated['owner_password'], temporary: $temporary);

            $slug = $validated['slug'] ?? $this->generateUniqueSlug($validated['name']);

            $tenant = $this->repository->create([
                'name' => $validated['name'],
                'slug' => $slug,
                'business_type_id' => $validated['business_type_id'],
                'currency' => $validated['currency'] ?? 'USD',
                'primary_color' => $validated['primary_color'] ?? '#6366f1',
                'logo_url' => $logoUrl,
                'owner_user_id' => $owner->id,
                'is_active' => true,
            ]);

            // Provision the tenant's protected Owner role with every
            // current permission — this is the ONLY place besides
            // ownership transfer that Owner status is ever established.
            $this->ownerRoleProvisioner->ensureFor($tenant);

            $this->assignFreePlan($tenant, $owner->id);

            // Every tenant must leave create() able to actually sell —
            // without at least one branch, POS has nothing to scope
            // products/orders to and shows a permanent "select a branch"
            // dead end. Address/contact fields are deliberately left blank
            // (all nullable) — the owner fills those in via Settings >
            // Branch whenever they want; only a sellable branch matters now.
            Branch::create([
                'tenant_id' => $tenant->id,
                'name' => 'Main Branch',
                'branch_type_id' => BranchType::where('business_type_id', $validated['business_type_id'])
                    ->where('is_hq', true)
                    ->value('id'),
            ]);

            $this->copyCategoryTemplatesTo($tenant);

            return ['tenant_id' => $tenant->id, 'owner_id' => $owner->id];
        });
    }

    /**
     * Hybrid category model: a new tenant starts with real COPIES of
     * every active platform template linked to their business type —
     * never a shared reference (see Category::template_id, and
     * CategoryService::createFromTemplate() for the same copy later, on
     * demand, via "+ Add from templates"). Editing a template afterward
     * never touches what was copied here.
     */
    private function copyCategoryTemplatesTo(Tenant $tenant): void
    {
        $templates = CategoryTemplate::where('is_active', true)
            ->whereHas('businessTypes', fn ($q) => $q->where('business_types.id', $tenant->business_type_id))
            ->orderBy('sort_order')
            ->get();

        foreach ($templates as $index => $template) {
            Category::create([
                'tenant_id' => $tenant->id,
                'template_id' => $template->id,
                'name' => $template->name,
                'name_km' => $template->name_km,
                'icon' => $template->icon,
                'type' => $template->type,
                'sort_order' => $index + 1,
            ]);
        }
    }

    /**
     * 'free' is a permanent, always-seeded plan (PlanSeeder) — firstOrFail()
     * is deliberate, not defensive: a missing free plan is a real
     * misconfiguration that should surface loudly rather than silently
     * leaving every new tenant planless again.
     */
    private function assignFreePlan(Tenant $tenant, string $ownerId): void
    {
        $freePlan = Plan::where('code', 'free')->firstOrFail();
        $cycleId = $freePlan->billingCycles()->where('is_active', true)->value('id');

        $this->subscriptions->changePlan(
            tenant: $tenant,
            newPlanId: $freePlan->id,
            newCycleId: $cycleId,
            changedBy: $ownerId,
            reason: 'Default plan on tenant creation',
        );
    }

    /**
     * The public self-service signup path (TenantController::store() when
     * called with no authenticated user) — on top of create() (which
     * already assigns the free plan), this immediately logs the new owner in.
     *
     * @return array{tenant_id: string, owner_id: string, token: string, token_type: string, expires_in: int, refresh_token: string, refresh_expires_in: int}
     */
    public function registerSelfService(array $validated, ?string $logoUrl, Request $request): array
    {
        $result = $this->create($validated, $logoUrl, temporary: false);
        $owner = User::findOrFail($result['owner_id']);

        $token = JWTAuth::fromUser($owner);
        $refreshToken = $this->refreshTokenService->issue($owner, $request);

        return [...$result, 'token' => $token, 'token_type' => 'bearer', 'expires_in' => JWTAuth::factory()->getTTL() * 60, ...$refreshToken];
    }

    /**
     * Owner handled separately via the transfer endpoint. Plan/subscription
     * changes are NOT done here — see TenantSubscriptionService, the only
     * place a tenant's plan changes.
     */
    public function update(Tenant $tenant, array $validated): void
    {
        DB::transaction(function () use ($tenant, $validated) {
            $tenant->owner()->update([
                'first_name' => $validated['owner_first_name'],
                'last_name' => $validated['owner_last_name'],
                'phone' => $validated['owner_phone'] ?? null,
            ]);

            $tenant->update([
                'name' => $validated['name'],
                'slug' => $validated['slug'] ?? $tenant->slug,
                'business_type_id' => $validated['business_type_id'],
                'logo_url' => $validated['logo_url'] ?? $tenant->logo_url,
                'primary_color' => $validated['primary_color'] ?? $tenant->primary_color,
                'is_active' => $validated['is_active'] ?? $tenant->is_active,
                'currency' => $validated['currency'] ?? $tenant->currency,
            ]);
        });
    }

    /**
     * Self-service company-info update (tenant owner or super admin only —
     * enforced by the controller, not here). Deliberately excludes
     * business_type_id/is_active/slug/owner identity — those stay on the
     * admin-only update() above.
     */
    public function updateProfile(Tenant $tenant, array $validated): Tenant
    {
        $data = [
            'name' => $validated['name'],
            'logo_url' => $validated['logo_url'] ?? $tenant->logo_url,
            'primary_color' => $validated['primary_color'] ?? $tenant->primary_color,
            'currency' => $validated['currency'] ?? $tenant->currency,
        ];

        // Merged against a fresh read (not the possibly-stale in-memory
        // $tenant) — a bare Tenant::create() elsewhere in the same request
        // never has DB-computed defaults synced onto it, so trusting
        // $tenant->pos_settings here could silently null out a value that's
        // actually already set in the database.
        if (array_key_exists('pos_settings', $validated)) {
            $data['pos_settings'] = array_merge(
                Tenant::DEFAULT_POS_SETTINGS,
                $tenant->fresh()->pos_settings ?? [],
                $validated['pos_settings']
            );
        }

        $tenant->update($data);

        return $tenant->fresh();
    }

    /**
     * TRIAL -> ACTIVE, called when the first invoice is paid / trial
     * converts. Not currently routed anywhere — was meant to be called by
     * a payment webhook handler that was never built (the empty
     * PaymentWebhookController this app previously had was dead/unrouted
     * and has since been removed). Kept here, unrouted, for whenever that
     * webhook integration is actually built — do not treat its absence
     * from routes/api.php as a bug to fix in this migration.
     */
    public function activateSubscription(Tenant $tenant): void
    {
        $subscription = $tenant->activeSubscription;

        if (! $subscription || $subscription->status !== 'trial') {
            return;
        }

        $subscription->update([
            'status' => 'active',
            'trial_ends_at' => null,
            'current_period_start' => now(),
            'current_period_end' => now()->addMonth(),
        ]);
    }

    /**
     * Same tenant-isolation rule as detail() — this exposes invoices/plan
     * history, so it must not be readable across tenants.
     */
    public function subscriptionDetail(Tenant $tenant): array
    {
        $tenant->load([
            'subscriptions.plan.billingCycles',
            'subscriptions.plan.features',
            'subscriptions.billingCycle',
            'invoices.paymentTransactions',
            'subscriptionPlanHistory.fromPlan',
            'subscriptionPlanHistory.toPlan',
            'subscriptionPlanHistory.billingCycle',
        ]);

        $activeSubscription = $tenant->subscriptions
            ->whereIn('status', ['active', 'trial'])
            ->sortByDesc('created_at')
            ->first();

        return [
            'subscription' => $activeSubscription,
            // Raw model has a `features` relation, not `feature_list` — the
            // frontend's PlanOverviewCard ("What's included") reads
            // `plan.feature_list`, which only PlanResource computes (joined
            // against the live feature catalog via PlanFeatureListingService).
            // Returning the bare model here left that section perpetually
            // empty even though it's built correctly.
            'plan' => $activeSubscription?->plan ? new PlanResource($activeSubscription->plan) : null,
            'active_billing_cycle' => $activeSubscription?->billingCycle,
            'billing_cycles' => $activeSubscription?->plan?->billingCycles->where('is_active', true)->values(),
            'invoices' => $tenant->invoices->sortByDesc('created_at')->values(),
            'plan_history' => $tenant->subscriptionPlanHistory->sortByDesc('changed_at')->values(),
        ];
    }

    private function generateUniqueSlug(string $name): string
    {
        $slug = Str::slug($name);
        $count = Tenant::where('slug', 'like', $slug.'%')->count();

        return $count ? "{$slug}-{$count}" : $slug;
    }
}
