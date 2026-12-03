<?php

namespace App\Http\Controllers;

use App\Calificaciones\Boleta;
use App\Models\Calificacion;
use App\Models\ExamenR;
use App\Models\Grupo;
use App\Models\Semestre;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Materias en R de un grupo. El sistema detecta solo quién reprobó (promedio final menor a 6)
 * y valida el máximo de materias en R (3). Aquí se captura la calificación del examen de R.
 */
class MateriasRController extends Controller
{
    public function index(Grupo $grupo)
    {
        $periodo = $this->periodo($grupo);

        $boletas = $grupo->alumnos()->where('activo', true)->orderBy('name')->get()
            ->map(fn ($alumno) => new Boleta($alumno, $periodo))
            ->filter(fn (Boleta $b) => $b->reprobadas !== [])
            ->values();

        return view('calificaciones.materias-r', [
            'grupo' => $grupo,
            'periodo' => $periodo,
            'boletas' => $boletas,
            'maximo' => config('escolar.maximo_r'),
        ]);
    }

    public function guardar(Request $request, Grupo $grupo)
    {
        $periodo = $this->periodo($grupo);
        $capturas = $request->input('r', []);
        $errores = [];
        $guardadas = 0;

        foreach ($grupo->alumnos()->where('activo', true)->whereIn('id', array_keys($capturas))->get() as $alumno) {
            $boleta = new Boleta($alumno, $periodo);

            foreach ($capturas[$alumno->id] as $materiaId => $valor) {
                $materia = collect($boleta->reprobadas)->firstWhere('id', (int) $materiaId);

                // Solo se captura R de una materia que de verdad reprobó, y si no pasó del máximo
                if (! $materia) {
                    $errores[] = "{$alumno->name} no tiene esa materia en R.";
                    continue;
                }
                if ($boleta->excedeR) {
                    $errores[] = "{$alumno->name} reprobó " . count($boleta->reprobadas) . ' materias: pasa del máximo de '
                        . config('escolar.maximo_r') . ' en R y no puede presentar R.';
                    continue;
                }

                $valor = trim((string) $valor);
                $normal = $valor === '' ? null : Calificacion::normalizar($valor, $materia);
                if ($valor !== '' && $normal === null) {
                    $errores[] = "Calificación no válida para {$alumno->name} en {$materia->nombre}: «{$valor}». Usa de 5 a 10 o NP.";
                    continue;
                }

                ExamenR::updateOrCreate(
                    ['semestre_id' => $periodo->id, 'alumno_id' => $alumno->id, 'materia_id' => $materia->id],
                    ['calificacion' => $normal]
                );
                $guardadas++;
            }
        }

        if ($errores) {
            throw ValidationException::withMessages(['r' => $errores]);
        }

        return redirect()->route('materias-r.index', $grupo)->with('estado', "Se guardaron {$guardadas} calificaciones de R.");
    }

    private function periodo(Grupo $grupo): Semestre
    {
        $periodo = Semestre::activo();
        abort_unless($periodo && $grupo->semestre_id === $periodo->id, 404);

        return $periodo;
    }
}
