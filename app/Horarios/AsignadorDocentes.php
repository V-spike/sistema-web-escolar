<?php

namespace App\Horarios;

use App\Models\Clase;
use App\Models\Disponibilidad;
use App\Models\Docente;
use App\Models\Grupo;
use App\Models\Jornada;
use App\Models\Materia;
use App\Models\Semestre;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Asignar docentes al horario ya armado. Se asigna por "carga": una materia de un grupo
 * (todas sus horas de la semana con el mismo docente).
 *
 * Para cada carga dice qué docentes SÍ pueden y por qué los demás no:
 *  - tiene la materia en su perfil
 *  - está disponible en todas las horas de esa materia
 *  - no tiene otra clase a esas horas
 *  - le alcanzan sus horas frente a grupo
 */
class AsignadorDocentes
{
    private ?Collection $clasesConDocente = null;
    private Collection $disponibilidad;
    private int $mph;

    public function __construct(private RevisorEmpalmes $revisor)
    {
    }

    /** Todas las cargas del periodo: [grupo, materia, clases, docente actual] */
    public function cargas(Semestre $periodo, ?int $grado = null, bool $soloSinDocente = false): Collection
    {
        return Clase::with(['grupo', 'materia', 'docente'])
            ->where('semestre_id', $periodo->id)
            ->when($grado, fn ($q) => $q->whereHas('grupo', fn ($g) => $g->where('grado', $grado)))
            ->orderBy('dia')->orderBy('hora_inicio')
            ->get()
            ->groupBy(fn ($c) => "{$c->grupo_id}-{$c->materia_id}")
            ->map(function ($clases) {
                $docentes = $clases->pluck('docente_id')->unique();

                return [
                    'grupo' => $clases->first()->grupo,
                    'materia' => $clases->first()->materia,
                    'clases' => $clases->values(),
                    // Si todas sus horas tienen el mismo docente, ese es; si están mezcladas, null
                    'docente' => $docentes->count() === 1 ? $clases->first()->docente : null,
                    'sin_docente' => $clases->whereNull('docente_id')->count(),
                ];
            })
            ->when($soloSinDocente, fn ($c) => $c->filter(fn ($carga) => $carga['sin_docente'] > 0))
            ->sortBy(fn ($c) => sprintf('%d-%s-%s', $c['grupo']->grado, $c['grupo']->letra, $c['materia']->nombre))
            ->values();
    }

    /**
     * Docentes que tienen la materia en su perfil, con si pueden o no y la causa.
     * @return Collection<array{docente: Docente, puede: bool, causa: ?string, libres: int}>
     */
    public function candidatos(Semestre $periodo, Grupo $grupo, Materia $materia, Collection $clases): Collection
    {
        if ($this->clasesConDocente === null) {
            $this->cargarEstado($periodo);
        }
        $ids = $clases->pluck('id');
        $minutosCarga = $clases->sum->minutos;
        $dias = config('escolar.dias');

        return $materia->docentes()->where('activo', true)->orderBy('apellido_paterno')->get()
            ->map(function (Docente $docente) use ($clases, $ids, $minutosCarga, $dias) {
                $propias = $this->clasesConDocente->where('docente_id', $docente->id)->whereNotIn('id', $ids);
                $rangos = $this->disponibilidad->where('docente_id', $docente->id);
                $libres = $docente->horas_clase * $this->mph - $propias->sum->minutos;
                $causa = null;

                foreach ($clases as $clase) {
                    $cuando = mb_substr($dias[$clase->dia], 0, 3) . ' ' . Hora::corta($clase->hora_inicio);
                    $choca = $propias->first(fn ($p) => $p->dia === $clase->dia && $p->seEncimaCon($clase->inicio, $clase->fin));
                    if ($choca) {
                        $causa = "Ocupado el {$cuando} con {$choca->grupo->nombre}";
                        break;
                    }
                    if ($rangos->isNotEmpty() && ! $rangos->contains(fn ($r) => $r->dia === $clase->dia && $r->inicio <= $clase->inicio && $r->fin >= $clase->fin)) {
                        $causa = "No disponible el {$cuando}";
                        break;
                    }
                }

                if (! $causa && $libres < $minutosCarga) {
                    $causa = 'Le quedan ' . Hora::duracion(max(0, $libres)) . ' frente a grupo y la materia pide ' . Hora::duracion($minutosCarga);
                }

                return [
                    'docente' => $docente,
                    'puede' => $causa === null,
                    'causa' => $causa,
                    'libres' => round(max(0, $libres) / $this->mph, 1),
                    'sin_disponibilidad' => $rangos->isEmpty(),
                ];
            })
            // Primero los que pueden; entre ellos, el que tiene más horas libres
            ->sortBy([fn ($a, $b) => $b['puede'] <=> $a['puede'], fn ($a, $b) => $b['libres'] <=> $a['libres']])
            ->values();
    }

