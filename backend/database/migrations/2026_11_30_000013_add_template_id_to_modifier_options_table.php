<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Breadcrumb back to the modifier_option_templates row this option was
 * copied from, if any — nullOnDelete() for the same reason as
 * modifier_groups.template_id. Lets a future admin view answer "which
 * tenants still have the template's starting price vs. customized it".
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('modifier_options', function (Blueprint $table) {
            $table->foreignUuid('template_id')->nullable()->after('group_id')
                ->constrained('modifier_option_templates')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('modifier_options', function (Blueprint $table) {
            $table->dropConstrainedForeignId('template_id');
        });
    }
};
