<?php
declare(strict_types=1);

// =============================================================================
// ARCHIVO: app/controllers/GarantiaController.php
// PROPÓSITO: Controlador del módulo de Garantías (búsqueda por ticket, registro
//            de garantía con vigencia y condiciones del producto, y aplicación
//            por reposición de artículo o reembolso de dinero).
// =============================================================================

final class GarantiaController extends Controller
{
    public function index(): void
    {
        $actual = $this->requerirPermiso('garantias.operar');
        $folio = Validador::limpiar($_GET['folio'] ?? '') ?? '';
        $this->mostrarPantalla($actual, $folio, []);
    }

    public function registrar(): void
    {
        $actual = $this->requerirPermiso('garantias.operar');
        $this->requerirPost();

        $folio = Validador::limpiar($_POST['folio'] ?? '') ?? '';
        $operacionId = $this->idRecibido($_POST, 'operacion_id');
        $detalleId = $this->idRecibido($_POST, 'detalle_id');
        $cantidad = filter_var($_POST['cantidad'] ?? '1', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $observaciones = Validador::limpiar($_POST['observaciones'] ?? '') ?? '';
        $duracionCustom = isset($_POST['duracion_dias']) && $_POST['duracion_dias'] !== ''
            ? filter_var($_POST['duracion_dias'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]])
            : null;

        if ($operacionId === null || $detalleId === null || $cantidad === false) {
            $this->mostrarPantalla($actual, $folio, ['general' => ['Selecciona un producto válido del ticket e indica una cantidad mayor que cero.']], 422);
            return;
        }

        $model = new GarantiaModel();

        try {
            $reg = $model->registrarGarantia(
                $operacionId,
                $detalleId,
                (int) $cantidad,
                (int) $actual['id'],
                $duracionCustom !== false ? $duracionCustom : null,
                $observaciones
            );

            // Si el usuario indicó tramitar/aplicar de inmediato en el mismo paso
            $accionInmediata = Validador::limpiar($_POST['resolucion_inmediata'] ?? 'SoloRegistrar') ?? 'SoloRegistrar';
            if (in_array($accionInmediata, ['Reposicion', 'Reembolso'], true)) {
                $cumple = !empty($_POST['cumple_condiciones']);
                $prodEntregadoId = $this->idRecibido($_POST, 'producto_entregado_id');
                $ap = $model->aplicarGarantia(
                    (int) $reg['id'],
                    $accionInmediata,
                    $cumple,
                    (int) $actual['id'],
                    $observaciones,
                    $prodEntregadoId
                );
                Sesion::flash(
                    'success',
                    "Garantía {$ap['folio_garantia']} registrada y aplicada correctamente: {$ap['resolucion']}."
                );
            } else {
                Sesion::flash(
                    'success',
                    "Garantía {$reg['folio_garantia']} registrada con estado «{$reg['estado']}» (vence: {$reg['fecha_vencimiento']})."
                );
            }

            $this->redirigir('garantias', ['folio' => $folio]);
        } catch (ReglaNegocioException $e) {
            $this->mostrarPantalla($actual, $folio, ['general' => [$e->getMessage()]], 422);
        }
    }

    public function aplicar(): void
    {
        $actual = $this->requerirPermiso('garantias.operar');
        $this->requerirPost();

        $folio = Validador::limpiar($_POST['folio'] ?? '') ?? '';
        $garantiaId = $this->idRecibido($_POST, 'garantia_id');
        $tipoResolucion = Validador::limpiar($_POST['tipo_resolucion'] ?? '') ?? '';
        $cumpleCondiciones = !empty($_POST['cumple_condiciones']);
        $observaciones = Validador::limpiar($_POST['observaciones'] ?? '') ?? '';
        $productoEntregadoId = $this->idRecibido($_POST, 'producto_entregado_id');

        if ($garantiaId === null) {
            $this->mostrarPantalla($actual, $folio, ['general' => ['Identificador de garantía no válido.']], 422);
            return;
        }

        try {
            $res = (new GarantiaModel())->aplicarGarantia(
                $garantiaId,
                $tipoResolucion,
                $cumpleCondiciones,
                (int) $actual['id'],
                $observaciones,
                $productoEntregadoId
            );

            Sesion::flash(
                'success',
                "Garantía {$res['folio_garantia']} aplicada con éxito: {$res['resolucion']}."
            );
            $this->redirigir('garantias', ['folio' => $folio]);
        } catch (ReglaNegocioException $e) {
            $this->mostrarPantalla($actual, $folio, ['general' => [$e->getMessage()]], 422);
        }
    }

    private function mostrarPantalla(array $actual, string $folio, array $errores, int $estado = 200): void
    {
        $model = new GarantiaModel();
        $venta = null;
        $avisoBusqueda = null;

        if ($folio !== '') {
            $venta = $model->buscarVentaParaGarantia($folio);
            if ($venta === null) {
                $avisoBusqueda = "El ticket «{$folio}» no existe o no fue encontrado.";
                if ($estado === 200) {
                    $estado = 404;
                }
            }
        }

        $this->render('garantias/index', [
            'folioBusqueda' => $folio,
            'venta'         => $venta,
            'avisoBusqueda' => $avisoBusqueda,
            'recientes'     => $model->listarRecientes(20),
            'productos'     => (new ProductoModel())->listar('', true),
            'errores'       => $errores,
        ], 'Garantías', $estado);
    }
}
