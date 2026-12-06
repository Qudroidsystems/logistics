<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Small models trained nightly from your own data: dispatch acceptance and price win-rate. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('learned_models', function (Blueprint $table) {
            $table->id();
            $table->string('name', 40)->unique();
            $table->jsonb('weights');
            $table->unsignedInteger('samples');
            $table->jsonb('metrics')->nullable();
            $table->timestampTz('trained_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('learned_models');
    }
};
