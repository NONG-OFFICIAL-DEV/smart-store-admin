<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Hybrid category model: categories becomes a genuinely tenant-owned
 * table (real tenant_id, not the category_tenant pivot-of-shared-rows
 * this table relied on before — see the FixOrphanedCategoryTenants
 * command for the one-time backfill that populates this column from
 * existing data). template_id is only a breadcrumb back to the
 * category_templates row a tenant's copy came from, if any — nullable,
 * since plenty of categories are hand-created by the tenant with no
 * template at all.
 *
 * tenant_id is intentionally left NULLABLE at the DB level, not NOT
 * NULL: a handful of legacy rows have no tenant and no product
 * depending on them (see the backfill command) and are archived in
 * place (is_active = false) rather than deleted outright — application
 * validation (StoreCategoryRequest) is what actually requires tenant_id
 * on every NEW row going forward.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('categories', function (Blueprint $table) {
            $table->uuid('tenant_id')->nullable()->after('id');
            $table->uuid('template_id')->nullable()->after('tenant_id');
            $table->string('type', 20)->nullable()->after('template_id');

            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
            $table->foreign('template_id')->references('id')->on('category_templates')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('categories', function (Blueprint $table) {
            $table->dropForeign(['tenant_id']);
            $table->dropForeign(['template_id']);
            $table->dropColumn(['tenant_id', 'template_id', 'type']);
        });
    }
};
