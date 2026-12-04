<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Historial de eventos de préstamos (creación, aprobación, rechazo,
 * devolución, vencimiento...). Migración aditiva: no modifica tablas existentes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('loan_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('loan_id')->constrained()->cascadeOnDelete();
            // Usuario que realizó la acción; null cuando la ejecuta el sistema (vencimientos).
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 30);
            $table->string('from_status', 20)->nullable();
            $table->string('to_status', 20)->nullable();
            $table->string('description', 500)->nullable();
            $table->timestamps();

            $table->index(['loan_id', 'created_at']);
            $table->index('type');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('loan_events');
    }
};
