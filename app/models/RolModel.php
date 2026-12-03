<?php
declare(strict_types=1);

final class RolModel extends Model
{
    public function buscarPorNombre(string $nombre): ?array
    {
        return $this->uno('SELECT id, nombre FROM roles WHERE nombre = ?', [$nombre]);
    }

    public function idPorNombre(string $nombre): ?int
    {
        $rol = $this->buscarPorNombre($nombre);
        return $rol === null ? null : (int) $rol['id'];
    }
}
