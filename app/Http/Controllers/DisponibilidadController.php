<?php

namespace App\Http\Controllers;

use App\Horarios\Espacios;
use App\Horarios\Hora;
use App\Horarios\Semana;
use App\Models\Clase;
use App\Models\Disponibilidad;
use App\Models\Docente;
use App\Models\Jornada;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Disponibilidad del docente como rangos de hora por día (ej. lunes 15:00–19:30).
 * Corrección del profe: la captura EL DOCENTE desde su cuenta ("Mi disponibilidad");
 * la administración solo la revisa (y puede corregirla si hace falta).
 * No se acepta un cambio que deje fuera clases que ya tiene en el horario.
 */
class DisponibilidadController extends Controller
{
    // ---------- El docente, con su propia cuenta ----------

    public function mia(Request $request)
    {
        return $this->edit($request, $this->docenteDeLaCuenta());
    }

    public function guardarMia(Request $request)
    {
        return $this->store($request, $this->docenteDeLaCuenta());
    }

    public function completaMia()
    {
        return $this->completa($this->docenteDeLaCuenta());
    }

    public function quitarMia(Disponibilidad $rango)
    {
        return $this->destroy($this->docenteDeLaCuenta(), $rango);
    }

    public function guardarHorasMias(Request $request)
    {
        return $this->guardarHoras($request, $this->docenteDeLaCuenta());
    }

    public function guardarSemanaMia(Request $request)
    {
        return $this->guardarSemana($request, $this->docenteDeLaCuenta());
    }

    // ---------- Administración (y lo que usan las de arriba) ----------

    /**
     * Pantalla por pasos (pensada para docentes con cualquier experiencia en computadora):
     *   1) Tus horas: plaza y cuántas das frente a grupo (el resto es descarga).
     *   2) Toca en la semana las horas en que sí puedes dar clase.
     *   3) Imprime el formato, fírmalo y entrégalo para que lo cotejen.
     */
    public function edit(Request $request, Docente $docente)
    {
        $rangos = $docente->disponibilidades()->orderBy('dia')->orderBy('hora_inicio')->get();
        $clases = Clase::with(['grupo', 'materia'])->where('docente_id', $docente->id)->get();
        $espacios = Espacios::delDia();
        $dias = array_keys(config('escolar.dias'));

        // Cada cuadro de la semana: ¿está marcado? ¿ya tiene una clase ahí (no se puede quitar)?
        $marcados = [];
        $ocupados = [];
        foreach ($espacios as $e => $espacio) {
            foreach ($dias as $dia) {
                $marcados[$dia][$e] = $rangos->contains(fn ($r) => $r->dia === $dia && $r->inicio <= $espacio['inicio'] && $r->fin >= $espacio['fin']);
                $clase = $clases->first(fn ($c) => $c->dia === $dia && $c->inicio < $espacio['fin'] && $c->fin > $espacio['inicio']);
                $ocupados[$dia][$e] = $clase ? $clase->grupo->nombre . ' · ' . ($clase->materia->clave_corta ?: $clase->materia->nombre) : null;
            }
        }

        $horasListas = $docente->horas_frente_grupo !== null;
        $marcadas = collect($marcados)->flatten()->filter()->count();
        $semanaLista = $horasListas && $marcadas > 0 && $marcadas >= $docente->horas_clase;

        // Abre en el primer paso que falte, salvo que pidan otro
        $paso = (int) $request->query('paso', ! $horasListas ? 1 : (! $semanaLista ? 2 : 3));
        $paso = in_array($paso, [1, 2, 3]) ? $paso : 1;
        if ($paso > 1 && ! $horasListas) {
            $paso = 1;   // sin sus horas no se puede saber cuánto marcar
        }

        return view('docentes.disponibilidad', [
            'propia' => $this->esPropia(),
            'rutas' => $this->rutas($docente),
            'docente' => $docente,
            'paso' => $paso,
            'horasListas' => $horasListas,
            'semanaLista' => $semanaLista,
            'espacios' => $espacios,
            'marcados' => $marcados,
            'ocupados' => $ocupados,
            'marcadas' => $marcadas,
            'asignadas' => $this->horasAsignadas($clases),
        ]);
    }

