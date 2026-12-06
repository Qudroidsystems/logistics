<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cross-border: international "lanes" (e.g. Lagos to Accra by road, Toronto to the US with a partner carrier).
 * A booking abroad is driven to the lane's export hub like any local job; the hub team then records customs and
 * the international leg here, and the customer is told at each step.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cross_border_lanes', function (Blueprint $table) {
            $table->id();
            $table->operatorId();
            $table->char('destination_country', 2);
            $table->string('destination_name', 80);
            // The export hub parcels are driven to (a warehouse).
            $table->foreignId('hub_warehouse_id')->constrained('warehouses');
            // road | air | partner (handed to an international carrier)
            $table->string('mode', 12)->default('partner');
            $table->string('carrier_name', 80)->nullable();
            $table->unsignedSmallInteger('transit_days_min')->default(3);
            $table->unsignedSmallInteger('transit_days_max')->default(7);
            $table->money('base_fee');
            $table->money('per_kg_fee');
            $table->money('customs_fee');
            // receiver: duties paid on arrival (DAP); sender: estimated duties charged now (DDP)
            $table->string('duties_paid_by', 10)->default('receiver');
            $table->unsignedSmallInteger('duty_rate_bp')->default(0);
            $table->unsignedInteger('max_weight_g')->default(30000);
            $table->money('max_value');
            $table->text('not_allowed')->nullable();
            $table->boolean('active')->default(true);
            $table->timestampsTz();
            $table->index(['operator_id', 'active']);
        });

        Schema::create('cross_border_shipments', function (Blueprint $table) {
            $table->id();
            $table->publicId();
            $table->foreignId('lane_id')->constrained('cross_border_lanes');
            $table->unsignedBigInteger('agreement_id')->unique();
            $table->unsignedBigInteger('order_id')->nullable()->index();
            // booked | at_hub | export_cleared | in_transit | customs_hold | import_cleared | out_for_delivery | delivered | returned
            $table->string('stage', 20)->default('booked')->index();
            $table->jsonb('receiver');
            // [{description, hs_code, qty, unit_value, origin}] and the reason (sale | gift | documents | sample | return)
            $table->jsonb('declaration');
            $table->string('reason', 12)->default('sale');
            $table->money('declared_value');
            $table->unsignedInteger('weight_g');
            $table->string('carrier_tracking', 60)->nullable();
            $table->string('note', 255)->nullable();
            $table->timestampTz('stage_at')->nullable();
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cross_border_shipments');
        Schema::dropIfExists('cross_border_lanes');
    }
};
