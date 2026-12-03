<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Examen de R de un alumno en una materia que reprobó */
class ExamenR extends Model
{
    protected $table = 'examenes_r';

    protected $fillable = ['semestre_id', 'alumno_id', 'materia_id', 'calificacion'];

    public function alumno(): BelongsTo
    {
        return $this->belongsTo(User::class, 'alumno_id');
    }

    public function materia(): BelongsTo
    {
        return $this->belongsTo(Materia::class);
    }

    /** null = no ha presentado; true/false = aprobó o no el R */
    public function getAproboAttribute(): ?bool
    {
        $n = Calificacion::comoNumero($this->calificacion);

        return $n === null ? null : $n >= config('escolar.aprobatoria');
    }
}
