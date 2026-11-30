<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * El ciclo de un examen: lo que el docente extiende cuando se alarga, si el
 * sistema lo cerro solo pasado el margen, y si se postergo (no se tomo y se
 * reprograma). Un examen postergado queda cerrado hasta que se reprograme.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('examenes', function (Blueprint $table): void {
            $table->unsignedSmallInteger('extendido_minutos')->default(0);
            $table->boolean('cierre_automatico')->default(false);
            $table->timestamp('postergado_en')->nullable();
            $table->foreignId('postergado_por')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete()
                ->cascadeOnUpdate();
            $table->string('motivo_postergacion', 500)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('examenes', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('postergado_por');
            $table->dropColumn(['extendido_minutos', 'cierre_automatico', 'postergado_en', 'motivo_postergacion']);
        });
    }
};
