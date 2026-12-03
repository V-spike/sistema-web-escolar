<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Un PERIODO escolar (la tabla se llama "semestres" por historia).
 * Solo hay dos tipos y cada uno lleva siempre los mismos grados.
 */
class Semestre extends Model
{
    /** tipo => [texto para la persona, grados que se cursan] */
    public const TIPOS = [
        'impar' => ['texto' => 'Agosto–enero (1.º, 3.º y 5.º)', 'grados' => [1, 3, 5]],
        'par' => ['texto' => 'Febrero–julio (2.º, 4.º y 6.º)', 'grados' => [2, 4, 6]],
    ];

    protected $fillable = ['nombre', 'tipo', 'fecha_inicio', 'fecha_fin', 'activo'];

    protected function casts(): array
    {
        // Las fechas como date para poder usar ->format() e ->isPast() en las vistas
        return [
            'fecha_inicio' => 'date',
            'fecha_fin' => 'date',
            'activo' => 'boolean',
        ];
    }

    /**
     * El periodo activo, o null si todavía no hay ninguno.
     * Uso: Semestre::activo()
     */
    public static function activo(): ?Semestre
    {
        return static::where('activo', true)->first();
    }

    /** Grados que se cursan en este periodo: [1, 3, 5] o [2, 4, 6] */
    public function grados(): array
    {
        return self::TIPOS[$this->tipo ?? 'impar']['grados'];
    }

    public function admiteGrado(int $grado): bool
    {
        return in_array($grado, $this->grados(), true);
    }

    /** "1.º, 3.º y 5.º" */
    public function getGradosTextoAttribute(): string
    {
        $g = array_map(fn ($n) => "{$n}.º", $this->grados());

        return implode(', ', array_slice($g, 0, -1)) . ' y ' . end($g);
    }

    public function getTipoTextoAttribute(): string
    {
        return self::TIPOS[$this->tipo ?? 'impar']['texto'];
    }

    public function grupos(): HasMany
    {
        return $this->hasMany(Grupo::class);
    }
}
