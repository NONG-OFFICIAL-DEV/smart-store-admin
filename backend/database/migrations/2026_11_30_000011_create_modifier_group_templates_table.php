<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Platform-owned "modifier group templates" — mirrors category_templates.
 * Super-admin-managed, linked to one or more business types via
 * modifier_group_template_business_type. A tenant's own modifier_groups
 * copy FROM these on demand ("+ Add from templates"), but a template is
 * never shared by reference — see modifier_groups.template_id /
 * modifier_options.template_id (added in later migrations) for the
 * breadcrumb back to the template a tenant row was copied from.
 *
 * min_selections is deliberately NOT a column here — same as live
 * modifier_groups, it's derived from is_required at copy time
 * (ModifierGroupService::groupAttributes()), never client-settable.
 *
 * modifier_option_templates is the nested "choices" collection — one row
 * per option a copied group should start with, including a STARTING
 * price_adjustment. Once copied, the tenant's own ModifierOption row owns
 * its price completely independently of this template and of every other
 * tenant who copied it — there is no per-tenant price override table,
 * because the copy IS the per-tenant row.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('modifier_group_templates', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name', 100);
            $table->string('name_km', 100)->nullable();
            $table->enum('selection_type', ['single', 'multiple'])->default('single');
            $table->smallInteger('max_selections')->nullable();
            $table->boolean('is_required')->default(false);
            $table->boolean('allow_custom_value')->default(false);
            $table->string('custom_suffix', 10)->nullable();
            $table->boolean('is_active')->default(true);
            $table->smallInteger('sort_order')->default(0);
            $table->timestampsTz();
        });

        Schema::create('modifier_option_templates', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('modifier_group_template_id')
                ->constrained('modifier_group_templates')->cascadeOnDelete();
            $table->string('name', 100);
            $table->decimal('price_adjustment', 10, 2)->default(0.00);
            $table->boolean('is_default')->default(false);
            $table->smallInteger('sort_order')->default(0);

            $table->index('modifier_group_template_id');
        });

        Schema::create('modifier_group_template_business_type', function (Blueprint $table) {
            $table->uuid('modifier_group_template_id');
            $table->uuid('business_type_id');
            $table->primary(['modifier_group_template_id', 'business_type_id']);
            $table->foreign('modifier_group_template_id')
                ->references('id')->on('modifier_group_templates')->cascadeOnDelete();
            $table->foreign('business_type_id')->references('id')->on('business_types')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('modifier_group_template_business_type');
        Schema::dropIfExists('modifier_option_templates');
        Schema::dropIfExists('modifier_group_templates');
    }
};
