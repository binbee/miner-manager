<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // TOTP secret, encrypted at rest by the model's "encrypted" cast (hence text, not string).
            $table->text('two_factor_secret')->nullable()->after('avatar_path');
            // JSON array of SHA-256 hashes of the unused recovery codes.
            $table->text('two_factor_recovery_codes')->nullable()->after('two_factor_secret');
            // Set once the user proves their authenticator works; 2FA is active only when this is set.
            $table->timestamp('two_factor_confirmed_at')->nullable()->after('two_factor_recovery_codes');
            // Last accepted TOTP time step (unix time / 30). Codes at or before it are rejected as replays.
            $table->unsignedBigInteger('two_factor_last_used_at')->nullable()->after('two_factor_confirmed_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn([
                'two_factor_secret',
                'two_factor_recovery_codes',
                'two_factor_confirmed_at',
                'two_factor_last_used_at',
            ]);
        });
    }
};
