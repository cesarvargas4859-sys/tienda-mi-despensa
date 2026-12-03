<?php
declare(strict_types=1);

// =============================================================================
// ARCHIVO: app/models/DevolucionModel.php
// PROPÓSITO: Gestión de Devoluciones para Cliente y Empleado:
//            1. Inicio de solicitud con folio propio y estado «Pendiente»
//            2. Flujo de estados: Pendiente -> En revisión -> Aprobada/Rechazada
//               y Aprobada -> Completada con bitácora en `devolucion_historial`
//            3. Revisión y aplicación de garantía integrada en el detalle
//            4. Revalidación de cantidades, inventario y reembolso al completar
// =============================================================================

final class DevolucionModel extends Model
{
    public const TRANSICIONES = [
        'Pendiente'   => ['En revisión'],
        'En revisión' => ['Aprobada', 'Rechazada'],
        'Aprobada'    => ['Completada'],
        'Rechazada'   => [],
        'Completada'  => [],
    ];

    public function usuarioPuedeAccederOperacion(array $op, ?array $usuarioActual): bool
    {
        if ($usuarioActual === null) {
            return true;
        }
        $rol = (string) ($usuarioActual['rol'] ?? '');
        $uid = (int) ($usuarioActual['id'] ?? 0);

        if ($rol === Permisos::ADMIN) {
            return true;
        }
        if ($rol === Permisos::CLIENTE) {
            return (int) ($op['cliente_id'] ?? 0) === $uid;
        }
        // Empleado: ventas que atendió o compras de clientes en la tienda
        $empId = isset($op['empleado_id']) ? (int) $op['empleado_id'] : 0;
        return $empId === $uid || $empId === 0 || ($op['tipo'] ?? '') === 'Compra';
    }

    // =========================================================================
    // 1. BUSCAR VENTA POR TICKET Y CALCULAR UNIDADES DISPONIBLES PARA DEVOLVER
    // =========================================================================
    public function buscarVentaPorTicket(string $folioRaw, ?array $usuarioActual = null): ?array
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

        if (!$this->usuarioPuedeAccederOperacion($op, $usuarioActual)) {
            throw new ReglaNegocioException('No tienes permiso para consultar o iniciar devoluciones sobre un ticket de otra cuenta.');
        }

