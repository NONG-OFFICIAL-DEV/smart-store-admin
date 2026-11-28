<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            // A map of currency code => amount actually counted at the
            // till, e.g. {"USD": 5.00, "KHR": 5000} — a JSON map instead of
            // one column per currency so a future currency (THB, etc.)
            // never needs its own migration, just a new key.
            $table->json('received_amounts')->nullable()->after('change_given');
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropColumn('received_amounts');
        });
    }
};
