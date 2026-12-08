<?php

namespace Database\Seeders;

use App\Models\DatosAlumno;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Simula que la mayoría de los alumnos ya capturó "Mis datos" desde su panel,
 * para que la administración tenga qué cotejar en la demo:
 *  - 1 de cada 6 todavía no captura,
 *  - unos pocos escribieron su nombre distinto (sin segundo apellido) → "Con diferencias",
 *  - en 5.º, 1 de cada 7 eligió un área distinta a la de su grupo → "Con diferencias",
 *  - a la mitad de los que coinciden ya se les cotejó el formato firmado.
 *
 * La cuenta de prueba alumno@escolar.test se deja SIN capturar, para enseñar el proceso en la demo.
 * Los datos son INVENTADOS. Se puede correr solo:  php artisan db:seed --class=AlumnosCapturaronSeeder
 */
class AlumnosCapturaronSeeder extends Seeder
{
    private const CALLES = ['Av. Xalapa', 'Calle Enríquez', 'Av. Ávila Camacho', 'Calle Zaragoza', 'Av. Lázaro Cárdenas', 'Calle Úrsulo Galván'];

    private const TUTORES = ['María', 'José', 'Guadalupe', 'Juan', 'Rosa', 'Miguel', 'Patricia', 'Carlos'];

    public function run(): void
    {
        $areas = array_keys(config('escolar.areas'));
        $alumnos = User::with('grupo')->where('rol', 'alumno')->whereNotNull('grupo_id')
            ->where('email', '!=', 'alumno@escolar.test')->orderBy('id')->get();

        $filas = [];
        foreach ($alumnos as $n => $alumno) {
            if ($n % 6 === 5 || $alumno->curp === null) {
                continue;   // todavía no captura
            }
            $partes = explode(' ', $alumno->name);   // "Paterno Materno Nombre"
            $paterno = $partes[0];

            // Algunos escriben su nombre sin el segundo apellido
            $nombre = $n % 11 === 3 && count($partes) >= 3 ? $paterno . ' ' . implode(' ', array_slice($partes, 2)) : $alumno->name;

            $area = null;
            if (DatosAlumno::gradoConArea($alumno->grupo)) {
                $area = $alumno->grupo->area ?? $areas[$n % count($areas)];
                if ($n % 7 === 2) {   // eligió otra área que la de su grupo
                    $area = $areas[(array_search($area, $areas, true) + 1) % count($areas)];
                }
            }
            $coincide = $nombre === $alumno->name && (! DatosAlumno::gradoConArea($alumno->grupo) || $area === $alumno->grupo->area);

            // Fecha de nacimiento: la que trae la CURP (AAMMDD)
            $curp = $alumno->curp;
            $fecha = sprintf('20%s-%s-%s', substr($curp, 4, 2), substr($curp, 6, 2), substr($curp, 8, 2));

            $filas[] = [
                'user_id' => $alumno->id,
                'nombre' => $nombre,
                'curp' => $curp,
                'fecha_nacimiento' => $fecha,
                'telefono' => '228' . str_pad((string) (1000000 + $alumno->id * 7919 % 9000000), 7, '0', STR_PAD_LEFT),
                'domicilio' => self::CALLES[$n % count(self::CALLES)] . ' ' . (10 + $n * 3 % 290) . ', Xalapa, Ver.',
                'tutor_nombre' => self::TUTORES[$n % count(self::TUTORES)] . ' ' . $paterno,
                'tutor_telefono' => '228' . str_pad((string) (2000000 + $alumno->id * 4271 % 7000000), 7, '0', STR_PAD_LEFT),
                'area' => $area,
                'acepto_veracidad_at' => now(),
                'cotejado_at' => $coincide && $n % 2 === 0 ? now() : null,
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }

        DatosAlumno::whereIn('user_id', $alumnos->pluck('id'))->delete();
        foreach (array_chunk($filas, 100) as $lote) {
            DatosAlumno::insert($lote);
        }
    }
}
