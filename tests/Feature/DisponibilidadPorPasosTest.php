<?php

namespace Tests\Feature;

use App\Models\Clase;
use App\Models\Docente;
use App\Models\Grupo;
use App\Models\Materia;
use App\Models\Semestre;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * "Mi disponibilidad" en 3 pasos: 1) horas de plaza y frente a grupo,
 * 2) tocar en la semana las horas disponibles, 3) imprimir y entregar el formato.
 * Con la jornada de ejemplo hay 7 horas clase al día (índices 0 a 6).
 */
class DisponibilidadPorPasosTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private function cuenta(): User
    {
        return User::where('email', 'docente@escolar.test')->first();
    }

    private function docente(): Docente
    {
        return $this->cuenta()->docente->fresh();
    }

    private function sinCapturar(): Docente
    {
        $docente = $this->docente();
        $docente->disponibilidades()->delete();
        $docente->update(['horas_frente_grupo' => null, 'descarga' => null]);

        return $docente;
    }

    public function test_sin_horas_abre_en_el_paso_1_y_no_deja_saltarlo(): void
    {
        $this->sinCapturar();

        $this->actingAs($this->cuenta())->get('/panel/mi-disponibilidad')
            ->assertOk()->assertSee('Paso 1')->assertDontSee('Paso 2 ·');
        $this->actingAs($this->cuenta())->get('/panel/mi-disponibilidad?paso=2')
            ->assertOk()->assertSee('Paso 1');
    }

    public function test_paso_1_guarda_plaza_frente_a_grupo_y_descarga(): void
    {
        $this->sinCapturar();

        $this->actingAs($this->cuenta())->put('/panel/mi-disponibilidad/horas', [
            'horas_plaza' => 30, 'horas_frente_grupo' => 10, 'descarga' => 'Coordinación académica',
        ])->assertRedirect('/panel/mi-disponibilidad?paso=2')->assertSessionHasNoErrors();

        $docente = $this->docente();
        $this->assertSame(30, $docente->horas_plaza);
        $this->assertSame(10, $docente->horas_clase);
        $this->assertSame(20, $docente->horas_descarga);
    }

    public function test_paso_1_pide_en_que_ocupa_la_descarga(): void
    {
        $this->actingAs($this->cuenta())->put('/panel/mi-disponibilidad/horas', [
            'horas_plaza' => 30, 'horas_frente_grupo' => 10, 'descarga' => '',
        ])->assertSessionHasErrors('descarga');
    }

    public function test_paso_1_no_acepta_mas_horas_frente_a_grupo_que_la_plaza(): void
    {
        $this->actingAs($this->cuenta())->put('/panel/mi-disponibilidad/horas', [
            'horas_plaza' => 20, 'horas_frente_grupo' => 25,
        ])->assertSessionHasErrors('horas_frente_grupo');
    }

    public function test_paso_1_sin_descarga_no_pide_explicacion(): void
    {
        $this->actingAs($this->cuenta())->put('/panel/mi-disponibilidad/horas', [
            'horas_plaza' => 20, 'horas_frente_grupo' => 20,
        ])->assertSessionHasNoErrors();

        $this->assertNull($this->docente()->descarga);
    }

    public function test_paso_2_junta_las_horas_seguidas_en_rangos(): void
    {
        $docente = $this->sinCapturar();
        $docente->update(['horas_plaza' => 30, 'horas_frente_grupo' => 5, 'descarga' => 'Oficina']);

        // Lunes: 1.ª, 2.ª y 3.ª hora (15:00–17:30) y la 5.ª suelta (18:40–19:30); miércoles: 1.ª y 2.ª
        $this->actingAs($this->cuenta())->put('/panel/mi-disponibilidad/semana', [
            'espacios' => [1 => [0, 1, 2, 4], 3 => [0, 1]],
        ])->assertRedirect('/panel/mi-disponibilidad?paso=3')->assertSessionHasNoErrors();

        $rangos = $docente->disponibilidades()->orderBy('dia')->orderBy('hora_inicio')->get()
            ->map(fn ($r) => "{$r->dia} {$r->rango}")->all();
        $this->assertSame(['1 15:00–17:30', '1 18:40–19:30', '3 15:00–16:40'], $rangos);
    }

    public function test_paso_2_pide_al_menos_sus_horas_frente_a_grupo(): void
    {
        $docente = $this->sinCapturar();
        $docente->update(['horas_frente_grupo' => 10, 'descarga' => 'Oficina']);

        $this->actingAs($this->cuenta())->put('/panel/mi-disponibilidad/semana', [
            'espacios' => [1 => [0, 1, 2]],
        ])->assertSessionHasErrors('espacios');

        $this->assertSame(0, $docente->disponibilidades()->count());
    }

    public function test_paso_2_no_deja_quitar_horas_donde_ya_tiene_clase(): void
    {
        $docente = $this->docente();
        $docente->update(['horas_frente_grupo' => 1]);
        $periodo = Semestre::activo();
        $grupo = Grupo::where('semestre_id', $periodo->id)->first();
        Clase::create([
            'semestre_id' => $periodo->id, 'grupo_id' => $grupo->id, 'materia_id' => Materia::first()->id,
            'docente_id' => $docente->id, 'dia' => 2, 'hora_inicio' => '15:00', 'hora_fin' => '15:50',
        ]);

        // Solo marca el lunes: el martes 15:00 ya tiene clase
        $this->actingAs($this->cuenta())->put('/panel/mi-disponibilidad/semana', [
            'espacios' => [1 => [0, 1]],
        ])->assertSessionHasErrors('espacios');
    }

    public function test_paso_2_cambiar_algo_pide_cotejar_de_nuevo(): void
    {
        $docente = $this->docente();
        $docente->update(['horas_frente_grupo' => 2, 'disponibilidad_cotejada_at' => now()]);

        $this->actingAs($this->cuenta())->put('/panel/mi-disponibilidad/semana', ['espacios' => [5 => [5, 6]]]);

        $this->assertNull($this->docente()->disponibilidad_cotejada_at);
    }

    public function test_la_cuadricula_muestra_lo_ya_capturado(): void
    {
        $this->docente()->update(['horas_frente_grupo' => 10, 'descarga' => 'Oficina']);

        $this->actingAs($this->cuenta())->get('/panel/mi-disponibilidad?paso=2')
            ->assertOk()->assertSee('Paso 2')->assertSee('Marcar toda la semana')->assertSee('Receso');
    }

    public function test_paso_3_ofrece_imprimir_el_formato(): void
    {
        $this->docente()->update(['horas_frente_grupo' => 10, 'descarga' => 'Oficina']);

        $this->actingAs($this->cuenta())->get('/panel/mi-disponibilidad')
            ->assertOk()->assertSee('Paso 3')->assertSee('Imprimir formato para firmar');
    }

    public function test_la_administracion_usa_los_mismos_pasos(): void
    {
        $admin = User::where('rol', 'administrador')->first();
        $otro = Docente::where('numero_personal', 'D-002')->first();

        $this->actingAs($admin)->put("/panel/docentes/{$otro->id}/disponibilidad/horas", [
            'horas_plaza' => 20, 'horas_frente_grupo' => 4, 'descarga' => 'Oficina',
        ])->assertRedirect("/panel/docentes/{$otro->id}/disponibilidad?paso=2");

        $this->actingAs($admin)->put("/panel/docentes/{$otro->id}/disponibilidad/semana", [
            'espacios' => [2 => [0, 1, 2, 3]],
        ])->assertSessionHasNoErrors();

        $this->assertSame(1, $otro->disponibilidades()->count());
    }

    public function test_un_docente_no_entra_a_los_pasos_de_otro(): void
    {
        $otro = Docente::where('numero_personal', 'D-002')->first();

        $this->actingAs($this->cuenta())->put("/panel/docentes/{$otro->id}/disponibilidad/horas", [
            'horas_plaza' => 20, 'horas_frente_grupo' => 4,
        ])->assertForbidden();
    }
}
