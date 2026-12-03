<?php

namespace App\Horarios;

use App\Models\Jornada;
use App\Models\Receso;

/**
 * Las "horas clase" del día: desde la entrada, una tras otra, saltando los recesos.
 * Con la jornada 15:00–21:20, hora de 50 min y recesos 17:30–17:50 y 19:30–19:40 salen 7:
 * 15:00, 15:50, 16:40, 17:50, 18:40, 19:40 y 20:30.
 */
class Espacios
{
    /** @return array<int, array{inicio: int, fin: int}> en minutos */
    public static function delDia(?Jornada $jornada = null): array
    {
        $jornada ??= Jornada::actual();
        $duracion = max(1, $jornada->minutos_por_hora);
        $recesos = Receso::orderBy('hora_inicio')->get();

        $espacios = [];
        $inicio = $jornada->entrada;

        while ($inicio + $duracion <= $jornada->salida) {
            $fin = $inicio + $duracion;
            $receso = $recesos->first(fn ($r) => $r->seEncimaCon($inicio, $fin));

            if ($receso) {
                // La clase no puede cruzar el receso: empieza cuando termina
                $inicio = $receso->fin;
                continue;
            }

            $espacios[] = ['inicio' => $inicio, 'fin' => $fin];
            $inicio = $fin;
        }

        return $espacios;
    }
}
