<?php

namespace Tests\Feature;

use App\Models\DatosAlumno;
use App\Models\Grupo;
use App\Models\User;
use Database\Seeders\AlumnosCapturaronSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Pedido de Yuu (8/12): el alumno captura sus datos como el docente, declara que son verídicos,
 * imprime su formato con firma y la administración lo coteja. En 5.º y 6.º elige su área.
 */
class AlumnoCapturaSusDatosTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private function alumno(): User
    {
        return User::where('email', 'alumno@escolar.test')->first();
    }

    private function admin(): User
    {
        return User::where('rol', 'administrador')->first();
    }

    private function datos(array $cambios = []): array
    {
        return $cambios + [
            'nombre' => 'Alumno de prueba', 'curp' => 'prue100101hvzrbla0', 'fecha_nacimiento' => '2010-01-01',
            'telefono' => '2281234567', 'domicilio' => 'Calle Zaragoza 10, Xalapa', 'tutor_nombre' => 'María Prueba',
            'tutor_telefono' => '2287654321', 'acepto' => '1',
        ];
    }

    /** Un alumno de 5.º en un grupo con área */
    private function alumnoDeQuinto(string $areaDelGrupo = 'exactas'): User
    {
        $grupo = Grupo::where('grado', 5)->firstOrFail();
        $grupo->update(['area' => $areaDelGrupo]);

        return User::create([
            'name' => 'Pérez López Ana', 'email' => 'ana@escolar.test', 'matricula' => '5X99', 'curp' => 'PELA060101MVZRPNA1',
            'password' => 'Escolar2026', 'rol' => 'alumno', 'activo' => true, 'grupo_id' => $grupo->id,
        ]);
    }

    public function test_el_alumno_ve_y_guarda_sus_datos(): void
    {
        $this->actingAs($this->alumno())->get('/panel/mis-datos-alumno')->assertOk()->assertSee('Captura tus datos');

        $this->actingAs($this->alumno())->put('/panel/mis-datos-alumno', $this->datos())
            ->assertRedirect('/panel/mis-datos-alumno')->assertSessionHasNoErrors();

        $datos = $this->alumno()->datosAlumno;
        $this->assertSame('PRUE100101HVZRBLA0', $datos->curp);
        $this->assertNotNull($datos->acepto_veracidad_at);
        $this->assertNull($datos->area);   // 1.º no elige área
    }

    public function test_sin_declarar_que_son_veridicos_no_se_guardan(): void
    {
        $this->actingAs($this->alumno())->put('/panel/mis-datos-alumno', $this->datos(['acepto' => null]))
            ->assertSessionHasErrors('acepto');

        $this->assertNull($this->alumno()->datosAlumno);
    }

    public function test_primero_no_puede_elegir_area(): void
    {
        $this->actingAs($this->alumno())->put('/panel/mis-datos-alumno', $this->datos(['area' => 'exactas']))
            ->assertSessionHasErrors('area');
    }

    public function test_quinto_debe_elegir_su_area(): void
    {
        $ana = $this->alumnoDeQuinto();
        $datos = $this->datos(['nombre' => 'Pérez López Ana', 'curp' => 'PELA060101MVZRPNA1', 'fecha_nacimiento' => '2006-01-01']);

        $this->actingAs($ana)->get('/panel/mis-datos-alumno')->assertOk()->assertSee('Área de especialidad');
        $this->actingAs($ana)->put('/panel/mis-datos-alumno', $datos)->assertSessionHasErrors('area');
        $this->actingAs($ana)->put('/panel/mis-datos-alumno', $datos + ['area' => 'quimica'])->assertSessionHasErrors('area');

        $this->actingAs($ana)->put('/panel/mis-datos-alumno', $datos + ['area' => 'exactas'])->assertSessionHasNoErrors();
        $this->assertSame('exactas', $ana->fresh()->datosAlumno->area);
        $this->assertSame([], $ana->fresh()->datosAlumno->diferencias());
    }

    public function test_el_formato_trae_la_declaracion_y_las_firmas(): void
    {
        $this->actingAs($this->alumno())->put('/panel/mis-datos-alumno', $this->datos());

        $this->actingAs($this->alumno())->get('/panel/mis-datos-alumno/formato')->assertOk()
            ->assertSee('Formato de datos del alumno')
            ->assertSee('son verídicos')
            ->assertSee('Nombre y firma del alumno')
            ->assertSee('Nombre y firma del padre, madre o tutor')
            ->assertSee('Recibió y cotejó');
    }

    public function test_la_administracion_ve_las_diferencias_de_nombre_y_area(): void
    {
        $ana = $this->alumnoDeQuinto('exactas');
        $this->actingAs($ana)->put('/panel/mis-datos-alumno', $this->datos([
            'nombre' => 'Perez Ana', 'curp' => 'PELA060101MVZRPNA1', 'fecha_nacimiento' => '2006-01-01', 'area' => 'biologia',
        ]))->assertSessionHasNoErrors();

        $this->assertSame(['Nombre', 'Área'], $ana->fresh()->datosAlumno->diferencias());
        $this->actingAs($this->admin())->get("/panel/alumnos/{$ana->id}/datos")->assertOk()
            ->assertSee('Hay diferencias en: Nombre, Área')
            ->assertSee('Biología');
        $this->actingAs($this->admin())->get('/panel/alumnos?grupo=' . $ana->grupo_id)->assertOk()->assertSee('Con diferencias');
    }

    public function test_acentos_y_espacios_no_cuentan_como_diferencia(): void
    {
        $ana = $this->alumnoDeQuinto('exactas');
        $this->actingAs($ana)->put('/panel/mis-datos-alumno', $this->datos([
            'nombre' => '  perez  lopez ana ', 'curp' => 'pela060101mvzrpna1', 'fecha_nacimiento' => '2006-01-01', 'area' => 'exactas',
        ]));

        $this->assertSame([], $ana->fresh()->datosAlumno->diferencias());
    }

    public function test_la_administracion_coteja_y_un_cambio_lo_quita(): void
    {
        $alumno = $this->alumno();
        $this->actingAs($alumno)->put('/panel/mis-datos-alumno', $this->datos());

        $this->actingAs($this->admin())->patch("/panel/alumnos/{$alumno->id}/cotejar")
            ->assertRedirect("/panel/alumnos/{$alumno->id}/datos");
        $this->assertNotNull($alumno->fresh()->datosAlumno->cotejado_at);
        $this->actingAs($this->admin())->get("/panel/alumnos/{$alumno->id}/formato")->assertOk()->assertSee('Cotejado en el sistema');

        // Guardar lo mismo no lo descoteja; cambiar algo sí
        $this->actingAs($alumno)->put('/panel/mis-datos-alumno', $this->datos());
        $this->assertNotNull($alumno->fresh()->datosAlumno->cotejado_at);
        $this->actingAs($alumno)->put('/panel/mis-datos-alumno', $this->datos(['telefono' => '2280000000']));
        $this->assertNull($alumno->fresh()->datosAlumno->cotejado_at);
    }

    public function test_solo_el_alumno_captura_y_solo_la_administracion_coteja(): void
    {
        $docente = User::where('email', 'docente@escolar.test')->first();
        $alumno = $this->alumno();

        $this->actingAs($docente)->get('/panel/mis-datos-alumno')->assertForbidden();
        $this->actingAs($alumno)->get("/panel/alumnos/{$alumno->id}/datos")->assertForbidden();
        $this->actingAs($alumno)->patch("/panel/alumnos/{$alumno->id}/cotejar")->assertForbidden();
    }

    public function test_no_se_coteja_sin_datos_capturados(): void
    {
        $this->actingAs($this->admin())->patch("/panel/alumnos/{$this->alumno()->id}/cotejar")->assertStatus(422);
    }

    public function test_el_seeder_de_demo_deja_alumnos_en_cada_estado(): void
    {
        $this->seed(AlumnosCapturaronSeeder::class);

        $estados = User::with('grupo', 'datosAlumno')->where('rol', 'alumno')->get()
            ->map(fn ($a) => DatosAlumno::estadoDe($a))->unique()->values()->all();

        foreach (['Sin capturar', 'Con diferencias', 'Por cotejar', 'Cotejado'] as $estado) {
            $this->assertContains($estado, $estados);
        }
        $this->assertNull($this->alumno()->datosAlumno);   // la cuenta de la demo queda sin capturar
    }
}
