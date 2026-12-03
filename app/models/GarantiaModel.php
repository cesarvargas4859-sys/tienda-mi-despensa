<?php
declare(strict_types=1);

// =============================================================================
// ARCHIVO: app/models/GarantiaModel.php
// PROPÓSITO: Consultas y transacciones del módulo de Garantías:
//            - Búsqueda por ticket y cálculo de vigencia según el producto
//            - Registro de garantías (Vigente / Vencida) conservando condiciones
//            - Aplicación de garantía (Reposición con descuento de stock o
//              Reembolso coordinado con Devoluciones para evitar doble reembolso)
// =============================================================================

final class GarantiaModel extends Model
{
    // =========================================================================
    // 1. BUSCAR VENTA POR TICKET Y CALCULAR COBERTURA DE GARANTÍA POR PRODUCTO
    // =========================================================================
    public function buscarVentaParaGarantia(string $folioRaw, ?string $fechaReferencia = null): ?array
    {
        $folio = trim($folioRaw);
        if ($folio === '') {
            return null;
        }

        $op = $this->uno(
            'SELECT o.*,
                    c.usuario AS cliente_usuario,
                    c.nombre  AS cliente_nombre,
                    e.usuario AS empleado_usuario,
                    e.nombre  AS empleado_nombre
               FROM operaciones o
               LEFT JOIN usuarios c ON c.id = o.cliente_id
               LEFT JOIN usuarios e ON e.id = o.empleado_id
              WHERE UPPER(o.folio) = UPPER(?)',
            [$folio]
        );

        if ($op === null) {
            return null;
        }

        $opId = (int) $op['id'];
        $hoy = new DateTimeImmutable($fechaReferencia ?? 'today');

        // Refrescar estado a Vencida en garantías no aplicadas cuyo vencimiento ya pasó
        $this->actualizarEstadosVencidos($opId, $hoy->format('Y-m-d'));

        $detalles = $this->todos(
            "SELECT d.id,
                    d.operacion_id,
                    d.producto_id,
                    d.nombre_producto,
                    d.cantidad,
                    d.precio_unitario,
                    d.subtotal,
                    p.cod_barras,
                    p.cantidad AS stock_actual,
                    COALESCE(p.garantia_dias, 30) AS garantia_dias,
                    COALESCE(p.garantia_condiciones, 'Cobertura contra defectos de fabricación o empaque de origen presentando ticket.') AS garantia_condiciones,
                    COALESCE((
                        SELECT SUM(dv.cantidad)
                          FROM devolucion dv
                         WHERE dv.operacion_detalle_id = d.id
                    ), 0) AS cantidad_devuelta,
                    COALESCE((
                        SELECT SUM(g.cantidad)
                          FROM garantias g
                         WHERE g.operacion_detalle_id = d.id
                           AND g.estado = 'Aplicada'
                    ), 0) AS cantidad_garantia_aplicada
               FROM operacion_detalles d
               LEFT JOIN productos p ON p.id = d.producto_id
              WHERE d.operacion_id = ?
              ORDER BY d.id ASC",
            [$opId]
        );

        $dtCompra = new DateTimeImmutable(substr((string) $op['creado_en'], 0, 10));

        foreach ($detalles as &$det) {
            $dias = (int) $det['garantia_dias'];
            $dtVence = $dtCompra->modify("+{$dias} days");
            $enVigencia = $hoy <= $dtVence;

            $comprada = (int) $det['cantidad'];
            $devuelta = (int) $det['cantidad_devuelta'];
            $aplicada = (int) $det['cantidad_garantia_aplicada'];
            $disponible = max(0, $comprada - $devuelta - $aplicada);

            $det['fecha_compra'] = $op['creado_en'];
            $det['fecha_vencimiento'] = $dtVence->format('Y-m-d');
            $det['estado_cobertura'] = $enVigencia ? 'Vigente' : 'Vencida';
            $det['disponible_garantia'] = $disponible;
        }
        unset($det);

        $op['detalles'] = $detalles;
        $op['garantias'] = $this->listarPorOperacion($opId);

        return $op;
    }

