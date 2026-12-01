<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Los ambientes donde se toma un examen no son solo aulas: una cancha, el
 * coliseo o un auditorio. Las que vienen de la oferta quedan como aula.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('aulas', function (Blueprint $table): void {
            $table->string('tipo', 20)->default('AULA')->after('nombre');
        });
    }

    public function down(): void
    {
        Schema::table('aulas', function (Blueprint $table): void {
            $table->dropColumn('tipo');
        });
    }
};
