<?php
declare(strict_types=1);

final class ProductoModel extends Model
{
    private const CAMPOS = 'id, cod_barras, nombre, cantidad, proveedores, especificaciones,
                            fecha_caducidad, costo_compra, costo_venta, activo';

    public function listar(string $busqueda = '', bool $soloActivos = false): array
    {
        $condiciones = [];
        $parametros = [];

        if ($soloActivos) {
            $condiciones[] = 'activo = 1';
        }
        if ($busqueda !== '') {
            $condiciones[] = '(cod_barras LIKE ? OR nombre LIKE ? OR proveedores LIKE ? OR especificaciones LIKE ?)';
            $parametros = array_fill(0, 4, $this->patronLike($busqueda));
        }

        $sql = 'SELECT ' . self::CAMPOS . ' FROM productos';
        if ($condiciones) {
            $sql .= ' WHERE ' . implode(' AND ', $condiciones);
        }

        return $this->todos($sql . ' ORDER BY nombre', $parametros);
    }

    public function buscarPorId(int $id): ?array
    {
        return $this->uno('SELECT ' . self::CAMPOS . ' FROM productos WHERE id = ?', [$id]);
    }

    public function existeCodigo(string $codigo, ?int $exceptoId = null): bool
    {
        return $this->uno(
            'SELECT id FROM productos WHERE cod_barras = ? AND id <> ?',
            [$codigo, $exceptoId ?? 0]
        ) !== null;
    }

    public function crear(array $d): int
    {
        try {
            $this->ejecutar(
                'INSERT INTO productos (cod_barras, nombre, cantidad, proveedores, especificaciones,
                                        fecha_caducidad, costo_compra, costo_venta, activo)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1)',
                [$d['cod_barras'], $d['nombre'], $d['cantidad'], $d['proveedores'], $d['especificaciones'],
                 $d['fecha_caducidad'], $d['costo_compra'], $d['costo_venta']]
            );
            return (int) $this->db->lastInsertId();
        } catch (PDOException $e) {
            throw $this->traducirDuplicado($e);
        }
    }

    public function actualizar(int $id, array $d): void
    {
        try {
            $filas = $this->ejecutar(
                'UPDATE productos SET cod_barras = ?, nombre = ?, cantidad = ?, proveedores = ?,
                        especificaciones = ?, fecha_caducidad = ?, costo_compra = ?, costo_venta = ?, activo = ?
                  WHERE id = ?',
                [$d['cod_barras'], $d['nombre'], $d['cantidad'], $d['proveedores'], $d['especificaciones'],
                 $d['fecha_caducidad'], $d['costo_compra'], $d['costo_venta'], $d['activo'], $id]
            );
        } catch (PDOException $e) {
            throw $this->traducirDuplicado($e);
        }

        // rowCount es 0 también cuando no hubo cambios, por eso se confirma que exista.
        if ($filas === 0 && $this->buscarPorId($id) === null) {
            throw new ReglaNegocioException('El producto ya no existe.');
        }
    }

    /** @return string 'eliminado' o 'desactivado' (si tiene registros relacionados). */
    public function eliminar(int $id): string
    {
        return $this->enTransaccion(function () use ($id) {
            if ($this->uno('SELECT id FROM productos WHERE id = ? FOR UPDATE', [$id]) === null) {
                throw new ReglaNegocioException('El producto ya no existe.');
            }
            return $this->eliminarODesactivar('productos', $id);
        });
    }

    private function traducirDuplicado(PDOException $e): Throwable
    {
        return $this->codigoError($e) === self::ERROR_DUPLICADO
            ? new ReglaNegocioException('Ya existe un producto con ese código de barras.', 'cod_barras')
            : $e;
    }
}
