<?php

namespace App\Http\Controllers;

use App\Models\Grupo;
use App\Models\Semestre;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Periodos escolares. Solo hay dos tipos: impar (1.º, 3.º y 5.º) y par (2.º, 4.º y 6.º).
 * Al crear un periodo, el sistema puede armar solo sus grupos a partir del periodo anterior.
 */
class SemestreController extends Controller
{
    public function index()
    {
        // Del más nuevo al más viejo; los terminados se quedan como historial
        $semestres = Semestre::withCount('grupos')->orderByDesc('fecha_inicio')->get();

        return view('semestres.index', ['semestres' => $semestres]);
    }

    public function create()
    {
        $anterior = Semestre::orderByDesc('fecha_inicio')->first();

        return view('semestres.crear', [
            'anterior' => $anterior,
            // Si el último fue impar, lo normal es que sigue el par, y al revés
            'tipoSugerido' => $anterior?->tipo === 'impar' ? 'par' : 'impar',
        ]);
    }

    public function store(Request $request)
    {
        $datos = $request->validate($this->reglas(), $this->mensajes());
        $anterior = Semestre::orderByDesc('fecha_inicio')->first();

        $creados = DB::transaction(function () use ($datos, $request, $anterior) {
            $periodo = Semestre::create($datos);

            return $request->boolean('copiar_grupos') && $anterior
                ? $this->armarGrupos($periodo, $anterior)
                : 0;
        });

        $mensaje = 'Periodo registrado' . ($creados ? " con {$creados} grupos armados a partir de {$anterior->nombre}" : '');

        return redirect()->route('semestres.index')->with('estado', $mensaje);
    }

    public function edit(Semestre $semestre)
    {
        return view('semestres.editar', ['semestre' => $semestre]);
    }

    public function update(Request $request, Semestre $semestre)
    {
        $datos = $request->validate($this->reglas($semestre), $this->mensajes());

        // No se puede cambiar a par/impar si ya tiene grupos de otros grados
        if ($datos['tipo'] !== $semestre->tipo && $semestre->grupos()->exists()) {
            return back()->withInput()->withErrors([
                'tipo' => "No puedes cambiar el tipo: el periodo ya tiene grupos de {$semestre->grados_texto}.",
            ]);
        }

        $semestre->update($datos);

        return redirect()->route('semestres.index')->with('estado', 'Periodo actualizado');
    }

    /**
     * Deja activo solo a este periodo. Las dos actualizaciones van juntas o ninguna.
     */
    public function activar(Semestre $semestre)
    {
        DB::transaction(function () use ($semestre) {
            Semestre::where('activo', true)->update(['activo' => false]);
            $semestre->update(['activo' => true]);
        });

        return redirect()->route('semestres.index')->with('estado', "Ahora el periodo activo es {$semestre->nombre}");
    }

    /**
     * Grupos del periodo nuevo a partir del anterior, para que la administración no los capture uno por uno.
     * Cada grado toma las letras, salón, capacidad y área del grado anterior (2.º A sale de 1.º A).
     * 1.º es de nuevo ingreso: toma las letras del 1.º o 2.º más reciente.
     */
    private function armarGrupos(Semestre $periodo, Semestre $anterior): int
    {
        $previos = Grupo::where('semestre_id', $anterior->id)->where('activo', true)->get();
        $creados = 0;

        foreach ($periodo->grados() as $grado) {
            $base = $grado === 1
                ? ($previos->where('grado', 1)->isNotEmpty() ? $previos->where('grado', 1) : $previos->where('grado', 2))
                : $previos->where('grado', $grado - 1);

            foreach ($base->sortBy('letra') as $g) {
                Grupo::firstOrCreate(
                    ['semestre_id' => $periodo->id, 'grado' => $grado, 'letra' => $g->letra],
                    [
                        'aula_id' => $g->aula_id,
                        'capacidad' => $g->capacidad,
                        // El área de especialidad solo aplica en 5.º y 6.º
                        'area' => $grado >= 5 ? $g->area : null,
                        'activo' => true,
                    ]
                );
                $creados++;
            }
        }

        return $creados;
    }

    /**
     * Las mismas reglas para crear y editar. Al editar, el nombre único ignora al propio periodo.
     */
    private function reglas(?Semestre $semestre = null): array
    {
        $unico = Rule::unique('semestres', 'nombre');
        if ($semestre) {
            $unico->ignore($semestre->id);
        }

        return [
            'nombre' => ['required', 'string', 'max:50', $unico],
            'tipo' => ['required', Rule::in(array_keys(Semestre::TIPOS))],
            'fecha_inicio' => ['required', 'date'],
            'fecha_fin' => ['required', 'date', 'after:fecha_inicio'],
        ];
    }

    private function mensajes(): array
    {
        return [
            'nombre.unique' => 'Ya existe un periodo con ese nombre.',
            'tipo.required' => 'Elige si el periodo es de agosto–enero o de febrero–julio.',
            'fecha_fin.after' => 'La fecha de fin debe ser posterior a la fecha de inicio.',
        ];
    }
}
