<?php

namespace Tests\Feature;

use App\Calificaciones\Boleta;
use App\Models\Calificacion;
use App\Models\ExamenR;
use App\Models\Grupo;
use App\Models\Materia;
use App\Models\Semestre;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Corrección del profe: si un alumno reprueba una materia pasa a R (asesorías y otro examen).
 * Puede llevar hasta 3 materias en R; el sistema lo valida.
 */
class MateriasRTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private User $alumno;
    private Grupo $grupo;

    protected function setUp(): void
    {
        parent::setUp();
        $this->alumno = User::where('rol', 'alumno')->whereNotNull('grupo_id')->first();
        $this->grupo = $this->alumno->grupo;
    }

    private function admin(): User
    {
        return User::where('rol', 'administrador')->first();
    }

    /** Le pone los 3 parciales a esas materias: con 5 reprueba, con 9 aprueba */
    private function calificar(array $reprobar, array $aprobar = []): void
    {
        $periodo = Semestre::activo();
        foreach ([...$reprobar, ...$aprobar] as $clave) {
            $materia = Materia::where('clave', $clave)->first();
            foreach ([1, 2, 3] as $p) {
                Calificacion::updateOrCreate(
                    ['semestre_id' => $periodo->id, 'alumno_id' => $this->alumno->id, 'materia_id' => $materia->id, 'parcial' => $p],
                    ['valor' => in_array($clave, $reprobar, true) ? '5' : '9']
                );
            }
        }
    }

    public function test_el_sistema_marca_solo_las_reprobadas_como_r(): void
    {
        $this->calificar(['PM1', 'ING1'], ['LYC1']);

        $boleta = new Boleta($this->alumno, Semestre::activo());
        $this->assertSame(['ING1', 'PM1'], collect($boleta->reprobadas)->pluck('clave')->sort()->values()->all());
        $this->assertFalse($boleta->excedeR);

        $this->actingAs($this->admin())->get("/panel/materias-r/{$this->grupo->id}")
            ->assertOk()->assertSee($this->alumno->name)->assertSee('En R');
    }

    public function test_captura_el_examen_de_r(): void
    {
        $this->calificar(['PM1']);
        $pm1 = Materia::where('clave', 'PM1')->first();

        $this->actingAs($this->admin())->put("/panel/materias-r/{$this->grupo->id}", [
            'r' => [$this->alumno->id => [$pm1->id => '7.5']],
        ])->assertSessionHasNoErrors();

        $examen = ExamenR::where('alumno_id', $this->alumno->id)->first();
        $this->assertSame('7.5', $examen->calificacion);
        $this->assertTrue($examen->aprobo);

        // El alumno lo ve en sus calificaciones
        $this->actingAs($this->alumno)->get('/panel/mis-calificaciones')->assertSee('materia en R')->assertSee('R: 7.5');
    }

    public function test_con_mas_de_tres_reprobadas_no_puede_presentar_r(): void
    {
        $this->calificar(['PM1', 'ING1', 'LYC1', 'CS1']);
        $pm1 = Materia::where('clave', 'PM1')->first();

        $boleta = new Boleta($this->alumno, Semestre::activo());
        $this->assertTrue($boleta->excedeR);

        $this->actingAs($this->admin())->put("/panel/materias-r/{$this->grupo->id}", [
            'r' => [$this->alumno->id => [$pm1->id => '8']],
        ])->assertSessionHasErrors('r');
        $this->assertSame(0, ExamenR::count());

        $this->actingAs($this->alumno)->get('/panel/mis-calificaciones')->assertSee('Reprobaste 4 materias');
    }

    public function test_no_acepta_r_de_una_materia_aprobada(): void
    {
        $this->calificar(['PM1'], ['ING1']);
        $ing1 = Materia::where('clave', 'ING1')->first();

        $this->actingAs($this->admin())->put("/panel/materias-r/{$this->grupo->id}", [
            'r' => [$this->alumno->id => [$ing1->id => '8']],
        ])->assertSessionHasErrors('r');
    }

    public function test_un_docente_no_entra(): void
    {
        $this->actingAs(User::where('rol', 'docente')->first())->get("/panel/materias-r/{$this->grupo->id}")->assertForbidden();
    }
}
