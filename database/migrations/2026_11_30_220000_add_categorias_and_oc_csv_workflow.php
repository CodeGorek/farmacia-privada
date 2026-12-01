<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('categorias_productos')) {
            Schema::create('categorias_productos', function (Blueprint $table) {
                $table->id();
                $table->string('nombre', 80)->unique();
                $table->string('descripcion', 180)->nullable();
                $table->boolean('activo')->default(true);
                $table->timestamps();
            });

            $now = now();
            $defaults = [
                'Dermocosmética',
                'Higiene Personal',
                'Insumos Médicos',
                'Bebé y Maternidad',
                'Suplementos y Vitaminas',
                'Perfumería',
                'Ortopedia y Rehabilitación',
                'Otros Productos',
            ];
            foreach ($defaults as $cat) {
                DB::table('categorias_productos')->insert([
                    'nombre' => $cat,
                    'activo' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }

        if (!Schema::hasTable('importaciones_oc')) {
            Schema::create('importaciones_oc', function (Blueprint $table) {
                $table->id();
                $table->string('folio_importacion', 40)->unique();
                $table->string('proveedor', 120);
                $table->string('archivo_nombre', 180);
                $table->json('items_json');
                $table->integer('total_items')->default(0);
                $table->integer('total_unidades')->default(0);
                $table->decimal('total_neto', 14, 2)->default(0);
                $table->string('estado_revision', 35)->default('PENDIENTE_OPERADOR'); // PENDIENTE_OPERADOR, REVISADO_OPERADOR, APROBADO_SUPERVISOR, RECHAZADO
                $table->foreignId('creado_por_id')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('operador_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('operador_revisado_at')->nullable();
                $table->foreignId('supervisor_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('supervisor_aprobado_at')->nullable();
                $table->text('observaciones')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('importaciones_oc');
        Schema::dropIfExists('categorias_productos');
    }
};
