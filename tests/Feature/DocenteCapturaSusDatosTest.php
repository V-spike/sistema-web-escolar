<?php

namespace Tests\Feature;

use App\Models\Docente;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * Corrección del profe: no tratar a los maestros como niños. El docente captura sus datos,
 * sus horas frente a grupo y su disponibilidad; la administración solo da de alta lo mínimo.
 */
class DocenteCapturaSusDatosTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private function cuentaDocente(): User
    {
        return User::where('email', 'docente@escolar.test')->first();
    }

    private function datos(array $cambios = []): array
    {
        return $cambios + [
            'curp' => 'aere800101hvzcbs09', 'rfc' => 'AERE800101AB1', 'telefono' => '2281234567',
            'licenciatura' => 'Derecho', 'horas_frente_grupo' => 30, 'descarga' => 'Coordinación académica',
        ];
    }

    public function test_el_docente_ve_y_guarda_sus_datos(): void
    {
        $this->actingAs($this->cuentaDocente())->get('/panel/mis-datos')->assertOk()->assertSee('frente a grupo');

        $this->actingAs($this->cuentaDocente())->put('/panel/mis-datos', $this->datos())
            ->assertRedirect('/panel/mis-datos')->assertSessionHasNoErrors();

        $docente = $this->cuentaDocente()->docente->fresh();
        $this->assertSame('AERE800101HVZCBS09', $docente->curp);
        $this->assertSame(30, $docente->horas_clase);
        $this->assertSame(10, $docente->horas_descarga);   // plaza de 40
    }

    public function test_si_tiene_descarga_debe_decir_en_que(): void
    {
        $this->actingAs($this->cuentaDocente())->put('/panel/mis-datos', $this->datos(['descarga' => '']))
            ->assertSessionHasErrors('descarga');
    }

    public function test_no_puede_dar_mas_horas_que_su_plaza(): void
    {
        $this->actingAs($this->cuentaDocente())->put('/panel/mis-datos', $this->datos(['horas_frente_grupo' => 41]))
            ->assertSessionHasErrors('horas_frente_grupo');
    }

    public function test_el_docente_captura_su_propia_disponibilidad(): void
    {
        $docente = $this->cuentaDocente()->docente;
        $docente->disponibilidades()->delete();

        $this->actingAs($this->cuentaDocente())->get('/panel/mi-disponibilidad')->assertOk()->assertSee('Mi disponibilidad');
        $this->actingAs($this->cuentaDocente())->post('/panel/mi-disponibilidad', [
            'dias' => [1, 3], 'hora_inicio' => '15:00', 'hora_fin' => '19:30',
        ])->assertRedirect('/panel/mi-disponibilidad');

        $this->assertSame(2, $docente->disponibilidades()->count());
    }

    public function test_un_docente_no_puede_quitar_la_disponibilidad_de_otro(): void
    {
        $otro = Docente::where('numero_personal', 'D-002')->first();
        $rango = $otro->disponibilidades()->first();

        $this->actingAs($this->cuentaDocente())->delete("/panel/mi-disponibilidad/{$rango->id}")->assertNotFound();
        $this->assertNotNull($rango->fresh());
    }

    public function test_el_admin_da_de_alta_con_lo_minimo_y_se_crea_la_cuenta(): void
    {
        Notification::fake();
        $admin = User::where('rol', 'administrador')->first();

        $this->actingAs($admin)->post('/panel/docentes', [
            'numero_personal' => 'D-500', 'nombre' => 'Laura', 'apellido_paterno' => 'Pérez',
            'horas_plaza' => 30, 'email_acceso' => 'laura@escolar.test',
        ])->assertRedirect('/panel/docentes')->assertSessionHasNoErrors();

        $docente = Docente::where('numero_personal', 'D-500')->first();
        $this->assertNotNull($docente->usuario);
        $this->assertSame('docente', $docente->usuario->rol);
        // Le llega el enlace para crear su contraseña
        Notification::assertSentTo($docente->usuario, ResetPassword::class);
    }

    public function test_la_administracion_no_entra_a_mis_datos(): void
    {
        $this->actingAs(User::where('rol', 'administrador')->first())->get('/panel/mis-datos')->assertForbidden();
    }
}
