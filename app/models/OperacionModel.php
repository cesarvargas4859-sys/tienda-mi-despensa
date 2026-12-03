<?php
declare(strict_types=1);

// =============================================================================
// ARCHIVO: app/models/OperacionModel.php
// PROPÓSITO: Consultas SQL que guardan la VENTA o COMPRA y descuentan el stock.
// =============================================================================

final class OperacionModel extends Model
{
    // =========================================================================
    // 1. REGISTRAR LA VENTA O COMPRA EN LA BASE DE DATOS (TRANSACCIÓN SQL)
    // =========================================================================
    public function registrarOperacion(array $contexto, array $itemsCarrito): int
    {
        if (empty($itemsCarrito)) {
            throw new ReglaNegocioException('No puedes confirmar una operación sin productos.');
        }

        $token = (string) ($contexto['token_idempotencia'] ?? '');
        if ($token !== '') {
            $existente = $this->buscarPorToken($token);
            if ($existente !== null) {
                return (int) $existente['id'];
            }
        }

        return $this->enTransaccion(function () use ($contexto, $itemsCarrito, $token): int {
            if ($token !== '') {
                $existente = $this->uno(
                    'SELECT id FROM operaciones WHERE token_idempotencia = ? FOR UPDATE',
                    [$token]
                );
                if ($existente !== null) {
                    return (int) $existente['id'];
                }
            }

            // PASO 1: Bloquear los productos (FOR UPDATE) y verificar stock y precio actual
            usort($itemsCarrito, fn(array $a, array $b) => ((int) $a['producto_id']) <=> ((int) $b['producto_id']));

            $renglones = [];
            $totalCentavos = 0;

            foreach ($itemsCarrito as $item) {
                $productoId = (int) $item['producto_id'];
                $cantidad = (int) $item['cantidad'];
                $precioEsperado = Carrito::formatearMoneda((string) $item['precio_unitario']);

                if ($cantidad < 1) {
                    throw new ReglaNegocioException('La cantidad de cada artículo debe ser mayor que cero.');
                }

                $producto = $this->uno(
                    'SELECT id, nombre, cantidad, costo_venta, activo
                       FROM productos
                      WHERE id = ?
                      FOR UPDATE',
                    [$productoId]
                );

                if ($producto === null || (int) $producto['activo'] !== 1) {
                    $nombre = $producto['nombre'] ?? "ID #$productoId";
                    throw new ReglaNegocioException(
                        "El producto «{$nombre}» ya no se encuentra disponible.",
                        'carrito'
                    );
                }

                $precioBd = Carrito::formatearMoneda((string) $producto['costo_venta']);
                if ($precioBd !== $precioEsperado) {
                    throw new ReglaNegocioException(
                        "El precio de «{$producto['nombre']}» se actualizó a \${$precioBd}. Verifica el nuevo total antes de confirmar.",
                        'cambio_precio'
                    );
                }

                $stockActual = (int) $producto['cantidad'];
                if ($cantidad > $stockActual) {
                    throw new ReglaNegocioException(
                        "Stock insuficiente para «{$producto['nombre']}» (disponibles: $stockActual, solicitados: $cantidad).",
                        'carrito'
                    );
                }

                // PASO 2: Calcular subtotal del artículo y acumular el total
                $precioCentavos = Carrito::aCentavos($precioBd);
                $subtotalCentavos = $precioCentavos * $cantidad;
                $totalCentavos += $subtotalCentavos;

                $renglones[] = [
                    'producto_id'     => $productoId,
                    'nombre_producto' => $producto['nombre'],
                    'cantidad'        => $cantidad,
                    'precio_unitario' => $precioBd,
                    'subtotal'        => Carrito::deCentavos($subtotalCentavos),
                ];
            }

            $importeProductos = Carrito::deCentavos($totalCentavos);

            // PASO 3: Validar los datos del pago (Efectivo o Tarjeta) y calcular recargo
            $resolverPago = $contexto['resolver_pago'];
            $datosPago = $resolverPago($importeProductos);

            $recargoPorcentaje = $datosPago['porcentaje_recargo'] ?? '0.00';
            $recargoImporte = $datosPago['importe_recargo'] ?? '0.00';
            $totalCobrado = $datosPago['total_cobrado']
                ?? Carrito::deCentavos($totalCentavos + Carrito::aCentavos($recargoImporte));

            if (isset($contexto['total_esperado']) && $contexto['total_esperado'] !== null && $contexto['total_esperado'] !== '') {
                $esperadoStr = (string) $contexto['total_esperado'];
                $centavosEsperado = preg_match('/^\d+(\.\d{1,2})?$/', $esperadoStr)
                    ? Carrito::aCentavos($esperadoStr)
                    : -1;
                $centavosTotalCobrado = Carrito::aCentavos($totalCobrado);

                if ($centavosEsperado !== $centavosTotalCobrado && $centavosEsperado !== $totalCentavos) {
                    throw new ReglaNegocioException(
                        "El total enviado no coincide con el total calculado por el sistema (\${$totalCobrado}). Revisa los importes e intenta de nuevo.",
                        'total'
                    );
                }
            }

            // PASO 4: Insertar el encabezado en la tabla `operaciones` y generar el folio único
            $tipo = $contexto['tipo'] === 'Compra' ? 'Compra' : 'Venta';
            $prefijo = $tipo === 'Compra' ? 'CMP' : 'VTA';
            $folioTemporal = $prefijo . '-TMP-' . bin2hex(random_bytes(6));
            $bancoTarjeta = $datosPago['tarjeta_banco'] ?? ($datosPago['tarjeta_marca'] ?? null);
            $descontarStockAhora = !($contexto['metodo_pago'] === 'Transferencia bancaria'
                && ($datosPago['estado_pago'] ?? '') === 'Pendiente de pago');

            $this->ejecutar(
                'INSERT INTO operaciones
                    (folio, tipo, cliente_id, empleado_id, subtotal_productos, recargo_porcentaje,
                     recargo_importe, total, metodo_pago, estado_pago, inventario_descontado,
                     monto_recibido, cambio, tarjeta_banco, tarjeta_marca, tarjeta_ultimos4,
                     referencia_pago, token_idempotencia, creado_en, pagado_en)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), ?)',
                [
                    $folioTemporal,
                    $tipo,
                    $contexto['cliente_id'] ?? null,
                    $contexto['empleado_id'] ?? null,
                    $importeProductos,
                    $recargoPorcentaje,
                    $recargoImporte,
                    $totalCobrado,
                    $contexto['metodo_pago'],
                    $datosPago['estado_pago'],
                    $descontarStockAhora ? 1 : 0,
                    $datosPago['monto_recibido'] ?? null,
                    $datosPago['cambio'] ?? null,
                    $bancoTarjeta,
                    $bancoTarjeta,
                    $datosPago['tarjeta_ultimos4'] ?? null,
                    $datosPago['referencia_pago'] ?? null,
                    $token !== '' ? $token : null,
                    in_array($datosPago['estado_pago'], ['Pagado', 'Confirmado'], true) ? date('Y-m-d H:i:s') : null,
                ]
            );

            $operacionId = (int) $this->db->lastInsertId();
            $folioFinal = sprintf('%s-%s-%06d', $prefijo, date('Ymd'), $operacionId);

            if ($contexto['metodo_pago'] === 'Transferencia bancaria') {
                $cfgCuenta = TransferenciaModel::obtenerConfigCuenta();
                $referenciaNumerica = TransferenciaModel::generarReferenciaNumerica($operacionId);
                $conceptoTransferencia = 'Pago ' . $folioFinal;

                $this->ejecutar(
                    'UPDATE operaciones SET folio = ?, referencia_pago = ? WHERE id = ?',
                    [$folioFinal, $referenciaNumerica, $operacionId]
                );

                $this->ejecutar(
                    "INSERT INTO transferencias_bancarias
                        (operacion_id, beneficiario, banco_receptor, clabe_receptora,
                         monto_esperado, concepto, referencia_numerica, estado, creado_en)
                     VALUES (?, ?, ?, ?, ?, ?, ?, 'Pendiente de pago', NOW())",
                    [
                        $operacionId,
                        $cfgCuenta['beneficiario'],
                        $cfgCuenta['banco_receptor'],
                        $cfgCuenta['clabe'],
                        $totalCobrado,
                        $conceptoTransferencia,
                        $referenciaNumerica,
                    ]
                );
            } else {
                $this->ejecutar('UPDATE operaciones SET folio = ? WHERE id = ?', [$folioFinal, $operacionId]);
            }

            // PASO 5: Insertar cada artículo en `operacion_detalles` y descontar existencias en `productos` (si aplica ahora)
            foreach ($renglones as $r) {
                $this->ejecutar(
                    'INSERT INTO operacion_detalles
                        (operacion_id, producto_id, nombre_producto, cantidad, precio_unitario, subtotal)
                     VALUES (?, ?, ?, ?, ?, ?)',
                    [
                        $operacionId,
                        $r['producto_id'],
                        $r['nombre_producto'],
                        $r['cantidad'],
                        $r['precio_unitario'],
                        $r['subtotal'],
                    ]
                );

                if ($descontarStockAhora) {
                    $this->ejecutar(
                        'UPDATE productos SET cantidad = cantidad - ? WHERE id = ?',
                        [$r['cantidad'], $r['producto_id']]
                    );
                }
            }

            if (!empty($contexto['forzar_fallo_prueba'])) {
                throw new RuntimeException('Fallo forzado para comprobar reversión de transacción.');
            }

            return $operacionId;
        });
    }

    // =========================================================================
    // 2. CONFIRMAR COBRO PRESENCIAL EN EFECTIVO (SIN VOLVER A DESCONTAR STOCK)
    // =========================================================================
    public function confirmarCobroPresencial(int $operacionId, int $empleadoId, $montoRecibidoRaw): array
    {
        return $this->enTransaccion(function () use ($operacionId, $empleadoId, $montoRecibidoRaw): array {
            $op = $this->uno(
                'SELECT id, folio, total, metodo_pago, estado_pago
                   FROM operaciones
                  WHERE id = ?
                  FOR UPDATE',
                [$operacionId]
            );

            if ($op === null) {
                throw new ReglaNegocioException('La operación indicada no existe.');
            }
            if ($op['metodo_pago'] !== 'Efectivo') {
                throw new ReglaNegocioException('Solo las operaciones en efectivo requieren cobro presencial.');
            }
            if ($op['estado_pago'] !== 'Pendiente') {
                throw new ReglaNegocioException('Esta operación ya fue cobrada anteriormente.');
            }

            $efectivo = PagoServicio::validarEfectivo((string) $op['total'], $montoRecibidoRaw);

            $this->ejecutar(
                "UPDATE operaciones
                    SET estado_pago = 'Pagado',
                        empleado_id = ?,
                        monto_recibido = ?,
                        cambio = ?,
                        pagado_en = NOW()
                  WHERE id = ?",
                [$empleadoId, $efectivo['monto_recibido'], $efectivo['cambio'], $operacionId]
            );

            return [
                'folio'          => $op['folio'],
                'total'          => $op['total'],
                'monto_recibido' => $efectivo['monto_recibido'],
                'cambio'         => $efectivo['cambio'],
            ];
        });
    }

    // =========================================================================
    // 3. CONSULTAS DE VENTAS, COMPRAS Y DETALLES PARA TICKETS
    // =========================================================================
    public function buscarConDetalles(int $id): ?array
    {
        $op = $this->uno(
            'SELECT o.*,
                    c.usuario AS cliente_usuario,
                    c.nombre  AS cliente_nombre,
                    e.usuario AS empleado_usuario,
                    e.nombre  AS empleado_nombre
               FROM operaciones o
               LEFT JOIN usuarios c ON c.id = o.cliente_id
               LEFT JOIN usuarios e ON e.id = o.empleado_id
              WHERE o.id = ?',
            [$id]
        );

        if ($op === null) {
            return null;
        }

        $op['detalles'] = $this->todos(
            'SELECT id, producto_id, nombre_producto, cantidad, precio_unitario, subtotal
               FROM operacion_detalles
              WHERE operacion_id = ?
              ORDER BY id ASC',
            [$id]
        );

        $op['transferencia'] = $op['metodo_pago'] === 'Transferencia bancaria'
            ? (new TransferenciaModel())->buscarPorOperacion($id)
            : null;

        return $op;
    }

    public function buscarPorToken(string $token): ?array
    {
        if ($token === '') {
            return null;
        }
        return $this->uno('SELECT id, folio FROM operaciones WHERE token_idempotencia = ?', [$token]);
    }

    public function listarParaVentas(int $empleadoId, bool $verTodas, string $busqueda = ''): array
    {
        $condiciones = [];
        $parametros = [];

        if (!$verTodas) {
            $condiciones[] = "(o.empleado_id = ? OR (o.tipo = 'Compra' AND o.metodo_pago = 'Efectivo' AND o.estado_pago = 'Pendiente') OR (o.metodo_pago = 'Transferencia bancaria' AND o.estado_pago = 'En revisión'))";
            $parametros[] = $empleadoId;
        }

        if ($busqueda !== '') {
            $condiciones[] = '(o.folio LIKE ? OR c.nombre LIKE ? OR c.usuario LIKE ? OR e.nombre LIKE ?)';
            $like = $this->patronLike($busqueda);
            array_push($parametros, $like, $like, $like, $like);
        }

        $sql = 'SELECT o.*,
                       c.usuario AS cliente_usuario,
                       c.nombre  AS cliente_nombre,
                       e.usuario AS empleado_usuario,
                       e.nombre  AS empleado_nombre,
                       tb.referencia_numerica,
                       tb.clave_rastreo
                  FROM operaciones o
                  LEFT JOIN usuarios c ON c.id = o.cliente_id
                  LEFT JOIN usuarios e ON e.id = o.empleado_id
                  LEFT JOIN transferencias_bancarias tb ON tb.operacion_id = o.id';

        if ($condiciones) {
            $sql .= ' WHERE ' . implode(' AND ', $condiciones);
        }

        return $this->todos($sql . ' ORDER BY o.id DESC', $parametros);
    }

    public function listarPorCliente(int $clienteId, string $busqueda = ''): array
    {
        $sql = 'SELECT o.*,
                       e.nombre AS empleado_nombre,
                       tb.referencia_numerica,
                       tb.clave_rastreo,
                       tb.banco_emisor,
                       tb.motivo_rechazo,
                       tb.estado AS transferencia_estado
                  FROM operaciones o
                  LEFT JOIN usuarios e ON e.id = o.empleado_id
                  LEFT JOIN transferencias_bancarias tb ON tb.operacion_id = o.id
                 WHERE o.cliente_id = ?';
        $parametros = [$clienteId];

        if ($busqueda !== '') {
            $sql .= ' AND (o.folio LIKE ? OR o.metodo_pago LIKE ? OR o.estado_pago LIKE ?)';
            $like = $this->patronLike($busqueda);
            array_push($parametros, $like, $like, $like);
        }

        return $this->todos($sql . ' ORDER BY o.id DESC', $parametros);
    }

    // =========================================================================
    // 4. MÓDULO «MIS REPORTES» — FILTROS POR DÍA, SEMANA (LUN-DOM) Y MES POR ROL
    // =========================================================================
    public static function resolverPeriodoReporte(
        string $tipoPeriodo,
        string $valorFecha = '',
        string $valorSemana = '',
        string $valorMes = ''
    ): array {
        $tipo = in_array($tipoPeriodo, ['dia', 'semana', 'mes'], true) ? $tipoPeriodo : 'mes';

        $hoy = new DateTimeImmutable('today');
        $fechaVal = preg_match('/^\d{4}-\d{2}-\d{2}$/', $valorFecha) ? $valorFecha : $hoy->format('Y-m-d');
        $mesVal = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $valorMes) ? $valorMes : $hoy->format('Y-m');
        $semanaVal = $valorSemana !== '' ? $valorSemana : $hoy->format('o-\WW');

        $mesesEs = [
            '01' => 'Enero', '02' => 'Febrero', '03' => 'Marzo', '04' => 'Abril',
            '05' => 'Mayo', '06' => 'Junio', '07' => 'Julio', '08' => 'Agosto',
            '09' => 'Septiembre', '10' => 'Octubre', '11' => 'Noviembre', '12' => 'Diciembre',
        ];

        if ($tipo === 'dia') {
            try {
                $dt = new DateTimeImmutable($fechaVal);
            } catch (Throwable $e) {
                $dt = $hoy;
                $fechaVal = $dt->format('Y-m-d');
            }
            $inicio = $dt->format('Y-m-d 00:00:00');
            $fin = $dt->format('Y-m-d 23:59:59');
            $etiqueta = sprintf('Día: %s (%s)', $dt->format('d/m/Y'), $dt->format('Y-m-d'));
        } elseif ($tipo === 'semana') {
            if (preg_match('/^(\d{4})-W(0[1-9]|[1-4]\d|5[0-3])$/', $semanaVal, $m)) {
                $dtLunes = $hoy->setISODate((int) $m[1], (int) $m[2], 1);
            } elseif (preg_match('/^\d{4}-\d{2}-\d{2}$/', $semanaVal)) {
                $dtBase = new DateTimeImmutable($semanaVal);
                $diaIso = (int) $dtBase->format('N');
                $dtLunes = $dtBase->modify('-' . ($diaIso - 1) . ' days');
            } else {
                $dtBase = new DateTimeImmutable($fechaVal);
                $diaIso = (int) $dtBase->format('N');
                $dtLunes = $dtBase->modify('-' . ($diaIso - 1) . ' days');
            }
            $dtDomingo = $dtLunes->modify('+6 days');
            $semanaVal = $dtLunes->format('o-\WW');
            $inicio = $dtLunes->format('Y-m-d 00:00:00');
            $fin = $dtDomingo->format('Y-m-d 23:59:59');
            $etiqueta = sprintf(
                'Semana %s (Lunes %s al Domingo %s)',
                $semanaVal,
                $dtLunes->format('d/m/Y'),
                $dtDomingo->format('d/m/Y')
            );
        } else {
            try {
                $dtPrimero = new DateTimeImmutable($mesVal . '-01');
            } catch (Throwable $e) {
                $dtPrimero = new DateTimeImmutable($hoy->format('Y-m-01'));
                $mesVal = $dtPrimero->format('Y-m');
            }
            $dtUltimo = $dtPrimero->modify('last day of this month');
            $inicio = $dtPrimero->format('Y-m-d 00:00:00');
            $fin = $dtUltimo->format('Y-m-d 23:59:59');
            $numMes = $dtPrimero->format('m');
            $nombreMes = $mesesEs[$numMes] ?? $numMes;
            $etiqueta = sprintf(
                'Mes: %s %s (%s al %s)',
                $nombreMes,
                $dtPrimero->format('Y'),
                $dtPrimero->format('d/m/Y'),
                $dtUltimo->format('d/m/Y')
            );
        }

        return [
            'tipo_periodo' => $tipo,
            'fecha'        => $fechaVal,
            'semana'       => $semanaVal,
            'mes'          => $mesVal,
            'inicio'       => $inicio,
            'fin'          => $fin,
            'etiqueta'     => $etiqueta,
        ];
    }

    public function consultarMisReportes(int $usuarioId, string $rol, string $inicio, string $fin): array
    {
        // Filtro estricto en servidor según la sesión autenticada:
        // - Cliente: solo sus compras (o.cliente_id = session.id)
        // - Empleado: solo las ventas que registró (o.empleado_id = session.id)
        // - Administrador: reporte general de todas las ventas del periodo
        $parametros = [];
        if ($rol === Permisos::CLIENTE) {
            $condicionUsuario = 'o.cliente_id = ? AND ';
            $parametros[] = $usuarioId;
        } elseif ($rol === Permisos::EMPLEADO) {
            $condicionUsuario = 'o.empleado_id = ? AND ';
            $parametros[] = $usuarioId;
        } else {
            $condicionUsuario = '';
        }

        $parametros[] = $inicio;
        $parametros[] = $fin;

        $operaciones = $this->todos(
            "SELECT o.*,
                    c.usuario AS cliente_usuario,
                    c.nombre  AS cliente_nombre,
                    e.usuario AS empleado_usuario,
                    e.nombre  AS empleado_nombre,
                    tb.referencia_numerica,
                    tb.clave_rastreo,
                    tb.banco_emisor,
                    tb.fecha_pago AS transferencia_fecha_pago,
                    tb.estado AS transferencia_estado
               FROM operaciones o
               LEFT JOIN usuarios c ON c.id = o.cliente_id
               LEFT JOIN usuarios e ON e.id = o.empleado_id
               LEFT JOIN transferencias_bancarias tb ON tb.operacion_id = o.id
              WHERE {$condicionUsuario}o.creado_en >= ?
                AND o.creado_en <= ?
              ORDER BY o.creado_en DESC, o.id DESC",
            $parametros
        );

        if (empty($operaciones)) {
            return [
                'operaciones'        => [],
                'total_periodo'      => '0.00',
                'conteo_operaciones' => 0,
                'conteo_pagadas'     => 0,
            ];
        }

        $ids = array_map(fn(array $row): int => (int) $row['id'], $operaciones);
        $marcadores = implode(',', array_fill(0, count($ids), '?'));

        // Obtener detalles de venta con su relación a productos conservando importes históricos
        $detallesRows = $this->todos(
            "SELECT d.id,
                    d.operacion_id,
                    d.producto_id,
                    d.nombre_producto,
                    d.cantidad,
                    d.precio_unitario,
                    d.subtotal,
                    p.cod_barras
               FROM operacion_detalles d
               LEFT JOIN productos p ON p.id = d.producto_id
              WHERE d.operacion_id IN ({$marcadores})
              ORDER BY d.id ASC",
            $ids
        );

        $detallesPorOperacion = [];
        foreach ($detallesRows as $det) {
            $opId = (int) $det['operacion_id'];
            $detallesPorOperacion[$opId][] = $det;
        }

        // Consultar devoluciones vinculadas en la tabla `devolucion` (con su fecha propia de trámite)
        $devolucionesPorOp = $this->consultarDevolucionesPorOperaciones($ids);
        // Consultar garantías vinculadas en la tabla `garantias` (con su estado y fecha de trámite)
        $garantiasPorOp = $this->consultarGarantiasPorOperaciones($ids);

        // Sumar en el total de ventas pagadas ÚNICAMENTE operaciones con pago confirmado/pagado,
        // contabilizando cada operación una sola vez aunque tenga varios productos o trámites.
        $totalPeriodoCentavos = 0;
        $operacionesVistas = [];
        $conteoPagadas = 0;

        foreach ($operaciones as &$op) {
            $opId = (int) $op['id'];
            $esPagoConfirmado = in_array((string) $op['estado_pago'], ['Pagado', 'Confirmado'], true);
            $op['es_pago_confirmado'] = $esPagoConfirmado;
            $op['detalles'] = $detallesPorOperacion[$opId] ?? [];
            $op['devoluciones_lista'] = $devolucionesPorOp['listas'][$opId] ?? [];
            $op['garantias_lista'] = $garantiasPorOp['listas'][$opId] ?? [];
            $op['devolucion_texto'] = $devolucionesPorOp['textos'][$opId] ?? 'Sin devolución';
            $op['garantia_texto'] = $garantiasPorOp['textos'][$opId] ?? 'Sin garantía registrada';

            if (!isset($operacionesVistas[$opId])) {
                $operacionesVistas[$opId] = true;
                if ($esPagoConfirmado) {
                    $conteoPagadas++;
                    $totalPeriodoCentavos += Carrito::aCentavos((string) $op['total']);
                }
            }
        }
        unset($op);

        return [
            'operaciones'        => $operaciones,
            'total_periodo'      => Carrito::deCentavos($totalPeriodoCentavos),
            'conteo_operaciones' => count($operacionesVistas),
            'conteo_pagadas'     => $conteoPagadas,
        ];
    }

    private function consultarDevolucionesPorOperaciones(array $operacionIds): array
    {
        if (empty($operacionIds)) {
            return ['textos' => [], 'listas' => []];
        }

        $marcadores = implode(',', array_fill(0, count($operacionIds), '?'));
        $filas = $this->todos(
            "SELECT dv.*, det.nombre_producto
               FROM devolucion dv
               INNER JOIN operacion_detalles det ON det.id = dv.operacion_detalle_id
              WHERE dv.operacion_id IN ({$marcadores})
              ORDER BY dv.id ASC",
            $operacionIds
        );

        $textos = [];
        $listas = [];
        foreach ($filas as $f) {
            $opId = (int) $f['operacion_id'];
            $estadoDev = (string) ($f['estado'] ?? 'Pendiente');
            $txt = sprintf(
                '%s [%s]: %dx %s ($%s) - %s (Fecha: %s)',
                $f['folio_devolucion'],
                $estadoDev,
                (int) $f['cantidad'],
                $f['nombre_producto'],
                number_format((float) $f['importe_devuelto'], 2, '.', ''),
                $f['motivo'],
                $f['fecha']
            );
            $textos[$opId] = isset($textos[$opId]) ? ($textos[$opId] . ' | ' . $txt) : $txt;
            $listas[$opId][] = $f;
        }

        return ['textos' => $textos, 'listas' => $listas];
    }

    private function consultarGarantiasPorOperaciones(array $operacionIds): array
    {
        if (empty($operacionIds)) {
            return ['textos' => [], 'listas' => []];
        }

        (new GarantiaModel())->actualizarEstadosVencidos();

        $marcadores = implode(',', array_fill(0, count($operacionIds), '?'));
        $filas = $this->todos(
            "SELECT g.*, det.nombre_producto
               FROM garantias g
               INNER JOIN operacion_detalles det ON det.id = g.operacion_detalle_id
              WHERE g.operacion_id IN ({$marcadores})
              ORDER BY g.id ASC",
            $operacionIds
        );

        $textos = [];
        $listas = [];
        foreach ($filas as $f) {
            $opId = (int) $f['operacion_id'];
            $fechaTramite = !empty($f['fecha_aplicacion']) ? $f['fecha_aplicacion'] : $f['fecha_registro'];
            $res = !empty($f['resolucion']) ? (' - ' . $f['resolucion']) : '';
            $txt = sprintf(
                '%s [%s]: %dx %s%s (Vence: %s | Trámite: %s)',
                $f['folio_garantia'],
                $f['estado'],
                (int) $f['cantidad'],
                $f['nombre_producto'],
                $res,
                $f['fecha_vencimiento'],
                $fechaTramite
            );
            $textos[$opId] = isset($textos[$opId]) ? ($textos[$opId] . ' | ' . $txt) : $txt;
            $listas[$opId][] = $f;
        }

        return ['textos' => $textos, 'listas' => $listas];
    }

    // =========================================================================
    // 5. REPORTES DE DEVOLUCIONES, GARANTÍAS, PRODUCTOS Y USUARIOS POR ROL
    // =========================================================================
    public function consultarReporteDevoluciones(int $usuarioId, string $rol, string $inicio, string $fin): array
    {
        $params = [];
        $condRol = '';
        if ($rol === Permisos::CLIENTE) {
            $condRol = 'o.cliente_id = ? AND ';
            $params[] = $usuarioId;
        } elseif ($rol === Permisos::EMPLEADO) {
            $condRol = 'o.empleado_id = ? AND ';
            $params[] = $usuarioId;
        }
        $params[] = $inicio;
        $params[] = $fin;

        // Filtro aplicado a la fecha de la venta original (o.creado_en) mostrando también dv.fecha
        $filas = $this->todos(
            "SELECT dv.*,
                    o.folio AS folio_venta,
                    o.creado_en AS fecha_venta,
                    det.nombre_producto,
                    c.nombre AS cliente_nombre,
                    e.nombre AS empleado_nombre,
                    u.nombre AS procesador_nombre
               FROM devolucion dv
               INNER JOIN operaciones o ON o.id = dv.operacion_id
               INNER JOIN operacion_detalles det ON det.id = dv.operacion_detalle_id
               LEFT JOIN usuarios c ON c.id = o.cliente_id
               LEFT JOIN usuarios e ON e.id = o.empleado_id
               LEFT JOIN usuarios u ON u.id = dv.usuario_id
              WHERE {$condRol}o.creado_en >= ?
                AND o.creado_en <= ?
              ORDER BY dv.fecha DESC, dv.id DESC",
            $params
        );

        $totalCentavos = 0;
        foreach ($filas as $f) {
            $totalCentavos += Carrito::aCentavos((string) $f['importe_devuelto']);
        }

        return [
            'registros'     => $filas,
            'total_periodo' => Carrito::deCentavos($totalCentavos),
            'conteo'        => count($filas),
        ];
    }

    public function consultarReporteGarantias(int $usuarioId, string $rol, string $inicio, string $fin): array
    {
        (new GarantiaModel())->actualizarEstadosVencidos();

        $params = [];
        $condRol = '';
        if ($rol === Permisos::CLIENTE) {
            $condRol = 'o.cliente_id = ? AND ';
            $params[] = $usuarioId;
        } elseif ($rol === Permisos::EMPLEADO) {
            $condRol = 'o.empleado_id = ? AND ';
            $params[] = $usuarioId;
        }
        $params[] = $inicio;
        $params[] = $fin;

        // Filtro aplicado a la fecha de la venta original (o.creado_en) mostrando también fecha de trámite
        $filas = $this->todos(
            "SELECT g.*,
                    o.folio AS folio_venta,
                    o.creado_en AS fecha_venta,
                    det.nombre_producto,
                    c.nombre AS cliente_nombre,
                    e.nombre AS empleado_nombre,
                    ur.nombre AS usuario_registro_nombre,
                    ua.nombre AS usuario_atendio_nombre
               FROM garantias g
               INNER JOIN operaciones o ON o.id = g.operacion_id
               INNER JOIN operacion_detalles det ON det.id = g.operacion_detalle_id
               LEFT JOIN usuarios c ON c.id = o.cliente_id
               LEFT JOIN usuarios e ON e.id = o.empleado_id
               LEFT JOIN usuarios ur ON ur.id = g.usuario_registro_id
               LEFT JOIN usuarios ua ON ua.id = g.usuario_atendio_id
              WHERE {$condRol}o.creado_en >= ?
                AND o.creado_en <= ?
              ORDER BY g.id DESC",
            $params
        );

        $totalCentavos = 0;
        foreach ($filas as $f) {
            $totalCentavos += Carrito::aCentavos((string) $f['importe_reembolsado']);
        }

        return [
            'registros'     => $filas,
            'total_periodo' => Carrito::deCentavos($totalCentavos),
            'conteo'        => count($filas),
        ];
    }

    public function consultarReporteProductos(): array
    {
        $filas = $this->todos(
            "SELECT p.*,
                    COALESCE((
                        SELECT SUM(d.cantidad)
                          FROM operacion_detalles d
                          INNER JOIN operaciones o ON o.id = d.operacion_id
                         WHERE d.producto_id = p.id AND o.estado_pago IN ('Pagado', 'Confirmado')
                    ), 0) AS unidades_vendidas,
                    COALESCE((
                        SELECT SUM(dv.cantidad)
                          FROM devolucion dv
                         WHERE dv.producto_id = p.id
                    ), 0) AS unidades_devueltas
               FROM productos p
              ORDER BY p.nombre ASC"
        );

        $valorInventarioCentavos = 0;
        foreach ($filas as $f) {
            if ((int) $f['activo'] === 1) {
                $valorInventarioCentavos += Carrito::aCentavos((string) $f['costo_venta']) * (int) $f['cantidad'];
            }
        }

        return [
            'registros'     => $filas,
            'total_periodo' => Carrito::deCentavos($valorInventarioCentavos),
            'conteo'        => count($filas),
        ];
    }

    public function consultarReporteUsuarios(): array
    {
        $filas = $this->todos(
            "SELECT u.id, u.usuario, u.nombre, u.correo, u.telefono, u.sexo, u.activo, u.creado_en,
                    r.nombre AS rol,
                    COALESCE((
                        SELECT COUNT(*) FROM operaciones o
                         WHERE (o.empleado_id = u.id OR o.cliente_id = u.id)
                           AND o.estado_pago IN ('Pagado', 'Confirmado')
                    ), 0) AS total_operaciones
               FROM usuarios u
               INNER JOIN roles r ON r.id = u.rol_id
              ORDER BY r.id ASC, u.nombre ASC"
        );

        return [
            'registros'     => $filas,
            'total_periodo' => (string) count($filas),
            'conteo'        => count($filas),
        ];
    }
}
