<?php

namespace App\Http\Controllers;

use App\Horarios\Hora;
use App\Horarios\Semana;
use App\Models\Clase;
use App\Models\Disponibilidad;
use App\Models\Docente;
use App\Models\Jornada;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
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

    public function mia()
    {
        return $this->edit($this->docenteDeLaCuenta());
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

    // ---------- Administración (y lo que usan las de arriba) ----------

    public function edit(Docente $docente)
    {
        $rangos = $docente->disponibilidades()->orderBy('dia')->orderBy('hora_inicio')->get();
        $clases = Clase::with(['grupo', 'materia', 'docente', 'aula'])->where('docente_id', $docente->id)->get();

        $semana = (new Semana())->conRangos($rangos, 'Disponible')->conClases($clases, 'docente');

        return view('docentes.disponibilidad', [
            'propia' => $this->esPropia(),
            'rutas' => $this->rutas($docente),
            'docente' => $docente,
            'rangos' => $rangos,
            'semana' => $semana,
            'jornada' => Jornada::actual(),
        ]);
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
            ]
            : [
                'ver' => route('docentes.disponibilidad', $docente),
                'guardar' => route('docentes.disponibilidad.guardar', $docente),
                'completa' => route('docentes.disponibilidad.completa', $docente),
                'quitar' => fn ($rango) => route('docentes.disponibilidad.quitar', [$docente, $rango]),
            ];
    }
}
