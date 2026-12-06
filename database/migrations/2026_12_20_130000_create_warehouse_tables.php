<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Warehousing: the company's warehouses, the stock it holds for itself or for merchants (by SKU), and every
 * movement in and out. Deliveries booked "from stock" reserve units, take them off the shelf when the driver
 * collects, and give them back if the delivery is cancelled.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('warehouses', function (Blueprint $table) {
            $table->id();
            $table->publicId();
            $table->operatorId();
            $table->string('name', 120);
            $table->string('code', 16);
            $table->string('line1');
            $table->decimal('lat', 10, 7);
            $table->decimal('lng', 10, 7);
            $table->unsignedBigInteger('city_id')->nullable();
            $table->string('contact_name', 120)->nullable();
            $table->string('contact_phone', 24)->nullable();
            $table->string('hours', 120)->nullable();
            $table->boolean('active')->default(true);
            $table->timestampsTz();
            $table->unique(['operator_id', 'code']);
        });

        Schema::create('inventory_items', function (Blueprint $table) {
            $table->id();
            $table->publicId();
            // The company holding the stock, and the merchant who owns it (null = the company's own goods).
            $table->operatorId();
            $table->foreignId('merchant_id')->nullable()->constrained('merchants');
            $table->string('sku', 64);
            $table->string('name', 160);
            $table->string('barcode', 64)->nullable()->index();
            $table->unsignedInteger('weight_g')->nullable();
            // Warn when the total available across warehouses drops to this.
            $table->unsignedInteger('reorder_level')->default(0);
            $table->boolean('active')->default(true);
            $table->timestampsTz();
            $table->unique(['operator_id', 'merchant_id', 'sku']);
        });

        Schema::create('inventory_stock', function (Blueprint $table) {
            $table->id();
            $table->foreignId('item_id')->constrained('inventory_items')->cascadeOnDelete();
            $table->foreignId('warehouse_id')->constrained('warehouses')->cascadeOnDelete();
            $table->integer('on_hand')->default(0);
            // Promised to deliveries that have not been collected yet.
            $table->integer('reserved')->default(0);
            $table->string('bin', 32)->nullable();
            $table->timestampsTz();
            $table->unique(['item_id', 'warehouse_id']);
        });

        Schema::create('inventory_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('item_id')->constrained('inventory_items')->cascadeOnDelete();
            $table->foreignId('warehouse_id')->constrained('warehouses')->cascadeOnDelete();
            // receive | adjust | reserve | release | pick | transfer_out | transfer_in | return
            $table->string('kind', 16);
            // Change to on_hand and to reserved (either can be 0).
            $table->integer('qty');
            $table->integer('reserved_change')->default(0);
            $table->unsignedBigInteger('agreement_id')->nullable()->index();
            $table->string('reference', 80)->nullable();
            $table->string('note', 255)->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users');
            $table->timestampTz('created_at')->useCurrent();
            $table->index(['warehouse_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_movements');
        Schema::dropIfExists('inventory_stock');
        Schema::dropIfExists('inventory_items');
        Schema::dropIfExists('warehouses');
    }
};
