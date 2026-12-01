<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('turnos_personal', function (Blueprint $table) {
            if (!Schema::hasColumn('turnos_personal', 'numero_caja')) {
                $table->unsignedTinyInteger('numero_caja')->default(1)->after('tipo_turno');
            }
        });

        Schema::table('aperturas_cierres_caja', function (Blueprint $table) {
            if (!Schema::hasColumn('aperturas_cierres_caja', 'numero_caja')) {
                $table->unsignedTinyInteger('numero_caja')->default(1)->after('user_id');
            }
        });

        Schema::table('ventas', function (Blueprint $table) {
            if (!Schema::hasColumn('ventas', 'numero_caja')) {
                $table->unsignedTinyInteger('numero_caja')->default(1)->after('user_id');
            }
        });
    }

    public function down(): void
    {
        Schema::table('ventas', function (Blueprint $table) {
            if (Schema::hasColumn('ventas', 'numero_caja')) {
                $table->dropColumn('numero_caja');
            }
        });
        Schema::table('aperturas_cierres_caja', function (Blueprint $table) {
            if (Schema::hasColumn('aperturas_cierres_caja', 'numero_caja')) {
                $table->dropColumn('numero_caja');
            }
        });
        Schema::table('turnos_personal', function (Blueprint $table) {
            if (Schema::hasColumn('turnos_personal', 'numero_caja')) {
                $table->dropColumn('numero_caja');
            }
        });
    }
};
