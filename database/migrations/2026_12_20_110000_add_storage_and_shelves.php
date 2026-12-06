<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Temporary storage at partner stores (the store keeps a parcel for a number of paid days before it goes out) and
 * shelf tracking at the counter (where each parcel sits).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('dropoff_centres', function (Blueprint $table) {
            // Price per day of storage; null = the store does not offer storage.
            $table->bigInteger('storage_daily_rate')->nullable();
            $table->unsignedSmallInteger('storage_max_days')->default(30);
        });
        Schema::table('dropoff_parcels', function (Blueprint $table) {
            $table->string('shelf', 20)->nullable();
            $table->unsignedSmallInteger('storage_days')->default(0);
            // Received + storage_days; dispatch waits until then unless the customer releases it sooner.
            $table->timestampTz('store_until')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('dropoff_parcels', fn (Blueprint $t) => $t->dropColumn(['shelf', 'storage_days', 'store_until']));
        Schema::table('dropoff_centres', fn (Blueprint $t) => $t->dropColumn(['storage_daily_rate', 'storage_max_days']));
    }
};
