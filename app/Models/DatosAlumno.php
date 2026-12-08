<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Los datos que el alumno captura de sí mismo desde su panel ("Mis datos").
 * La administración los coteja con lo que ella dio de alta en la cuenta.
 */
class DatosAlumno extends Model
{
    protected $table = 'datos_alumno';

    protected $fillable = [
        'user_id', 'nombre', 'curp', 'fecha_nacimiento', 'telefono', 'domicilio',
        'tutor_nombre', 'tutor_telefono', 'area', 'acepto_veracidad_at', 'cotejado_at', 'cotejado_por',
    ];

    protected function casts(): array
    {
        return [
            'fecha_nacimiento' => 'date',
            'acepto_veracidad_at' => 'datetime',
            'cotejado_at' => 'datetime',
        ];
    }

    public function alumno(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function cotejador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cotejado_por');
    }

    public function getAreaNombreAttribute(): ?string
    {
        return $this->area ? (config('escolar.areas')[$this->area] ?? $this->area) : null;
    }

    /** ¿El grado de este grupo elige área? (5.º y 6.º) */
    public static function gradoConArea(?Grupo $grupo): bool
    {
        return $grupo !== null && in_array($grupo->grado, config('escolar.grados_con_area'), true);
    }

    /**
     * Cotejo: compara lo que capturó el alumno con lo que dio de alta la administración.
     * Devuelve [campo => [administración, alumno, coincide]].
     *
     * El área: la del GRUPO es la que manda (de ella salen sus materias y su horario).
     * La que elige el alumno es su declaración; si no coincide, la administración decide:
     * lo cambia a un grupo de esa área o habla con él para corregirla.
     */
    public function cotejo(): array
    {
        $alumno = $this->alumno;
        $grupo = $alumno->grupo;

        $filas = [
            'Nombre' => [$alumno->name, $this->nombre, self::normalizar($alumno->name) === self::normalizar($this->nombre)],
            'CURP' => [$alumno->curp ?? '—', $this->curp, $alumno->curp !== null && strtoupper($alumno->curp) === strtoupper($this->curp)],
        ];

        if (self::gradoConArea($grupo)) {
            $filas['Área'] = [
                $grupo->area_texto ? $grupo->area_texto . ' (grupo ' . $grupo->nombre . ')' : 'El grupo ' . $grupo->nombre . ' no tiene área',
                $this->area_nombre ?? '—',
                $grupo->area !== null && $grupo->area === $this->area,
            ];
        }

        return $filas;
    }

    /** Campos donde no coincide (vacío = todo coincide) */
    public function diferencias(): array
    {
        return array_keys(array_filter($this->cotejo(), fn ($fila) => ! $fila[2]));
    }

    /** "Sin capturar", "Con diferencias", "Por cotejar" o "Cotejado" (para la lista de alumnos) */
    public static function estadoDe(User $alumno): string
    {
        $datos = $alumno->datosAlumno;
        $datos?->setRelation('alumno', $alumno);   // evita volver a consultar al alumno en cada fila

        return match (true) {
            $datos === null => 'Sin capturar',
            $datos->diferencias() !== [] => 'Con diferencias',
            $datos->cotejado_at === null => 'Por cotejar',
            default => 'Cotejado',
        };
    }

    /** "  garcía  López " → "GARCIA LOPEZ": para no marcar diferencia por acentos o espacios */
    public static function normalizar(?string $texto): string
    {
        $texto = mb_strtoupper(trim((string) $texto));
        $texto = strtr($texto, ['Á' => 'A', 'É' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ú' => 'U', 'Ü' => 'U']);

        return preg_replace('/\s+/', ' ', $texto);
    }
}
