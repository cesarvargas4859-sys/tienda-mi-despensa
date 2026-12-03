<?php
declare(strict_types=1);

// =============================================================================
// ARCHIVO: app/controllers/TransferenciaController.php
// PROPÓSITO: Controlador de pagos por «Transferencia bancaria»:
//            - Registro / reenvío de comprobante por el Cliente
//            - Revisión («Transferencias en revisión»), confirmación y rechazo
//              con motivo por el Empleado / Administrador
//            - Descarga / visualización protegida de comprobantes
// =============================================================================

final class TransferenciaController extends Controller
{
    // =========================================================================
    // 1. PANEL «TRANSFERENCIAS EN REVISIÓN» (EMPLEADO / ADMINISTRADOR)
    // =========================================================================
    public function index(): void
    {
        $this->requerirPermiso('transferencias.revisar');

        $filtroRaw = isset($_GET['estado']) && is_string($_GET['estado']) ? trim($_GET['estado']) : 'En revisión';
        $estadosValidos = ['En revisión', 'Pendiente de pago', 'Confirmado', 'Rechazado', 'Todas'];
        $filtro = in_array($filtroRaw, $estadosValidos, true) ? $filtroRaw : 'En revisión';

        $model = new TransferenciaModel();
        $transferencias = $model->listarParaRevision($filtro === 'Todas' ? null : $filtro);
        $enRevisionCount = $model->contarEnRevision();

        $this->render('transferencias/index', [
            'transferencias'   => $transferencias,
            'filtroEstado'     => $filtro,
            'enRevisionCount'  => $enRevisionCount,
            'cuentaReceptora'  => TransferenciaModel::obtenerConfigCuenta(),
        ], 'Transferencias en revisión');
    }

    // =========================================================================
    // 2. REGISTRAR O REENVIAR COMPROBANTE DE TRANSFERENCIA (CLIENTE)
    // =========================================================================
    public function registrar(): void
    {
        $actual = $this->requerirPermiso('transferencias.registrar');
        $this->requerirPost();

        $operacionId = $this->idRecibido($_POST, 'operacion_id');
        if ($operacionId === null) {
            Sesion::flash('danger', 'Identificador de compra no válido.');
            $this->redirigir('compras');
        }

        $operacionModel = new OperacionModel();
        $op = $operacionModel->buscarConDetalles($operacionId);
        if ($op === null) {
            $this->detener(404, 'La compra indicada no existe.');
        }
        if ((int) ($op['cliente_id'] ?? 0) !== (int) $actual['id']) {
            $this->detener(403, 'No tienes permiso para registrar un comprobante en una compra de otra cuenta.');
        }

        try {
            $res = (new TransferenciaModel())->registrarComprobante(
                $operacionId,
                (int) $actual['id'],
                $_POST,
                $_FILES['comprobante'] ?? null
            );

            Sesion::flash(
                'success',
                "Comprobante de transferencia registrado para {$res['folio']} (Referencia: {$res['referencia_numerica']} | Rastreo: {$res['clave_rastreo']}). Estado actualizado a «En revisión»."
            );
            $this->redirigir('compras.ver', ['id' => $operacionId]);
        } catch (ReglaNegocioException $e) {
            if ($e->campo === 'permiso') {
                $this->detener(403, $e->getMessage());
            }
            $campo = $e->campo ?? 'general';
            $opActualizada = $operacionModel->buscarConDetalles($operacionId) ?? $op;

            $this->render('compras/detalle', [
                'operacion'            => $opActualizada,
                'cuentaTransferencia'  => TransferenciaModel::obtenerConfigCuenta(),
                'errores'              => [$campo => [$e->getMessage()]],
                'valoresTransferencia' => [
                    'banco_emisor'  => $_POST['banco_emisor'] ?? '',
                    'fecha_pago'    => $_POST['fecha_pago'] ?? date('Y-m-d'),
                    'clave_rastreo' => $_POST['clave_rastreo'] ?? '',
                ],
            ], 'Detalle de compra ' . $opActualizada['folio'], 422);
        }
    }

