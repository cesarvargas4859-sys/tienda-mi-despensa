<?php
declare(strict_types=1);

/**
 * Error esperado que se puede mostrar al usuario (por ejemplo, intentar
 * eliminar al último administrador). $campo indica el campo afectado, si aplica.
 */
final class ReglaNegocioException extends RuntimeException
{
    public function __construct(string $mensaje, public readonly ?string $campo = null)
    {
        parent::__construct($mensaje);
    }
}
