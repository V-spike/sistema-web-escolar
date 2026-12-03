<?php

namespace App\Horarios;

use App\Models\Aula;
use App\Models\Clase;
use App\Models\Grupo;

/**
 * Elige el aula de una clase sola: primero el salón del grupo; si está ocupado a esa hora,
 * el salón libre más chico donde quepa el grupo. Así la administración no la elige clase por clase,
 * pero puede cambiarla después (y el revisor no deja ponerla donde ya hay otra clase).
 */
class Aulas
{
    public static function libre(Grupo $grupo, int $semestreId, int $dia, int $inicio, int $fin, ?int $ignorarClase = null): ?int
    {
        $ocupadas = Clase::where('semestre_id', $semestreId)->where('dia', $dia)->whereNotNull('aula_id')
            ->when($ignorarClase, fn ($q) => $q->whereKeyNot($ignorarClase))
            ->get()
            ->filter(fn (Clase $c) => $c->seEncimaCon($inicio, $fin))
            ->pluck('aula_id')
            ->all();

        return self::elegir($grupo, $ocupadas);
    }

    /** @param  array<int>  $ocupadas  aulas que ya tienen clase a esa hora */
    public static function elegir(Grupo $grupo, array $ocupadas, ?\Illuminate\Support\Collection $salones = null): ?int
    {
        if ($grupo->aula_id && ! in_array($grupo->aula_id, $ocupadas)) {
            return $grupo->aula_id;
        }

        $salones ??= self::salones();

        return $salones
            ->filter(fn ($a) => $a->capacidad >= $grupo->capacidad && ! in_array($a->id, $ocupadas))
            ->sortBy('capacidad')
            ->first()?->id;
    }

    /** Salones activos (los laboratorios y el auditorio no se usan para clases normales) */
    public static function salones()
    {
        return Aula::where('activo', true)->where('tipo', 'salon')->get();
    }
}
