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
        'activo',
    ];

    protected function casts(): array
    {
        return [
            'activo' => 'boolean',
            'horas_plaza' => 'integer',
            'horas_frente_grupo' => 'integer',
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

    /** "Acosta Rebolledo Isaí Rubén" */
    public function getNombreCompletoAttribute(): string
    {
        return trim("{$this->apellido_paterno} {$this->apellido_materno} {$this->nombre}");
    }
}
