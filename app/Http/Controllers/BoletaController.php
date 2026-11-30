<?php

namespace App\Http\Controllers;

use App\Calificaciones\Boleta;
use App\Models\Grupo;
use App\Models\Semestre;
use App\Models\User;

/**
 * Calificaciones del alumno y boletas para imprimir.
 * - El alumno ve sus calificaciones por materia y parcial (una tabla sencilla, no la boleta).
 * - Solo la administración (administrador y superusuario) imprime boletas: traen las
 *   calificaciones de todas las materias. Lo protege la ruta con 'rol:administrador,superusuario'.
 * La boleta usa la estructura del formato oficial y se exporta con "Imprimir / Guardar PDF".
 */
class BoletaController extends Controller
{
    /** El alumno: sus materias con la calificación de cada parcial */
    public function misCalificaciones()
    {
        $alumno = auth()->user();
        $semestre = Semestre::activo();

        return view('calificaciones.mias', [
            'boleta' => ($alumno->grupo && $semestre) ? new Boleta($alumno, $semestre) : null,
            'aviso' => $alumno->grupo ? 'Todavía no hay semestre activo.' : 'Todavía no tienes grupo asignado. Pídeselo a la administración escolar.',
        ]);
    }

    /** Boleta de un alumno */
    public function alumno(User $alumno)
    {
        abort_unless($alumno->rol === 'alumno' && $alumno->grupo, 404);
        $semestre = Semestre::activo();
        abort_unless($semestre, 404);

        return view('boletas.index', [
            'titulo' => "Boleta de {$alumno->name}",
            'boletas' => collect([new Boleta($alumno, $semestre)]),
            'aviso' => '',
        ]);
    }

    /** Todas las boletas de un grupo: al imprimir sale una por hoja */
    public function grupo(Grupo $grupo)
    {
        $semestre = Semestre::activo();
        abort_unless($semestre && $grupo->semestre_id === $semestre->id, 404);

        $boletas = $grupo->alumnos()->where('activo', true)->orderBy('name')->get()
            ->map(fn ($alumno) => new Boleta($alumno, $semestre));

        return view('boletas.index', [
            'titulo' => "Boletas de {$grupo->nombre}",
            'boletas' => $boletas,
            'aviso' => 'Este grupo no tiene alumnos activos.',
        ]);
    }
}
