<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * branch_hours was scaffolded in the original app skeleton (empty
 * store()/update()/destroy() stubs) and later given a real, working
 * CRUD as part of the Repository/Service migration pass — but nothing
 * outside its own CRUD ever read it (no checkout/e-menu "is this branch
 * open now" check), no frontend UI was ever built for it, and it held
 * zero rows across every branch. Removed as unused rather than kept
 * half-wired.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('branch_hours');
    }

    public function down(): void
    {
        Schema::create('branch_hours', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->tinyInteger('day_of_week')->comment('0=Sunday, 6=Saturday');
            $table->time('open_time')->nullable();
            $table->time('close_time')->nullable();
            $table->boolean('is_closed')->default(false);

            $table->unique(['branch_id', 'day_of_week']);
        });
    }
};