    // =========================================================================
    // 2. REGISTRAR PÓLIZA / SOLICITUD DE GARANTÍA (CONSERVANDO HISTORIAL)
    // =========================================================================
    public function registrarGarantia(
        int $operacionId,
        int $detalleId,
        int $cantidad,
        int $usuarioId,
        ?int $duracionPersonalizada = null,
        ?string $observaciones = null,
        ?string $fechaReferencia = null
    ): array {
        if ($cantidad <= 0) {
            throw new ReglaNegocioException('La cantidad para garantía debe ser mayor que cero.');
        }

        return $this->enTransaccion(function () use (
            $operacionId,
            $detalleId,
            $cantidad,
            $usuarioId,
            $duracionPersonalizada,
            $observaciones,
            $fechaReferencia
        ): array {
            $op = $this->uno(
                'SELECT id, folio, estado_pago, creado_en FROM operaciones WHERE id = ? FOR UPDATE',
                [$operacionId]
            );
            if ($op === null) {
                throw new ReglaNegocioException('La venta indicada no existe.');
            }
            if (!in_array($op['estado_pago'], ['Pagado', 'Confirmado'], true)) {
                throw new ReglaNegocioException('Solo las ventas con pago confirmado pueden registrar garantía.');
            }

            $det = $this->uno(
                "SELECT d.id, d.operacion_id, d.producto_id, d.nombre_producto, d.cantidad, d.precio_unitario,
                        COALESCE(p.garantia_dias, 30) AS garantia_dias,
                        COALESCE(p.garantia_condiciones, 'Cobertura contra defectos de fabricación o empaque de origen presentando ticket.') AS garantia_condiciones
                   FROM operacion_detalles d
                   LEFT JOIN productos p ON p.id = d.producto_id
                  WHERE d.id = ? AND d.operacion_id = ?
                  FOR UPDATE",
                [$detalleId, $operacionId]
            );

            if ($det === null) {
                throw new ReglaNegocioException('El producto seleccionado no pertenece al ticket indicado.');
            }

            $devueltas = (int) ($this->uno(
                'SELECT COALESCE(SUM(cantidad), 0) AS total FROM devolucion WHERE operacion_detalle_id = ? FOR UPDATE',
                [$detalleId]
            )['total'] ?? 0);

            $registradasNoVencidas = (int) ($this->uno(
                "SELECT COALESCE(SUM(cantidad), 0) AS total
                   FROM garantias
                  WHERE operacion_detalle_id = ?
                    AND estado IN ('Vigente', 'Aplicada')
                  FOR UPDATE",
                [$detalleId]
            )['total'] ?? 0);

            $disponible = (int) $det['cantidad'] - $devueltas - $registradasNoVencidas;
            if ($disponible <= 0) {
                throw new ReglaNegocioException(
                    "Las unidades de «{$det['nombre_producto']}» ya fueron devueltas o ya cuentan con garantía registrada/aplicada."
                );
            }
            if ($cantidad > $disponible) {
                throw new ReglaNegocioException(
                    "Solo quedan {$disponible} unidad(es) disponibles de «{$det['nombre_producto']}» para registrar garantía."
                );
            }

            $duracionDias = $duracionPersonalizada !== null && $duracionPersonalizada >= 0
                ? $duracionPersonalizada
                : (int) $det['garantia_dias'];

            $dtCompra = new DateTimeImmutable(substr((string) $op['creado_en'], 0, 10));
            $dtVence = $dtCompra->modify("+{$duracionDias} days");
            $dtHoy = new DateTimeImmutable($fechaReferencia ? substr($fechaReferencia, 0, 10) : 'today');
            $estadoInicial = ($dtHoy <= $dtVence) ? 'Vigente' : 'Vencida';

            $fechaReg = $fechaReferencia ?? date('Y-m-d H:i:s');
            $folioTmp = 'GAR-TMP-' . bin2hex(random_bytes(5));

            $this->ejecutar(
                'INSERT INTO garantias
                    (folio_garantia, operacion_id, operacion_detalle_id, producto_id, cantidad,
                     fecha_compra, duracion_dias, fecha_vencimiento, condiciones, estado,
                     tipo_resolucion, importe_reembolsado, observaciones, usuario_registro_id, fecha_registro)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, \'Pendiente\', 0.00, ?, ?, ?)',
                [
                    $folioTmp,
                    $operacionId,
                    $detalleId,
                    (int) $det['producto_id'],
                    $cantidad,
                    $op['creado_en'],
                    $duracionDias,
                    $dtVence->format('Y-m-d'),
                    (string) $det['garantia_condiciones'],
                    $estadoInicial,
                    $observaciones !== null && trim($observaciones) !== '' ? trim($observaciones) : null,
                    $usuarioId,
                    $fechaReg,
                ]
            );

            $garantiaId = (int) $this->db->lastInsertId();
            $folioFinal = sprintf('GAR-%s-%06d', substr(str_replace('-', '', $fechaReg), 0, 8), $garantiaId);
            $this->ejecutar('UPDATE garantias SET folio_garantia = ? WHERE id = ?', [$folioFinal, $garantiaId]);

            return [
                'id'               => $garantiaId,
                'folio_garantia'   => $folioFinal,
                'estado'           => $estadoInicial,
                'fecha_vencimiento'=> $dtVence->format('Y-m-d'),
            ];
        });
    }

