<?php

namespace App\Horarios;

use App\Models\Grupo;
use App\Models\Materia;
use Illuminate\Support\Collection;

/** Lo que hizo el generador, para explicárselo a la persona */
class ResultadoGeneracion
{
    public int $grupos = 0;
    public int $clases = 0;
    public int $sinAula = 0;

    /** Grupos que no se tocaron porque ya tenían horario */
    public Collection $saltados;

    /** @var array<int, array{grupo: ?string, materia: ?string, horas: int, causa: string}> */
    public array $faltantes = [];

    public function __construct()
    {
        $this->saltados = collect();
    }

    public function falta(?Grupo $grupo, ?Materia $materia, int $horas, string $causa): void
    {
        $this->faltantes[] = ['grupo' => $grupo?->nombre, 'materia' => $materia?->nombre, 'horas' => $horas, 'causa' => $causa];
    }

    public function completo(): bool
    {
        return $this->faltantes === [];
    }
}
