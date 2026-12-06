<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Background checks also cover company drivers (driver_profile_id) and providers signing up (subject_operator_id). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('background_checks', function (Blueprint $table) {
            $table->foreignId('driver_profile_id')->nullable()->after('user_id')->constrained('driver_profiles');
            // The provider being checked (an independent rider or a company's owner).
            $table->foreignId('subject_operator_id')->nullable()->after('driver_profile_id')->constrained('operators');
            // The company that asked for it (a company checking its own driver); null = platform staff.
            $table->foreignId('owner_operator_id')->nullable()->after('subject_operator_id')->constrained('operators');
            $table->boolean('consent_confirmed')->default(false)->after('owner_operator_id');
        });
    }

    public function down(): void
    {
        Schema::table('background_checks', function (Blueprint $table) {
            $table->dropConstrainedForeignId('driver_profile_id');
            $table->dropConstrainedForeignId('subject_operator_id');
            $table->dropConstrainedForeignId('owner_operator_id');
            $table->dropColumn('consent_confirmed');
        });
    }
};
