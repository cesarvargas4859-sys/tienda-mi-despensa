<?php
declare(strict_types=1);

/**
 * Acceso a la tabla usuarios. Ninguna consulta pública devuelve el hash de la
 * contraseña, salvo la que usa el inicio de sesión.
 */
final class UsuarioModel extends Model
{
    private const CAMPOS = 'u.id, u.usuario, u.nombre, u.correo, u.telefono, u.sexo,
                            u.rol_id, r.nombre AS rol, u.activo';

    public function buscarParaLogin(string $usuario): ?array
    {
        return $this->uno(
            'SELECT u.id, u.clave_hash, u.activo, r.nombre AS rol
               FROM usuarios u
               JOIN roles r ON r.id = u.rol_id
              WHERE u.usuario = ?',
            [$usuario]
        );
    }

    public function buscarPorId(int $id): ?array
    {
        return $this->uno(
            'SELECT ' . self::CAMPOS . ' FROM usuarios u JOIN roles r ON r.id = u.rol_id WHERE u.id = ?',
            [$id]
        );
    }

    public function listar(string $busqueda = ''): array
    {
        $sql = 'SELECT ' . self::CAMPOS . ' FROM usuarios u JOIN roles r ON r.id = u.rol_id';
        $parametros = [];

        if ($busqueda !== '') {
            $sql .= ' WHERE u.usuario LIKE ? OR u.nombre LIKE ? OR u.correo LIKE ? OR r.nombre LIKE ?';
            $parametros = array_fill(0, 4, $this->patronLike($busqueda));
        }

        return $this->todos($sql . ' ORDER BY u.usuario', $parametros);
    }

    public function listarClientesActivos(): array
    {
        return $this->todos(
            'SELECT u.id, u.usuario, u.nombre
               FROM usuarios u
               JOIN roles r ON r.id = u.rol_id
              WHERE r.nombre = ? AND u.activo = 1
              ORDER BY u.nombre',
            [Permisos::CLIENTE]
        );
    }

    public function existeUsuario(string $usuario, ?int $exceptoId = null): bool
    {
        return $this->existe('usuario', $usuario, $exceptoId);
    }

    public function existeCorreo(string $correo, ?int $exceptoId = null): bool
    {
        return $this->existe('correo', $correo, $exceptoId);
    }

    private function existe(string $campo, string $valor, ?int $exceptoId): bool
    {
        return $this->uno(
            "SELECT id FROM usuarios WHERE $campo = ? AND id <> ?",
            [$valor, $exceptoId ?? 0]
        ) !== null;
    }

    /** @param array $d usuario, nombre, correo, telefono, sexo, rol_id */
    public function crear(array $d, string $claveHash): int
    {
        try {
            $this->ejecutar(
                'INSERT INTO usuarios (usuario, nombre, clave_hash, correo, telefono, sexo, rol_id, activo)
                 VALUES (?, ?, ?, ?, ?, ?, ?, 1)',
                [$d['usuario'], $d['nombre'], $claveHash, $d['correo'], $d['telefono'], $d['sexo'], $d['rol_id']]
            );
            return (int) $this->db->lastInsertId();
        } catch (PDOException $e) {
            throw $this->traducirDuplicado($e);
        }
    }

    /**
     * Actualiza el usuario. Si $claveHash es null se conserva la contraseña.
     * Todo ocurre en una transacción para que la regla del último
     * administrador no se rompa con operaciones simultáneas.
     */
    public function actualizar(int $id, array $d, ?string $claveHash): void
    {
        try {
            $this->enTransaccion(function () use ($id, $d, $claveHash) {
                $actual = $this->bloquear($id);
                $this->verificarQuedaAdministrador($actual, (int) $d['rol_id'], (int) $d['activo']);

                $sql = 'UPDATE usuarios SET usuario = ?, nombre = ?, correo = ?, telefono = ?,
                               sexo = ?, rol_id = ?, activo = ?';
                $parametros = [$d['usuario'], $d['nombre'], $d['correo'], $d['telefono'],
                               $d['sexo'], $d['rol_id'], $d['activo']];

                if ($claveHash !== null) {
                    $sql .= ', clave_hash = ?';
                    $parametros[] = $claveHash;
                }

                $parametros[] = $id;
                $this->ejecutar($sql . ' WHERE id = ?', $parametros);
            });
        } catch (PDOException $e) {
            throw $this->traducirDuplicado($e);
        }
    }

    /** @return string 'eliminado' o 'desactivado' (si tiene registros relacionados). */
    public function eliminar(int $id): string
    {
        return $this->enTransaccion(function () use ($id) {
            $actual = $this->bloquear($id);
            $this->verificarQuedaAdministrador($actual, null, 0);
            return $this->eliminarODesactivar('usuarios', $id);
        });
    }

    public function actualizarHash(int $id, string $claveHash): void
    {
        $this->ejecutar('UPDATE usuarios SET clave_hash = ? WHERE id = ?', [$claveHash, $id]);
    }

    private function bloquear(int $id): array
    {
        $fila = $this->uno('SELECT id, rol_id, activo FROM usuarios WHERE id = ? FOR UPDATE', [$id]);
        if ($fila === null) {
            throw new ReglaNegocioException('El usuario ya no existe.');
        }
        return $fila;
    }

    /** Impide que el sistema se quede sin ningún administrador activo. */
    private function verificarQuedaAdministrador(array $actual, ?int $nuevoRolId, int $nuevoActivo): void
    {
        $idAdmin = (new RolModel())->idPorNombre(Permisos::ADMIN);

        $esAdminActivo = (int) $actual['rol_id'] === $idAdmin && (int) $actual['activo'] === 1;
        $seguiraSiendolo = $nuevoRolId === $idAdmin && $nuevoActivo === 1;

        if (!$esAdminActivo || $seguiraSiendolo) {
            return;
        }

        $otros = $this->uno(
            'SELECT COUNT(*) AS total FROM usuarios WHERE rol_id = ? AND activo = 1 AND id <> ? FOR UPDATE',
            [$idAdmin, $actual['id']]
        );

        if ((int) $otros['total'] === 0) {
            throw new ReglaNegocioException(
                'No se puede eliminar, desactivar ni quitar el rol al último administrador activo.'
            );
        }
    }

    private function traducirDuplicado(PDOException $e): Throwable
    {
        if ($this->codigoError($e) !== self::ERROR_DUPLICADO) {
            return $e;
        }
        return str_contains($e->getMessage(), 'correo')
            ? new ReglaNegocioException('Ese correo ya está registrado.', 'correo')
            : new ReglaNegocioException('Ese nombre de usuario ya está registrado.', 'usuario');
    }
}
