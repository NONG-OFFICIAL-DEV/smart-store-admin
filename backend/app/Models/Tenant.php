<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Http\Request;

class Tenant extends BaseModel
{
    protected $fillable = [
        'name',
        'bu_type',
        'slug',
        'plan',
        'plan_expires_at',
        'owner_user_id',
        'logo_url',
        'primary_color',
        'currency',
        'is_active',
        'business_type_id',
        'pos_settings',
    ];

    protected $casts = [
        'plan_expires_at' => 'datetime',
        'trial_used_at'   => 'datetime',
        'is_active'       => 'boolean',
        'bu_type' => 'string',
        'pos_settings' => 'array',
    ];

    // Only ever missing for a row created before this migration ran and
    // never re-saved since — the migration backfills every existing tenant,
    // so this is a defensive fallback, not the primary source of truth.
    public const DEFAULT_POS_SETTINGS = [
        'order_types' => ['dine_in', 'takeaway', 'delivery'],
        'customer_selection' => true,
        'order_notes' => true,
        'payment_methods' => ['cash', 'card', 'qr', 'pay_later'],
        'default_payment_method' => 'cash',
        // Separate from payment_methods above — this is the Tables → Bill →
        // Payment flow's own method list (PaymentDialog.vue), independent of
        // what POS checkout offers. Same vocabulary, defaults to just
        // cash/card since PaymentDialog.vue doesn't render a QR/Pay Later
        // flow today, but a tenant can still enable them here.
        'table_payment_methods' => ['cash', 'card'],
        'default_table_payment_method' => 'cash',
        // 1 USD = ? KHR, and the nearest riel increment to round displayed
        // KHR amounts to — conversion itself happens frontend-side
        // (useCurrency_v2.js); the backend just stores the setting and
        // stamps whichever rate was active onto each payment record.
        'khr_exchange_rate' => 4100,
        'khr_rounding' => 100,
        // "Needs review" threshold for a closed shift's cash variance (POS
        // Reports page's Shift & cash drawer tab) — over this, in riel,
        // and the shift is flagged until an owner marks it reviewed.
        'cash_shortage_threshold_khr' => 2000,
        // Was missing here despite having its own migration/column default —
        // the DB-level default had drifted ahead of this constant.
        'pay_later_enabled' => true,
        // Food POS's mobile e-menu orders carousel — whether it shows at
        // all, and whether a sound plays for a newly-arrived order.
        'show_mobile_menu_orders' => true,
        'mobile_menu_order_sound' => true,
        // Same carousel component, shown on the Tables page instead —
        // independent toggle so a tenant can enable it on one screen but
        // not the other. mobile_menu_order_sound above is shared by both.
        'show_mobile_menu_orders_tables' => true,
        // How many loyalty points/stamps a customer earns per completed
        // order — surfaced to an owner as a plain number, not hardcoded.
        'loyalty_points_per_order' => 1,
        // Receipt-content toggles — what prints on the receipt itself,
        // independent of printer connectivity settings.
        'show_queue_number' => true,
        'show_cashier_name' => true,
        'show_order_type' => true,
        // Which document(s) print after Food POS checkout — independent of
        // the receipt-content toggles above (those control what's ON the
        // receipt; these control whether each document prints at all).
        'print_customer_receipt' => true,
        'print_kitchen_ticket' => false,
        // Whether cash payments/refunds require an open cash-register
        // shift at all — some tenants don't use this feature; off means
        // checkout/refunds behave as if it never existed.
        'cash_register_enabled' => true,
    ];

    // ─── Store ────────────────────────────────────────────────────────────────
    public static function store(array|Request $request, ?string $id = null)
    {
        $data = $request instanceof Request
            ? $request->only([
                'name',
                'bu_type',
                'slug',
                'plan',
                'plan_expires_at',
                'logo_url',
                'primary_color',
                'currency',
                'is_active',
                'business_type_id',
            ])
            : $request;

        return parent::store($data, $id);
    }

    protected function logoUrl(): Attribute
    {
        return Attribute::get(function ($value) {
            return $value ? asset($value) : null;
        });
    }
    // ─── Relationships ────────────────────────────────────────────────────────
    public function owner()
    {
        return $this->belongsTo(User::class, 'owner_user_id');
    }

    public function branches()
    {
        return $this->hasMany(Branch::class);
    }

    public function categories()
    {
        return $this->belongsToMany(Category::class, 'category_tenant');
    }

    public function staff()
    {
        return $this->hasMany(Staff::class);
    }

    public function roles()
    {
        return $this->hasMany(Role::class);
    }

    public function customers()
    {
        return $this->hasMany(Customer::class);
    }

    public function menus()
    {
        return $this->hasMany(Menu::class);
    }

    public function products()
    {
        return $this->hasMany(Product::class);
    }

    public function promotions()
    {
        return $this->hasMany(Promotion::class);
    }

    public function suppliers()
    {
        return $this->hasMany(Supplier::class);
    }

    public function businessType()
    {
        return $this->belongsTo(BusinessType::class, 'business_type_id');
    }

    public function hqBranch()
    {
        return $this->hasOne(Branch::class)
            ->whereHas('branchType', fn($q) => $q->where('is_hq', true));
    }

    // Get all features available to this tenant via business type
    public function availableFeatures()
    {
        return $this->businessType->features()->where('is_active', true)->get();
    }

    // Tenant.php — skip latestOfMany completely
    public function activeSubscription(): HasOne
    {
        return $this->hasOne(TenantSubscription::class)
            ->whereIn('status', ['active', 'trial'])
            ->latest('created_at');  // just orders, no MAX(id) involved
    }

    public function subscriptions()
    {
        return $this->hasMany(TenantSubscription::class)->latest('created_at');
    }

    public function invoices()
    {
        return $this->hasMany(Invoice::class);
    }

    public function subscriptionPlanHistory()
    {
        return $this->hasMany(
            SubscriptionPlanHistory::class
        );
    }

    public function plan()
    {
        return $this->hasOneThrough(
            Plan::class,
            TenantSubscription::class,
            'tenant_id', // FK on tenant_subscriptions
            'id',        // FK on plans
            'id',        // local key on tenants
            'plan_id'    // local key on tenant_subscriptions
        )->whereIn('tenant_subscriptions.status', ['active', 'trial']);
    }
}
