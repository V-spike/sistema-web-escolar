<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Materia extends Model
{
    /**
     * Tipos de materia. Los que llevan calificación en la boleta son "normal" (de 5 a 10)
     * y "acreditable" (A o N/A, como Currículum Ampliado).
     */
    public const TIPOS = [
        'normal' => 'Normal',
        'acreditable' => 'Se acredita (A o N/A)',
        'extendido' => 'Formación fundamental extendida',
        'tutoria' => 'Tutoría',
    ];

    /** Tipos que aparecen en la boleta */
    public const EN_BOLETA = ['normal', 'acreditable'];

    protected $fillable = [
    'clave',
    'clave_corta',
    'nombre',
    'semestre',
    'area',
    'horas_semana',
    'tipo',
    'activo',
    ];

    protected function casts(): array
    {
        return [
        'activo' => 'boolean',
        'semestre' => 'integer',
        'horas_semana' => 'integer',
        ];
    }

    /**
     * Materias que lleva un grupo según el plan: las de su semestre sin área (comunes)
     * más las de su área de especialidad (solo 5.º y 6.º). Así no se cargan grupo por grupo.
     * Uso: Materia::delPlan($grupo)->get()
     */
    public function scopeDelPlan(Builder $query, Grupo $grupo): Builder
    {
        return $query->where('activo', true)
            ->where('semestre', $grupo->grado)
            ->where(fn ($q) => $q->whereNull('area')->when($grupo->area, fn ($q) => $q->orWhere('area', $grupo->area)));
    }

    /** ¿Esta materia le toca a ese grupo? */
    public function esDelPlanDe(Grupo $grupo): bool
    {
        return (int) $this->semestre === (int) $grupo->grado
            && ($this->area === null || $this->area === $grupo->area);
    }

    /** "Exactas" o null */
    public function getAreaTextoAttribute(): ?string
    {
        return $this->area ? (config('escolar.areas')[$this->area] ?? $this->area) : null;
    }

    public function docentes(): BelongsToMany
    {
    return $this->belongsToMany(Docente::class);
    }

}
