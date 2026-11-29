<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * cash_drawers/cash_transactions were USD-only (opening_float, actual_cash,
 * etc. — single plain decimal columns) even though `payments` already
 * supports a USD+KHR split via `received_amounts`. The POS Reports page's
 * Shift & cash drawer tab needs real USD+KHR reconciliation, so this adds
 * the KHR counterpart to each existing cash_drawers money column (matching
 * that table's own flat-decimal-column style, not payments' JSON-map
 * style — keeps queries/joins simple, no JSON extraction needed for
 * reporting) plus reviewed_at/reviewed_by for "Mark reviewed" (owner-only).
 *
 * "Needs review" itself is NOT a stored column — it's computed at read
 * time (abs(variance) over the tenant's current threshold setting AND not
 * yet reviewed), so changing the threshold later doesn't silently relabel
 * already-closed shifts.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cash_drawers', function (Blueprint $table) {
            $table->decimal('opening_float_khr', 14, 2)->default(0)->after('opening_float');
            $table->decimal('expected_cash_khr', 14, 2)->nullable()->after('expected_cash');
            $table->decimal('actual_cash_khr', 14, 2)->nullable()->after('actual_cash');
            $table->decimal('variance_khr', 14, 2)->nullable()->after('variance');
            $table->timestampTz('reviewed_at')->nullable()->after('closed_at');
            $table->foreignUuid('reviewed_by')->nullable()->after('reviewed_at')->constrained('users')->nullOnDelete();
        });

        Schema::table('cash_transactions', function (Blueprint $table) {
            $table->char('currency', 3)->default('USD')->after('amount');
        });
    }

    public function down(): void
    {
        Schema::table('cash_transactions', function (Blueprint $table) {
            $table->dropColumn('currency');
        });

        Schema::table('cash_drawers', function (Blueprint $table) {
            $table->dropConstrainedForeignId('reviewed_by');
            $table->dropColumn(['opening_float_khr', 'expected_cash_khr', 'actual_cash_khr', 'variance_khr', 'reviewed_at']);
        });
    }
};
