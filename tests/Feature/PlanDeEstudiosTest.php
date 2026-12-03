<?php

namespace Tests\Feature;

use App\Models\Grupo;
use App\Models\Materia;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Corrección del profe: las materias se cargan solas a cada grupo según su semestre,
 * y 5.º y 6.º reciben además el bloque de su área de especialidad.
 */
class PlanDeEstudiosTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private function admin(): User
    {
        return User::where('rol', 'administrador')->first();
    }

    public function test_todos_los_grupos_de_primero_llevan_las_mismas_materias(): void
    {
        $planes = Grupo::where('grado', 1)->get()->map(fn ($g) => $g->materiasDelPlan()->pluck('clave')->sort()->values()->all());

        $this->assertCount(7, $planes);
        $this->assertCount(1, $planes->unique());
        $this->assertSame(35, (int) Materia::delPlan(Grupo::where('grado', 1)->first())->sum('horas_semana'));
    }

    public function test_quinto_recibe_las_comunes_mas_solo_las_de_su_area(): void
    {
        $exactas = Grupo::where('grado', 5)->where('area', 'exactas')->first();
        $biologia = Grupo::where('grado', 5)->where('area', 'biologia')->first();

        $deExactas = $exactas->materiasDelPlan()->pluck('clave');
        $deBiologia = $biologia->materiasDelPlan()->pluck('clave');

        $this->assertTrue($deExactas->contains('TSM1'));
        $this->assertFalse($deExactas->contains('TSB1'));
        $this->assertTrue($deBiologia->contains('TSB1'));
        $this->assertFalse($deBiologia->contains('TSM1'));
        // Las comunes las llevan los dos
        $this->assertTrue($deExactas->contains('ING5') && $deBiologia->contains('ING5'));
        // Mismo total de horas para todos los grupos de 5.º
        $this->assertSame(35, (int) Materia::delPlan($exactas)->sum('horas_semana'));
    }

    public function test_una_materia_de_primero_no_puede_tener_area(): void
    {
        $this->actingAs($this->admin())->post('/panel/materias', [
            'clave' => 'X1', 'clave_corta' => 'X1', 'nombre' => 'Prueba', 'semestre' => 1,
            'horas_semana' => 2, 'tipo' => 'normal', 'area' => 'exactas',
        ])->assertSessionHasErrors('area');
    }

    public function test_un_grupo_de_quinto_necesita_area(): void
    {
        $periodo = Grupo::first()->semestre;

        $this->actingAs($this->admin())->post('/panel/grupos', [
            'semestre_id' => $periodo->id, 'grado' => 5, 'letra' => 'Z', 'capacidad' => 40,
        ])->assertSessionHasErrors('area');

        $this->actingAs($this->admin())->post('/panel/grupos', [
            'semestre_id' => $periodo->id, 'grado' => 5, 'letra' => 'Z', 'capacidad' => 40, 'area' => 'sociales',
        ])->assertSessionHasNoErrors();
    }

    public function test_el_plan_de_estudios_se_filtra_por_semestre(): void
    {
        $this->actingAs($this->admin())->get('/panel/materias?semestre=5')
            ->assertOk()->assertSee('Temas Selectos de Biología I')->assertSee('Solo Biología')
            ->assertDontSee('Pensamiento Matemático I');
    }
}
