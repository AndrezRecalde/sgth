<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * El país de la institución educativa (docs/diseno-pasantias.md, 6.8): también
 * llegan estudiantes de universidades extranjeras, como la UNIR. Las que ya
 * están quedan en Ecuador. Una extranjera no lleva cantón.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('instituciones_educativas', function (Blueprint $table) {
            $table->string('pais', 100)->default('Ecuador')->after('tipo');
        });

        DB::statement("ALTER TABLE instituciones_educativas ADD CONSTRAINT instituciones_educativas_canton_en_ecuador_check
            CHECK (pais = 'Ecuador' OR canton_id IS NULL)");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE instituciones_educativas DROP CONSTRAINT IF EXISTS instituciones_educativas_canton_en_ecuador_check');

        Schema::table('instituciones_educativas', function (Blueprint $table) {
            $table->dropColumn('pais');
        });
    }
};