    /** Paso 1: plaza y horas frente a grupo (el resto es descarga) */
    public function guardarHoras(Request $request, Docente $docente)
    {
        $plaza = (int) $request->input('horas_plaza');

        $datos = $request->validate([
            'horas_plaza' => ['required', 'integer', 'between:1,40'],
            'horas_frente_grupo' => ['required', 'integer', 'min:0', 'max:' . max(0, $plaza)],
            'descarga' => [
                Rule::requiredIf(fn () => (int) $request->input('horas_frente_grupo') < $plaza),
                'nullable', 'string', 'max:255',
            ],
        ], [
            'horas_plaza.between' => 'Una plaza va de 1 a 40 horas.',
            'horas_frente_grupo.max' => 'Las horas frente a grupo no pueden ser más que tu plaza.',
            'descarga.required' => 'Escribe en qué ocupas tus horas de descarga (por ejemplo: oficina, coordinación, actividades administrativas).',
        ], [
            'horas_plaza' => 'horas de plaza',
            'horas_frente_grupo' => 'horas frente a grupo',
        ]);

        // No puede quedar con menos horas de las que ya tiene en el horario
        $asignadas = $this->horasAsignadas(Clase::where('docente_id', $docente->id)->get());
        if ($datos['horas_frente_grupo'] < $asignadas) {
            throw ValidationException::withMessages([
                'horas_frente_grupo' => "Ya tiene {$asignadas} h de clase en el horario. Primero hay que quitarle clases.",
            ]);
        }

        if ((int) $datos['horas_frente_grupo'] === (int) $datos['horas_plaza']) {
            $datos['descarga'] = null;
        }

        $docente->fill($datos);
        if ($docente->isDirty()) {
            $docente->save();
            $docente->quitarCotejo();   // sus horas salen en el formato firmado
        }

        return redirect($this->rutas($docente)['ver'] . '?paso=2')->with('estado', 'Tus horas quedaron guardadas. Ahora marca cuándo puedes dar clase.');
    }

    /**
     * Paso 2: los cuadros marcados de la semana (espacios[dia][] = número de hora clase).
     * Reemplaza la disponibilidad: las horas seguidas de un día se guardan como un solo rango.
     */
    public function guardarSemana(Request $request, Docente $docente)
    {
        $espacios = Espacios::delDia();
        $dias = array_keys(config('escolar.dias'));

        $request->validate([
            'espacios' => ['nullable', 'array'],
            'espacios.*' => ['array'],
            'espacios.*.*' => ['integer', 'min:0', 'max:' . (count($espacios) - 1)],
        ]);

        // [dia => [índices ordenados]]
        $elegidos = [];
        foreach ($dias as $dia) {
            $lista = array_map('intval', (array) $request->input("espacios.$dia", []));
            sort($lista);
            $elegidos[$dia] = array_values(array_unique($lista));
        }

        $total = array_sum(array_map('count', $elegidos));
        $necesita = $docente->horas_frente_grupo ?? 0;
        if ($total === 0 || $total < $necesita) {
            throw ValidationException::withMessages([
                'espacios' => "Marcaste {$total} h, pero das {$necesita} h frente a grupo. Marca al menos {$necesita} h para que te puedan acomodar tus clases.",
            ]);
        }

        $rangos = Espacios::aRangos($elegidos, $espacios);

        // Las clases que ya tiene deben quedar dentro de lo marcado
        $sinLugar = Clase::with(['grupo', 'materia'])->where('docente_id', $docente->id)->get()
            ->filter(fn ($c) => ! collect($rangos)->contains(fn ($r) => $r[0] === $c->dia && $r[1] <= $c->inicio && $r[2] >= $c->fin));
        if ($sinLugar->isNotEmpty()) {
            $detalle = $sinLugar->map(fn ($c) => config('escolar.dias')[$c->dia] . " {$c->rango} ({$c->grupo->nombre} {$c->materia->nombre})")->join('; ');
            throw ValidationException::withMessages([
                'espacios' => "No puedes quitar horas en las que ya tienes clase: {$detalle}.",
            ]);
        }

        $antes = $docente->disponibilidades()->orderBy('dia')->orderBy('hora_inicio')->get()
            ->map(fn ($r) => [$r->dia, $r->inicio, $r->fin])->all();

        if ($antes != $rangos) {
            DB::transaction(function () use ($docente, $rangos) {
                $docente->disponibilidades()->delete();
                foreach ($rangos as [$dia, $inicio, $fin]) {
                    $docente->disponibilidades()->create([
                        'dia' => $dia,
                        'hora_inicio' => Hora::aTexto($inicio),
                        'hora_fin' => Hora::aTexto($fin),
                    ]);
                }
            });
            $docente->quitarCotejo();
        }

        return redirect($this->rutas($docente)['ver'] . '?paso=3')->with('estado', "Disponibilidad guardada: {$total} h a la semana.");
    }

