<?php
declare(strict_types=1);

/** Base de los modelos: acceso a la conexión y utilidades de consulta. */
abstract class Model
{
    protected const ERROR_DUPLICADO  = 1062;
    protected const ERROR_RELACIONES = 1451;

    protected PDO $db;

    public function __construct()
    {
        $this->db = Database::conexion();
    }

    protected function uno(string $sql, array $parametros = []): ?array
    {
        $consulta = $this->db->prepare($sql);
        $consulta->execute($parametros);
        $fila = $consulta->fetch();
        return $fila === false ? null : $fila;
    }

    protected function todos(string $sql, array $parametros = []): array
    {
        $consulta = $this->db->prepare($sql);
        $consulta->execute($parametros);
        return $consulta->fetchAll();
    }

    protected function ejecutar(string $sql, array $parametros = []): int
    {
        $consulta = $this->db->prepare($sql);
        $consulta->execute($parametros);
        return $consulta->rowCount();
    }

    /** Texto para LIKE con los comodines del usuario escapados. */
    protected function patronLike(string $texto): string
    {
        return '%' . addcslashes($texto, '\\%_') . '%';
    }

    protected function codigoError(PDOException $e): int
    {
        return (int) ($e->errorInfo[1] ?? 0);
    }

    /**
     * Elimina un registro. Si otras tablas lo referencian (clave foránea),
     * lo desactiva para no romper la integridad. Devuelve 'eliminado' o 'desactivado'.
     */
    protected function eliminarODesactivar(string $tabla, int $id): string
    {
        try {
            $this->ejecutar("DELETE FROM $tabla WHERE id = ?", [$id]);
            return 'eliminado';
        } catch (PDOException $e) {
            if ($this->codigoError($e) !== self::ERROR_RELACIONES) {
                throw $e;
            }
            $this->ejecutar("UPDATE $tabla SET activo = 0 WHERE id = ?", [$id]);
            return 'desactivado';
        }
    }

    protected function enTransaccion(callable $operacion)
    {
        $this->db->beginTransaction();
        try {
            $resultado = $operacion();
            $this->db->commit();
            return $resultado;
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }
}
