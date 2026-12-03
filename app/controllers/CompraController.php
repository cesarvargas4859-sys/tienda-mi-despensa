<?php
declare(strict_types=1);

// =============================================================================
// ARCHIVO: app/controllers/CompraController.php
// PROPÓSITO: Controlador que realiza la COMPRA del cliente y maneja su carrito.
// =============================================================================

final class CompraController extends Controller
{
    // =========================================================================
    // 1. REALIZAR Y CONFIRMAR LA COMPRA DEL CLIENTE
    // =========================================================================
    public function confirmar(): void
    {
        $actual = $this->requerirPermiso('compras.operar');
        $this->requerirPost();

        $carrito = new Carrito('compra', (int) $actual['id']);
        $operacionModel = new OperacionModel();
        $productoModel = new ProductoModel();

        // PASO 1: Evitar compra duplicada si el cliente presiona dos veces confirmar
        $tokenRecibido = Validador::limpiar($_POST['token_confirmacion'] ?? '') ?? '';
        if ($tokenRecibido !== '') {
            $yaRegistrada = $operacionModel->buscarPorToken($tokenRecibido);
            if ($yaRegistrada !== null) {
                $carrito->vaciar();
                Sesion::flash('info', "Tu compra {$yaRegistrada['folio']} ya había sido procesada.");
                $this->redirigir('compras.ver', ['id' => (int) $yaRegistrada['id']]);
            }
        }

        // PASO 2: Verificar que el carrito tenga productos y revisar stock/precios actuales
        if ($carrito->estaVacio()) {
            $this->mostrarPantalla($actual, ['carrito' => ['Tu carrito está vacío. Agrega productos antes de confirmar.']], 422);
            return;
        }

        $inspeccion = $carrito->inspeccionar($productoModel, true);
        if (!empty($inspeccion['avisos_precio'])) {
            $this->mostrarPantalla($actual, ['cambio_precio' => $inspeccion['avisos_precio']], 409);
            return;
        }
        if (!empty($inspeccion['errores_stock'])) {
            $this->mostrarPantalla($actual, ['carrito' => $inspeccion['errores_stock']], 422);
            return;
        }

        // PASO 3: Validar método de pago elegido (Tarjeta, Efectivo en caja o Transferencia bancaria)
        $metodoPago = Validador::limpiar($_POST['metodo_pago'] ?? '') ?? '';
        if (!in_array($metodoPago, ['Tarjeta', 'Efectivo', 'Transferencia bancaria'], true)) {
            $this->mostrarPantalla($actual, ['metodo_pago' => ['Selecciona un método de pago válido (Tarjeta, Efectivo en caja o Transferencia bancaria).']], 422);
            return;
        }

        // Impedir que el cliente marque por sí mismo como pagado un cobro en efectivo o transferencia
        if ($metodoPago === 'Efectivo' && (
            (isset($_POST['estado_pago']) && $_POST['estado_pago'] !== 'Pendiente')
            || (isset($_POST['monto_recibido']) && trim((string) $_POST['monto_recibido']) !== '')
        )) {
            $this->mostrarPantalla($actual, [
                'metodo_pago' => ['El pago en efectivo solo puede ser confirmado presencialmente por un empleado en caja.'],
            ], 403);
            return;
        }
        if ($metodoPago === 'Transferencia bancaria'
            && isset($_POST['estado_pago'])
            && $_POST['estado_pago'] !== 'Pendiente de pago') {
            $this->mostrarPantalla($actual, [
                'metodo_pago' => ['El pago por transferencia bancaria solo puede ser confirmado por personal autorizado tras revisar el comprobante.'],
            ], 403);
            return;
        }

        // PASO 4: Guardar la compra, validar tarjeta (si aplica) y descontar stock en BD
        $tokenOperacion = $tokenRecibido !== '' ? $tokenRecibido : $carrito->tokenConfirmacion();

        try {
            $operacionId = $operacionModel->registrarOperacion([
                'tipo'               => 'Compra',
                'cliente_id'         => (int) $actual['id'],
                'empleado_id'        => null,
                'metodo_pago'        => $metodoPago,
                'token_idempotencia' => $tokenOperacion,
                'total_esperado'     => $_POST['total_esperado'] ?? null,
                'resolver_pago'      => function (string $totalAutoritativo) use ($metodoPago): array {
                    if ($metodoPago === 'Efectivo') {
                        return [
                            'estado_pago'        => 'Pendiente',
                            'porcentaje_recargo' => '0.00',
                            'importe_recargo'    => '0.00',
                            'total_cobrado'      => $totalAutoritativo,
                            'monto_recibido'     => null,
                            'cambio'             => null,
                        ];
                    }

                    if ($metodoPago === 'Transferencia bancaria') {
                        return [
                            'estado_pago'        => 'Pendiente de pago',
                            'porcentaje_recargo' => '0.00',
                            'importe_recargo'    => '0.00',
                            'total_cobrado'      => $totalAutoritativo,
                            'monto_recibido'     => null,
                            'cambio'             => null,
                        ];
                    }

                    $tj = PagoServicio::validarTarjetaSimulada($_POST, $totalAutoritativo);
                    return [
                        'estado_pago'        => 'Pagado',
                        'porcentaje_recargo' => $tj['porcentaje_recargo'],
                        'importe_recargo'    => $tj['importe_recargo'],
                        'total_cobrado'      => $tj['total_cobrado'],
                        'tarjeta_banco'      => $tj['banco'],
                        'tarjeta_marca'      => $tj['marca'],
                        'tarjeta_ultimos4'   => $tj['ultimos4'],
                        'referencia_pago'    => $tj['referencia'],
                    ];
                },
            ], $inspeccion['items']);

            // PASO 5: Limpiar el carrito únicamente cuando la compra se guardó con éxito
            $carrito->vaciar();
            $opGuardada = $operacionModel->buscarConDetalles($operacionId);

            if ($metodoPago === 'Efectivo') {
                Sesion::flash(
                    'warning',
                    "Compra {$opGuardada['folio']} registrada como PENDIENTE DE PAGO. Presenta tu folio o ticket en caja para pagar en efectivo."
                );
            } elseif ($metodoPago === 'Transferencia bancaria') {
                $refNum = $opGuardada['transferencia']['referencia_numerica'] ?? ($opGuardada['referencia_pago'] ?? '');
                Sesion::flash(
                    'info',
                    "Compra {$opGuardada['folio']} guardada con estado «Pendiente de pago». Realiza tu transferencia bancaria (Referencia: {$refNum}) y registra tu comprobante en esta pantalla."
                );
            } else {
                Sesion::flash('success', "¡Compra {$opGuardada['folio']} realizada con éxito!");
            }

            $this->redirigir('compras.ver', ['id' => $operacionId]);
        } catch (ReglaNegocioException $e) {
            $campo = $e->campo ?? 'general';
            $this->mostrarPantalla($actual, [$campo => [$e->getMessage()]], 422);
        }
    }

