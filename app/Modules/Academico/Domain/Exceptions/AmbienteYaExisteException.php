<?php

declare(strict_types=1);

namespace App\Modules\Academico\Domain\Exceptions;

use RuntimeException;

/**
 * Ya hay un ambiente con ese nombre (sin distinguir mayúsculas ni tildes).
 */
final class AmbienteYaExisteException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('Ya existe un ambiente con ese nombre.');
    }
}
