<?php

namespace App\Http\Controllers;

use App\Horarios\Hora;
use App\Models\Clase;
use App\Models\Docente;
use App\Models\Jornada;
use App\Models\Semestre;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Corrección del profe: el docente llena sus propios datos (personales, formación y cuántas
 * horas da frente a grupo y en qué ocupa la descarga). La administración ya no los captura.
 */
class MisDatosController extends Controller
{
    public function edit()
    {
        $docente = $this->docente();

        return view('docentes.mis-datos', [
            'docente' => $docente,
            'asignadas' => $this->horasAsignadas($docente),
        ]);
    }

    public function update(Request $request)
    {
        $docente = $this->docente();

        foreach (['curp', 'rfc'] as $campo) {
            if ($request->filled($campo)) {
                $request->merge([$campo => strtoupper(trim($request->input($campo)))]);
            }
        }

        $datos = $request->validate([
            'curp' => ['required', 'string', 'size:18', Rule::unique('docentes', 'curp')->ignore($docente->id)],
            'rfc' => ['required', 'string', 'between:12,13'],
            'telefono' => ['required', 'string', 'max:20'],
            'correo' => ['nullable', 'email', 'max:100'],
            'cedula' => ['nullable', 'string', 'max:20'],
            'licenciatura' => ['nullable', 'string', 'max:150'],
            'especialidad' => ['nullable', 'string', 'max:150'],
            'maestria' => ['nullable', 'string', 'max:150'],
            'doctorado' => ['nullable', 'string', 'max:150'],
            'horas_frente_grupo' => ['required', 'integer', 'min:0', 'max:' . $docente->horas_plaza],
            'descarga' => [
                Rule::requiredIf(fn () => (int) $request->input('horas_frente_grupo') < $docente->horas_plaza),
                'nullable', 'string', 'max:255',
            ],
        ], [
            'curp.size' => 'La CURP tiene 18 caracteres.',
            'rfc.between' => 'El RFC tiene 12 o 13 caracteres.',
            'horas_frente_grupo.max' => "No puede pasar de tu plaza ({$docente->horas_plaza} h).",
            'descarga.required' => 'Escribe en qué ocupas tus horas de descarga (oficina, administrativas, etc.).',
        ], [
            'horas_frente_grupo' => 'horas frente a grupo',
        ]);

        // No puede bajar de las horas que ya tiene en el horario
        $asignadas = $this->horasAsignadas($docente);
        if ($datos['horas_frente_grupo'] < $asignadas) {
            return back()->withInput()->withErrors([
                'horas_frente_grupo' => "Ya tienes {$asignadas} h de clase en el horario. Pide a la administración que te quite clases antes de bajar tus horas.",
            ]);
        }

        $cambiaronHoras = (int) $datos['horas_frente_grupo'] !== (int) $docente->horas_frente_grupo
            || ($datos['descarga'] ?? null) !== $docente->descarga;
        $docente->update($datos);
        if ($cambiaronHoras) {
            $docente->quitarCotejo();   // sus horas salen en el formato firmado
        }

        return redirect()->route('mis-datos')->with('estado', 'Tus datos quedaron guardados.');
    }

    private function docente(): Docente
    {
        $docente = auth()->user()->docente;
        abort_unless($docente, 403, 'Tu cuenta no está ligada a un registro de docente. Pídeselo a la administración.');

        return $docente;
    }

    private function horasAsignadas(Docente $docente): float
    {
        $periodo = Semestre::activo();
        $minutos = $periodo ? Clase::where('semestre_id', $periodo->id)->where('docente_id', $docente->id)->get()->sum->minutos : 0;

        return round($minutos / max(1, Jornada::actual()->minutos_por_hora), 1);
    }
}