    // =========================================================================
    // 3. CONFIRMAR PAGO POR TRANSFERENCIA (EMPLEADO / ADMINISTRADOR)
    // =========================================================================
    public function confirmar(): void
    {
        $actual = $this->requerirPermiso('transferencias.revisar');
        $this->requerirPost();

        $operacionId = $this->idRecibido($_POST, 'operacion_id');
        if ($operacionId === null) {
            Sesion::flash('danger', 'Identificador de operación no válido.');
            $this->redirigir('transferencias');
        }

        try {
            $res = (new TransferenciaModel())->confirmarPago($operacionId, (int) $actual['id']);
            Sesion::flash(
                'success',
                "Transferencia de {$res['folio']} CONFIRMADA correctamente (\${$res['total']} | Rastreo: {$res['clave_rastreo']}). Inventario actualizado y venta finalizada."
            );
            $this->redirigir('transferencias', ['estado' => 'En revisión']);
        } catch (ReglaNegocioException $e) {
            Sesion::flash('danger', $e->getMessage());
            $this->redirigir('transferencias', ['estado' => 'En revisión']);
        }
    }

    // =========================================================================
    // 4. RECHAZAR PAGO POR TRANSFERENCIA CON MOTIVO (EMPLEADO / ADMINISTRADOR)
    // =========================================================================
    public function rechazar(): void
    {
        $actual = $this->requerirPermiso('transferencias.revisar');
        $this->requerirPost();

        $operacionId = $this->idRecibido($_POST, 'operacion_id');
        if ($operacionId === null) {
            Sesion::flash('danger', 'Identificador de operación no válido.');
            $this->redirigir('transferencias');
        }

        $motivo = is_string($_POST['motivo_rechazo'] ?? null) ? $_POST['motivo_rechazo'] : '';

        try {
            $res = (new TransferenciaModel())->rechazarPago($operacionId, (int) $actual['id'], $motivo);
            Sesion::flash(
                'warning',
                "Transferencia de {$res['folio']} RECHAZADA. El cliente verá el motivo («{$res['motivo_rechazo']}») y podrá corregir y reenviar su comprobante."
            );
            $this->redirigir('transferencias', ['estado' => 'En revisión']);
        } catch (ReglaNegocioException $e) {
            Sesion::flash('danger', $e->getMessage());
            $this->redirigir('transferencias', ['estado' => 'En revisión']);
        }
    }

    // =========================================================================
    // 5. DESCARGA / VISUALIZACIÓN RESTRINGIDA DEL COMPROBANTE
    // =========================================================================
    public function comprobante(): void
    {
        $actual = $this->requerirPermiso('transferencias.comprobante');
        $operacionId = $this->idRecibido($_GET, 'id');
        if ($operacionId === null) {
            $this->detener(404, 'Comprobante no encontrado.');
        }

        $op = (new OperacionModel())->buscarConDetalles($operacionId);
        if ($op === null || empty($op['transferencia']) || empty($op['transferencia']['comprobante_archivo'])) {
            $this->detener(404, 'El comprobante solicitado no existe.');
        }

        // Acceso estrictamente restringido al cliente propietario o personal autorizado (Empleado / Admin)
        if ($actual['rol'] === Permisos::CLIENTE && (int) ($op['cliente_id'] ?? 0) !== (int) $actual['id']) {
            $this->detener(403, 'No tienes permiso para consultar comprobantes de otra cuenta.');
        }

        $tb = $op['transferencia'];
        $nombreArchivo = basename((string) $tb['comprobante_archivo']);
        $ruta = TransferenciaModel::directorioComprobantes() . DIRECTORY_SEPARATOR . $nombreArchivo;

        if (!is_file($ruta)) {
            $this->detener(404, 'El archivo del comprobante no se encuentra disponible en el almacenamiento.');
        }

        $mime = (string) ($tb['comprobante_mime'] ?: 'application/octet-stream');
        $nombreDescarga = preg_replace('/[^A-Za-z0-9_.-]/', '_', (string) ($tb['comprobante_nombre_original'] ?: $nombreArchivo)) ?: $nombreArchivo;
        $disposicion = (isset($_GET['dl']) && $_GET['dl'] === '1') ? 'attachment' : 'inline';

        header('Content-Type: ' . $mime);
        header('X-Content-Type-Options: nosniff');
        header('Content-Disposition: ' . $disposicion . '; filename="' . $nombreDescarga . '"');
        header('Content-Length: ' . (string) filesize($ruta));
        header('Cache-Control: private, no-store, max-age=0');
        readfile($ruta);
        exit;
    }
}
