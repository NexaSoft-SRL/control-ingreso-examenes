<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * El codigo de acceso para quien controla sin cuenta pasa de cada aula al
 * examen: un ayudante autorizado trabaja en las aulas de su examen, como un
 * auxiliar. Los codigos de aula que ya existian se conservan: el examen toma
 * el de su primera aula y los demas dejan de servir.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('examenes', function (Blueprint $table): void {
            $table->char('codigo_acceso', 6)->nullable()->after('motivo_postergacion');
            $table->timestampTz('codigo_generado_en')->nullable()->after('codigo_acceso');
        });

        DB::statement(
            'CREATE UNIQUE INDEX uq_examen_codigo_acceso ON examenes (codigo_acceso) WHERE codigo_acceso IS NOT NULL'
        );

        DB::statement(<<<'SQL'
            UPDATE examenes
               SET codigo_acceso = primera.codigo_acceso,
                   codigo_generado_en = primera.codigo_generado_en
              FROM (
                  SELECT DISTINCT ON (examen_id) examen_id, codigo_acceso, codigo_generado_en
                    FROM examen_aula
                   WHERE codigo_acceso IS NOT NULL
                   ORDER BY examen_id, id
              ) AS primera
             WHERE examenes.id = primera.examen_id
            SQL);

        DB::table('examen_aula')->whereNotNull('codigo_acceso')->update([
            'codigo_acceso' => null,
            'codigo_generado_en' => null,
        ]);
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS uq_examen_codigo_acceso');

        Schema::table('examenes', function (Blueprint $table): void {
            $table->dropColumn(['codigo_acceso', 'codigo_generado_en']);
        });
    }
};
