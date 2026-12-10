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
        Schema::table('loans', function (Blueprint $table) {
            $table->string('idempotency_key', 36)
                ->nullable()
                ->after('user_id');

            $table->unique(
                ['user_id', 'idempotency_key'],
                'loans_user_id_idempotency_key_unique'
            );
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('loans', function (Blueprint $table) {
            $table->dropUnique('loans_user_id_idempotency_key_unique');
            $table->dropColumn('idempotency_key');
        });
    }
};
