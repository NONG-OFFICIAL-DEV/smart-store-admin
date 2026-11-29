<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('branches', function (Blueprint $table) {
            // Per-branch printing roles (receipt/kitchen/bar/cup labels) —
            // one JSON blob, same convention as tenants.pos_settings, so a
            // new role or option is a new key, not a migration. See
            // Branch::DEFAULT_PRINTING_SETTINGS for the shape.
            $table->json('printing_settings')->nullable()->after('kitchen_auto_serve_hours');
        });
    }

    public function down(): void
    {
        Schema::table('branches', function (Blueprint $table) {
            $table->dropColumn('printing_settings');
        });
    }
};
