<?php

namespace App\Horarios;

use App\Models\Clase;
use App\Models\Grupo;
use App\Models\Semestre;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Arma solo el horario de varios grupos: les pone TODAS las materias de su plan, con sus horas,
 * en las horas clase de la semana, y les asigna aula. Los docentes se asignan después.
 *
 * Reglas (las mismas que a mano, porque cada clase pasa por RevisorEmpalmes antes de guardarse):
 *  - un grupo nunca tiene dos clases a la vez, ni un aula dos grupos a la vez
 *  - se respetan la jornada y los recesos
 *  - máximo 2 horas de la misma materia por día (si no cabe de otra forma, se permite una tercera)
 *
 * Además reparte las materias entre grupos: procura que la misma materia NO caiga a la misma hora
 * en muchos grupos. Así un mismo docente puede dar esa materia a varios grupos sin empalmarse.
 *
 * Y toma en cuenta la disponibilidad que capturaron los docentes: pone cada materia, de preferencia,
 * a una hora en la que haya algún docente de esa materia libre (si no, después no habría a quién asignar).
 */
class GeneradorHorario
{
    private array $espacios = [];
    private array $dias = [];

    /** [dia][espacio][aula_id] = true */
    private array $aulaOcupada = [];

    /** [dia][espacio][materia_id] = cuántos grupos la tienen a esa hora */
    private array $materiaALaHora = [];

    private Collection $salones;

    /** [docente_id] = clases que ya tiene en el periodo */
    private array $clasesDe = [];

    private int $mph = 50;

    /** [materia_id] = ids de los docentes que tienen esa materia en su perfil */
    private array $docentesDe = [];

    /** [docente_id][dia][espacio] = true si puede a esa hora (disponible y sin otra clase) */
    private array $puedeEn = [];

    /** [docente_id] = horas frente a grupo que le quedan libres */
    private array $horasLibres = [];

    public function __construct(private RevisorEmpalmes $revisor)
    {
    }

    /**
     * @param  Collection<Grupo>  $grupos
     * @param  bool  $rehacer  true = borra el horario que ya tengan y lo vuelve a armar
     */
    public function generar(Semestre $periodo, Collection $grupos, bool $rehacer = false): ResultadoGeneracion
    {
        $resultado = new ResultadoGeneracion();
        $this->espacios = Espacios::delDia();
        $this->dias = array_keys(config('escolar.dias'));
        $this->salones = Aulas::salones();

        if ($this->espacios === []) {
            $resultado->falta(null, null, 0, 'La jornada no tiene horas clase. Revisa Jornada y recesos.');

            return $resultado;
        }

        DB::transaction(function () use ($periodo, $grupos, $rehacer, $resultado) {
            if ($rehacer) {
                Clase::whereIn('grupo_id', $grupos->pluck('id'))->delete();
            } else {
                // Sin "rehacer" solo se arman los grupos que todavía no tienen ninguna clase
                $conHorario = Clase::whereIn('grupo_id', $grupos->pluck('id'))->distinct()->pluck('grupo_id')->all();
                $resultado->saltados = $grupos->whereIn('id', $conHorario)->values();
                $grupos = $grupos->whereNotIn('id', $conHorario);
            }

            $this->leerLoQueYaHay($periodo);
            $this->leerDisponibilidad($grupos);

            // Se arman en orden (1.º A, 1.º B, …) y cada grupo empieza a buscar en un lugar distinto
            foreach ($grupos->sortBy(['grado', 'letra'])->values() as $n => $grupo) {
                $this->armarGrupo($periodo, $grupo, $n, $resultado);
                $resultado->grupos++;
            }
        });

        return $resultado;
    }

    /** Lo que ya está en el horario del periodo (otros grupos) también ocupa aulas y horas */
    private function leerLoQueYaHay(Semestre $periodo): void
    {
        $this->aulaOcupada = [];
        $this->materiaALaHora = [];
        $this->mph = max(1, \App\Models\Jornada::actual()->minutos_por_hora);
        $clases = Clase::where('semestre_id', $periodo->id)->get();
        $this->clasesDe = $clases->whereNotNull('docente_id')->groupBy('docente_id')->all();

        foreach ($clases as $clase) {
            foreach ($this->espacios as $e => $espacio) {
                if ($clase->seEncimaCon($espacio['inicio'], $espacio['fin'])) {
                    $this->marcar($clase->dia, $e, $clase->materia_id, $clase->aula_id);
                }
            }
        }
    }

