<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Learned ETA corrections: how much longer (or shorter) real trips take than the road-time estimate, per city,
 * vehicle profile and part of the week. Filled nightly by eta:learn from eta_predictions and actual arrivals.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('eta_factors', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('city_id')->default(0); // 0 = all cities
            $table->string('profile', 12)->default('car');
            $table->unsignedTinyInteger('day_type'); // 0 weekday, 1 weekend
            $table->unsignedTinyInteger('band'); // 0 night 0-6, 1 morning rush 6-10, 2 midday 10-15, 3 evening rush 15-20, 4 evening 20-24
            $table->decimal('factor', 6, 3);
            $table->unsignedInteger('samples');
            $table->decimal('error_before', 6, 3)->nullable(); // median |actual/estimate - 1| without the factor
            $table->decimal('error_after', 6, 3)->nullable();  // ... and with it
            $table->timestampTz('updated_at');
            $table->unique(['city_id', 'profile', 'day_type', 'band']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('eta_factors');
    }
};
