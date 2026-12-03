<?php
$op = $operacion;
$esPendiente = $op['metodo_pago'] === 'Efectivo' && $op['estado_pago'] === 'Pendiente';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <h1 class="h3 mb-0">Operación <?= e($op['folio']) ?></h1>
        <p class="text-muted small mb-0">
            <?= e($op['tipo']) ?> registrada el <?= e($op['creado_en']) ?>
        </p>
    </div>

    <div class="d-flex flex-wrap gap-2">
        <a href="<?= e(url('tickets.descargar', ['id' => (int) $op['id']])) ?>"
           target="_blank"
           class="btn btn-outline-dark">
            Abrir ticket PDF (80 mm)
        </a>
        <a href="<?= e(url('tickets.descargar', ['id' => (int) $op['id'], 'dl' => 1])) ?>"
           class="btn btn-primary">
            Descargar ticket PDF
        </a>
        <a href="<?= e(url('ventas')) ?>" class="btn btn-outline-secondary">
            Volver a Ventas
        </a>
    </div>
</div>

<div class="row g-4">
    <div class="col-12 col-lg-8">
        <div class="card shadow-sm">
            <div class="card-header bg-white fw-semibold">Artículos de la operación</div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-striped align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Producto</th>
                                <th class="text-center">Cantidad</th>
                                <th class="text-end">Precio unitario</th>
                                <th class="text-end">Subtotal</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($op['detalles'] as $det): ?>
                                <tr>
                                    <td class="fw-semibold"><?= e($det['nombre_producto']) ?></td>
                                    <td class="text-center"><?= (int) $det['cantidad'] ?></td>
                                    <td class="text-end">$<?= e(number_format((float) $det['precio_unitario'], 2)) ?></td>
                                    <td class="text-end fw-semibold">$<?= e(number_format((float) $det['subtotal'], 2)) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                        <tfoot>
                            <?php
                            $impProd = isset($op['subtotal_productos']) && (float) $op['subtotal_productos'] > 0
                                ? (float) $op['subtotal_productos']
                                : ((float) $op['total'] - (float) ($op['recargo_importe'] ?? 0));
                            $porcRec = (float) ($op['recargo_porcentaje'] ?? 0);
                            $impRec = (float) ($op['recargo_importe'] ?? 0);
                            ?>
                            <tr class="table-light">
                                <th colspan="3" class="text-end">Importe de los productos:</th>
                                <th class="text-end">$<?= e(number_format($impProd, 2)) ?></th>
                            </tr>
                            <tr class="table-light">
                                <th colspan="3" class="text-end">Recargo (<?= e(number_format($porcRec, 2)) ?> %):</th>
                                <th class="text-end">$<?= e(number_format($impRec, 2)) ?></th>
                            </tr>
                            <tr class="table-light">
                                <th colspan="3" class="text-end fs-5">Total a pagar:</th>
                                <th class="text-end fs-5 text-primary">$<?= e(number_format((float) $op['total'], 2)) ?></th>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <div class="col-12 col-lg-4">
        <div class="card shadow-sm mb-3">
            <div class="card-header bg-white fw-semibold">Datos de pago y atención</div>
            <div class="card-body">
                <dl class="row mb-0">
                    <dt class="col-5 text-muted">Folio:</dt>
                    <dd class="col-7"><code><?= e($op['folio']) ?></code></dd>

                    <dt class="col-5 text-muted">Cliente:</dt>
                    <dd class="col-7"><?= e($op['cliente_nombre'] ?? 'Público general') ?></dd>

                    <dt class="col-5 text-muted">Atendió:</dt>
                    <dd class="col-7"><?= e($op['empleado_nombre'] ?? 'Pendiente en caja') ?></dd>

                    <dt class="col-5 text-muted">Método:</dt>
                    <dd class="col-7"><?= e($op['metodo_pago']) ?></dd>

                    <dt class="col-5 text-muted">Estado:</dt>
                    <dd class="col-7">
                        <?php
                        $estDet = (string) $op['estado_pago'];
                        $badgeDet = match ($estDet) {
                            'Pagado'            => ['bg-success', 'Pagado'],
                            'Confirmado'        => ['bg-success', 'Confirmado'],
                            'Pendiente'         => ['bg-warning text-dark', 'Pendiente de cobro presencial'],
                            'Pendiente de pago' => ['bg-warning text-dark', 'Pendiente de pago'],
                            'En revisión'       => ['bg-info text-dark', 'En revisión'],
                            'Rechazado'         => ['bg-danger', 'Rechazado'],
                            default             => ['bg-secondary', $estDet],
                        };
                        ?>
                        <span class="badge <?= $badgeDet[0] ?>"><?= e($badgeDet[1]) ?></span>
                    </dd>

                    <?php if ($op['metodo_pago'] === 'Efectivo' && $op['estado_pago'] === 'Pagado'): ?>
                        <dt class="col-5 text-muted">Recibido:</dt>
                        <dd class="col-7">$<?= e(number_format((float) $op['monto_recibido'], 2)) ?></dd>

                        <dt class="col-5 text-muted">Cambio:</dt>
                        <dd class="col-7 fw-semibold text-success">$<?= e(number_format((float) $op['cambio'], 2)) ?></dd>
                    <?php elseif ($op['metodo_pago'] === 'Tarjeta'): ?>
                        <dt class="col-5 text-muted">Banco / Etiqueta:</dt>
                        <dd class="col-7 fw-semibold"><?= e($op['tarjeta_banco'] ?? $op['tarjeta_marca']) ?></dd>

                        <dt class="col-5 text-muted">Tarjeta:</dt>
                        <dd class="col-7"><?= e($op['tarjeta_banco'] ?? $op['tarjeta_marca']) ?> **** <?= e($op['tarjeta_ultimos4']) ?></dd>

                        <dt class="col-5 text-muted">Recargo (<?= e(number_format((float) ($op['recargo_porcentaje'] ?? 0), 2)) ?> %):</dt>
                        <dd class="col-7">$<?= e(number_format((float) ($op['recargo_importe'] ?? 0), 2)) ?></dd>

                        <dt class="col-5 text-muted">Referencia:</dt>
                        <dd class="col-7"><code><?= e($op['referencia_pago']) ?></code></dd>
                    <?php elseif ($op['metodo_pago'] === 'Transferencia bancaria' && !empty($op['transferencia'])): ?>
                        <?php $tb = $op['transferencia']; ?>
                        <dt class="col-5 text-muted">Ref. numérica:</dt>
                        <dd class="col-7"><code><?= e($tb['referencia_numerica']) ?></code></dd>

                        <?php if (!empty($tb['banco_emisor'])): ?>
                            <dt class="col-5 text-muted">Banco emisor:</dt>
                            <dd class="col-7"><?= e($tb['banco_emisor']) ?></dd>
                        <?php endif; ?>

                        <?php if (!empty($tb['fecha_pago'])): ?>
                            <dt class="col-5 text-muted">Fecha de pago:</dt>
                            <dd class="col-7"><?= e($tb['fecha_pago']) ?></dd>
                        <?php endif; ?>

                        <?php if (!empty($tb['clave_rastreo'])): ?>
                            <dt class="col-5 text-muted">Clave rastreo:</dt>
                            <dd class="col-7"><code><?= e($tb['clave_rastreo']) ?></code></dd>
                        <?php endif; ?>

                        <?php if (!empty($tb['comprobante_archivo'])): ?>
                            <dt class="col-5 text-muted">Comprobante:</dt>
                            <dd class="col-7">
                                <a href="<?= e(url('transferencias.comprobante', ['id' => (int) $op['id']])) ?>"
                                   target="_blank"
                                   class="btn btn-sm btn-outline-primary">
                                    Ver comprobante
                                </a>
                            </dd>
                        <?php endif; ?>

                        <?php if (!empty($tb['resolucion'])): ?>
                            <dt class="col-5 text-muted">Resolución:</dt>
                            <dd class="col-7 small fw-semibold"><?= e($tb['resolucion']) ?></dd>
                        <?php endif; ?>
                    <?php endif; ?>
                </dl>
            </div>
        </div>

        <?php if ($esPendiente): ?>
            <div class="card shadow-sm border-warning">
                <div class="card-header bg-warning text-dark fw-semibold">
                    Confirmar cobro presencial en efectivo
                </div>
                <div class="card-body">
                    <p class="small text-muted mb-2">
                        El inventario de esta compra ya fue reservado. Captura el efectivo recibido en caja para marcarla como pagada.
                    </p>
                    <form method="POST"
                          action="<?= e(url('ventas.cobrarPendiente')) ?>"
                          id="formularioCobro"
                          data-total="<?= e($op['total']) ?>"
                          data-modulo="venta"
                          novalidate>
                        <?= campoCsrf() ?>
                        <input type="hidden" name="id" value="<?= (int) $op['id'] ?>">
                        <input type="radio" name="metodo_pago" value="Efectivo" checked class="d-none">

                        <div class="mb-2">
                            <label for="monto_recibido" class="form-label">
                                Dinero recibido para cubrir $<?= e(number_format((float) $op['total'], 2)) ?> <span class="text-danger">*</span>
                            </label>
                            <input type="number"
                                   step="0.01"
                                   min="0"
                                   class="form-control"
                                   id="monto_recibido"
                                   name="monto_recibido"
                                   required>
                        </div>
                        <div id="estadoCambioEfectivo" class="small fw-semibold text-muted mb-3">
                            Ingresa el efectivo recibido.
                        </div>
                        <button type="submit" class="btn btn-success w-100 fw-semibold">
                            Confirmar cobro en efectivo
                        </button>
                    </form>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>
