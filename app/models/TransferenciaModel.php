<?php
declare(strict_types=1);

// =============================================================================
// ARCHIVO: app/models/TransferenciaModel.php
// PROPÓSITO: Lógica de negocio y persistencia para pagos por
//            «Transferencia bancaria» (datos de cuenta destino, carga segura
//            de comprobante, prevención de duplicados y revisión/confirmación).
// =============================================================================

final class TransferenciaModel extends Model
{
    public const MAX_BYTES_COMPROBANTE = 5242880; // 5 MB

    public static function obtenerConfigCuenta(): array
    {
        $config = require RAIZ_DIR . '/config/config.php';
        $cfg = $config['transferencia'] ?? [];

        return [
            'beneficiario'   => (string) ($cfg['beneficiario'] ?? 'Tienda Mi Despensa S.A. de C.V.'),
            'banco_receptor' => (string) ($cfg['banco_receptor'] ?? 'BBVA México (Cuenta de práctica)'),
            'clabe'          => (string) ($cfg['clabe'] ?? '012180015432198765'),
            'simulado'       => (bool) ($cfg['simulado'] ?? true),
            'etiqueta'       => (string) ($cfg['etiqueta'] ?? 'Pago simulado'),
        ];
    }

    public static function directorioComprobantes(): string
    {
        $dir = RAIZ_DIR . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'comprobantes_transferencia';
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        return $dir;
    }

    /**
     * Genera una referencia numérica única de hasta 7 dígitos (1000001..9999999).
     */
    public static function generarReferenciaNumerica(int $operacionId): string
    {
        $num = 1000000 + ($operacionId % 8999999);
        return (string) $num;
    }

    public function buscarPorOperacion(int $operacionId): ?array
    {
        return $this->uno(
            'SELECT tb.*,
                    r.nombre AS revisor_nombre,
                    r.usuario AS revisor_usuario
               FROM transferencias_bancarias tb
               LEFT JOIN usuarios r ON r.id = tb.revisado_por
              WHERE tb.operacion_id = ?',
            [$operacionId]
        );
    }

