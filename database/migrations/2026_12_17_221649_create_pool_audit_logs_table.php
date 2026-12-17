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
        Schema::create('pool_audit_logs', function (Blueprint $table) {
            $table->id();
            // Nullable + nullOnDelete so audit history survives user and miner deletion.
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('miner_id')->nullable()->constrained()->nullOnDelete();
            $table->string('old_value', 255);
            $table->string('new_value', 255);
            $table->string('ip_address', 45);
            $table->timestamp('created_at')->useCurrent();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('pool_audit_logs');
    }
};