    // =========================================================================
    // 3. APLICAR / TRAMITAR GARANTÍA (REPOSICIÓN O REEMBOLSO COORDINADO)
    // =========================================================================
    public function aplicarGarantia(
        int $garantiaId,
        string $tipoResolucion,
        bool $cumpleCondiciones,
        int $usuarioAtendioId,
        string $observaciones = '',
        ?int $productoEntregadoId = null,
        ?string $fechaAplicacion = null
    ): array {
        if (!in_array($tipoResolucion, ['Reposicion', 'Reembolso'], true)) {
            throw new ReglaNegocioException('Selecciona una resolución válida para la garantía (Reposición o Reembolso).');
        }
        if (!$cumpleCondiciones) {
            throw new ReglaNegocioException('No es posible aplicar la garantía si el artículo no cumple las condiciones registradas.');
        }

        return $this->enTransaccion(function () use (
            $garantiaId,
            $tipoResolucion,
            $usuarioAtendioId,
            $observaciones,
            $productoEntregadoId,
            $fechaAplicacion
        ): array {
            $gar = $this->uno(
                'SELECT g.*,
                        d.nombre_producto,
                        d.cantidad AS cantidad_comprada,
                        d.precio_unitario
                   FROM garantias g
                   INNER JOIN operacion_detalles d ON d.id = g.operacion_detalle_id
                  WHERE g.id = ?
                  FOR UPDATE',
                [$garantiaId]
            );

            if ($gar === null) {
                throw new ReglaNegocioException('El registro de garantía indicado no existe.');
            }
            if ($gar['estado'] === 'Aplicada') {
                throw new ReglaNegocioException("La garantía {$gar['folio_garantia']} ya fue aplicada anteriormente.");
            }

            $fechaActStr = $fechaAplicacion ? substr($fechaAplicacion, 0, 10) : date('Y-m-d');
            if ($gar['estado'] === 'Vencida' || $fechaActStr > (string) $gar['fecha_vencimiento']) {
                $this->ejecutar("UPDATE garantias SET estado = 'Vencida' WHERE id = ?", [$garantiaId]);
                throw new ReglaNegocioException(
                    "No es posible aplicar la garantía {$gar['folio_garantia']} porque se encuentra VENCIDA (venció el {$gar['fecha_vencimiento']})."
                );
            }

            // Coordinación con Devoluciones y otras Garantías aplicadas sobre el mismo detalle de venta
            $detalleId = (int) $gar['operacion_detalle_id'];
            $devueltas = (int) ($this->uno(
                'SELECT COALESCE(SUM(cantidad), 0) AS total FROM devolucion WHERE operacion_detalle_id = ? FOR UPDATE',
                [$detalleId]
            )['total'] ?? 0);

            $otrasAplicadas = (int) ($this->uno(
                "SELECT COALESCE(SUM(cantidad), 0) AS total
                   FROM garantias
                  WHERE operacion_detalle_id = ?
                    AND estado = 'Aplicada'
                    AND id <> ?
                  FOR UPDATE",
                [$detalleId, $garantiaId]
            )['total'] ?? 0);

            $cantidadGarantia = (int) $gar['cantidad'];
            $disponiblesParaTramite = (int) $gar['cantidad_comprada'] - $devueltas - $otrasAplicadas;

            if ($cantidadGarantia > $disponiblesParaTramite) {
                throw new ReglaNegocioException(
                    "No es posible aplicar la garantía sobre «{$gar['nombre_producto']}» porque la unidad ya fue devuelta o reembolsada."
                );
            }

            $fechaApp = $fechaAplicacion ?? date('Y-m-d H:i:s');
            $idEntregado = null;
            $importeReembolsado = '0.00';
            $textoResolucion = '';

            if ($tipoResolucion === 'Reposicion') {
                $idEntregado = $productoEntregadoId !== null && $productoEntregadoId > 0
                    ? $productoEntregadoId
                    : (int) $gar['producto_id'];

                $prodStock = $this->uno(
                    'SELECT id, nombre, cantidad, activo FROM productos WHERE id = ? FOR UPDATE',
                    [$idEntregado]
                );
                if ($prodStock === null || (int) $prodStock['activo'] !== 1) {
                    throw new ReglaNegocioException('El producto seleccionado para reposición no está disponible.');
                }
                if ((int) $prodStock['cantidad'] < $cantidadGarantia) {
                    throw new ReglaNegocioException(
                        "Stock insuficiente para reponer «{$prodStock['nombre']}» (disponibles: {$prodStock['cantidad']}, requeridos: {$cantidadGarantia})."
                    );
                }

                // Descontar del inventario el artículo entregado en reposición
                $this->ejecutar(
                    'UPDATE productos SET cantidad = cantidad - ? WHERE id = ?',
                    [$cantidadGarantia, $idEntregado]
                );

                $textoResolucion = sprintf('Reposición de artículo (%d x %s)', $cantidadGarantia, $prodStock['nombre']);
            } else {
                // Reembolso del dinero pagado según el precio histórico de la venta original
                $precioUnit = Carrito::formatearMoneda((string) $gar['precio_unitario']);
                $centavos = Carrito::aCentavos($precioUnit) * $cantidadGarantia;
                $importeReembolsado = Carrito::deCentavos($centavos);
                $textoResolucion = sprintf('Reembolso de dinero ($%s)', $importeReembolsado);
            }

            $this->ejecutar(
                "UPDATE garantias
                    SET estado = 'Aplicada',
                        tipo_resolucion = ?,
                        producto_entregado_id = ?,
                        importe_reembolsado = ?,
                        resolucion = ?,
                        observaciones = ?,
                        usuario_atendio_id = ?,
                        fecha_aplicacion = ?
                  WHERE id = ?",
                [
                    $tipoResolucion,
                    $idEntregado,
                    $importeReembolsado,
                    $textoResolucion,
                    trim($observaciones) !== '' ? trim($observaciones) : $gar['observaciones'],
                    $usuarioAtendioId,
                    $fechaApp,
                    $garantiaId,
                ]
            );

            return [
                'id'                  => $garantiaId,
                'folio_garantia'      => $gar['folio_garantia'],
                'estado'              => 'Aplicada',
                'tipo_resolucion'     => $tipoResolucion,
                'resolucion'          => $textoResolucion,
                'importe_reembolsado' => $importeReembolsado,
            ];
        });
    }

