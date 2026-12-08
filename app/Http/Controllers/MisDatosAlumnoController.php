<?php

namespace App\Http\Controllers;

use App\Models\DatosAlumno;
use App\Models\Semestre;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * El alumno captura sus propios datos, igual que el docente en "Mis datos":
 *   1) llena el formulario y marca que sus datos son verídicos,
 *   2) imprime su formato, lo firma (con su padre, madre o tutor) y lo entrega,
 *   3) la administración lo coteja con lo que ella dio de alta.
 * En 5.º y 6.º además elige su área de especialidad.
 */
class MisDatosAlumnoController extends Controller
{
    public function edit()
    {
        $alumno = auth()->user()->load('grupo', 'datosAlumno');

        return view('alumnos.mis-datos', [
            'alumno' => $alumno,
            'datos' => $alumno->datosAlumno,
            'conArea' => DatosAlumno::gradoConArea($alumno->grupo),
        ]);
    }

    public function update(Request $request)
    {
        $alumno = auth()->user()->load('grupo');
        $conArea = DatosAlumno::gradoConArea($alumno->grupo);

        $request->merge(['curp' => strtoupper(trim((string) $request->input('curp')))]);

        $datos = $request->validate([
            'nombre' => ['required', 'string', 'max:150'],
            'curp' => ['required', 'regex:/^[A-Z]{4}\d{6}[HM][A-Z]{5}[A-Z0-9]\d$/'],
            'fecha_nacimiento' => ['required', 'date', 'before:today'],
            'telefono' => ['required', 'string', 'max:20'],
            'domicilio' => ['required', 'string', 'max:200'],
            'tutor_nombre' => ['required', 'string', 'max:150'],
            'tutor_telefono' => ['required', 'string', 'max:20'],
            'area' => $conArea
                ? ['required', Rule::in(array_keys(config('escolar.areas')))]
                : ['prohibited'],
            'acepto' => ['accepted'],
        ], [
            'curp.regex' => 'La CURP no tiene la forma correcta (18 caracteres).',
            'area.required' => 'Elige tu área de especialidad.',
            'area.prohibited' => 'Solo 5.º y 6.º eligen área.',
            'acepto.accepted' => 'Debes declarar que tus datos son verídicos para guardarlos.',
        ]);
        unset($datos['acepto']);

        $registro = $alumno->datosAlumno()->firstOrNew();
        $registro->fill($datos + ['area' => null]);

        // Si cambia algo después de cotejado, hay que volver a imprimir, firmar y cotejar
        if ($registro->exists && $registro->isDirty()) {
            $registro->cotejado_at = null;
            $registro->cotejado_por = null;
        }
        $registro->acepto_veracidad_at = now();
        $registro->save();

        return redirect()->route('alumno.mis-datos')
            ->with('estado', 'Tus datos quedaron guardados. Imprime tu formato, fírmalo y entrégalo en la dirección.');
    }

    public function formatoMio()
    {
        return $this->formato(auth()->user(), true);
    }

    /** Formato imprimible: lo usan el alumno (el suyo) y la administración (el de cualquiera) */
    public static function formato(User $alumno, bool $propio = false)
    {
        $alumno->load('grupo', 'datosAlumno');

        return view('alumnos.formato-datos', [
            'alumno' => $alumno,
            'datos' => $alumno->datosAlumno,
            'conArea' => DatosAlumno::gradoConArea($alumno->grupo),
            'periodo' => Semestre::activo(),
            'propio' => $propio,
        ]);
    }
}
