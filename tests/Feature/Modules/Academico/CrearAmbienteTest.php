<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Academico;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\DatosAcademicos;
use Tests\Support\UsuarioConPermisos;
use Tests\TestCase;

/**
 * La administración suma ambientes que no vienen de la oferta: cancha,
 * coliseo, auditorio. Se eligen luego como cualquier aula.
 */
final class CrearAmbienteTest extends TestCase
{
    use DatosAcademicos;
    use RefreshDatabase;
    use UsuarioConPermisos;

    public function test_la_administracion_crea_un_coliseo_sin_ubicar(): void
    {
        $cuenta = $this->usuarioConPermisos(['aulas_docentes']);

        $this->actingAs($cuenta)
            ->postJson('/api/aulas', ['nombre' => '  Coliseo   Central ', 'tipo' => 'COLISEO'])
            ->assertCreated()
            ->assertJsonPath('data.nombre', 'Coliseo Central')
            ->assertJsonPath('data.tipo', 'COLISEO')
            ->assertJsonPath('data.edificio_id', null);

        $this->assertDatabaseHas('aulas', ['nombre' => 'Coliseo Central', 'tipo' => 'COLISEO', 'edificio_id' => null]);
        $this->assertDatabaseHas('bitacora_operaciones', [
            'usuario_id' => $cuenta->id,
            'operacion' => 'aula.crear',
            'tabla_afectada' => 'aulas',
        ]);
    }

    public function test_dentro_de_un_edificio_toma_su_facultad(): void
    {
        $fcyt = $this->facultad();
        $edificio = $this->edificio($fcyt, 'Edificio Académico');

        $this->actingAs($this->usuarioConPermisos(['aulas_docentes']))
            ->postJson('/api/aulas', [
                'nombre' => 'Auditorio A',
                'tipo' => 'AUDITORIO',
                'edificio_id' => $edificio->id,
                'piso' => '1° Piso',
            ])
            ->assertCreated()
            ->assertJsonPath('data.edificio', 'Edificio Académico')
            ->assertJsonPath('data.facultad', 'FCyT')
            ->assertJsonPath('data.piso', '1° Piso');
    }

    public function test_el_catalogo_de_aulas_lleva_el_tipo(): void
    {
        $cuenta = $this->usuarioConPermisos(['aulas_docentes']);
        $this->aula('680J');
        $this->actingAs($cuenta)->postJson('/api/aulas', ['nombre' => 'Cancha 1', 'tipo' => 'CANCHA'])->assertCreated();

        $filas = $this->actingAs($cuenta)->getJson('/api/aulas')->assertOk()->json('data');
        self::assertIsArray($filas);
        $tipos = array_column($filas, 'tipo', 'nombre');

        $this->assertSame(['680J' => 'AULA', 'Cancha 1' => 'CANCHA'], $tipos);
    }

    public function test_no_admite_un_nombre_repetido_sin_distinguir_mayusculas_ni_tildes(): void
    {
        $cuenta = $this->usuarioConPermisos(['aulas_docentes']);
        $this->actingAs($cuenta)->postJson('/api/aulas', ['nombre' => 'Gimnasio Cubierto', 'tipo' => 'OTRO'])->assertCreated();

        $this->actingAs($cuenta)
            ->postJson('/api/aulas', ['nombre' => 'gimnasio CUBIERTO', 'tipo' => 'OTRO'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['nombre' => 'Ya existe un ambiente con ese nombre.']);

        $this->assertDatabaseCount('aulas', 1);
    }

    public function test_valida_nombre_y_tipo(): void
    {
        $cuenta = $this->usuarioConPermisos(['aulas_docentes']);

        $this->actingAs($cuenta)
            ->postJson('/api/aulas', ['nombre' => '', 'tipo' => 'PISCINA'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['nombre', 'tipo']);

        $this->actingAs($cuenta)
            ->postJson('/api/aulas', ['nombre' => str_repeat('x', 31), 'tipo' => 'CANCHA'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['nombre']);

        $this->actingAs($cuenta)
            ->postJson('/api/aulas', ['nombre' => 'Patio', 'tipo' => 'OTRO', 'edificio_id' => 999999])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['edificio_id']);
    }

    public function test_solo_con_el_permiso_de_aulas_y_con_sesion(): void
    {
        $this->postJson('/api/aulas', ['nombre' => 'Patio', 'tipo' => 'OTRO'])->assertUnauthorized();

        $this->actingAs($this->usuarioConPermisos(['examenes']))
            ->postJson('/api/aulas', ['nombre' => 'Patio', 'tipo' => 'OTRO'])
            ->assertForbidden();

        $this->assertDatabaseCount('aulas', 0);
    }
}
