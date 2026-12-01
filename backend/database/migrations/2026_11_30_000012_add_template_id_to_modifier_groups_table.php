<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Breadcrumb back to the modifier_group_templates row this group was
 * copied from, if any — nullOnDelete() so deleting the template later
 * never cascades into (or blocks deleting) a tenant's already-copied
 * group, it just loses the breadcrumb. Mirrors categories.template_id.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('modifier_groups', function (Blueprint $table) {
            $table->foreignUuid('template_id')->nullable()->after('tenant_id')
                ->constrained('modifier_group_templates')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('modifier_groups', function (Blueprint $table) {
            $table->dropConstrainedForeignId('template_id');
        });
    }
};