    // =========================================================================
    // 2. MANEJO DEL CARRITO DE COMPRAS (Agregar, modificar, quitar, vaciar)
    // =========================================================================
    public function agregar(): void
    {
        $actual = $this->requerirPermiso('compras.operar');
        $this->requerirPost();

        $carrito = new Carrito('compra', (int) $actual['id']);
        $productoId = $this->idRecibido($_POST);
        $producto = $productoId !== null ? (new ProductoModel())->buscarPorId($productoId) : null;

        if ($producto === null || (int) $producto['activo'] !== 1) {
            Sesion::flash('danger', 'El producto seleccionado no está disponible.');
            $this->redirigir('compras');
        }

        try {
            $cantidad = Carrito::validarCantidad($_POST['cantidad'] ?? '1');
            $carrito->agregar($producto, $cantidad);
            Sesion::flash('success', "Se agregó «{$producto['nombre']}» (x{$cantidad}) a tu carrito.");
        } catch (ReglaNegocioException $e) {
            Sesion::flash('danger', $e->getMessage());
        }

        $this->redirigir('compras');
    }

    public function actualizarItem(): void
    {
        $actual = $this->requerirPermiso('compras.operar');
        $this->requerirPost();

        $carrito = new Carrito('compra', (int) $actual['id']);
        $productoId = $this->idRecibido($_POST);
        $producto = $productoId !== null ? (new ProductoModel())->buscarPorId($productoId) : null;

        if ($producto === null) {
            $carrito->quitar((int) $productoId);
            Sesion::flash('danger', 'El producto ya no existe y fue retirado de tu carrito.');
            $this->redirigir('compras');
        }

        try {
            $cantidad = Carrito::validarCantidad($_POST['cantidad'] ?? '');
            $carrito->actualizarCantidad($producto, $cantidad);
            Sesion::flash('success', "Cantidad de «{$producto['nombre']}» actualizada a {$cantidad}.");
        } catch (ReglaNegocioException $e) {
            Sesion::flash('danger', $e->getMessage());
        }

        $this->redirigir('compras');
    }

