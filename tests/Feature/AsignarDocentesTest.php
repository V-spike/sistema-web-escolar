<?php

namespace Tests\Feature;

use App\Horarios\AsignadorDocentes;
use App\Horarios\RevisorEmpalmes;
use App\Models\Clase;
use App\Models\Docente;
use App\Models\Grupo;
use App\Models\Materia;
use App\Models\Semestre;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Corrección del profe: los docentes se asignan al final, cuando el horario ya está armado,
 * y la administración los reparte según su disponibilidad y sus horas frente a grupo.
 */
class AsignarDocentesTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs($this->admin())->post('/panel/horarios/generar', ['grados' => [1]]);
    }

    private function admin(): User
    {
        return User::where('rol', 'administrador')->first();
    }

    private function carga(string $clave = 'ING1', string $letra = 'A'): array
    {
        $grupo = Grupo::where('grado', 1)->where('letra', $letra)->first();
        $materia = Materia::where('clave', $clave)->first();

        return [$grupo, $materia, Clase::where('grupo_id', $grupo->id)->where('materia_id', $materia->id)->get()];
    }

    public function test_la_pantalla_abre_y_lista_las_materias_sin_docente(): void
    {
        $this->actingAs($this->admin())->get('/panel/horarios/docentes?grado=1')
            ->assertOk()->assertSee('Asignar docentes')->assertSee('Inglés I')->assertSee('Pueden darla');
    }

    public function test_asignar_pone_al_docente_en_todas_las_horas_de_la_materia(): void
    {
        [$grupo, $materia, $clases] = $this->carga();
        $docente = $materia->docentes()->first();
        $docente->disponibilidades()->delete();   // sin disponibilidad capturada: no se comprueba

        $this->actingAs($this->admin())->put('/panel/horarios/docentes', [
            'grupo_id' => $grupo->id, 'materia_id' => $materia->id, 'docente_id' => $docente->id,
        ])->assertSessionHasNoErrors();

        $this->assertSame($clases->count(), Clase::where('grupo_id', $grupo->id)->where('materia_id', $materia->id)
            ->where('docente_id', $docente->id)->count());
    }

    public function test_no_deja_asignar_a_quien_ya_tiene_clase_a_esa_hora(): void
    {
        [$grupoA, $materia, $clasesA] = $this->carga('ING1', 'A');
        $docente = $materia->docentes()->first();
        $docente->update(['horas_frente_grupo' => 40, 'horas_plaza' => 40]);

        // Se le pone una clase de otro grupo exactamente a la misma hora que una de 1.º A
        $una = $clasesA->first();
        $otra = Clase::where('grupo_id', '!=', $grupoA->id)->where('dia', $una->dia)->where('hora_inicio', $una->hora_inicio)
            ->where('materia_id', '!=', $materia->id)->first();
        $docente->materias()->syncWithoutDetaching([$otra->materia_id]);
        $otra->update(['docente_id' => $docente->id]);

        $this->actingAs($this->admin())->put('/panel/horarios/docentes', [
            'grupo_id' => $grupoA->id, 'materia_id' => $materia->id, 'docente_id' => $docente->id,
        ])->assertSessionHasErrors('docente_id');

        // No se guardó ninguna hora a medias
        $this->assertSame(0, Clase::where('grupo_id', $grupoA->id)->where('docente_id', $docente->id)->count());

        $opcion = app(AsignadorDocentes::class)->candidatos(Semestre::activo(), $grupoA, $materia, $clasesA)
            ->first(fn ($c) => $c['docente']->id === $docente->id);
        $this->assertFalse($opcion['puede']);
        $this->assertStringContainsString('Ocupado', $opcion['causa']);
    }

    public function test_respeta_las_horas_frente_a_grupo_y_no_toda_la_plaza(): void
    {
        [$grupo, $materia, $clases] = $this->carga('PM1');   // 4 h
        $docente = $materia->docentes()->first();
        // Plaza de 30 h, pero solo 2 frente a grupo: el resto es descarga
        $docente->update(['horas_plaza' => 30, 'horas_frente_grupo' => 2]);

        $this->actingAs($this->admin())->put('/panel/horarios/docentes', [
            'grupo_id' => $grupo->id, 'materia_id' => $materia->id, 'docente_id' => $docente->id,
        ])->assertSessionHasErrors('docente_id');

        $opcion = app(AsignadorDocentes::class)->candidatos(Semestre::activo(), $grupo, $materia, $clases)
            ->first(fn ($c) => $c['docente']->id === $docente->id);
        $this->assertFalse($opcion['puede']);
        $this->assertStringContainsString('frente a grupo', $opcion['causa']);
    }

    public function test_sugerir_llena_sin_empalmes(): void
    {
        $this->actingAs($this->admin())->post('/panel/horarios/docentes/sugerir', ['grado' => 1])->assertSessionHas('estado');

        $this->assertGreaterThan(0, Clase::whereNotNull('docente_id')->count());
        $this->assertSame([], (new RevisorEmpalmes())->revisarSemestre(Semestre::activo()));

        // Ningún docente pasa de sus horas frente a grupo
        foreach (Docente::has('clases')->get() as $docente) {
            $this->assertLessThanOrEqual($docente->horas_clase, $docente->clases()->count());
        }
    }

    public function test_quitar_docente(): void
    {
        [$grupo, $materia] = $this->carga();
        $this->actingAs($this->admin())->post('/panel/horarios/docentes/sugerir', ['grado' => 1]);

        $this->actingAs($this->admin())->put('/panel/horarios/docentes', [
            'grupo_id' => $grupo->id, 'materia_id' => $materia->id, 'docente_id' => '',
        ])->assertSessionHasNoErrors();

        $this->assertSame(0, Clase::where('grupo_id', $grupo->id)->where('materia_id', $materia->id)->whereNotNull('docente_id')->count());
    }

    public function test_un_docente_no_entra(): void
    {
        $this->actingAs(User::where('rol', 'docente')->first())->get('/panel/horarios/docentes')->assertForbidden();
    }
}