    /**
     * Pone al docente en todas las horas de la carga. Cada hora pasa por RevisorEmpalmes;
     * si una sola choca, no se guarda ninguna y se regresan las causas.
     * @return array<int, string>  causas (vacío = se asignó)
     */
    public function asignar(Collection $clases, ?Docente $docente): array
    {
        try {
            DB::transaction(function () use ($clases, $docente) {
                if ($docente) {
                    Docente::whereKey($docente->id)->lockForUpdate()->first();
                }

                foreach ($clases as $clase) {
                    $datos = $clase->only(['semestre_id', 'grupo_id', 'materia_id', 'aula_id', 'dia', 'hora_inicio', 'hora_fin'])
                        + ['docente_id' => $docente?->id];
                    $revision = $this->revisor->revisar($datos, $clase->id);

                    if (! $revision->sePuedeGuardar()) {
                        // Lanzar la excepción deshace TODO lo que se guardó en esta transacción
                        throw new AsignacionRechazada(array_column($revision->empalmes, 'causa'));
                    }

                    // Se guarda de una en una para que la revisión de la siguiente hora ya cuente esta
                    $clase->update(['docente_id' => $docente?->id]);
                }
            });
        } catch (AsignacionRechazada $e) {
            $clases->each->refresh();

            return array_values(array_unique($e->causas));
        }

        $this->clasesConDocente = null;   // cambió el horario: la próxima consulta vuelve a leer

        return [];
    }

    /**
     * Sugerencia para las cargas sin docente: a cada una le pone el que puede y tiene más horas libres.
     * La administración luego cambia lo que quiera. Regresa cuántas cargas quedaron asignadas.
     */
    public function sugerir(Semestre $periodo, ?int $grado = null): array
    {
        $hechas = 0;
        $sinCandidato = [];

        // Primero las cargas con menos docentes que pueden: si se dejan al final, alguien más les gana a su docente
        $cargas = $this->cargas($periodo, $grado, true)
            ->sortBy(fn ($c) => $this->candidatos($periodo, $c['grupo'], $c['materia'], $c['clases'])->where('puede', true)->count())
            ->values();

        foreach ($cargas as $carga) {
            $opcion = $this->candidatos($periodo, $carga['grupo'], $carga['materia'], $carga['clases'])->firstWhere('puede', true);

            if ($opcion && $this->asignar($carga['clases'], $opcion['docente']) === []) {
                $hechas++;
            } else {
                $sinCandidato[] = "{$carga['grupo']->nombre} · {$carga['materia']->nombre}";
            }
        }

        return ['hechas' => $hechas, 'sin_candidato' => $sinCandidato];
    }

    private function cargarEstado(Semestre $periodo): void
    {
        // Se lee una vez por pantalla; después de asignar se vuelve a leer
        $this->clasesConDocente = Clase::with('grupo')->where('semestre_id', $periodo->id)->whereNotNull('docente_id')->get();
        $this->disponibilidad = Disponibilidad::all();
        $this->mph = max(1, Jornada::actual()->minutos_por_hora);
    }
}