    /**
     * Quién puede dar cada materia de estos grupos y a qué horas está disponible.
     * Un docente que no ha capturado disponibilidad cuenta como disponible toda la semana.
     */
    private function leerDisponibilidad(Collection $grupos): void
    {
        $this->docentesDe = [];
        $this->puedeEn = [];
        $this->horasLibres = [];
        $materias = $grupos->flatMap(fn ($g) => $g->materiasDelPlan())->unique('id');

        foreach ($materias as $materia) {
            $docentes = $materia->docentes()->where('activo', true)->with('disponibilidades')->get();
            $this->docentesDe[$materia->id] = $docentes->pluck('id')->all();

            foreach ($docentes as $docente) {
                if (isset($this->puedeEn[$docente->id])) {
                    continue;
                }
                $rangos = $docente->disponibilidades;
                $propias = $this->clasesDe[$docente->id] ?? collect();
                foreach ($this->dias as $dia) {
                    foreach ($this->espacios as $e => $espacio) {
                        $disponible = $rangos->isEmpty() || $rangos->contains(
                            fn ($r) => $r->dia === $dia && $r->inicio <= $espacio['inicio'] && $r->fin >= $espacio['fin']
                        );
                        $ocupado = $propias->contains(fn ($c) => $c->dia === $dia && $c->seEncimaCon($espacio['inicio'], $espacio['fin']));
                        $this->puedeEn[$docente->id][$dia][$e] = $disponible && ! $ocupado;
                    }
                }
                $this->horasLibres[$docente->id] = $docente->horas_clase - (int) ceil($propias->sum->minutos / $this->mph);
            }
        }
    }

    /**
     * Al terminar de poner una materia en un grupo, se "aparta" (solo para planear, no se guarda)
     * el docente que mejor le queda, para que el siguiente grupo no cuente con él a esas horas.
     */
    private function apartarDocente(array $posibles, array $horas): void
    {
        $mejor = null;
        foreach ($posibles as $d) {
            $enTodas = collect($horas)->every(fn ($h) => $this->puedeEn[$d][$h[0]][$h[1]] ?? false);
            if ($enTodas && $this->horasLibres[$d] >= count($horas) && ($mejor === null || $this->horasLibres[$d] > $this->horasLibres[$mejor])) {
                $mejor = $d;
            }
        }

        if ($mejor !== null) {
            foreach ($horas as [$dia, $e]) {
                $this->puedeEn[$mejor][$dia][$e] = false;
            }
            $this->horasLibres[$mejor] -= count($horas);
        }
    }

    /** Cuántas horas clase de la semana tienen al menos un docente de la materia disponible */
    private function horasConDocente(int $materiaId): int
    {
        $docentes = $this->docentesDe[$materiaId] ?? [];
        if ($docentes === []) {
            return PHP_INT_MAX;   // sin docentes en el perfil: no hay a quién cuidar
        }

        $horas = 0;
        foreach ($this->dias as $dia) {
            foreach ($this->espacios as $e => $_) {
                foreach ($docentes as $d) {
                    if ($this->puedeEn[$d][$dia][$e] ?? false) {
                        $horas++;
                        break;
                    }
                }
            }
        }

        return $horas;
    }

