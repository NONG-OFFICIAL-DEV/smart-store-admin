<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * POS Reports page's Sales tab counts refunds on the day THEY happened
 * (refunds.created_at), independent of the original order's own date — that
 * query filters refunds.created_at directly (via a whereHas('order', ...)
 * join for branch scoping, not a date column on orders), so this index is
 * the one genuinely new one needed; every other report query this phase
 * added already has a covering index (orders(branch_id,status,created_at),
 * payments(branch_id,paid_at), inventory_transactions(branch_id,
 * ingredient_id,created_at) all pre-existed).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('refunds', function (Blueprint $table) {
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::table('refunds', function (Blueprint $table) {
            $table->dropIndex(['created_at']);
        });
    }
};