    public function actualizarEstadosVencidos(?int $operacionId = null, ?string $fechaHoy = null): void
    {
        $hoy = $fechaHoy ?? date('Y-m-d');
        if ($operacionId !== null) {
            $this->ejecutar(
                "UPDATE garantias
                    SET estado = 'Vencida'
                  WHERE operacion_id = ?
                    AND estado = 'Vigente'
                    AND fecha_vencimiento < ?",
                [$operacionId, $hoy]
            );
        } else {
            $this->ejecutar(
                "UPDATE garantias
                    SET estado = 'Vencida'
                  WHERE estado = 'Vigente'
                    AND fecha_vencimiento < ?",
                [$hoy]
            );
        }
    }

    public function listarPorOperacion(int $operacionId): array
    {
        $this->actualizarEstadosVencidos($operacionId);

        return $this->todos(
            'SELECT g.*,
                    d.nombre_producto,
                    d.precio_unitario,
                    pe.nombre AS producto_entregado_nombre,
                    ur.nombre AS usuario_registro_nombre,
                    ua.nombre AS usuario_atendio_nombre
               FROM garantias g
               INNER JOIN operacion_detalles d ON d.id = g.operacion_detalle_id
               LEFT JOIN productos pe ON pe.id = g.producto_entregado_id
               LEFT JOIN usuarios ur ON ur.id = g.usuario_registro_id
               LEFT JOIN usuarios ua ON ua.id = g.usuario_atendio_id
              WHERE g.operacion_id = ?
              ORDER BY g.id DESC',
            [$operacionId]
        );
    }

    public function listarRecientes(int $limite = 25): array
    {
        $this->actualizarEstadosVencidos();

        return $this->todos(
            'SELECT g.*,
                    o.folio AS folio_venta,
                    d.nombre_producto,
                    d.precio_unitario,
                    pe.nombre AS producto_entregado_nombre,
                    ur.nombre AS usuario_registro_nombre,
                    ua.nombre AS usuario_atendio_nombre
               FROM garantias g
               INNER JOIN operaciones o ON o.id = g.operacion_id
               INNER JOIN operacion_detalles d ON d.id = g.operacion_detalle_id
               LEFT JOIN productos pe ON pe.id = g.producto_entregado_id
               LEFT JOIN usuarios ur ON ur.id = g.usuario_registro_id
               LEFT JOIN usuarios ua ON ua.id = g.usuario_atendio_id
              ORDER BY g.id DESC
              LIMIT ' . max(1, $limite)
        );
    }
}
