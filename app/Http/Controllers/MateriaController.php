<?php

namespace App\Http\Controllers;

use App\Models\Materia;
use App\Horarios\Guardas;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class MateriaController extends Controller
{
    /**
     * Plan de estudios: las materias ordenadas por semestre y área.
     * Con ?semestre=3 se ve solo un semestre.
     */
    public function index(Request $request)
    {
        $semestre = $request->integer('semestre');
        $materias = Materia::when($semestre >= 1 && $semestre <= 6, fn ($q) => $q->where('semestre', $semestre))
            ->orderByDesc('activo')->orderBy('semestre')->orderByRaw('area is not null')->orderBy('area')->orderBy('nombre')
            ->get();

        return view('materias.index', ['materias' => $materias, 'semestre' => $semestre]);
    }

    public function create()
    {
        return view('materias.crear');
    }

    public function store(Request $request)
    {
        $datos = $request->validate([
            'clave' => ['required', 'string', 'max:20', 'unique:materias,clave'],
            'nombre' => ['required', 'string', 'max:100'],
            'horas_semana' => ['required', 'integer', 'between:1,48'],
            'clave_corta' => ['required', 'string', 'max:10'],
            'semestre' => ['required', 'integer', 'between:1,6'],
            'tipo' => ['required', Rule::in(array_keys(Materia::TIPOS))],
            'area' => ['nullable', Rule::in(array_keys(config('escolar.areas')))],
        ], $this->mensajes());

        if ($causa = $this->areaFueraDeGrado($datos)) {
            return back()->withInput()->withErrors(['area' => $causa]);
        }

        Materia::create($datos);

        return redirect()->route('materias.index')->with('estado', 'Materia registrada');
    }

    public function edit(Materia $materia)
    {
        return view('materias.editar', ['materia' => $materia]);
    }

    public function update(Request $request, Materia $materia)
    {
        $datos = $request->validate([
            'clave' => ['required', 'string', 'max:20', Rule::unique('materias', 'clave')->ignore($materia->id)],
            'nombre' => ['required', 'string', 'max:100'],
            'horas_semana' => ['required', 'integer', 'between:1,48'],
            'clave_corta' => ['required', 'string', 'max:10'],
            'semestre' => ['required', 'integer', 'between:1,6'],
            'tipo' => ['required', Rule::in(array_keys(Materia::TIPOS))],
            'area' => ['nullable', Rule::in(array_keys(config('escolar.areas')))],
        ], $this->mensajes());

        if ($causa = $this->areaFueraDeGrado($datos)) {
            return back()->withInput()->withErrors(['area' => $causa]);
        }

        if ($causa = Guardas::cambioMateria($materia, (int) $datos['semestre'], $datos['tipo'], (int) $datos['horas_semana'])) {
            return back()->withInput()->withErrors(['horas_semana' => $causa]);
        }

        $materia->update($datos);

        return redirect()->route('materias.index')->with('estado', 'Materia actualizada');
    }

    public function cambiarEstado(Materia $materia)
    {
        if ($materia->activo && $causa = Guardas::bajaMateria($materia)) {
            return redirect()->route('materias.index')->withErrors(['estado' => $causa]);
        }

        $materia->activo = !$materia->activo;
        $materia->save();

        $mensaje = $materia->activo ? 'Materia reactivada' : 'Materia dada de baja';

        return redirect()->route('materias.index')->with('estado', $mensaje);
    }

    /** Solo 5.º y 6.º llevan materias de especialidad */
    private function areaFueraDeGrado(array $datos): ?string
    {
        if (! empty($datos['area']) && ! in_array((int) $datos['semestre'], config('escolar.grados_con_area'), true)) {
            return 'Solo las materias de 5.º y 6.º pueden ser de un área de especialidad.';
        }

        return null;
    }

    private function mensajes(): array
    {
        return ['area.in' => 'Elige un área de la lista.'];
    }
}
