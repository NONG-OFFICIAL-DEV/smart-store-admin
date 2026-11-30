<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Categories are flat now (the hybrid tenant_id migration already made
 * sort_order/CategoryService operate per-tenant, not per-parent) — parent_id
 * had no foreign key, no UI ever exposed a parent picker, and nothing but
 * Category's own CRUD files referenced it. image_url was rendered on the
 * public e-menu (DigitalMenuController) but is being dropped at the user's
 * own request; that controller's response simply stops including it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('categories', function (Blueprint $table) {
            $table->dropIndex(['parent_id']);
            $table->dropColumn(['parent_id', 'image_url']);
        });
    }

    public function down(): void
    {
        Schema::table('categories', function (Blueprint $table) {
            $table->uuid('parent_id')->nullable();
            $table->text('image_url')->nullable();
            $table->index('parent_id');
        });
    }
};
