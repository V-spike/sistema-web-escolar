<?php

namespace Database\Seeders;

use App\Horarios\Espacios;
use App\Horarios\Hora;
use App\Models\Clase;
use App\Models\Docente;
use App\Models\Jornada;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Simula que los docentes ya hicieron los 3 pasos de "Mi disponibilidad":
 *  1) dijeron cuántas horas dan frente a grupo (el resto de su plaza es descarga) y
 *  2) marcaron en la semana cuándo pueden dar clase, cada quien distinto
 *     (unos toda la semana, otros solo temprano, solo tarde, solo algunos días…).
 *  3) A la mitad ya se les cotejó el formato firmado.
 *
 * Así se puede probar el proceso completo: generar el horario y asignar docentes
 * con disponibilidades reales, no con "todos pueden siempre".
 *
 * La cuenta de prueba docente@escolar.test (D-001) se deja SIN capturar, para enseñar los pasos en la demo.
 * Las horas en las que un docente ya tiene clase se respetan (nunca se le quitan).
 *
 * Se puede correr solo, sin borrar nada más:  php artisan db:seed --class=DocentesCapturaronSeeder
 */
class DocentesCapturaronSeeder extends Seeder
{
    /** Formas de disponibilidad: [nombre => [dia => horas clase (0 = la primera)]] */
    private function patrones(int $horasAlDia): array
    {
        $todas = range(0, $horasAlDia - 1);
        $primeras = array_slice($todas, 0, max(1, $horasAlDia - 2));
        $ultimas = array_slice($todas, 2);

        return [
            'toda la semana' => array_fill_keys([1, 2, 3, 4, 5], $todas),
            'lunes a jueves' => array_fill_keys([1, 2, 3, 4], $todas),
            'solo temprano' => array_fill_keys([1, 2, 3, 4, 5], $primeras),
            'solo tarde' => array_fill_keys([1, 2, 3, 4, 5], $ultimas),
            'lunes, miércoles y viernes' => array_fill_keys([1, 3, 5], $todas),
            'martes y jueves, y lunes temprano' => [1 => array_slice($todas, 0, 3), 2 => $todas, 4 => $todas],
            'martes y jueves' => array_fill_keys([2, 4], $todas),
            'pocas horas' => [1 => array_slice($todas, 0, 4), 3 => array_slice($todas, 0, 4), 5 => array_slice($todas, 0, 2)],
        ];
    }

    private const DESCARGAS = [
        'Coordinación académica',
        'Actividades administrativas en dirección',
        'Orientación educativa',
        'Control escolar',
        'Asesorías y tutorías',
        'Laboratorio y mantenimiento de equipo',
    ];

    public function run(): void
    {
        $espacios = Espacios::delDia();
        if ($espacios === []) {
            return;
        }
        $patrones = $this->patrones(count($espacios));
        $nombres = array_keys($patrones);
        $mph = max(1, Jornada::actual()->minutos_por_hora);

        $cuentaDemo = Docente::where('numero_personal', 'D-001')->first();
        $docentes = Docente::where('activo', true)->with('clases')->get();

        DB::transaction(function () use ($docentes, $cuentaDemo, $espacios, $patrones, $nombres, $mph) {
            foreach ($docentes as $docente) {
                if ($cuentaDemo && $docente->id === $cuentaDemo->id) {
                    $docente->update(['horas_frente_grupo' => null, 'descarga' => null, 'disponibilidad_cotejada_at' => null]);
                    continue;
                }

                // Siempre el mismo resultado para el mismo docente (no es al azar en cada corrida)
                $semilla = crc32($docente->numero_personal);

                // Paso 1: horas frente a grupo. Las plazas grandes suelen tener descarga.
                $plaza = $docente->horas_plaza;
                $descarga = match (true) {
                    $plaza >= 30 => [10, 8, 5][$semilla % 3],
                    $plaza === 20 => $semilla % 3 === 0 ? 5 : 0,
                    default => 0,
                };
                $yaTiene = (int) ceil($docente->clases->sum->minutos / $mph);
                $frente = max($plaza - $descarga, min($plaza, $yaTiene));

                // Paso 2: una forma de disponibilidad que alcance para sus horas (con un poco de holgura)
                $alcanzan = array_values(array_filter($nombres, fn ($n) => $this->cuenta($patrones[$n]) >= $frente + 2));
                $elegido = $alcanzan === [] ? 'toda la semana' : $alcanzan[$semilla % count($alcanzan)];
                $elegidas = $patrones[$elegido];

                // Las horas donde ya tiene clase se quedan marcadas
                foreach ($docente->clases as $clase) {
                    foreach ($espacios as $e => $espacio) {
                        if ($clase->seEncimaCon($espacio['inicio'], $espacio['fin'])) {
                            $elegidas[$clase->dia][] = $e;
                        }
                    }
                }

                $docente->disponibilidades()->delete();
                foreach (Espacios::aRangos($elegidas, $espacios) as [$dia, $inicio, $fin]) {
                    $docente->disponibilidades()->create([
                        'dia' => $dia, 'hora_inicio' => Hora::aTexto($inicio), 'hora_fin' => Hora::aTexto($fin),
                    ]);
                }

                $docente->update([
                    'horas_frente_grupo' => $frente,
                    'descarga' => $frente < $plaza ? self::DESCARGAS[$semilla % count(self::DESCARGAS)] : null,
                    // Paso 3: a la mitad ya se le cotejó el formato firmado
                    'disponibilidad_cotejada_at' => $semilla % 2 === 0 ? now() : null,
                ]);
            }
        });
    }

    private function cuenta(array $patron): int
    {
        return array_sum(array_map('count', $patron));
    }
}
