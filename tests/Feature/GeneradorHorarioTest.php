<?php

namespace Tests\Feature;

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
 * Corrección del profe: el sistema arma solo el horario de todos los grupos (materias, horas y aulas)
 * sin empalmes, y los docentes se asignan al final.
 */
class GeneradorHorarioTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private function admin(): User
    {
        return User::where('rol', 'administrador')->first();
    }

    private function generar(array $grados, bool $rehacer = false)
    {
        return $this->actingAs($this->admin())
            ->post('/panel/horarios/generar', ['grados' => $grados, 'rehacer' => $rehacer ? '1' : null]);
    }

    public function test_arma_todas_las_horas_de_todos_los_grupos_sin_empalmes(): void
    {
        $this->generar([1, 3, 5])->assertRedirect()->assertSessionHas('estado');

        foreach (Grupo::where('activo', true)->get() as $grupo) {
            $requeridas = (int) Materia::delPlan($grupo)->sum('horas_semana');
            $this->assertSame($requeridas, Clase::where('grupo_id', $grupo->id)->count(), "Horas de {$grupo->nombre}");

            // Cada materia con exactamente sus horas
            foreach ($grupo->materiasDelPlan() as $materia) {
                $this->assertSame($materia->horas_semana,
                    Clase::where('grupo_id', $grupo->id)->where('materia_id', $materia->id)->count());
            }
        }

        // Ni un solo empalme (grupo, aula, receso, jornada…) revisado con el mismo revisor de la pantalla
        $this->assertSame([], (new RevisorEmpalmes())->revisarSemestre(Semestre::activo()));
        // Todas sin docente: se asignan al final
        $this->assertSame(0, Clase::whereNotNull('docente_id')->count());
    }

    public function test_ningun_aula_tiene_dos_grupos_a_la_vez(): void
    {
        $this->generar([1, 3, 5]);

        $choques = Clase::whereNotNull('aula_id')->get()
            ->groupBy(fn ($c) => "{$c->dia}-{$c->hora_inicio}-{$c->aula_id}")
            ->filter(fn ($g) => $g->count() > 1);

        $this->assertCount(0, $choques);
        $this->assertSame(0, Clase::whereNull('aula_id')->count());
    }

    public function test_reparte_la_misma_materia_en_horas_distintas_entre_grupos(): void
    {
        $this->generar([1]);

        // Para que un mismo docente pueda dar a varios grupos, una materia casi nunca cae a la misma hora en dos grupos
        $maximo = Clase::get()->groupBy(fn ($c) => "{$c->dia}-{$c->hora_inicio}-{$c->materia_id}")->map->count()->max();
        $this->assertLessThanOrEqual(2, $maximo);
    }

    public function test_no_pone_mas_de_dos_horas_de_una_materia_el_mismo_dia(): void
    {
        $this->generar([1]);

        $maximo = Clase::get()->groupBy(fn ($c) => "{$c->grupo_id}-{$c->dia}-{$c->materia_id}")->map->count()->max();
        $this->assertLessThanOrEqual(2, $maximo);
    }

    public function test_sin_rehacer_no_toca_los_grupos_que_ya_tienen_horario(): void
    {
        $this->generar([1]);
        $antes = Clase::orderBy('id')->pluck('id')->all();

        $this->generar([1])->assertSessionHas('generacion', fn ($g) => count($g['saltados']) === 7);
        $this->assertSame($antes, Clase::orderBy('id')->pluck('id')->all());

        $this->generar([1], true);
        $this->assertNotSame($antes, Clase::orderBy('id')->pluck('id')->all());
        $this->assertSame(35 * 7, Clase::count());
    }

    public function test_a_mano_no_se_puede_mover_una_clase_a_un_aula_ocupada(): void
    {
        $this->generar([1]);
        [$una, $otra] = Clase::where('dia', 1)->where('hora_inicio', '15:00')->take(2)->get();

        $this->actingAs($this->admin())->put("/panel/horarios/{$una->id}", [
            'materia_id' => $una->materia_id, 'dia' => 1, 'hora_inicio' => '15:00', 'hora_fin' => '15:50',
            'aula_id' => $otra->aula_id,
        ])->assertSessionHas('empalmes');

        $this->assertNotSame($otra->aula_id, $una->fresh()->aula_id);
    }

    public function test_a_mano_se_agrega_una_clase_sin_docente_y_con_aula_automatica(): void
    {
        $grupo = Grupo::where('grado', 1)->where('letra', 'G')->first();
        $materia = $grupo->materiasDelPlan()->first();

        $this->actingAs($this->admin())->post('/panel/horarios', [
            'grupo_id' => $grupo->id, 'materia_id' => $materia->id, 'dia' => 2,
            'hora_inicio' => '15:00', 'hora_fin' => '15:50',
        ])->assertSessionHasNoErrors()->assertSessionMissing('empalmes');

        $clase = Clase::where('grupo_id', $grupo->id)->first();
        $this->assertNull($clase->docente_id);
        $this->assertSame($grupo->aula_id, $clase->aula_id);
    }

    public function test_un_docente_no_puede_generar(): void
    {
        $this->actingAs(User::where('rol', 'docente')->first())
            ->post('/panel/horarios/generar', ['grados' => [1]])->assertForbidden();
    }

    public function test_pone_la_materia_cuando_su_docente_esta_disponible(): void
    {
        // Inglés de 1.º con un solo docente, que solo puede martes y jueves temprano
        $ingles = Materia::where('clave', 'ING1')->first();
        $unico = $ingles->docentes()->first();
        $ingles->docentes()->sync([$unico->id]);
        $unico->disponibilidades()->delete();
        $unico->disponibilidades()->createMany([
            ['dia' => 2, 'hora_inicio' => '15:00', 'hora_fin' => '17:30'],
            ['dia' => 4, 'hora_inicio' => '15:00', 'hora_fin' => '17:30'],
        ]);

        $grupo = Grupo::where('grado', 1)->orderBy('letra')->first();
        $this->generar([1]);

        $clases = Clase::where('grupo_id', $grupo->id)->where('materia_id', $ingles->id)->get();
        $this->assertSame($ingles->horas_semana, $clases->count());
        foreach ($clases as $clase) {
            $this->assertContains($clase->dia, [2, 4], 'Inglés quedó en un día en que su docente no puede');
            $this->assertLessThanOrEqual(17 * 60 + 30, $clase->fin);
        }
    }
}
