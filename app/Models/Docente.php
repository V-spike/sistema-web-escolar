<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Docente extends Model
{
    protected $fillable = [
        'user_id',
        'numero_personal',
        'nombre',
        'apellido_paterno',
        'apellido_materno',
        'curp',
        'rfc',
        'telefono',
        'correo',
        'categoria',
        'sindicato',
        'licenciatura',
        'especialidad',
        'maestria',
        'doctorado',
        'cedula',
        'horas_plaza',
        'horas_frente_grupo',
        'descarga',
        'disponibilidad_cotejada_at',
        'cotejada_por',
        'activo',
    ];

    protected function casts(): array
    {
        return [
            'activo' => 'boolean',
            'horas_plaza' => 'integer',
            'horas_frente_grupo' => 'integer',
            'disponibilidad_cotejada_at' => 'datetime',
        ];
    }

    public function materias(): BelongsToMany
    {
        return $this->belongsToMany(Materia::class);
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function disponibilidades(): HasMany
    {
        return $this->hasMany(Disponibilidad::class);
    }

    public function clases(): HasMany
    {
        return $this->hasMany(Clase::class);
    }

    /**
     * Horas que puede dar clase a la semana: las que capturó frente a grupo,
     * o toda la plaza si todavía no las captura.
     */
    public function getHorasClaseAttribute(): int
    {
        return $this->horas_frente_grupo ?? $this->horas_plaza;
    }

    /** Horas de descarga (oficina, administrativas…): plaza − frente a grupo */
    public function getHorasDescargaAttribute(): int
    {
        return max(0, $this->horas_plaza - $this->horas_clase);
    }

    /** sin_capturar, por_cotejar o cotejada (para la lista de docentes) */
    public function getEstadoDisponibilidadAttribute(): string
    {
        $tiene = $this->disponibilidades_count ?? $this->disponibilidades()->count();
        if (! $tiene) {
            return 'sin_capturar';
        }

        return $this->disponibilidad_cotejada_at ? 'cotejada' : 'por_cotejar';
    }

    /** Si el docente cambia algo de lo que firmó, la administración lo vuelve a cotejar */
    public function quitarCotejo(): void
    {
        if ($this->disponibilidad_cotejada_at) {
            $this->update(['disponibilidad_cotejada_at' => null, 'cotejada_por' => null]);
        }
    }

    /** "Acosta Rebolledo Isaí Rubén" */
    public function getNombreCompletoAttribute(): string
    {
        return trim("{$this->apellido_paterno} {$this->apellido_materno} {$this->nombre}");
    }
}