    public function store(Request $request, Docente $docente)
    {
        $datos = $request->validate([
            'dias' => ['required', 'array', 'min:1'],
            'dias.*' => ['integer', 'between:1,5'],
            'hora_inicio' => ['required', 'date_format:H:i'],
            'hora_fin' => ['required', 'date_format:H:i', 'after:hora_inicio'],
        ], [
            'dias.required' => 'Marca al menos un día.',
            'hora_fin.after' => 'La hora de fin debe ser posterior a la de inicio.',
        ]);

        $inicio = Hora::aMinutos($datos['hora_inicio']);
        $fin = Hora::aMinutos($datos['hora_fin']);
        $jornada = Jornada::actual();

        if ($inicio < $jornada->entrada || $fin > $jornada->salida) {
            throw ValidationException::withMessages([
                'hora_inicio' => "El rango debe quedar dentro de la jornada ({$jornada->hora_entrada_corta}–{$jornada->hora_salida_corta}).",
            ]);
        }

        // Si se encima o toca otro rango del mismo día, se unen en uno solo
        DB::transaction(function () use ($docente, $datos, $inicio, $fin) {
            foreach (array_unique($datos['dias']) as $dia) {
                $nuevoInicio = $inicio;
                $nuevoFin = $fin;
                $juntar = $docente->disponibilidades()->where('dia', $dia)->get()
                    ->filter(fn ($r) => $r->inicio <= $fin && $r->fin >= $inicio);

                foreach ($juntar as $r) {
                    $nuevoInicio = min($nuevoInicio, $r->inicio);
                    $nuevoFin = max($nuevoFin, $r->fin);
                    $r->delete();
                }

                $docente->disponibilidades()->create([
                    'dia' => $dia,
                    'hora_inicio' => Hora::aTexto($nuevoInicio),
                    'hora_fin' => Hora::aTexto($nuevoFin),
                ]);
            }
        });

        $docente->quitarCotejo();

        return redirect($this->rutas($docente)['ver'])->with('estado', 'Disponibilidad guardada');
    }

    /** "Disponible toda la jornada" de lunes a viernes */
    public function completa(Docente $docente)
    {
        $jornada = Jornada::actual();

        DB::transaction(function () use ($docente, $jornada) {
            $docente->disponibilidades()->delete();
            foreach (array_keys(config('escolar.dias')) as $dia) {
                $docente->disponibilidades()->create([
                    'dia' => $dia,
                    'hora_inicio' => $jornada->hora_entrada_corta,
                    'hora_fin' => $jornada->hora_salida_corta,
                ]);
            }
        });

        $docente->quitarCotejo();

        return redirect($this->rutas($docente)['ver'])->with('estado', 'Disponible toda la jornada, de lunes a viernes');
    }