    private function armarGrupo(Semestre $periodo, Grupo $grupo, int $n, ResultadoGeneracion $resultado): void
    {
        // $semana[dia][espacio] = id de la materia que ya está ahí, o null si está libre
        $semana = [];
        foreach ($this->dias as $dia) {
            foreach ($this->espacios as $e => $_) {
                $semana[$dia][$e] = null;
            }
        }
        $horasPorDia = [];   // [materia_id][dia] = horas ya puestas ese día

        // Primero las más difíciles: las que tienen menos horas de la semana con algún docente
        // disponible; a igualdad, las de más horas
        $materias = $grupo->materiasDelPlan()->sortBy([
            fn ($a, $b) => $this->horasConDocente($a->id) <=> $this->horasConDocente($b->id),
            fn ($a, $b) => $b->horas_semana <=> $a->horas_semana,
        ]);

        foreach ($materias as $materia) {
            // Todas las horas de una materia en un grupo las da el MISMO docente: se va cerrando
            // la lista a los que pueden en todas las horas que ya se pusieron
            $todos = $this->docentesDe[$materia->id] ?? [];
            $conHoras = array_values(array_filter($todos, fn ($d) => $this->horasLibres[$d] >= $materia->horas_semana));
            $posibles = $conHoras ?: $todos;
            $puestas = [];

            for ($h = 0; $h < $materia->horas_semana; $h++) {
                $puesta = false;

                foreach ($this->candidatos($materia->id, $n, $semana, $horasPorDia, $posibles) as [$dia, $e]) {
                    $aula = Aulas::elegir($grupo, array_keys($this->aulaOcupada[$dia][$e] ?? []), $this->salones);
                    $datos = [
                        'semestre_id' => $periodo->id,
                        'grupo_id' => $grupo->id,
                        'materia_id' => $materia->id,
                        'docente_id' => null,
                        'aula_id' => $aula,
                        'dia' => $dia,
                        'hora_inicio' => Hora::aTexto($this->espacios[$e]['inicio']),
                        'hora_fin' => Hora::aTexto($this->espacios[$e]['fin']),
                    ];

                    // La última palabra la tiene el mismo revisor que se usa a mano
                    if (! $this->revisor->revisar($datos)->sePuedeGuardar()) {
                        continue;
                    }

                    Clase::create($datos);
                    $semana[$dia][$e] = $materia->id;
                    $horasPorDia[$materia->id][$dia] = ($horasPorDia[$materia->id][$dia] ?? 0) + 1;
                    $this->marcar($dia, $e, $materia->id, $aula);
                    $puestas[] = [$dia, $e];
                    $siguen = array_values(array_filter($posibles, fn ($d) => $this->puedeEn[$d][$dia][$e] ?? false));
                    if ($siguen !== []) {
                        $posibles = $siguen;
                    }
                    $resultado->clases++;
                    if (! $aula) {
                        $resultado->sinAula++;
                    }
                    $puesta = true;
                    break;
                }

                if (! $puesta) {
                    $resultado->falta($grupo, $materia, $materia->horas_semana - $h,
                        "No quedó espacio libre para {$materia->nombre} en {$grupo->nombre}.");
                    break;
                }
            }

            $this->apartarDocente($posibles, $puestas);
        }
    }

    /**
     * Espacios libres del grupo, del mejor al peor. Menos puntos = mejor:
     *  - la misma materia ya a esa hora en otros grupos: +100 por grupo (para que un docente pueda dar a varios)
     *  - ya hay horas de esa materia ese día: +10 por hora; con 2 o más, +1000 (solo si no hay otra opción)
     *  - pegada a otra hora de la misma materia ese día: −5 (bloque de 2 horas seguidas)
     *  - ningún docente de la materia puede a esa hora (no está disponible, ya tiene otra clase
     *    o ya se apartó para otro grupo) y además puede en las otras horas ya puestas: +300
     *  - un pequeño desempate distinto en cada grupo, para no copiar el mismo horario
     */
    private function candidatos(int $materiaId, int $n, array $semana, array $horasPorDia, array $posibles = []): array
    {
        $opciones = [];
        $cuantos = count($this->espacios);

        foreach ($semana as $dia => $espacios) {
            $yaEseDia = $horasPorDia[$materiaId][$dia] ?? 0;

            foreach ($espacios as $e => $ocupadoPor) {
                if ($ocupadoPor !== null) {
                    continue;
                }

                $yaALaHora = $this->materiaALaHora[$dia][$e][$materiaId] ?? 0;
                $libres = count(array_filter($posibles, fn ($d) => $this->puedeEn[$d][$dia][$e] ?? false));

                $puntos = $yaALaHora * 100
                    + ($posibles !== [] && $libres === 0 ? 300 : 0)
                    + $yaEseDia * 10
                    + ($yaEseDia >= 2 ? 1000 : 0)
                    + (($e + $dia * 3 + $n * 2) % $cuantos);

                // Pegada a otra hora de la misma materia: queda un bloque de 2 horas seguidas
                if ($yaEseDia === 1 && in_array($materiaId, [$espacios[$e - 1] ?? null, $espacios[$e + 1] ?? null], true)) {
                    $puntos -= 5;
                }

                $opciones[] = [$puntos, $dia, $e];
            }
        }

        usort($opciones, fn ($a, $b) => $a[0] <=> $b[0]);

        return array_map(fn ($o) => [$o[1], $o[2]], $opciones);
    }

    private function marcar(int $dia, int $e, int $materiaId, ?int $aulaId): void
    {
        $this->materiaALaHora[$dia][$e][$materiaId] = ($this->materiaALaHora[$dia][$e][$materiaId] ?? 0) + 1;
        if ($aulaId) {
            $this->aulaOcupada[$dia][$e][$aulaId] = true;
        }
    }
}
