<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('solicitudes_bodega', function (Blueprint $table) {
            $table->id();
            $table->string('folio', 30)->unique();
            $table->foreignId('vendedor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('bodeguero_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('medicamento_id')->constrained('medicamentos')->cascadeOnDelete();
            $table->foreignId('lote_id')->constrained('lotes')->cascadeOnDelete();
            $table->integer('cantidad_solicitada');
            $table->integer('cantidad_despachada')->default(0);
            $table->string('estado', 30)->default('PENDIENTE_BODEGA'); // PENDIENTE_BODEGA, DESPACHADA_BODEGA, RECIBIDA_VITRINA, RECHAZADA
            $table->string('observacion_vendedor', 250)->nullable();
            $table->string('observacion_bodeguero', 250)->nullable();
            $table->string('firma_digital_bodeguero', 80)->nullable();
            $table->string('hash_integridad', 64)->nullable();
            $table->timestamp('despachada_at')->nullable();
            $table->timestamp('recibida_vitrina_at')->nullable();
            $table->timestamps();

            $table->index(['estado', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('solicitudes_bodega');
    }
};
