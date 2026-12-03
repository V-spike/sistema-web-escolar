<?php

namespace Tests\Feature;

use App\Models\Docente;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Corrección del profe: formato de disponibilidad para imprimir, con apartado de firma,
 * que se entrega a la administración para cotejarlo.
 */
class FormatoDisponibilidadTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private function cuentaDocente(): User
    {
        return User::where('email', 'docente@escolar.test')->first();
    }

    private function admin(): User
    {
        return User::where('rol', 'administrador')->first();
    }

    public function test_el_docente_imprime_su_formato_con_firma(): void
    {
        $docente = $this->cuentaDocente()->docente;

        $this->actingAs($this->cuentaDocente())->get('/panel/mi-disponibilidad/formato')
            ->assertOk()
            ->assertSee('Formato de disponibilidad docente')
            ->assertSee(mb_strtoupper($docente->nombre_completo))
            ->assertSee('Nombre y firma del docente')
            ->assertSee('Recibió y cotejó');
    }

    public function test_la_administracion_coteja_y_un_cambio_del_docente_lo_regresa_a_por_cotejar(): void
    {
        $docente = $this->cuentaDocente()->docente;
        $this->assertSame('por_cotejar', $docente->estado_disponibilidad);

        $this->actingAs($this->admin())->get("/panel/docentes/{$docente->id}/disponibilidad/formato")->assertOk();
        $this->actingAs($this->admin())->patch("/panel/docentes/{$docente->id}/disponibilidad/cotejar")
            ->assertRedirect("/panel/docentes/{$docente->id}/disponibilidad");
        $this->assertSame('cotejada', $docente->fresh()->estado_disponibilidad);

        // El docente agrega otro horario: lo firmado ya no coincide, se vuelve a cotejar
        $docente->disponibilidades()->where('dia', 5)->delete();
        $this->actingAs($this->cuentaDocente())->post('/panel/mi-disponibilidad', [
            'dias' => [5], 'hora_inicio' => '15:00', 'hora_fin' => '17:30',
        ]);
        $this->assertSame('por_cotejar', $docente->fresh()->estado_disponibilidad);
    }

    public function test_la_lista_de_docentes_muestra_el_estado(): void
    {
        $this->actingAs($this->admin())->get('/panel/docentes')->assertOk()->assertSee('Por cotejar');
    }

    public function test_un_docente_no_puede_cotejar(): void
    {
        $docente = Docente::first();
        $this->actingAs($this->cuentaDocente())->patch("/panel/docentes/{$docente->id}/disponibilidad/cotejar")->assertForbidden();
    }
}
