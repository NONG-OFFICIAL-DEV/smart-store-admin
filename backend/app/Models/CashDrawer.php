<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use App\Models\Scopes\TenantScope;

#[ScopedBy(TenantScope::class)]
class CashDrawer extends BaseModel
{
    protected $table = 'cash_drawers';

    public $timestamps = false;

    protected $fillable = [
        'branch_id', 'cash_register_id', 'staff_id', 'opening_float', 'opening_float_khr',
        'expected_cash', 'expected_cash_khr', 'actual_cash', 'actual_cash_khr',
        'variance', 'variance_khr', 'notes', 'opened_at', 'closed_at',
        'reviewed_at', 'reviewed_by',
    ];

    protected $casts = [
        'opening_float'     => 'decimal:2',
        'opening_float_khr' => 'decimal:2',
        'expected_cash'     => 'decimal:2',
        'expected_cash_khr' => 'decimal:2',
        'actual_cash'       => 'decimal:2',
        'actual_cash_khr'   => 'decimal:2',
        'variance'          => 'decimal:2',
        'variance_khr'      => 'decimal:2',
        'opened_at'         => 'datetime',
        'closed_at'         => 'datetime',
        'reviewed_at'       => 'datetime',
    ];

    // ─── Relationships ────────────────────────────────────────────────────────
    public function branch()
    {
        return $this->belongsTo(Branch::class);
    }

    public function staff()
    {
        return $this->belongsTo(Staff::class);
    }

    public function cashRegister()
    {
        return $this->belongsTo(CashRegister::class);
    }

    public function cashTransactions()
    {
        return $this->hasMany(CashTransaction::class);
    }

    public function reviewer()
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
