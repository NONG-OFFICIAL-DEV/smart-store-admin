<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Platform-owned "category templates" — the super-admin-managed half of
 * the hybrid category model. Linked to one or more business types via
 * category_template_business_type (see next migration). A tenant's own
 * categories table copies FROM these at signup (or later, "+ Add from
 * templates"), but a template is never shared by reference — see
 * categories.template_id in a later migration for the breadcrumb back to
 * the template a tenant row was copied from.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('category_templates', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name', 100);
            $table->string('name_km', 100)->nullable();
            $table->string('icon', 50)->nullable();
            // food | drink | dessert | alcohol | other — drives platform
            // reports and a future default printer-routing suggestion
            // (drink -> bar, food -> kitchen). Deliberately a plain string,
            // not a DB enum, so adding a new value is a frontend change
            // only, same convention as Branch::DEFAULT_PRINTING_SETTINGS'
            // paper_size/label_size string fields.
            $table->string('type', 20)->nullable();
            $table->boolean('is_active')->default(true);
            $table->smallInteger('sort_order')->default(0);
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('category_templates');
    }
};