    public function destroy(Docente $docente, Disponibilidad $rango)
    {
        abort_unless((int) $rango->docente_id === (int) $docente->id, 404);

        // Las clases de ese día deben seguir cabiendo en lo que quede
        $quedan = $docente->disponibilidades()->where('dia', $rango->dia)->whereKeyNot($rango->id)->get();
        $sinLugar = Clase::with(['grupo', 'materia'])->where('docente_id', $docente->id)->where('dia', $rango->dia)->get()
            ->filter(fn ($c) => ! $quedan->contains(fn ($q) => $q->inicio <= $c->inicio && $q->fin >= $c->fin));

        if ($sinLugar->isNotEmpty()) {
            $detalle = $sinLugar->map(fn ($c) => "{$c->grupo->nombre} {$c->materia->nombre} ({$c->rango})")->join('; ');

            return back()->withErrors([
                'rango' => "No se puede quitar: {$docente->nombre_completo} tiene clases en ese horario: {$detalle}. Muévelas primero.",
            ]);
        }

        $rango->delete();
        $docente->quitarCotejo();

        return redirect($this->rutas($docente)['ver'])->with('estado', 'Rango quitado');
    }

    /**
     * Formato para imprimir y firmar: datos del docente, sus horas y en qué horas puede dar clase.
     */
    public function formato(Docente $docente)
    {
        $rangos = $docente->disponibilidades()->orderBy('dia')->orderBy('hora_inicio')->get();
        $espacios = \App\Horarios\Espacios::delDia();

        // [espacio][dia] = true si la hora clase completa cabe en un rango disponible
        $tabla = [];
        foreach ($espacios as $e => $espacio) {
            foreach (array_keys(config('escolar.dias')) as $dia) {
                $tabla[$e][$dia] = $rangos->contains(fn ($r) => $r->dia === $dia && $r->inicio <= $espacio['inicio'] && $r->fin >= $espacio['fin']);
            }
        }

        return view('docentes.formato-disponibilidad', [
            'docente' => $docente->load('materias'),
            'rangos' => $rangos,
            'espacios' => $espacios,
            'tabla' => $tabla,
            'periodo' => \App\Models\Semestre::activo(),
            'propia' => $this->esPropia(),
        ]);
    }

    public function formatoMio()
    {
        return $this->formato($this->docenteDeLaCuenta());
    }

    /** La administración ya revisó el formato firmado contra lo capturado */
    public function cotejar(Docente $docente)
    {
        abort_if($docente->disponibilidades()->doesntExist(), 422, 'No hay disponibilidad capturada que cotejar.');

        $docente->update(['disponibilidad_cotejada_at' => now(), 'cotejada_por' => auth()->id()]);

        return redirect()->route('docentes.disponibilidad', $docente)->with('estado', 'Disponibilidad marcada como cotejada con el formato firmado.');
    }

    /** Horas clase que ya tiene en el horario (pueden ser de distinta duración si se acomodaron a mano) */
    private function horasAsignadas($clases): float
    {
        return round($clases->sum->minutos / max(1, Jornada::actual()->minutos_por_hora), 1);
    }

    private function esPropia(): bool
    {
        return auth()->user()->rol === 'docente';
    }

    private function docenteDeLaCuenta(): Docente
    {
        $docente = auth()->user()->docente;
        abort_unless($docente, 403, 'Tu cuenta no está ligada a un registro de docente. Pídeselo a la administración.');

        return $docente;
    }

    /** Las direcciones cambian si es el propio docente o la administración */
    private function rutas(Docente $docente): array
    {
        return $this->esPropia()
            ? [
                'ver' => route('mi.disponibilidad'),
                'guardar' => route('mi.disponibilidad.guardar'),
                'completa' => route('mi.disponibilidad.completa'),
                'quitar' => fn ($rango) => route('mi.disponibilidad.quitar', $rango),
                'horas' => route('mi.disponibilidad.horas'),
                'semana' => route('mi.disponibilidad.semana'),
                'formato' => route('mi.disponibilidad.formato'),
            ]
            : [
                'ver' => route('docentes.disponibilidad', $docente),
                'guardar' => route('docentes.disponibilidad.guardar', $docente),
                'completa' => route('docentes.disponibilidad.completa', $docente),
                'quitar' => fn ($rango) => route('docentes.disponibilidad.quitar', [$docente, $rango]),
                'horas' => route('docentes.disponibilidad.horas', $docente),
                'semana' => route('docentes.disponibilidad.semana', $docente),
                'formato' => route('docentes.disponibilidad.formato', $docente),
            ];
    }
}
