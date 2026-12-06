<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fingerprint / Face ID sign-in on the apps. After a normal sign-in the phone gets its own key, kept in the phone's
 * secure storage and released only after a fingerprint or face check. Only a hash of the key is stored here.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('biometric_keys', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('device_id', 64);
            $t->string('device_name', 60)->nullable();
            $t->string('secret_hash', 64);
            // Hash of the password hash at the time: a password change or reset makes every key stop working.
            $t->string('password_mark', 64);
            $t->timestamp('last_used_at')->nullable();
            $t->timestamps();
            $t->unique(['user_id', 'device_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('biometric_keys');
    }
};