        $opId = (int) $op['id'];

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
                           AND dv.estado <> 'Rechazada'
                    ), 0) AS cantidad_devuelta,
                    COALESCE((
                        SELECT SUM(g.cantidad)
                          FROM garantias g
                         WHERE g.operacion_detalle_id = d.id
                           AND g.estado = 'Aplicada'
                           AND g.tipo_resolucion = 'Reembolso'
                           AND g.devolucion_id IS NULL
                    ), 0) AS cantidad_reembolsada_garantia
               FROM operacion_detalles d
               LEFT JOIN productos p ON p.id = d.producto_id
              WHERE d.operacion_id = ?
              ORDER BY d.id ASC",
            [$opId]
        );

        $totalDisponibleTicket = 0;
        foreach ($detalles as &$det) {
            $comprada = (int) $det['cantidad'];
            $devuelta = (int) $det['cantidad_devuelta'];
            $reembGarantia = (int) $det['cantidad_reembolsada_garantia'];
            $disponible = max(0, $comprada - $devuelta - $reembGarantia);

            $det['cantidad_comprada'] = $comprada;
            $det['cantidad_devuelta'] = $devuelta;
            $det['cantidad_reembolsada_garantia'] = $reembGarantia;
            $det['disponible_devolver'] = $disponible;
            $totalDisponibleTicket += $disponible;
        }
        unset($det);

        $op['detalles'] = $detalles;
        $op['total_disponible_devolver'] = $totalDisponibleTicket;
        $op['devoluciones'] = $this->listarPorOperacion($opId);

        return $op;
    }

    // =========================================================================
    // 2. INICIAR SOLICITUD DE DEVOLUCIÓN (ESTADO INICIAL: «Pendiente»)
    // =========================================================================
    /**
     * @param array<int, array{detalle_id:int, cantidad:int, motivo:string, apto_venta?:bool}> $renglonesSolicitados
     */
    public function registrarDevolucion(
        int $operacionId,
        array $renglonesSolicitados,
        int $usuarioId,
        ?string $fechaExplicita = null,
        ?array $usuarioActual = null,
        bool $completarInmediatamente = false
    ): array {
        if (empty($renglonesSolicitados)) {
            throw new ReglaNegocioException('Selecciona al menos un producto e indica una cantidad mayor que cero para iniciar la devolución.');
        }

        return $this->enTransaccion(function () use (
            $operacionId,
            $renglonesSolicitados,
            $usuarioId,
            $fechaExplicita,
            $usuarioActual,
            $completarInmediatamente
        ): array {
            $op = $this->uno(
                'SELECT id, folio, tipo, cliente_id, empleado_id, estado_pago, creado_en
                   FROM operaciones
                  WHERE id = ?
                  FOR UPDATE',
                [$operacionId]
            );

            if ($op === null) {
                throw new ReglaNegocioException('El ticket de venta indicado no existe.');
            }
            if (!$this->usuarioPuedeAccederOperacion($op, $usuarioActual)) {
                throw new ReglaNegocioException('No tienes permiso para iniciar una devolución sobre una operación que no pertenece a tu cuenta.');
            }
            if (!in_array($op['estado_pago'], ['Pagado', 'Confirmado'], true)) {
                throw new ReglaNegocioException('Solo se pueden iniciar devoluciones sobre operaciones con pago confirmado.');
            }

            $registrosCreados = [];
            $importeTotalCentavos = 0;
            $fechaRegistro = $fechaExplicita ?? date('Y-m-d H:i:s');
            $fechaFolio = substr(str_replace('-', '', $fechaRegistro), 0, 8);
            $estadoInicial = $completarInmediatamente ? 'Completada' : 'Pendiente';

            foreach ($renglonesSolicitados as $item) {
                $detalleId = (int) ($item['detalle_id'] ?? 0);
                $cantidadDevolver = (int) ($item['cantidad'] ?? 0);
                $motivo = trim((string) ($item['motivo'] ?? ''));
                $aptoVenta = !isset($item['apto_venta']) || !empty($item['apto_venta']);

                if ($cantidadDevolver <= 0) {
                    throw new ReglaNegocioException('La cantidad a devolver debe ser un número entero mayor que cero.');
                }
                if ($motivo === '' || mb_strlen($motivo) < 3) {
                    throw new ReglaNegocioException('Indica el motivo de la devolución (mínimo 3 caracteres).');
                }

                $detalle = $this->uno(
                    'SELECT id, operacion_id, producto_id, nombre_producto, cantidad, precio_unitario
                       FROM operacion_detalles
                      WHERE id = ? AND operacion_id = ?
                      FOR UPDATE',
                    [$detalleId, $operacionId]
                );

                if ($detalle === null) {
                    throw new ReglaNegocioException('El producto seleccionado no pertenece al ticket indicado.');
                }

                $devueltasActivas = (int) ($this->uno(
                    "SELECT COALESCE(SUM(cantidad), 0) AS total
                       FROM devolucion
                      WHERE operacion_detalle_id = ?
                        AND estado <> 'Rechazada'
                      FOR UPDATE",
                    [$detalleId]
                )['total'] ?? 0);

                $reembolsadasGarantia = (int) ($this->uno(
                    "SELECT COALESCE(SUM(cantidad), 0) AS total
                       FROM garantias
                      WHERE operacion_detalle_id = ?
                        AND estado = 'Aplicada'
                        AND tipo_resolucion = 'Reembolso'
                        AND devolucion_id IS NULL
                      FOR UPDATE",
                    [$detalleId]
                )['total'] ?? 0);

                $comprada = (int) $detalle['cantidad'];
                $disponible = $comprada - $devueltasActivas - $reembolsadasGarantia;

                if ($disponible <= 0) {
                    throw new ReglaNegocioException(
                        "El producto «{$detalle['nombre_producto']}» ya fue devuelto o tiene solicitudes por la totalidad de unidades."
                    );
                }

                if ($cantidadDevolver > $disponible) {
                    throw new ReglaNegocioException(
                        "La cantidad a devolver de «{$detalle['nombre_producto']}» ({$cantidadDevolver}) supera la cantidad disponible ({$disponible})."
                    );
                }

                $precioUnitario = Carrito::formatearMoneda((string) $detalle['precio_unitario']);
                $importeCentavos = Carrito::aCentavos($precioUnitario) * $cantidadDevolver;
                $importeDevuelto = Carrito::deCentavos($importeCentavos);
                $importeTotalCentavos += $importeCentavos;

                $folioTemporal = 'DEV-TMP-' . bin2hex(random_bytes(5));
                $aptoInt = $aptoVenta ? 1 : 0;
                $reincInt = ($completarInmediatamente && $aptoVenta) ? 1 : 0;

                $this->ejecutar(
                    'INSERT INTO devolucion
                        (folio_devolucion, operacion_id, operacion_detalle_id, producto_id,
                         cantidad, precio_unitario, importe_devuelto, motivo, estado,
                         apto_venta, reincorporado_stock, usuario_id, usuario_resolucion_id,
                         fecha, fecha_resolucion)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                    [
                        $folioTemporal,
                        $operacionId,
                        $detalleId,
                        (int) $detalle['producto_id'],
                        $cantidadDevolver,
                        $precioUnitario,
                        $importeDevuelto,
                        $motivo,
                        $estadoInicial,
                        $aptoInt,
                        $reincInt,
                        $usuarioId,
                        $completarInmediatamente ? $usuarioId : null,
                        $fechaRegistro,
                        $completarInmediatamente ? $fechaRegistro : null,
                    ]
                );

                $devId = (int) $this->db->lastInsertId();
                $folioFinal = sprintf('DEV-%s-%06d', $fechaFolio, $devId);
                $this->ejecutar('UPDATE devolucion SET folio_devolucion = ? WHERE id = ?', [$folioFinal, $devId]);

                // Bitácora inicial en `devolucion_historial`
                $this->ejecutar(
                    'INSERT INTO devolucion_historial
                        (devolucion_id, estado_anterior, estado_nuevo, observacion, usuario_id, fecha)
                     VALUES (?, NULL, ?, ?, ?, ?)',
                    [
                        $devId,
                        $estadoInicial,
                        'Solicitud iniciada: ' . $motivo,
                        $usuarioId,
                        $fechaRegistro,
                    ]
                );

                if ($completarInmediatamente && $aptoVenta) {
                    $this->ejecutar(
                        'UPDATE productos SET cantidad = cantidad + ? WHERE id = ?',
                        [$cantidadDevolver, (int) $detalle['producto_id']]
                    );
                }

                $registrosCreados[] = [
                    'id'                  => $devId,
                    'folio_devolucion'    => $folioFinal,
                    'producto'            => $detalle['nombre_producto'],
                    'cantidad'            => $cantidadDevolver,
                    'estado'              => $estadoInicial,
                    'importe_devuelto'    => $importeDevuelto,
                    'reincorporado_stock' => $reincInt === 1,
                ];
            }

            return [
                'folio_venta'            => $op['folio'],
                'registros'              => $registrosCreados,
                'importe_total_devuelto' => Carrito::deCentavos($importeTotalCentavos),
            ];
        });
    }

    // =========================================================================
    // 3. CONSULTAR DETALLE DE UNA DEVOLUCIÓN CON SU HISTORIAL Y REVISIÓN DE GARANTÍA
    // =========================================================================
    public function obtenerDetalle(int $devolucionId, ?array $usuarioActual = null): ?array
    {
        $dv = $this->uno(
            "SELECT dv.*,
                    o.folio AS folio_venta,
                    o.tipo AS tipo_operacion,
                    o.creado_en AS fecha_compra,
                    o.cliente_id,
                    o.empleado_id,
                    o.metodo_pago,
                    o.total AS total_venta,
                    det.nombre_producto,
                    det.cantidad AS cantidad_comprada,
                    det.precio_unitario AS precio_pagado,
                    det.subtotal AS subtotal_renglon,
                    p.cod_barras,
                    p.cantidad AS stock_actual,
                    COALESCE(p.garantia_dias, 30) AS garantia_dias,
                    COALESCE(p.garantia_condiciones, 'Cobertura contra defectos de fabricación o empaque de origen presentando ticket.') AS garantia_condiciones,
                    c.nombre AS cliente_nombre,
                    c.usuario AS cliente_usuario,
                    e.nombre AS empleado_venta_nombre,
                    u.nombre AS solicitante_nombre,
                    u.usuario AS solicitante_usuario,
                    ur.nombre AS resolutor_nombre
               FROM devolucion dv
               INNER JOIN operaciones o ON o.id = dv.operacion_id
               INNER JOIN operacion_detalles det ON det.id = dv.operacion_detalle_id
               LEFT JOIN productos p ON p.id = dv.producto_id
               LEFT JOIN usuarios c ON c.id = o.cliente_id
               LEFT JOIN usuarios e ON e.id = o.empleado_id
               LEFT JOIN usuarios u ON u.id = dv.usuario_id
               LEFT JOIN usuarios ur ON ur.id = dv.usuario_resolucion_id
              WHERE dv.id = ?",
            [$devolucionId]
        );

        if ($dv === null) {
            return null;
        }

        if ($usuarioActual !== null) {
            $rol = (string) $usuarioActual['rol'];
            $uid = (int) $usuarioActual['id'];
            if ($rol === Permisos::CLIENTE && (int) ($dv['cliente_id'] ?? 0) !== $uid && (int) $dv['usuario_id'] !== $uid) {
                throw new ReglaNegocioException('No tienes permiso para consultar una solicitud de devolución de otra cuenta.');
            }
        }

        // Historial de cambios de estado
        $dv['historial'] = $this->todos(
            'SELECT h.*,
                    u.nombre AS usuario_nombre,
                    u.usuario AS usuario_cuenta,
                    r.nombre AS usuario_rol
               FROM devolucion_historial h
               INNER JOIN usuarios u ON u.id = h.usuario_id
               INNER JOIN roles r ON r.id = u.rol_id
              WHERE h.devolucion_id = ?
              ORDER BY h.id ASC',
            [$devolucionId]
        );

        // Garantía vinculada a esta devolución o a este renglón de detalle
        (new GarantiaModel())->actualizarEstadosVencidos((int) $dv['operacion_id']);
        $garantiaVinculada = $this->uno(
            'SELECT g.*,
                    pe.nombre AS producto_entregado_nombre,
                    ua.nombre AS usuario_atendio_nombre
               FROM garantias g
               LEFT JOIN productos pe ON pe.id = g.producto_entregado_id
               LEFT JOIN usuarios ua ON ua.id = g.usuario_atendio_id
              WHERE g.devolucion_id = ?
                 OR (g.operacion_detalle_id = ? AND g.devolucion_id IS NULL)
              ORDER BY (g.devolucion_id = ?) DESC, g.id DESC
              LIMIT 1',
            [$devolucionId, (int) $dv['operacion_detalle_id'], $devolucionId]
        );

        $duracionDias = $garantiaVinculada !== null
            ? (int) $garantiaVinculada['duracion_dias']
            : (int) $dv['garantia_dias'];
        $condiciones = $garantiaVinculada !== null
            ? (string) $garantiaVinculada['condiciones']
            : (string) $dv['garantia_condiciones'];

        $dtCompra = new DateTimeImmutable(substr((string) $dv['fecha_compra'], 0, 10));
        $dtVence = $dtCompra->modify("+{$duracionDias} days");
        $fechaVencimiento = $garantiaVinculada !== null
            ? (string) $garantiaVinculada['fecha_vencimiento']
            : $dtVence->format('Y-m-d');
        $hoyStr = date('Y-m-d');

        $sinCobertura = $duracionDias <= 0;
        $estaVencida = !$sinCobertura && ($hoyStr > $fechaVencimiento || ($garantiaVinculada['estado'] ?? '') === 'Vencida');
        $yaAplicada = ($garantiaVinculada['estado'] ?? '') === 'Aplicada';

        if ($yaAplicada) {
            $estadoCobertura = 'Aplicada';
            $motivoNoProcede = null;
            $puedeAplicar = false;
        } elseif ($sinCobertura) {
            $estadoCobertura = 'Sin cobertura';
            $motivoNoProcede = 'El producto carece de cobertura de garantía configurada (0 días). La devolución ordinaria puede continuar su flujo.';
            $puedeAplicar = false;
        } elseif ($estaVencida) {
            $estadoCobertura = 'Vencida';
            $motivoNoProcede = "La garantía venció el {$fechaVencimiento} (cobertura de {$duracionDias} días desde la compra del " . substr((string) $dv['fecha_compra'], 0, 10) . "). No procede aplicar garantía, pero la devolución ordinaria puede continuar su flujo.";
            $puedeAplicar = false;
        } else {
            $estadoCobertura = 'Vigente';
            $motivoNoProcede = null;
            $puedeAplicar = !in_array($dv['estado'], ['Completada', 'Rechazada'], true);
        }

        $dv['garantia_vinculada'] = $garantiaVinculada;
        $dv['revision_garantia'] = [
            'fecha_compra'      => $dv['fecha_compra'],
            'duracion_dias'     => $duracionDias,
            'fecha_vencimiento' => $fechaVencimiento,
            'condiciones'       => $condiciones,
            'estado_cobertura'  => $estadoCobertura,
            'puede_aplicar'     => $puedeAplicar,
            'motivo_no_procede' => $motivoNoProcede,
        ];
        $dv['transiciones_disponibles'] = self::TRANSICIONES[$dv['estado']] ?? [];

        return $dv;
    }

    // =========================================================================
    // 4. CAMBIAR ESTADO DE LA DEVOLUCIÓN (CON REVALIDACIÓN AL COMPLETAR)
    // =========================================================================
    public function cambiarEstado(
        int $devolucionId,
        string $nuevoEstado,
        int $usuarioId,
        string $observacion = '',
        ?bool $aptoVentaOverride = null
    ): array {
        $obsLimpia = trim($observacion);

        return $this->enTransaccion(function () use (
            $devolucionId,
            $nuevoEstado,
            $usuarioId,
            $obsLimpia,
            $aptoVentaOverride
        ): array {
            $dv = $this->uno(
                'SELECT dv.*,
                        det.nombre_producto,
                        det.cantidad AS cantidad_comprada,
                        det.precio_unitario
                   FROM devolucion dv
                   INNER JOIN operacion_detalles det ON det.id = dv.operacion_detalle_id
                  WHERE dv.id = ?
                  FOR UPDATE',
                [$devolucionId]
            );

            if ($dv === null) {
                throw new ReglaNegocioException('La solicitud de devolución indicada no existe.');
            }

            $estadoActual = (string) $dv['estado'];
            if ($estadoActual === $nuevoEstado) {
                throw new ReglaNegocioException("La devolución {$dv['folio_devolucion']} ya se encuentra en el estado «{$nuevoEstado}».");
            }

            $permitidos = self::TRANSICIONES[$estadoActual] ?? [];
            if (!in_array($nuevoEstado, $permitidos, true)) {
                throw new ReglaNegocioException(
                    "Transición no permitida: no es posible cambiar el estado de «{$estadoActual}» a «{$nuevoEstado}»."
                );
            }

            if ($nuevoEstado === 'Rechazada' && mb_strlen($obsLimpia) < 3) {
                throw new ReglaNegocioException('Debes capturar el motivo del rechazo de la devolución (mínimo 3 caracteres).');
            }

            $observacionFinal = $obsLimpia !== ''
                ? $obsLimpia
                : "Cambio de estado de «{$estadoActual}» a «{$nuevoEstado}».";

            $ahora = date('Y-m-d H:i:s');
            $aptoFinal = $aptoVentaOverride !== null ? ($aptoVentaOverride ? 1 : 0) : (int) $dv['apto_venta'];
            $reincorporado = (int) $dv['reincorporado_stock'];

            if ($nuevoEstado === 'Completada') {
                if ($reincorporado === 1) {
                    throw new ReglaNegocioException('Esta devolución ya había sido completada y aplicada al inventario anteriormente.');
                }

                // Revalidar en servidor las cantidades compradas frente a devoluciones completadas y garantías con reembolso
                $detalleId = (int) $dv['operacion_detalle_id'];
                $completadasPrevias = (int) ($this->uno(
                    "SELECT COALESCE(SUM(cantidad), 0) AS total
                       FROM devolucion
                      WHERE operacion_detalle_id = ?
                        AND estado = 'Completada'
                        AND id <> ?
                      FOR UPDATE",
                    [$detalleId, $devolucionId]
                )['total'] ?? 0);

                $reembolsadasGarantia = (int) ($this->uno(
                    "SELECT COALESCE(SUM(cantidad), 0) AS total
                       FROM garantias
                      WHERE operacion_detalle_id = ?
                        AND estado = 'Aplicada'
                        AND tipo_resolucion = 'Reembolso'
                        AND (devolucion_id IS NULL OR devolucion_id <> ?)
                      FOR UPDATE",
                    [$detalleId, $devolucionId]
                )['total'] ?? 0);

                $disponibleParaCompletar = (int) $dv['cantidad_comprada'] - $completadasPrevias - $reembolsadasGarantia;
                if ((int) $dv['cantidad'] > $disponibleParaCompletar) {
                    throw new ReglaNegocioException(
                        "No se puede completar la devolución de {$dv['cantidad']} unidad(es) de «{$dv['nombre_producto']}» porque supera las unidades disponibles ({$disponibleParaCompletar})."
                    );
                }

                // Si las unidades devueltas son aptas para venta, reincorporarlas al stock
                if ($aptoFinal === 1) {
                    $this->ejecutar(
                        'UPDATE productos SET cantidad = cantidad + ? WHERE id = ?',
                        [(int) $dv['cantidad'], (int) $dv['producto_id']]
                    );
                    $reincorporado = 1;
                }
            }

            $esEstadoTerminal = in_array($nuevoEstado, ['Completada', 'Rechazada'], true);

            $this->ejecutar(
                'UPDATE devolucion
                    SET estado = ?,
                        motivo_rechazo = ?,
                        observaciones_resolucion = ?,
                        apto_venta = ?,
                        reincorporado_stock = ?,
                        usuario_resolucion_id = ?,
                        fecha_resolucion = ?
                  WHERE id = ?',
                [
                    $nuevoEstado,
                    $nuevoEstado === 'Rechazada' ? $observacionFinal : $dv['motivo_rechazo'],
                    $observacionFinal,
                    $aptoFinal,
                    $reincorporado,
                    $esEstadoTerminal ? $usuarioId : $dv['usuario_resolucion_id'],
                    $esEstadoTerminal ? $ahora : $dv['fecha_resolucion'],
                    $devolucionId,
                ]
            );

            $this->ejecutar(
                'INSERT INTO devolucion_historial
                    (devolucion_id, estado_anterior, estado_nuevo, observacion, usuario_id, fecha)
                 VALUES (?, ?, ?, ?, ?, ?)',
                [
                    $devolucionId,
                    $estadoActual,
                    $nuevoEstado,
                    $observacionFinal,
                    $usuarioId,
                    $ahora,
                ]
            );

            return [
                'id'                  => $devolucionId,
                'folio_devolucion'    => $dv['folio_devolucion'],
                'estado_anterior'     => $estadoActual,
                'estado_nuevo'        => $nuevoEstado,
                'reincorporado_stock' => $reincorporado === 1,
                'importe_devuelto'    => $dv['importe_devuelto'],
            ];
        });
    }

    // =========================================================================
    // 5. APLICAR GARANTÍA VINCULADA DESDE EL DETALLE DE LA DEVOLUCIÓN
    // =========================================================================
    public function aplicarGarantiaDesdeDevolucion(
        int $devolucionId,
        string $tipoResolucion,
        bool $cumpleCondiciones,
        int $usuarioId,
        string $observaciones = '',
        ?int $productoEntregadoId = null
    ): array {
        if (!in_array($tipoResolucion, ['Reposicion', 'Reembolso'], true)) {
            throw new ReglaNegocioException('Selecciona una resolución de garantía válida (Reposición o Reembolso).');
        }
        if (!$cumpleCondiciones) {
            throw new ReglaNegocioException('No es posible aplicar la garantía si no se cumplen las condiciones de cobertura.');
        }

        return $this->enTransaccion(function () use (
            $devolucionId,
            $tipoResolucion,
            $usuarioId,
            $observaciones,
            $productoEntregadoId
        ): array {
            $dv = $this->uno(
                "SELECT dv.*,
                        o.folio AS folio_venta,
                        o.creado_en AS fecha_compra,
                        det.nombre_producto,
                        det.cantidad AS cantidad_comprada,
                        det.precio_unitario,
                        COALESCE(p.garantia_dias, 30) AS garantia_dias,
                        COALESCE(p.garantia_condiciones, 'Cobertura contra defectos de fabricación o empaque de origen presentando ticket.') AS garantia_condiciones
                   FROM devolucion dv
                   INNER JOIN operaciones o ON o.id = dv.operacion_id
                   INNER JOIN operacion_detalles det ON det.id = dv.operacion_detalle_id
                   LEFT JOIN productos p ON p.id = dv.producto_id
                  WHERE dv.id = ?
                  FOR UPDATE",
                [$devolucionId]
            );

            if ($dv === null) {
                throw new ReglaNegocioException('La solicitud de devolución indicada no existe.');
            }
            if (in_array($dv['estado'], ['Completada', 'Rechazada'], true)) {
                throw new ReglaNegocioException(
                    "La devolución {$dv['folio_devolucion']} ya se encuentra en estado «{$dv['estado']}» y no admite aplicar garantía."
                );
            }

            $duracionDias = (int) $dv['garantia_dias'];
            if ($duracionDias <= 0) {
                throw new ReglaNegocioException('Este producto no cuenta con cobertura de garantía.');
            }

            $dtCompra = new DateTimeImmutable(substr((string) $dv['fecha_compra'], 0, 10));
            $dtVence = $dtCompra->modify("+{$duracionDias} days");
            $fechaVencStr = $dtVence->format('Y-m-d');
            $hoyStr = date('Y-m-d');

            if ($hoyStr > $fechaVencStr) {
                throw new ReglaNegocioException(
                    "No es posible aplicar la garantía porque la cobertura venció el {$fechaVencStr}."
                );
            }

            // Verificar que no exista ya una garantía aplicada sobre esta devolución o que supere las unidades compradas
            $detalleId = (int) $dv['operacion_detalle_id'];
            $completadasOtras = (int) ($this->uno(
                "SELECT COALESCE(SUM(cantidad), 0) AS total
                   FROM devolucion
                  WHERE operacion_detalle_id = ?
                    AND estado = 'Completada'
                    AND id <> ?
                  FOR UPDATE",
                [$detalleId, $devolucionId]
            )['total'] ?? 0);

            $garantiasAplicadasOtras = (int) ($this->uno(
                "SELECT COALESCE(SUM(cantidad), 0) AS total
                   FROM garantias
                  WHERE operacion_detalle_id = ?
                    AND estado = 'Aplicada'
                    AND (devolucion_id IS NULL OR devolucion_id <> ?)
                  FOR UPDATE",
                [$detalleId, $devolucionId]
            )['total'] ?? 0);

            $cantidad = (int) $dv['cantidad'];
            $disponibles = (int) $dv['cantidad_comprada'] - $completadasOtras - $garantiasAplicadasOtras;
            if ($cantidad > $disponibles) {
                throw new ReglaNegocioException(
                    "No es posible aplicar la garantía sobre «{$dv['nombre_producto']}» porque las unidades ya fueron reembolsadas o tramitadas."
                );
            }

            $ahora = date('Y-m-d H:i:s');
            $idEntregado = null;
            $importeReembolsado = '0.00';

            if ($tipoResolucion === 'Reposicion') {
                $idEntregado = $productoEntregadoId !== null && $productoEntregadoId > 0
                    ? $productoEntregadoId
                    : (int) $dv['producto_id'];

                $prodStock = $this->uno(
                    'SELECT id, nombre, cantidad, activo FROM productos WHERE id = ? FOR UPDATE',
                    [$idEntregado]
                );
                if ($prodStock === null || (int) $prodStock['activo'] !== 1) {
                    throw new ReglaNegocioException('El producto de reposición no está disponible.');
                }
                if ((int) $prodStock['cantidad'] < $cantidad) {
                    throw new ReglaNegocioException(
                        "Stock insuficiente para reponer «{$prodStock['nombre']}» (disponibles: {$prodStock['cantidad']}, solicitados: {$cantidad})."
                    );
                }

                // Descontar del stock la unidad nueva entregada por reposición
                $this->ejecutar(
                    'UPDATE productos SET cantidad = cantidad - ? WHERE id = ?',
                    [$cantidad, $idEntregado]
                );
                $textoResolucion = sprintf('Garantía aplicada por Reposición (%d x %s)', $cantidad, $prodStock['nombre']);
            } else {
                $precioUnit = Carrito::formatearMoneda((string) $dv['precio_unitario']);
                $importeReembolsado = Carrito::deCentavos(Carrito::aCentavos($precioUnit) * $cantidad);
                $textoResolucion = sprintf('Garantía aplicada por Reembolso ($%s)', $importeReembolsado);
            }

            // Buscar si ya había una garantía pendiente vinculada o crear una nueva vinculada a la devolución
            $garExistente = $this->uno(
                "SELECT id, folio_garantia FROM garantias
                  WHERE devolucion_id = ? OR (operacion_detalle_id = ? AND estado = 'Vigente')
                  ORDER BY (devolucion_id = ?) DESC, id DESC
                  LIMIT 1
                  FOR UPDATE",
                [$devolucionId, $detalleId, $devolucionId]
            );

            $obsFinal = trim($observaciones) !== '' ? trim($observaciones) : $textoResolucion;

            if ($garExistente !== null) {
                $garId = (int) $garExistente['id'];
                $folioGar = (string) $garExistente['folio_garantia'];
                $this->ejecutar(
                    "UPDATE garantias
                        SET devolucion_id = ?,
                            cantidad = ?,
                            estado = 'Aplicada',
                            tipo_resolucion = ?,
                            producto_entregado_id = ?,
                            importe_reembolsado = ?,
                            resolucion = ?,
                            observaciones = ?,
                            usuario_atendio_id = ?,
                            fecha_aplicacion = ?
                      WHERE id = ?",
                    [
                        $devolucionId,
                        $cantidad,
                        $tipoResolucion,
                        $idEntregado,
                        $importeReembolsado,
                        $textoResolucion,
                        $obsFinal,
                        $usuarioId,
                        $ahora,
                        $garId,
                    ]
                );
            } else {
                $folioTmp = 'GAR-TMP-' . bin2hex(random_bytes(5));
                $this->ejecutar(
                    "INSERT INTO garantias
                        (folio_garantia, devolucion_id, operacion_id, operacion_detalle_id, producto_id,
                         cantidad, fecha_compra, duracion_dias, fecha_vencimiento, condiciones,
                         estado, tipo_resolucion, producto_entregado_id, importe_reembolsado,
                         resolucion, observaciones, usuario_registro_id, usuario_atendio_id,
                         fecha_registro, fecha_aplicacion)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Aplicada', ?, ?, ?, ?, ?, ?, ?, ?, ?)",
                    [
                        $folioTmp,
                        $devolucionId,
                        (int) $dv['operacion_id'],
                        $detalleId,
                        (int) $dv['producto_id'],
                        $cantidad,
                        $dv['fecha_compra'],
                        $duracionDias,
                        $fechaVencStr,
                        (string) $dv['garantia_condiciones'],
                        $tipoResolucion,
                        $idEntregado,
                        $importeReembolsado,
                        $textoResolucion,
                        $obsFinal,
                        $usuarioId,
                        $usuarioId,
                        $ahora,
                        $ahora,
                    ]
                );
                $garId = (int) $this->db->lastInsertId();
                $folioGar = sprintf('GAR-%s-%06d', date('Ymd'), $garId);
                $this->ejecutar('UPDATE garantias SET folio_garantia = ? WHERE id = ?', [$folioGar, $garId]);
            }

            // Marcar la devolución como Completada vinculada a la resolución de garantía
            $estadoAnterior = (string) $dv['estado'];
            $importeDevFinal = $tipoResolucion === 'Reembolso' ? $importeReembolsado : '0.00';

            $this->ejecutar(
                "UPDATE devolucion
                    SET estado = 'Completada',
                        importe_devuelto = ?,
                        observaciones_resolucion = ?,
                        apto_venta = 0,
                        reincorporado_stock = 0,
                        usuario_resolucion_id = ?,
                        fecha_resolucion = ?
                  WHERE id = ?",
                [
                    $importeDevFinal,
                    "{$folioGar}: {$textoResolucion}. {$obsFinal}",
                    $usuarioId,
                    $ahora,
                    $devolucionId,
                ]
            );

            $this->ejecutar(
                'INSERT INTO devolucion_historial
                    (devolucion_id, estado_anterior, estado_nuevo, observacion, usuario_id, fecha)
                 VALUES (?, ?, \'Completada\', ?, ?, ?)',
                [
                    $devolucionId,
                    $estadoAnterior,
                    "Resuelta mediante garantía {$folioGar}: {$textoResolucion}. {$obsFinal}",
                    $usuarioId,
                    $ahora,
                ]
            );

            return [
                'devolucion_id'       => $devolucionId,
                'folio_devolucion'    => $dv['folio_devolucion'],
                'garantia_id'         => $garId,
                'folio_garantia'      => $folioGar,
                'tipo_resolucion'     => $tipoResolucion,
                'resolucion'          => $textoResolucion,
                'importe_reembolsado' => $importeReembolsado,
            ];
        });
    }

    // =========================================================================
    // 6. LISTADOS DE DEVOLUCIONES Y COMPRAS DISPONIBLES POR ROL
    // =========================================================================
    public function listarPorOperacion(int $operacionId): array
    {
        return $this->todos(
            'SELECT dv.*,
                    det.nombre_producto,
                    u.nombre AS usuario_nombre,
                    u.usuario AS usuario_cuenta
               FROM devolucion dv
               INNER JOIN operacion_detalles det ON det.id = dv.operacion_detalle_id
               LEFT JOIN usuarios u ON u.id = dv.usuario_id
              WHERE dv.operacion_id = ?
              ORDER BY dv.id DESC',
            [$operacionId]
        );
    }

    public function listarParaUsuario(array $usuarioActual, int $limite = 40): array
    {
        $rol = (string) $usuarioActual['rol'];
        $uid = (int) $usuarioActual['id'];
        $params = [];
        $where = '';

        if ($rol === Permisos::CLIENTE) {
            $where = 'WHERE (o.cliente_id = ? OR dv.usuario_id = ?)';
            $params = [$uid, $uid];
        } elseif ($rol === Permisos::EMPLEADO) {
            $where = "WHERE (o.empleado_id = ? OR o.empleado_id IS NULL OR o.tipo = 'Compra' OR dv.usuario_id = ?)";
            $params = [$uid, $uid];
        }

        return $this->todos(
            "SELECT dv.*,
                    o.folio AS folio_venta,
                    o.creado_en AS fecha_venta,
                    c.nombre AS cliente_nombre,
                    det.nombre_producto,
                    u.nombre AS usuario_nombre,
                    g.folio_garantia,
                    g.estado AS garantia_estado,
                    g.resolucion AS garantia_resolucion
               FROM devolucion dv
               INNER JOIN operaciones o ON o.id = dv.operacion_id
               INNER JOIN operacion_detalles det ON det.id = dv.operacion_detalle_id
               LEFT JOIN usuarios c ON c.id = o.cliente_id
               LEFT JOIN usuarios u ON u.id = dv.usuario_id
               LEFT JOIN garantias g ON g.devolucion_id = dv.id
              {$where}
              ORDER BY dv.id DESC
              LIMIT " . max(1, $limite),
            $params
        );
    }

    public function listarOperacionesParaIniciar(array $usuarioActual, int $limite = 25): array
    {
        $rol = (string) $usuarioActual['rol'];
        $uid = (int) $usuarioActual['id'];
        $params = [];

        if ($rol === Permisos::CLIENTE) {
            $where = "WHERE o.estado_pago IN ('Pagado', 'Confirmado') AND o.cliente_id = ?";
            $params[] = $uid;
        } elseif ($rol === Permisos::EMPLEADO) {
            $where = "WHERE o.estado_pago IN ('Pagado', 'Confirmado') AND (o.empleado_id = ? OR o.empleado_id IS NULL)";
            $params[] = $uid;
        } else {
            $where = "WHERE o.estado_pago IN ('Pagado', 'Confirmado')";
        }

        return $this->todos(
            "SELECT o.id, o.folio, o.tipo, o.total, o.metodo_pago, o.creado_en,
                    c.nombre AS cliente_nombre,
                    e.nombre AS empleado_nombre
               FROM operaciones o
               LEFT JOIN usuarios c ON c.id = o.cliente_id
               LEFT JOIN usuarios e ON e.id = o.empleado_id
              {$where}
              ORDER BY o.creado_en DESC, o.id DESC
              LIMIT " . max(1, $limite),
            $params
        );
    }
}
