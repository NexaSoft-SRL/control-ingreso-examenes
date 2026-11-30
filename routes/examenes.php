<?php

declare(strict_types=1);

use App\Modules\Examenes\Http\Controllers\AperturaDeAulaController;
use App\Modules\Examenes\Http\Controllers\AuxiliarController;
use App\Modules\Examenes\Http\Controllers\CicloDeExamenController;
use App\Modules\Examenes\Http\Controllers\CodigoAulaController;
use App\Modules\Examenes\Http\Controllers\EquipoExamenController;
use App\Modules\Examenes\Http\Controllers\ExamenController;
use App\Modules\Examenes\Http\Controllers\InvitacionExamenController;
use App\Modules\Examenes\Http\Controllers\OpcionesExamenController;
use App\Modules\Examenes\Http\Controllers\PlantillaNormaController;
use Illuminate\Support\Facades\Route;

// Examenes, sus opciones, plantillas de normas, auxiliares y codigos de aula
// (Examenes). El permiso es el de la pantalla; que el examen o la plantilla
// sean de la cuenta lo comprueba cada accion.
Route::prefix('api')
    ->middleware(['auth', 'permiso:examenes'])
    ->group(function (): void {
        Route::get('/examenes', [ExamenController::class, 'index'])->name('examenes.index');
        Route::get('/examenes/tipos', [ExamenController::class, 'tipos'])->name('examenes.tipos');

        Route::get('/examenes/opciones/grupos', [OpcionesExamenController::class, 'grupos'])
            ->name('examenes.opciones.grupos');

        Route::get('/examenes/opciones/aulas', [OpcionesExamenController::class, 'aulas'])
            ->name('examenes.opciones.aulas');

        Route::get('/examenes/opciones/choques', [OpcionesExamenController::class, 'choques'])
            ->name('examenes.opciones.choques');

        Route::get('/examenes/opciones/ocupados', [OpcionesExamenController::class, 'ocupados'])
            ->name('examenes.opciones.ocupados');

        Route::get('/examenes/invitaciones', [InvitacionExamenController::class, 'index'])
            ->name('examenes.invitaciones.index');

        Route::post('/examenes/invitaciones/{invitacion}/aceptar', [InvitacionExamenController::class, 'aceptar'])
            ->whereNumber('invitacion')
            ->name('examenes.invitaciones.aceptar');

        Route::post('/examenes/invitaciones/{invitacion}/rechazar', [InvitacionExamenController::class, 'rechazar'])
            ->whereNumber('invitacion')
            ->name('examenes.invitaciones.rechazar');

        Route::post('/examenes', [ExamenController::class, 'store'])->name('examenes.store');

        Route::get('/examenes/{examen}', [ExamenController::class, 'show'])
            ->whereNumber('examen')
            ->name('examenes.show');

        Route::put('/examenes/{examen}', [ExamenController::class, 'update'])
            ->whereNumber('examen')
            ->name('examenes.update');

        Route::delete('/examenes/{examen}', [ExamenController::class, 'destroy'])
            ->whereNumber('examen')
            ->name('examenes.destroy');

        Route::post('/examenes/{examen}/salir', [InvitacionExamenController::class, 'salir'])
            ->whereNumber('examen')
            ->name('examenes.salir');

        Route::post('/examenes/{examen}/equipo', [EquipoExamenController::class, 'sumar'])
            ->whereNumber('examen')
            ->name('examenes.equipo.sumar');

        Route::delete('/examenes/{examen}/equipo/{usuario}', [EquipoExamenController::class, 'quitar'])
            ->whereNumber(['examen', 'usuario'])
            ->name('examenes.equipo.quitar');

        Route::post('/examenes/{examen}/extender', [CicloDeExamenController::class, 'extender'])
            ->whereNumber('examen')
            ->name('examenes.extender');

        Route::post('/examenes/{examen}/postergar', [CicloDeExamenController::class, 'postergar'])
            ->whereNumber('examen')
            ->name('examenes.postergar');

        Route::post('/examenes/{examen}/finalizar', [ExamenController::class, 'finalizar'])
            ->whereNumber('examen')
            ->name('examenes.finalizar');

        Route::post('/examenes/{examen}/suspender', [ExamenController::class, 'suspender'])
            ->whereNumber('examen')
            ->name('examenes.suspender');

        Route::post('/examenes/{examen}/reanudar', [ExamenController::class, 'reanudar'])
            ->whereNumber('examen')
            ->name('examenes.reanudar');

        Route::get('/examenes/{examen}/aulas/{aula}/codigo', [CodigoAulaController::class, 'show'])
            ->whereNumber(['examen', 'aula'])
            ->name('examenes.aulas.codigo.show');

        Route::post('/examenes/{examen}/aulas/{aula}/codigo', [CodigoAulaController::class, 'regenerar'])
            ->whereNumber(['examen', 'aula'])
            ->name('examenes.aulas.codigo.regenerar');

        Route::get('/normas/plantillas', [PlantillaNormaController::class, 'index'])
            ->name('normas.plantillas.index');

        Route::post('/normas/plantillas', [PlantillaNormaController::class, 'store'])
            ->name('normas.plantillas.store');

        Route::put('/normas/plantillas/{plantilla}', [PlantillaNormaController::class, 'update'])
            ->whereNumber('plantilla')
            ->name('normas.plantillas.update');

        Route::delete('/normas/plantillas/{plantilla}', [PlantillaNormaController::class, 'destroy'])
            ->whereNumber('plantilla')
            ->name('normas.plantillas.destroy');

        Route::get('/auxiliares', [AuxiliarController::class, 'index'])->name('auxiliares.index');
        Route::post('/auxiliares', [AuxiliarController::class, 'store'])->name('auxiliares.store');

        Route::delete('/auxiliares/{auxiliar}', [AuxiliarController::class, 'destroy'])
            ->whereNumber('auxiliar')
            ->name('auxiliares.destroy');
    });

// Las aulas que se confirman el dia del examen. Basta la sesion: quien atiende
// un aula (docente o auxiliar) las abre, y cada accion comprueba que el
// examen sea de su equipo.
Route::prefix('api')
    ->middleware('auth')
    ->group(function (): void {
        Route::get('/examenes/por-abrir', [AperturaDeAulaController::class, 'porAbrir'])
            ->name('examenes.por_abrir');

        Route::get('/examenes/{examen}/aulas-disponibles', [AperturaDeAulaController::class, 'disponibles'])
            ->whereNumber('examen')
            ->name('examenes.aulas.disponibles');

        Route::post('/examenes/{examen}/aulas', [AperturaDeAulaController::class, 'abrir'])
            ->whereNumber('examen')
            ->name('examenes.aulas.abrir');
    });
