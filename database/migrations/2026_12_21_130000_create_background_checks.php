<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Background checks on drivers: who was checked, by which service (or by hand, e.g. a police report), the outcome,
 * and when it needs renewing.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('background_checks', function (Blueprint $table) {
            $table->id();
            $table->publicId();
            $table->foreignId('driver_application_id')->nullable()->constrained('driver_applications');
            $table->foreignId('user_id')->nullable()->constrained('users');
            $table->string('name', 120);
            $table->string('email', 160)->nullable();
            $table->string('phone', 24)->nullable();
            // manual | certn | … (config/background_checks.php)
            $table->string('provider', 20)->default('manual');
            $table->string('external_id', 80)->nullable()->index();
            // requested | in_progress | clear | consider | failed | cancelled
            $table->string('status', 16)->default('requested')->index();
            $table->string('summary', 500)->nullable();
            $table->string('report_url', 500)->nullable();
            $table->string('report_path')->nullable();
            $table->date('valid_until')->nullable();
            $table->foreignId('requested_by')->nullable()->constrained('users');
            $table->foreignId('decided_by')->nullable()->constrained('users');
            $table->timestampTz('completed_at')->nullable();
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('background_checks');
    }
};