    public function quitarItem(): void
    {
        $actual = $this->requerirPermiso('compras.operar');
        $this->requerirPost();

        $productoId = $this->idRecibido($_POST);
        if ($productoId !== null) {
            (new Carrito('compra', (int) $actual['id']))->quitar($productoId);
            Sesion::flash('info', 'Producto eliminado del carrito.');
        }

        $this->redirigir('compras');
    }

    public function vaciar(): void
    {
        $actual = $this->requerirPermiso('compras.operar');
        $this->requerirPost();

        (new Carrito('compra', (int) $actual['id']))->vaciar();
        Sesion::flash('info', 'Tu carrito ha sido vaciado.');
        $this->redirigir('compras');
    }

    // =========================================================================
    // 3. PANTALLAS DE CATÁLOGO/CARRITO Y RESUMEN DE COMPRA
    // =========================================================================
    public function index(): void
    {
        $actual = $this->requerirPermiso('compras.operar');
        $this->mostrarPantalla($actual, []);
    }

    public function ver(): void
    {
        $actual = $this->requerirPermiso('compras.operar');
        $id = $this->idRecibido($_GET);
        $op = $id !== null ? (new OperacionModel())->buscarConDetalles($id) : null;

        if ($op === null) {
            Sesion::flash('danger', 'La compra solicitada no existe.');
            $this->redirigir('compras');
        }

        if ((int) ($op['cliente_id'] ?? 0) !== (int) $actual['id']) {
            $this->detener(403, 'No tienes permiso para consultar compras de otra cuenta.');
        }

        $this->render('compras/detalle', [
            'operacion'            => $op,
            'cuentaTransferencia'  => TransferenciaModel::obtenerConfigCuenta(),
            'errores'              => [],
            'valoresTransferencia' => [
                'banco_emisor'  => $op['transferencia']['banco_emisor'] ?? '',
                'fecha_pago'    => $op['transferencia']['fecha_pago'] ?? date('Y-m-d'),
                'clave_rastreo' => $op['transferencia']['clave_rastreo'] ?? '',
            ],
        ], 'Detalle de compra ' . $op['folio']);
    }

    private function mostrarPantalla(array $actual, array $errores, int $estado = 200): void
    {
        $busquedaProd = $this->busquedaRecibida();
        $busquedaHist = Validador::limpiar($_GET['q_hist'] ?? '') ?? '';

        $productoModel = new ProductoModel();
        $carrito = new Carrito('compra', (int) $actual['id']);
        $inspeccion = $carrito->inspeccionar($productoModel, true);

        $compras = (new OperacionModel())->listarPorCliente((int) $actual['id'], $busquedaHist);

        $metodoForm = $_POST['metodo_pago'] ?? 'Tarjeta';
        $numeroForm = isset($_POST['numero_tarjeta']) && is_string($_POST['numero_tarjeta'])
            ? PagoServicio::formatearNumeroTarjeta($_POST['numero_tarjeta'])
            : '';
        $desglosePago = PagoServicio::calcularDesglose($inspeccion['total'], $metodoForm, $numeroForm);

        $this->render('compras/index', [
            'productos'           => $productoModel->listar($busquedaProd, true),
            'busqueda'            => $busquedaProd,
            'busquedaHist'        => $busquedaHist,
            'carrito'             => $inspeccion['items'],
            'total'               => $inspeccion['total'],
            'desglosePago'        => $desglosePago,
            'cuentaTransferencia' => TransferenciaModel::obtenerConfigCuenta(),
            'avisosPrecio'      => $inspeccion['avisos_precio'],
            'erroresStock'      => $inspeccion['errores_stock'],
            'tokenConfirmacion' => $carrito->tokenConfirmacion(),
            'compras'           => $compras,
            'errores'           => $errores,
            'valoresPago'       => [
                'metodo_pago'         => $metodoForm,
                'numero_tarjeta'      => $numeroForm,
                'titular_tarjeta'     => $_POST['titular_tarjeta'] ?? '',
                'vencimiento_tarjeta' => $_POST['vencimiento_tarjeta'] ?? '',
            ],
        ], 'Comprar', $estado);
    }
}
