<?php

namespace App\Http\Controllers;

use App\Models\Docente;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Corrección del profe: el docente llena sus propios datos personales y su formación.
 * Sus horas (frente a grupo y descarga) van en "Mi disponibilidad", paso 1.
 */
class MisDatosController extends Controller
{
    public function edit()
    {
        $docente = $this->docente();

        return view('docentes.mis-datos', ['docente' => $docente]);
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
        ], [
            'curp.size' => 'La CURP tiene 18 caracteres.',
            'rfc.between' => 'El RFC tiene 12 o 13 caracteres.',
        ]);

        $docente->update($datos);

        return redirect()->route('mis-datos')->with('estado', 'Tus datos quedaron guardados.');
    }

    private function docente(): Docente
    {
        $docente = auth()->user()->docente;
        abort_unless($docente, 403, 'Tu cuenta no está ligada a un registro de docente. Pídeselo a la administración.');

        return $docente;
    }
}
