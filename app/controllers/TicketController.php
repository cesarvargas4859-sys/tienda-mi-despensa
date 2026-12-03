<?php
declare(strict_types=1);

/**
 * Controlador de descarga y visualización de tickets térmicos en PDF (80 mm).
 * Verifica permisos de acceso por operación y maneja fallos de generación
 * conservando intacta la operación registrada para permitir reintentar.
 */
final class TicketController extends Controller
{
    public function descargar(): void
    {
        $actual = $this->requerirPermiso('tickets.descargar');
        $id = $this->idRecibido($_GET);
        $op = $id !== null ? (new OperacionModel())->buscarConDetalles($id) : null;

        if ($op === null) {
            $this->detener(404, 'El ticket solicitado no existe.');
        }

        // Control estricto de propiedad del ticket según el rol
        $rol = $actual['rol'];
        if ($rol === Permisos::CLIENTE) {
            if ((int) ($op['cliente_id'] ?? 0) !== (int) $actual['id']) {
                $this->detener(403, 'No tienes permiso para descargar el ticket de otra cuenta.');
            }
        } elseif ($rol === Permisos::EMPLEADO) {
            $esSuya = (int) ($op['empleado_id'] ?? 0) === (int) $actual['id'];
            $esPendienteCaja = $op['metodo_pago'] === 'Efectivo' && $op['estado_pago'] === 'Pendiente';
            $esTransferencia = $op['metodo_pago'] === 'Transferencia bancaria';
            if (!$esSuya && !$esPendienteCaja && !$esTransferencia) {
                $this->detener(403, 'No tienes permiso para descargar el ticket de una venta realizada por otro empleado.');
            }
        }

        $config = require RAIZ_DIR . '/config/config.php';
        $nombreTienda = (string) ($config['tienda']['nombre'] ?? 'Sistema de Tienda');
        $forzarDescarga = isset($_GET['dl']) && $_GET['dl'] === '1';

        try {
            $pdfBinario = TicketPdf::generar($op, $nombreTienda);
            TicketPdf::enviarAlNavegador($pdfBinario, (string) $op['folio'], $forzarDescarga);
        } catch (Throwable $e) {
            error_log('Error al generar ticket PDF: ' . $e->getMessage());
            Sesion::flash(
                'warning',
                'La operación está guardada correctamente, pero ocurrió un problema temporal al generar el PDF. Puedes volver a intentarlo desde esta pantalla.'
            );
            $rutaDetalle = $rol === Permisos::CLIENTE ? 'compras.ver' : 'ventas.ver';
            $this->redirigir($rutaDetalle, ['id' => (int) $op['id']]);
        }
    }
}
