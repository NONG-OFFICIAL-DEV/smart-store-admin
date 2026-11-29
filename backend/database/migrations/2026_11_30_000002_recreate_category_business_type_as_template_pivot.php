<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * category_business_type (category_id <-> business_type_id) was wired
 * end-to-end but never actually populated (0 rows in every environment
 * checked) — the whole "system category" feature it backed was never
 * exercised with real data. In the hybrid model this link belongs to
 * category_templates, not categories, so it's replaced outright rather
 * than migrated — there is no data to lose.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('category_business_type');

        Schema::create('category_template_business_type', function (Blueprint $table) {
            $table->uuid('category_template_id');
            $table->uuid('business_type_id');
            $table->primary(['category_template_id', 'business_type_id']);
            $table->foreign('category_template_id')->references('id')->on('category_templates')->cascadeOnDelete();
            $table->foreign('business_type_id')->references('id')->on('business_types')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('category_template_business_type');

        Schema::create('category_business_type', function (Blueprint $table) {
            $table->uuid('category_id');
            $table->uuid('business_type_id');
            $table->primary(['category_id', 'business_type_id']);
            $table->foreign('category_id')->references('id')->on('categories')->cascadeOnDelete();
            $table->foreign('business_type_id')->references('id')->on('business_types')->cascadeOnDelete();
        });
    }
};
