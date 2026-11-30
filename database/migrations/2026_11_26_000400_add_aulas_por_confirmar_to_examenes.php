<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Examenes cuyas aulas se confirman el dia del examen: el dia y la hora ya
 * estan fijados, el aula todavia no. Con la marca, un examen sin aulas no es
 * un examen incompleto y el reparto de estudiantes es opcional.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('examenes', function (Blueprint $table): void {
            $table->boolean('aulas_por_confirmar')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('examenes', function (Blueprint $table): void {
            $table->dropColumn('aulas_por_confirmar');
        });
    }
};
