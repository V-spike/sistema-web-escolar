<?php

namespace App\Http\Controllers;

use App\Horarios\AsignadorDocentes;
use App\Models\Clase;
use App\Models\Docente;
use App\Models\Grupo;
use App\Models\Materia;
use App\Models\Semestre;
use Illuminate\Http\Request;

/**
 * Último paso del horario: con el horario ya generado, la administración reparte a los docentes.
 * Para cada materia de cada grupo el sistema muestra solo a quienes sí pueden darla
 * (perfil, disponibilidad, sin empalmes y con horas frente a grupo libres).
 */
class AsignacionController extends Controller
{
    public function __construct(private AsignadorDocentes $asignador)
    {
    }

    public function index(Request $request)
    {
        $periodo = Semestre::activo();
        if (! $periodo) {
            return view('horarios.sin-semestre');
        }

        $grados = Grupo::where('semestre_id', $periodo->id)->where('activo', true)->distinct()->orderBy('grado')->pluck('grado');
        $grado = $grados->contains($request->integer('grado')) ? $request->integer('grado') : $grados->first();
        $pendientes = $request->query('ver') !== 'todas';

        $cargas = $grado ? $this->asignador->cargas($periodo, $grado, $pendientes) : collect();
        $cargas = $cargas->map(fn ($c) => $c + [
            'candidatos' => $this->asignador->candidatos($periodo, $c['grupo'], $c['materia'], $c['clases']),
        ]);

        return view('horarios.asignar', [
            'periodo' => $periodo,
            'grados' => $grados,
            'grado' => $grado,
            'pendientes' => $pendientes,
            'cargas' => $cargas,
            'faltan' => Clase::where('semestre_id', $periodo->id)->whereNull('docente_id')->count(),
            'total' => Clase::where('semestre_id', $periodo->id)->count(),
            // El botón "Sugerir" solo sale si a este semestre le faltan docentes
            'faltanDelGrado' => $grado ? Clase::where('semestre_id', $periodo->id)->whereNull('docente_id')
                ->whereHas('grupo', fn ($g) => $g->where('grado', $grado))->count() : 0,
        ]);
    }

    public function guardar(Request $request)
    {
        $periodo = Semestre::activo();
        $datos = $request->validate([
            'grupo_id' => ['required', 'exists:grupos,id'],
            'materia_id' => ['required', 'exists:materias,id'],
            'docente_id' => ['nullable', 'exists:docentes,id'],
        ]);

        $clases = Clase::where('semestre_id', $periodo?->id)->where('grupo_id', $datos['grupo_id'])
            ->where('materia_id', $datos['materia_id'])->get();
        $docente = empty($datos['docente_id']) ? null : Docente::find($datos['docente_id']);
        $nombre = Grupo::find($datos['grupo_id'])->nombre . ' · ' . Materia::find($datos['materia_id'])->nombre;

        if ($clases->isEmpty()) {
            return back()->withErrors(['docente_id' => "{$nombre} no tiene horas en el horario."]);
        }

        $causas = $this->asignador->asignar($clases, $docente);

        if ($causas) {
            return back()->withErrors(['docente_id' => "No se asignó a {$docente?->nombre_completo} en {$nombre}: " . implode(' ', $causas)]);
        }

        return back()->with('estado', $docente
            ? "{$docente->nombre_completo} da {$nombre} ({$clases->count()} h)."
            : "{$nombre} quedó sin docente.");
    }

    /** Llena las que faltan con la mejor opción; la administración revisa y cambia lo que quiera */
    public function sugerir(Request $request)
    {
        $periodo = Semestre::activo();
        $grado = $request->integer('grado') ?: null;
        $r = $this->asignador->sugerir($periodo, $grado);

        $mensaje = "Se asignaron {$r['hechas']} materias con el docente que tiene más horas libres. Revisa y cambia lo que quieras.";

        return back()->with('estado', $mensaje)->with('sin_candidato', $r['sin_candidato']);
    }
}
