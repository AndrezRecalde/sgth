<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| La constatación desde la que se dio de alta un equipo (D5 del plan de
| correcciones de Tecnologías, PR 5).
|
| La constatación marcaba «Registrado en sitio» a todo equipo del lugar creado
| después de abrirla: un alta normal de hoy salía así en una constatación
| abierta desde octubre. Ahora lo dice este dato, que solo pone el alta en
| sitio. Las altas anteriores quedan en nulo: no hay de dónde saberlo.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bienes_informaticos', function (Blueprint $table) {
            $table->foreignId('constatacion_alta_id')->nullable()->after('unidad_administrativa_id')
                ->constrained('constataciones')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('bienes_informaticos', function (Blueprint $table) {
            $table->dropConstrainedForeignId('constatacion_alta_id');
        });
    }
};
