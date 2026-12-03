<?php
declare(strict_types=1);

// =============================================================================
// ARCHIVO: app/controllers/VentaController.php
// PROPÓSITO: Controlador que realiza la VENTA del empleado/administrador.
// =============================================================================

final class VentaController extends Controller
{
    // =========================================================================
    // 1. REALIZAR Y CONFIRMAR LA VENTA (Efectivo o Tarjeta)
    // =========================================================================
    public function confirmar(): void
    {
        $actual = $this->requerirPermiso('ventas.operar');
        $this->requerirPost();

        $carrito = new Carrito('venta', (int) $actual['id']);
        $operacionModel = new OperacionModel();
        $productoModel = new ProductoModel();

        // PASO 1: Evitar venta duplicada si se presiona dos veces el botón
        $tokenRecibido = Validador::limpiar($_POST['token_confirmacion'] ?? '') ?? '';
        if ($tokenRecibido !== '') {
            $yaRegistrada = $operacionModel->buscarPorToken($tokenRecibido);
            if ($yaRegistrada !== null) {
                $carrito->vaciar();
                Sesion::flash('info', "La venta {$yaRegistrada['folio']} ya había sido registrada.");
                $this->redirigir('ventas.ver', ['id' => (int) $yaRegistrada['id']]);
            }
        }

        // PASO 2: Validar que la lista de venta no esté vacía y que haya stock
        if ($carrito->estaVacio()) {
            $this->mostrarPantalla($actual, ['carrito' => ['Agrega al menos un producto antes de confirmar la venta.']], 422);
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

        // PASO 3: Identificar al cliente (opcional; vacío = Público general)
        $clienteId = null;
        $clienteRaw = Validador::limpiar($_POST['cliente_id'] ?? '') ?? '';
        if ($clienteRaw !== '') {
            $idCli = filter_var($clienteRaw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            $cli = $idCli !== false ? (new UsuarioModel())->buscarPorId((int) $idCli) : null;
            if ($cli === null || (int) $cli['activo'] !== 1 || $cli['rol'] !== Permisos::CLIENTE) {
                $this->mostrarPantalla($actual, ['cliente_id' => ['Selecciona un cliente activo válido o «Público general».']], 422);
                return;
            }
            $clienteId = (int) $cli['id'];
        }

        // PASO 4: Verificar método de pago (Efectivo o Tarjeta)
        $metodoPago = Validador::limpiar($_POST['metodo_pago'] ?? '') ?? '';
        if (!in_array($metodoPago, ['Efectivo', 'Tarjeta'], true)) {
            $this->mostrarPantalla($actual, ['metodo_pago' => ['Selecciona un método de pago válido (Efectivo o Tarjeta).']], 422);
            return;
        }

        // PASO 5: Guardar la venta, validar el pago y descontar existencias en BD
        $tokenOperacion = $tokenRecibido !== '' ? $tokenRecibido : $carrito->tokenConfirmacion();

        try {
            $operacionId = $operacionModel->registrarOperacion([
                'tipo'               => 'Venta',
                'cliente_id'         => $clienteId,
                'empleado_id'        => (int) $actual['id'],
                'metodo_pago'        => $metodoPago,
                'token_idempotencia' => $tokenOperacion,
                'total_esperado'     => $_POST['total_esperado'] ?? null,
                'resolver_pago'      => function (string $totalAutoritativo) use ($metodoPago): array {
                    if ($metodoPago === 'Efectivo') {
                        $ef = PagoServicio::validarEfectivo($totalAutoritativo, $_POST['monto_recibido'] ?? '');
                        return [
                            'estado_pago'        => 'Pagado',
                            'porcentaje_recargo' => '0.00',
                            'importe_recargo'    => '0.00',
                            'total_cobrado'      => $ef['total_cobrado'],
                            'monto_recibido'     => $ef['monto_recibido'],
                            'cambio'             => $ef['cambio'],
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

            $carrito->vaciar();
            $opGuardada = $operacionModel->buscarConDetalles($operacionId);
            $mensajeExito = "Venta {$opGuardada['folio']} registrada correctamente.";
            if ($metodoPago === 'Efectivo') {
                $mensajeExito .= " Cambio a entregar: \${$opGuardada['cambio']}.";
            }

            Sesion::flash('success', $mensajeExito);
            $this->redirigir('ventas.ver', ['id' => $operacionId]);
        } catch (ReglaNegocioException $e) {
            $campo = $e->campo ?? 'general';
            $this->mostrarPantalla($actual, [$campo => [$e->getMessage()]], 422);
        }
    }

    // =========================================================================
    // 2. COBRAR EN CAJA UNA COMPRA PENDIENTE EN EFECTIVO DE UN CLIENTE
    // =========================================================================
    public function cobrarPendiente(): void
    {
        $actual = $this->requerirPermiso('ventas.operar');
        $this->requerirPost();

        $operacionId = $this->idRecibido($_POST);
        if ($operacionId === null) {
            Sesion::flash('danger', 'Identificador de operación no válido.');
            $this->redirigir('ventas');
        }

        try {
            $resultado = (new OperacionModel())->confirmarCobroPresencial(
                $operacionId,
                (int) $actual['id'],
                $_POST['monto_recibido'] ?? ''
            );
            Sesion::flash(
                'success',
                "Cobro presencial de {$resultado['folio']} confirmado. Recibido: \${$resultado['monto_recibido']} | Cambio: \${$resultado['cambio']}."
            );
            $this->redirigir('ventas.ver', ['id' => $operacionId]);
        } catch (ReglaNegocioException $e) {
            Sesion::flash('danger', $e->getMessage());
            $this->redirigir('ventas.ver', ['id' => $operacionId]);
        }
    }

    // =========================================================================
    // 3. MANEJO DE LA LISTA DE VENTA (Agregar, modificar cantidad, quitar, vaciar)
    // =========================================================================
    public function agregar(): void
    {
        $actual = $this->requerirPermiso('ventas.operar');
        $this->requerirPost();

        $carrito = new Carrito('venta', (int) $actual['id']);
        $productoId = $this->idRecibido($_POST);
        $producto = $productoId !== null ? (new ProductoModel())->buscarPorId($productoId) : null;

        if ($producto === null || (int) $producto['activo'] !== 1) {
            Sesion::flash('danger', 'El producto seleccionado no existe o está inactivo.');
            $this->redirigir('ventas');
        }

        try {
            $cantidad = Carrito::validarCantidad($_POST['cantidad'] ?? '1');
            $carrito->agregar($producto, $cantidad);
            Sesion::flash('success', "Se agregó «{$producto['nombre']}» (x{$cantidad}) a la lista de venta.");
        } catch (ReglaNegocioException $e) {
            Sesion::flash('danger', $e->getMessage());
        }

        $this->redirigir('ventas');
    }

    public function actualizarItem(): void
    {
        $actual = $this->requerirPermiso('ventas.operar');
        $this->requerirPost();

        $carrito = new Carrito('venta', (int) $actual['id']);
        $productoId = $this->idRecibido($_POST);
        $producto = $productoId !== null ? (new ProductoModel())->buscarPorId($productoId) : null;

        if ($producto === null) {
            $carrito->quitar((int) $productoId);
            Sesion::flash('danger', 'El producto ya no existe y fue retirado de la lista.');
            $this->redirigir('ventas');
        }

        try {
            $cantidad = Carrito::validarCantidad($_POST['cantidad'] ?? '');
            $carrito->actualizarCantidad($producto, $cantidad);
            Sesion::flash('success', "Cantidad de «{$producto['nombre']}» actualizada a {$cantidad}.");
        } catch (ReglaNegocioException $e) {
            Sesion::flash('danger', $e->getMessage());
        }

        $this->redirigir('ventas');
    }

    public function quitarItem(): void
    {
        $actual = $this->requerirPermiso('ventas.operar');
        $this->requerirPost();

        $productoId = $this->idRecibido($_POST);
        if ($productoId !== null) {
            (new Carrito('venta', (int) $actual['id']))->quitar($productoId);
            Sesion::flash('info', 'Producto retirado de la lista de venta.');
        }

        $this->redirigir('ventas');
    }

    public function vaciar(): void
    {
        $actual = $this->requerirPermiso('ventas.operar');
        $this->requerirPost();

        (new Carrito('venta', (int) $actual['id']))->vaciar();
        Sesion::flash('info', 'Se vació la lista de venta.');
        $this->redirigir('ventas');
    }

    // =========================================================================
    // 4. PANTALLAS DE VENTAS Y RESUMEN DE OPERACIÓN
    // =========================================================================
    public function index(): void
    {
        $actual = $this->requerirPermiso('ventas.operar');
        $this->mostrarPantalla($actual, []);
    }

    public function ver(): void
    {
        $actual = $this->requerirPermiso('ventas.operar');
        $id = $this->idRecibido($_GET);
        $op = $id !== null ? (new OperacionModel())->buscarConDetalles($id) : null;

        if ($op === null) {
            Sesion::flash('danger', 'La operación solicitada no existe.');
            $this->redirigir('ventas');
        }

        $verTodas = Permisos::puede($actual['rol'], 'ventas.verTodas');
        $esPropia = (int) ($op['empleado_id'] ?? 0) === (int) $actual['id'];
        $esPendienteEfectivo = $op['metodo_pago'] === 'Efectivo' && $op['estado_pago'] === 'Pendiente';
        $esTransferencia = $op['metodo_pago'] === 'Transferencia bancaria';

        if (!$verTodas && !$esPropia && !$esPendienteEfectivo && !$esTransferencia) {
            $this->detener(403, 'No tienes permiso para consultar una operación de otro empleado.');
        }

        $this->render('ventas/detalle', [
            'operacion' => $op,
        ], 'Detalle de operación ' . $op['folio']);
    }

    private function mostrarPantalla(array $actual, array $errores, int $estado = 200): void
    {
        $busquedaProd = $this->busquedaRecibida();
        $busquedaHist = Validador::limpiar($_GET['q_hist'] ?? '') ?? '';

        $productoModel = new ProductoModel();
        $carrito = new Carrito('venta', (int) $actual['id']);
        $inspeccion = $carrito->inspeccionar($productoModel, true);

        $verTodas = Permisos::puede($actual['rol'], 'ventas.verTodas');
        $operaciones = (new OperacionModel())->listarParaVentas((int) $actual['id'], $verTodas, $busquedaHist);

        $metodoForm = $_POST['metodo_pago'] ?? 'Efectivo';
        $numeroForm = isset($_POST['numero_tarjeta']) && is_string($_POST['numero_tarjeta'])
            ? PagoServicio::formatearNumeroTarjeta($_POST['numero_tarjeta'])
            : '';
        $desglosePago = PagoServicio::calcularDesglose($inspeccion['total'], $metodoForm, $numeroForm);

        $this->render('ventas/index', [
            'productos'         => $productoModel->listar($busquedaProd, true),
            'busqueda'          => $busquedaProd,
            'busquedaHist'      => $busquedaHist,
            'carrito'           => $inspeccion['items'],
            'total'             => $inspeccion['total'],
            'desglosePago'      => $desglosePago,
            'avisosPrecio'      => $inspeccion['avisos_precio'],
            'erroresStock'      => $inspeccion['errores_stock'],
            'tokenConfirmacion' => $carrito->tokenConfirmacion(),
            'clientes'          => (new UsuarioModel())->listarClientesActivos(),
            'operaciones'       => $operaciones,
            'verTodas'          => $verTodas,
            'errores'           => $errores,
            'valoresPago'       => [
                'cliente_id'          => $_POST['cliente_id'] ?? '',
                'metodo_pago'         => $metodoForm,
                'monto_recibido'      => $_POST['monto_recibido'] ?? '',
                'numero_tarjeta'      => $numeroForm,
                'titular_tarjeta'     => $_POST['titular_tarjeta'] ?? '',
                'vencimiento_tarjeta' => $_POST['vencimiento_tarjeta'] ?? '',
            ],
        ], 'Ventas', $estado);
    }
}
