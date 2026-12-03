<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Grupo extends Model
{
    protected $fillable = [
        'semestre_id',
        'grado',
        'letra',
        'aula_id',
        'capacidad',
        'area',
        'activo',
    ];

    protected function casts(): array
    {
        return [
            'grado' => 'integer',
            'capacidad' => 'integer',
            'activo' => 'boolean',
        ];
    }

    public function semestre(): BelongsTo
    {
        return $this->belongsTo(Semestre::class);
    }

    public function aula(): BelongsTo
    {
        return $this->belongsTo(Aula::class);
    }

    public function clases(): HasMany
    {
        return $this->hasMany(Clase::class);
    }

    public function alumnos(): HasMany
    {
        return $this->hasMany(User::class)->where('rol', 'alumno');
    }

    /** Materias que le tocan según el plan (comunes + su área), sin capturarlas a mano */
    public function materiasDelPlan()
    {
        return Materia::delPlan($this)->orderByDesc('horas_semana')->orderBy('nombre')->get();
    }

    /** "Exactas" o null */
    public function getAreaTextoAttribute(): ?string
    {
        return $this->area ? (config('escolar.areas')[$this->area] ?? $this->area) : null;
    }

    /** "1.º A" */
    public function getNombreAttribute(): string
    {
        return "{$this->grado}.º {$this->letra}";
    }
}
