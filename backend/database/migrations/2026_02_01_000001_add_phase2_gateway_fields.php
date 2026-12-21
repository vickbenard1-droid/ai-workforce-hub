<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('execution_records', function (Blueprint $table) {
            $table->string('idempotency_key', 120)->nullable()->unique()->after('uuid');
        });

        Schema::table('credit_transactions', function (Blueprint $table) {
            $table->string('idempotency_key', 120)->nullable()->unique()->after('reference_id');
        });

        Schema::table('ai_providers', function (Blueprint $table) {
            $table->unsignedInteger('avg_latency_ms')->nullable()->after('last_health_check_at');
            $table->text('last_error')->nullable()->after('avg_latency_ms');
        });
    }

    public function down(): void
    {
        Schema::table('ai_providers', function (Blueprint $table) {
            $table->dropColumn(['avg_latency_ms', 'last_error']);
        });

        Schema::table('credit_transactions', function (Blueprint $table) {
            $table->dropUnique(['idempotency_key']);
            $table->dropColumn('idempotency_key');
        });

        Schema::table('execution_records', function (Blueprint $table) {
            $table->dropUnique(['idempotency_key']);
            $table->dropColumn('idempotency_key');
        });
    }
};