    // =========================================================================
    // 1. REGISTRAR O REENVIAR COMPROBANTE DE TRANSFERENCIA (CLIENTE)
    // =========================================================================
    public function registrarComprobante(
        int $operacionId,
        int $clienteId,
        array $entrada,
        ?array $archivoSubido
    ): array {
        $bancoEmisor = Validador::limpiar($entrada['banco_emisor'] ?? '') ?? '';
        $fechaPago = Validador::limpiar($entrada['fecha_pago'] ?? '') ?? '';
        $claveRastreoRaw = Validador::limpiar($entrada['clave_rastreo'] ?? '') ?? '';
        $claveRastreo = strtoupper(preg_replace('/\s+/', ' ', $claveRastreoRaw) ?? '');

        if (mb_strlen($bancoEmisor) < 2 || mb_strlen($bancoEmisor) > 100) {
            throw new ReglaNegocioException('Ingresa el banco emisor (entre 2 y 100 caracteres).', 'banco_emisor');
        }

        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $fechaPago)) {
            throw new ReglaNegocioException('Indica una fecha de pago válida (AAAA-MM-DD).', 'fecha_pago');
        }
        [$anio, $mes, $dia] = array_map('intval', explode('-', $fechaPago));
        if (!checkdate($mes, $dia, $anio)) {
            throw new ReglaNegocioException('La fecha de pago indicada no es válida.', 'fecha_pago');
        }

        if (mb_strlen($claveRastreo) < 6 || mb_strlen($claveRastreo) > 80 || !preg_match('/^[A-Z0-9._\/-]+$/', $claveRastreo)) {
            throw new ReglaNegocioException(
                'Ingresa una clave de rastreo válida (entre 6 y 80 caracteres alfanuméricos o guiones).',
                'clave_rastreo'
            );
        }

        // Validar archivo comprobante (PDF, JPG o PNG; máximo 5 MB)
        $metaArchivo = $this->validarArchivoComprobante($archivoSubido);

        $rutaDestinoFinal = null;
        $archivoAnterior = null;

        try {
            $resultado = $this->enTransaccion(function () use (
                $operacionId,
                $clienteId,
                $bancoEmisor,
                $fechaPago,
                $claveRastreo,
                $metaArchivo,
                &$rutaDestinoFinal,
                &$archivoAnterior
            ): array {
                $op = $this->uno(
                    'SELECT id, folio, cliente_id, total, metodo_pago, estado_pago
                       FROM operaciones
                      WHERE id = ?
                      FOR UPDATE',
                    [$operacionId]
                );

                if ($op === null) {
                    throw new ReglaNegocioException('La compra indicada no existe.');
                }
                if ((int) ($op['cliente_id'] ?? 0) !== $clienteId) {
                    throw new ReglaNegocioException('No tienes permiso para registrar comprobantes en una compra de otra cuenta.', 'permiso');
                }
                if ($op['metodo_pago'] !== 'Transferencia bancaria') {
                    throw new ReglaNegocioException('Esta compra no corresponde al método de pago por transferencia bancaria.');
                }

                $tb = $this->uno(
                    'SELECT * FROM transferencias_bancarias WHERE operacion_id = ? FOR UPDATE',
                    [$operacionId]
                );
                if ($tb === null) {
                    throw new ReglaNegocioException('No se encontraron los datos de transferencia de esta compra.');
                }

                if ($tb['estado'] === 'Confirmado') {
                    throw new ReglaNegocioException('El pago de esta compra ya fue confirmado y no puede modificarse.');
                }
                if ($tb['estado'] === 'En revisión') {
                    throw new ReglaNegocioException('Ya existe un comprobante en revisión para esta compra. Espera la validación del personal.');
                }
                if (!in_array($tb['estado'], ['Pendiente de pago', 'Rechazado'], true)) {
                    throw new ReglaNegocioException('El estado actual de la operación no permite registrar un comprobante.');
                }

                // Evitar que la misma clave de rastreo (mismo pago) se registre para dos ventas distintas
                $duplicado = $this->uno(
                    "SELECT tb.operacion_id, o.folio
                       FROM transferencias_bancarias tb
                       INNER JOIN operaciones o ON o.id = tb.operacion_id
                      WHERE tb.operacion_id <> ?
                        AND UPPER(tb.clave_rastreo) = UPPER(?)
                        AND tb.estado IN ('En revisión', 'Confirmado')
                      FOR UPDATE",
                    [$operacionId, $claveRastreo]
                );
                if ($duplicado !== null) {
                    throw new ReglaNegocioException(
                        "La clave de rastreo «{$claveRastreo}» ya fue registrada en otra compra ({$duplicado['folio']}). No es posible usar el mismo pago para dos ventas.",
                        'clave_rastreo'
                    );
                }

                // Guardar el archivo en almacenamiento restringido
                $nombreSeguro = sprintf(
                    'comp_%d_%s_%s.%s',
                    $operacionId,
                    date('YmdHis'),
                    bin2hex(random_bytes(6)),
                    $metaArchivo['extension']
                );
                $rutaDestinoFinal = self::directorioComprobantes() . DIRECTORY_SEPARATOR . $nombreSeguro;

                $copiado = is_uploaded_file($metaArchivo['tmp_name'])
                    ? move_uploaded_file($metaArchivo['tmp_name'], $rutaDestinoFinal)
                    : copy($metaArchivo['tmp_name'], $rutaDestinoFinal);

                if (!$copiado || !is_file($rutaDestinoFinal)) {
                    throw new ReglaNegocioException('No fue posible guardar el archivo del comprobante en el servidor.', 'comprobante');
                }

                if (!empty($tb['comprobante_archivo'])) {
                    $archivoAnterior = (string) $tb['comprobante_archivo'];
                }

                $ahora = date('Y-m-d H:i:s');

                $this->ejecutar(
                    "UPDATE transferencias_bancarias
                        SET banco_emisor = ?,
                            fecha_pago = ?,
                            clave_rastreo = ?,
                            comprobante_archivo = ?,
                            comprobante_nombre_original = ?,
                            comprobante_mime = ?,
                            comprobante_tamano = ?,
                            estado = 'En revisión',
                            motivo_rechazo = NULL,
                            resolucion = NULL,
                            enviado_en = ?
                      WHERE operacion_id = ?",
                    [
                        $bancoEmisor,
                        $fechaPago,
                        $claveRastreo,
                        $nombreSeguro,
                        $metaArchivo['nombre_original'],
                        $metaArchivo['mime'],
                        $metaArchivo['tamano'],
                        $ahora,
                        $operacionId,
                    ]
                );

                $this->ejecutar(
                    "UPDATE operaciones
                        SET estado_pago = 'En revisión'
                      WHERE id = ?",
                    [$operacionId]
                );

                return [
                    'operacion_id'        => $operacionId,
                    'folio'               => $op['folio'],
                    'referencia_numerica' => $tb['referencia_numerica'],
                    'clave_rastreo'       => $claveRastreo,
                    'estado'              => 'En revisión',
                ];
            });

            // Eliminar comprobante anterior reemplazado (si existía) tras confirmar la transacción
            if ($archivoAnterior !== null) {
                $rutaVieja = self::directorioComprobantes() . DIRECTORY_SEPARATOR . basename($archivoAnterior);
                if (is_file($rutaVieja)) {
                    @unlink($rutaVieja);
                }
            }

            return $resultado;
        } catch (Throwable $e) {
            if ($rutaDestinoFinal !== null && is_file($rutaDestinoFinal)) {
                @unlink($rutaDestinoFinal);
            }
            throw $e;
        }
    }

    // =========================================================================
    // 2. LISTAR TRANSFERENCIAS PARA REVISIÓN DEL EMPLEADO / ADMINISTRADOR
    // =========================================================================
    public function listarParaRevision(?string $estadoFiltro = null): array
    {
        $params = [];
        $where = '';
        if ($estadoFiltro !== null && in_array($estadoFiltro, ['En revisión', 'Pendiente de pago', 'Confirmado', 'Rechazado'], true)) {
            $where = 'WHERE tb.estado = ?';
            $params[] = $estadoFiltro;
        }

        return $this->todos(
            "SELECT tb.*,
                    o.folio AS folio_venta,
                    o.total AS total_venta,
                    o.creado_en AS fecha_venta,
                    o.estado_pago AS operacion_estado_pago,
                    o.inventario_descontado,
                    c.id AS cliente_id,
                    c.nombre AS cliente_nombre,
                    c.usuario AS cliente_usuario,
                    r.nombre AS revisor_nombre,
                    r.usuario AS revisor_usuario
               FROM transferencias_bancarias tb
               INNER JOIN operaciones o ON o.id = tb.operacion_id
               LEFT JOIN usuarios c ON c.id = o.cliente_id
               LEFT JOIN usuarios r ON r.id = tb.revisado_por
              {$where}
              ORDER BY FIELD(tb.estado, 'En revisión', 'Pendiente de pago', 'Rechazado', 'Confirmado'),
                       COALESCE(tb.enviado_en, tb.creado_en) DESC,
                       tb.id DESC",
            $params
        );
    }

    public function contarEnRevision(): int
    {
        return (int) ($this->uno("SELECT COUNT(*) AS total FROM transferencias_bancarias WHERE estado = 'En revisión'")['total'] ?? 0);
    }

    // =========================================================================
    // 3. CONFIRMAR PAGO POR TRANSFERENCIA (ATÓMICO E IDEMPOTENTE)
    // =========================================================================
    public function confirmarPago(int $operacionId, int $empleadoId): array
    {
        return $this->enTransaccion(function () use ($operacionId, $empleadoId): array {
            $op = $this->uno(
                'SELECT id, folio, total, metodo_pago, estado_pago, inventario_descontado
                   FROM operaciones
                  WHERE id = ?
                  FOR UPDATE',
                [$operacionId]
            );

            if ($op === null) {
                throw new ReglaNegocioException('La operación indicada no existe.');
            }
            if ($op['metodo_pago'] !== 'Transferencia bancaria') {
                throw new ReglaNegocioException('La operación indicada no corresponde a una transferencia bancaria.');
            }

            $tb = $this->uno(
                'SELECT * FROM transferencias_bancarias WHERE operacion_id = ? FOR UPDATE',
                [$operacionId]
            );
            if ($tb === null) {
                throw new ReglaNegocioException('No existen datos de transferencia vinculados a esta operación.');
            }

            if ($tb['estado'] === 'Confirmado' || $op['estado_pago'] === 'Confirmado') {
                throw new ReglaNegocioException("El pago de la operación {$op['folio']} ya fue confirmado anteriormente.");
            }
            if ($tb['estado'] !== 'En revisión') {
                throw new ReglaNegocioException(
                    "Solo se pueden confirmar transferencias en estado «En revisión» (estado actual: «{$tb['estado']}»)."
                );
            }

            // Revalidar que la clave de rastreo no haya sido confirmada en otra operación
            if (!empty($tb['clave_rastreo'])) {
                $otraConfirmada = $this->uno(
                    "SELECT o.folio
                       FROM transferencias_bancarias tb2
                       INNER JOIN operaciones o ON o.id = tb2.operacion_id
                      WHERE tb2.operacion_id <> ?
                        AND UPPER(tb2.clave_rastreo) = UPPER(?)
                        AND tb2.estado = 'Confirmado'
                      FOR UPDATE",
                    [$operacionId, (string) $tb['clave_rastreo']]
                );
                if ($otraConfirmada !== null) {
                    throw new ReglaNegocioException(
                        "La clave de rastreo ya fue confirmada en otra venta ({$otraConfirmada['folio']}). Rechaza este pago."
                    );
                }
            }

            // Finalizar la venta descontando inventario una sola vez si aún no se descontó
            if ((int) $op['inventario_descontado'] === 0) {
                $detalles = $this->todos(
                    'SELECT id, producto_id, nombre_producto, cantidad
                       FROM operacion_detalles
                      WHERE operacion_id = ?
                      ORDER BY producto_id ASC',
                    [$operacionId]
                );

                foreach ($detalles as $det) {
                    $prod = $this->uno(
                        'SELECT id, nombre, cantidad, activo FROM productos WHERE id = ? FOR UPDATE',
                        [(int) $det['producto_id']]
                    );
                    if ($prod === null || (int) $prod['activo'] !== 1) {
                        throw new ReglaNegocioException(
                            "El producto «{$det['nombre_producto']}» ya no está activo en inventario."
                        );
                    }
                    if ((int) $prod['cantidad'] < (int) $det['cantidad']) {
                        throw new ReglaNegocioException(
                            "Stock insuficiente para finalizar la venta de «{$prod['nombre']}» (disponibles: {$prod['cantidad']}, requeridos: {$det['cantidad']})."
                        );
                    }

                    $this->ejecutar(
                        'UPDATE productos SET cantidad = cantidad - ? WHERE id = ?',
                        [(int) $det['cantidad'], (int) $det['producto_id']]
                    );
                }
            }

            $ahora = date('Y-m-d H:i:s');

            $this->ejecutar(
                "UPDATE operaciones
                    SET estado_pago = 'Confirmado',
                        empleado_id = ?,
                        inventario_descontado = 1,
                        pagado_en = ?
                  WHERE id = ?",
                [$empleadoId, $ahora, $operacionId]
            );

            $this->ejecutar(
                "UPDATE transferencias_bancarias
                    SET estado = 'Confirmado',
                        motivo_rechazo = NULL,
                        resolucion = 'Pago confirmado',
                        revisado_por = ?,
                        revisado_en = ?
                  WHERE operacion_id = ?",
                [$empleadoId, $ahora, $operacionId]
            );

            return [
                'operacion_id'  => $operacionId,
                'folio'         => $op['folio'],
                'total'         => $op['total'],
                'clave_rastreo' => $tb['clave_rastreo'],
                'estado'        => 'Confirmado',
            ];
        });
    }

    // =========================================================================
    // 4. RECHAZAR PAGO POR TRANSFERENCIA CON MOTIVO OBLIGATORIO
    // =========================================================================
    public function rechazarPago(int $operacionId, int $empleadoId, string $motivoRaw): array
    {
        $motivo = Validador::limpiar($motivoRaw) ?? '';
        if (mb_strlen($motivo) < 5 || mb_strlen($motivo) > 250) {
            throw new ReglaNegocioException('Debes escribir un motivo de rechazo claro (entre 5 y 250 caracteres).', 'motivo_rechazo');
        }

        return $this->enTransaccion(function () use ($operacionId, $empleadoId, $motivo): array {
            $op = $this->uno(
                'SELECT id, folio, metodo_pago, estado_pago
                   FROM operaciones
                  WHERE id = ?
                  FOR UPDATE',
                [$operacionId]
            );

            if ($op === null) {
                throw new ReglaNegocioException('La operación indicada no existe.');
            }
            if ($op['metodo_pago'] !== 'Transferencia bancaria') {
                throw new ReglaNegocioException('La operación indicada no corresponde a una transferencia bancaria.');
            }

            $tb = $this->uno(
                'SELECT * FROM transferencias_bancarias WHERE operacion_id = ? FOR UPDATE',
                [$operacionId]
            );
            if ($tb === null) {
                throw new ReglaNegocioException('No existen datos de transferencia vinculados a esta operación.');
            }

            if ($tb['estado'] === 'Confirmado' || $op['estado_pago'] === 'Confirmado') {
                throw new ReglaNegocioException("El pago de {$op['folio']} ya fue confirmado y no puede rechazarse.");
            }
            if ($tb['estado'] !== 'En revisión') {
                throw new ReglaNegocioException(
                    "Solo se pueden rechazar transferencias en estado «En revisión» (estado actual: «{$tb['estado']}»)."
                );
            }

            $ahora = date('Y-m-d H:i:s');
            $resolucion = 'Pago rechazado: ' . $motivo;

            $this->ejecutar(
                "UPDATE operaciones
                    SET estado_pago = 'Rechazado'
                  WHERE id = ?",
                [$operacionId]
            );

            $this->ejecutar(
                "UPDATE transferencias_bancarias
                    SET estado = 'Rechazado',
                        motivo_rechazo = ?,
                        resolucion = ?,
                        revisado_por = ?,
                        revisado_en = ?
                  WHERE operacion_id = ?",
                [$motivo, $resolucion, $empleadoId, $ahora, $operacionId]
            );

            return [
                'operacion_id'   => $operacionId,
                'folio'          => $op['folio'],
                'estado'         => 'Rechazado',
                'motivo_rechazo' => $motivo,
            ];
        });
    }

    // =========================================================================
    // 5. VALIDACIÓN ESTRICTA DEL ARCHIVO DE COMPROBANTE (PDF, JPG, PNG)
    // =========================================================================
    private function validarArchivoComprobante(?array $archivo): array
    {
        if ($archivo === null || !isset($archivo['error']) || (int) $archivo['error'] === UPLOAD_ERR_NO_FILE) {
            throw new ReglaNegocioException('Adjunta el comprobante de transferencia en formato PDF, JPG o PNG.', 'comprobante');
        }

        if ((int) $archivo['error'] !== UPLOAD_ERR_OK) {
            throw new ReglaNegocioException('No se pudo recibir el archivo del comprobante. Intenta subirlo nuevamente.', 'comprobante');
        }

        $tmpName = (string) ($archivo['tmp_name'] ?? '');
        $tamano = (int) ($archivo['size'] ?? 0);
        $nombreOriginal = basename((string) ($archivo['name'] ?? 'comprobante'));

        if ($tmpName === '' || !is_file($tmpName)) {
            throw new ReglaNegocioException('El archivo del comprobante no está disponible en el servidor.', 'comprobante');
        }
        if ($tamano <= 0) {
            throw new ReglaNegocioException('El archivo del comprobante está vacío.', 'comprobante');
        }
        if ($tamano > self::MAX_BYTES_COMPROBANTE) {
            throw new ReglaNegocioException('El comprobante supera el tamaño máximo permitido de 5 MB.', 'comprobante');
        }

        $ext = strtolower(pathinfo($nombreOriginal, PATHINFO_EXTENSION));
        $extensionesValidas = ['pdf', 'jpg', 'jpeg', 'png'];
        if (!in_array($ext, $extensionesValidas, true)) {
            throw new ReglaNegocioException('Formato no permitido. Solo se aceptan comprobantes en PDF, JPG o PNG.', 'comprobante');
        }

        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mimeReal = (string) $finfo->file($tmpName);

        $mapaPermitido = [
            'application/pdf' => 'pdf',
            'image/jpeg'      => 'jpg',
            'image/png'       => 'png',
        ];

        if (!isset($mapaPermitido[$mimeReal])) {
            throw new ReglaNegocioException(
                'El contenido del archivo no corresponde a un PDF, JPG o PNG válido.',
                'comprobante'
            );
        }

        // Comprobar coherencia entre extensión y MIME real
        $extEsperada = $mapaPermitido[$mimeReal];
        if (($extEsperada === 'pdf' && $ext !== 'pdf')
            || ($extEsperada === 'png' && $ext !== 'png')
            || ($extEsperada === 'jpg' && !in_array($ext, ['jpg', 'jpeg'], true))) {
            throw new ReglaNegocioException(
                'La extensión del archivo no coincide con su formato real (PDF, JPG o PNG).',
                'comprobante'
            );
        }

        return [
            'tmp_name'        => $tmpName,
            'tamano'          => $tamano,
            'nombre_original' => mb_substr($nombreOriginal, 0, 150),
            'mime'            => $mimeReal,
            'extension'       => $extEsperada,
        ];
    }
}
