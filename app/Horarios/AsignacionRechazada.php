<?php

namespace App\Horarios;

use RuntimeException;

/** Se lanza dentro de la transacción para deshacer una asignación que choca con algo */
class AsignacionRechazada extends RuntimeException
{
    public function __construct(public array $causas)
    {
        parent::__construct(implode(' ', $causas));
    }
}
