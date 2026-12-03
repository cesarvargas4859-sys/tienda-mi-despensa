<?php
declare(strict_types=1);

// =============================================================================
// ARCHIVO: app/controllers/DevolucionController.php
// PROPÓSITO: Controlador de Devoluciones para Cliente, Empleado y Administrador:
//            - Iniciar devolución (con estado «Pendiente» y folio propio)
//            - Ver detalle y avance de la solicitud
//            - Cambiar estado (Pendiente -> En revisión -> Aprobada/Rechazada -> Completada)
//            - Revisar y aplicar garantía integrada en el detalle
// =============================================================================

final class DevolucionController extends Controller
{
    public function index(): void
    {
        $actual = $this->requerirPermiso('devoluciones.operar');
        $folio = Validador::limpiar($_GET['folio'] ?? '') ?? '';
        $this->mostrarPantalla($actual, $folio, []);
    }

    public function guardar(): void
    {
        $actual = $this->requerirPermiso('devoluciones.operar');
        $this->requerirPost();

        $folio = Validador::limpiar($_POST['folio'] ?? '') ?? '';
        $operacionId = $this->idRecibido($_POST, 'operacion_id');
        $model = new DevolucionModel();

        try {
            if ($operacionId === null && $folio !== '') {
                $op = $model->buscarVentaPorTicket($folio, $actual);
                $operacionId = $op !== null ? (int) $op['id'] : null;
            }
        } catch (ReglaNegocioException $e) {
            $this->mostrarPantalla($actual, $folio, ['general' => [$e->getMessage()]], 403);
            return;
        }

        if ($operacionId === null) {
            $this->mostrarPantalla($actual, $folio, ['general' => ['El ticket indicado no existe o no fue encontrado.']], 422);
            return;
        }

        $motivoGeneral = Validador::limpiar($_POST['motivo_general'] ?? ($_POST['motivo'] ?? '')) ?? '';
        $renglones = [];

        if (isset($_POST['cantidades']) && is_array($_POST['cantidades'])) {
            $seleccionados = isset($_POST['seleccionados']) && is_array($_POST['seleccionados'])
                ? $_POST['seleccionados']
                : null;
            $motivosPorFila = isset($_POST['motivos']) && is_array($_POST['motivos']) ? $_POST['motivos'] : [];
            $aptosPorFila = isset($_POST['apto_venta']) && is_array($_POST['apto_venta']) ? $_POST['apto_venta'] : [];

            foreach ($_POST['cantidades'] as $detIdRaw => $cantRaw) {
                $detId = filter_var($detIdRaw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                if ($detId === false) {
                    continue;
                }
                if ($seleccionados !== null && empty($seleccionados[$detId])) {
                    continue;
                }

                $txtCant = trim((string) $cantRaw);
                if ($txtCant === '' || ($seleccionados === null && $txtCant === '0')) {
                    continue;
                }

                if (!preg_match('/^-?\d+$/', $txtCant)) {
                    $this->mostrarPantalla($actual, $folio, ['general' => ['La cantidad a devolver debe ser un número entero.']], 422);
                    return;
                }

                $cantidad = (int) $txtCant;
                $motivoFila = Validador::limpiar($motivosPorFila[$detId] ?? '') ?? $motivoGeneral;
                $apto = !isset($aptosPorFila[$detId]) || (string) $aptosPorFila[$detId] === '1';

                $renglones[] = [
                    'detalle_id' => (int) $detId,
                    'cantidad'   => $cantidad,
                    'motivo'     => $motivoFila,
                    'apto_venta' => $apto,
                ];
            }
        } elseif (isset($_POST['detalle_id'])) {
            $detId = filter_var($_POST['detalle_id'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            $txtCant = trim((string) ($_POST['cantidad'] ?? '0'));
            if ($detId !== false && preg_match('/^-?\d+$/', $txtCant)) {
                $apto = !isset($_POST['apto_venta']) || (string) $_POST['apto_venta'] === '1';
                $renglones[] = [
                    'detalle_id' => (int) $detId,
                    'cantidad'   => (int) $txtCant,
                    'motivo'     => $motivoGeneral,
                    'apto_venta' => $apto,
                ];
            }
        }

        try {
            $resultado = $model->registrarDevolucion(
                $operacionId,
                $renglones,
                (int) $actual['id'],
                null,
                $actual,
                false // Estado inicial «Pendiente»
            );

            $foliosDev = implode(', ', array_column($resultado['registros'], 'folio_devolucion'));
            $primerId = (int) ($resultado['registros'][0]['id'] ?? 0);

            Sesion::flash(
                'success',
                "Solicitud de devolución iniciada con éxito ({$foliosDev}) en estado «Pendiente» sobre el ticket {$resultado['folio_venta']}."
            );

            if (count($resultado['registros']) === 1 && $primerId > 0) {
                $this->redirigir('devoluciones.ver', ['id' => $primerId]);
            }
            $this->redirigir('devoluciones', ['folio' => $resultado['folio_venta']]);
        } catch (ReglaNegocioException $e) {
            $this->mostrarPantalla($actual, $folio, ['general' => [$e->getMessage()]], 422);
        }
    }

    public function ver(): void
    {
        $actual = $this->requerirPermiso('devoluciones.operar');
        $id = $this->idRecibido($_GET, 'id');
        if ($id === null) {
            Sesion::flash('danger', 'Identificador de devolución no válido.');
            $this->redirigir('devoluciones');
        }

        try {
            $detalle = (new DevolucionModel())->obtenerDetalle($id, $actual);
        } catch (ReglaNegocioException $e) {
            $this->detener(403, $e->getMessage());
        }

        if ($detalle === null) {
            $this->detener(404, 'La solicitud de devolución solicitada no existe.');
        }

        $this->render('devoluciones/detalle', [
            'devolucion'     => $detalle,
            'puedeGestionar' => Permisos::puede($actual['rol'], 'devoluciones.gestionar'),
            'productos'      => Permisos::esPersonal($actual['rol']) ? (new ProductoModel())->listar('', true) : [],
            'errores'        => [],
        ], 'Detalle de devolución ' . $detalle['folio_devolucion']);
    }

    public function cambiarEstado(): void
    {
        $actual = $this->requerirPermiso('devoluciones.gestionar');
        $this->requerirPost();

        $id = $this->idRecibido($_POST, 'id');
        if ($id === null) {
            Sesion::flash('danger', 'Identificador de devolución no válido.');
            $this->redirigir('devoluciones');
        }

        $nuevoEstado = Validador::limpiar($_POST['nuevo_estado'] ?? '') ?? '';
        $observacion = Validador::limpiar($_POST['observacion'] ?? '') ?? '';
        $aptoOverride = isset($_POST['apto_venta'])
            ? ((string) $_POST['apto_venta'] === '1')
            : null;

        $model = new DevolucionModel();

        try {
            $res = $model->cambiarEstado(
                $id,
                $nuevoEstado,
                (int) $actual['id'],
                $observacion,
                $aptoOverride
            );

            $msg = "Estado de {$res['folio_devolucion']} actualizado de «{$res['estado_anterior']}» a «{$res['estado_nuevo']}».";
            if ($res['estado_nuevo'] === 'Completada') {
                $msg .= $res['reincorporado_stock']
                    ? " Se reincorporaron las unidades al inventario y se confirmó el reembolso de \${$res['importe_devuelto']}."
                    : " Se confirmó el reembolso de \${$res['importe_devuelto']} (artículo marcado como no apto para stock).";
            }

            Sesion::flash('success', $msg);
            $this->redirigir('devoluciones.ver', ['id' => $id]);
        } catch (ReglaNegocioException $e) {
            $detalle = $model->obtenerDetalle($id, $actual);
            if ($detalle === null) {
                $this->detener(404, 'La devolución indicada no existe.');
            }
            $this->render('devoluciones/detalle', [
                'devolucion'     => $detalle,
                'puedeGestionar' => true,
                'productos'      => (new ProductoModel())->listar('', true),
                'errores'        => ['estado' => [$e->getMessage()]],
            ], 'Detalle de devolución ' . $detalle['folio_devolucion'], 422);
        }
    }

    public function aplicarGarantia(): void
    {
        $actual = $this->requerirPermiso('devoluciones.gestionar');
        $this->requerirPost();

        $id = $this->idRecibido($_POST, 'id');
        if ($id === null) {
            Sesion::flash('danger', 'Identificador de devolución no válido.');
            $this->redirigir('devoluciones');
        }

        $tipoResolucion = Validador::limpiar($_POST['tipo_resolucion'] ?? '') ?? '';
        $cumpleCondiciones = !empty($_POST['cumple_condiciones']);
        $observaciones = Validador::limpiar($_POST['observaciones'] ?? '') ?? '';
        $productoEntregadoId = $this->idRecibido($_POST, 'producto_entregado_id');

        $model = new DevolucionModel();

        try {
            $res = $model->aplicarGarantiaDesdeDevolucion(
                $id,
                $tipoResolucion,
                $cumpleCondiciones,
                (int) $actual['id'],
                $observaciones,
                $productoEntregadoId
            );

            Sesion::flash(
                'success',
                "Garantía {$res['folio_garantia']} aplicada y vinculada a la devolución {$res['folio_devolucion']}: {$res['resolucion']}."
            );
            $this->redirigir('devoluciones.ver', ['id' => $id]);
        } catch (ReglaNegocioException $e) {
            $detalle = $model->obtenerDetalle($id, $actual);
            if ($detalle === null) {
                $this->detener(404, 'La devolución indicada no existe.');
            }
            $this->render('devoluciones/detalle', [
                'devolucion'     => $detalle,
                'puedeGestionar' => true,
                'productos'      => (new ProductoModel())->listar('', true),
                'errores'        => ['garantia' => [$e->getMessage()]],
            ], 'Detalle de devolución ' . $detalle['folio_devolucion'], 422);
        }
    }

    private function mostrarPantalla(array $actual, string $folio, array $errores, int $estado = 200): void
    {
        $model = new DevolucionModel();
        $venta = null;
        $avisoBusqueda = null;

        if ($folio !== '') {
            try {
                $venta = $model->buscarVentaPorTicket($folio, $actual);
                if ($venta === null) {
                    $avisoBusqueda = "El ticket «{$folio}» no existe o no fue encontrado.";
                    if ($estado === 200) {
                        $estado = 404;
                    }
                }
            } catch (ReglaNegocioException $e) {
                $errores['general'][] = $e->getMessage();
                $estado = 403;
            }
        }

        $this->render('devoluciones/index', [
            'folioBusqueda'         => $folio,
            'venta'                 => $venta,
            'avisoBusqueda'         => $avisoBusqueda,
            'recientes'             => $model->listarParaUsuario($actual, 40),
            'operacionesDisponibles'=> $model->listarOperacionesParaIniciar($actual, 25),
            'puedeGestionar'        => Permisos::puede($actual['rol'], 'devoluciones.gestionar'),
            'errores'               => $errores,
        ], 'Devoluciones', $estado);
    }
}
