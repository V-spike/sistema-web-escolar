<?php

namespace Database\Seeders;

use App\Horarios\AsignadorDocentes;
use App\Horarios\GeneradorHorario;
use App\Models\Clase;
use App\Models\Grupo;
use App\Models\Semestre;
use Illuminate\Database\Seeder;

/**
 * Horario de ejemplo de 3.º y 5.º, hecho igual que en la pantalla:
 * 1) "Generar horario" (materias, horas y aulas sin empalmes) y 2) "Sugerir docentes".
 * 1.º se deja vacío a propósito para generarlo en vivo en la demo.
 *
 * Se puede correr solo, sin borrar lo demás:  php artisan db:seed --class=HorarioTerceroQuintoSeeder
 */
class HorarioTerceroQuintoSeeder extends Seeder
{
    public function run(): void
    {
        $periodo = Semestre::activo();
        if (! $periodo) {
            return;
        }

        $grupos = Grupo::where('semestre_id', $periodo->id)->whereIn('grado', [3, 5])->where('activo', true)->get();

        // Solo se rehace 3.º y 5.º: las clases de 1.º no se tocan
        app(GeneradorHorario::class)->generar($periodo, $grupos, rehacer: true);

        $asignador = app(AsignadorDocentes::class);
        foreach ([3, 5] as $grado) {
            $asignador->sugerir($periodo, $grado);
        }
    }
}
