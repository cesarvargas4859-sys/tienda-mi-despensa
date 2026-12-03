<?php
$op = $operacion;
$tb = $op['transferencia'] ?? null;
$esTransferencia = $op['metodo_pago'] === 'Transferencia bancaria';
$ctaTransf = $cuentaTransferencia ?? TransferenciaModel::obtenerConfigCuenta();
$estPago = (string) $op['estado_pago'];
$puedeRegistrarComprobante = $esTransferencia && in_array($estPago, ['Pendiente de pago', 'Rechazado'], true);

$badgeEstado = match ($estPago) {
    'Pagado'            => ['bg-success', 'Pagado'],
    'Confirmado'        => ['bg-success', 'Confirmado'],
    'Pendiente'         => ['bg-warning text-dark', 'Pendiente de cobro en caja'],
    'Pendiente de pago' => ['bg-warning text-dark', 'Pendiente de pago'],
    'En revisión'       => ['bg-info text-dark', 'En revisión'],
    'Rechazado'         => ['bg-danger', 'Rechazado'],
    default             => ['bg-secondary', $estPago],
};
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <h1 class="h3 mb-0">
            Compra <?= e($op['folio']) ?>
            <span class="badge <?= $badgeEstado[0] ?> fs-6 align-middle ms-1"><?= e($badgeEstado[1]) ?></span>
        </h1>
        <p class="text-muted small mb-0">Realizada el <?= e($op['creado_en']) ?></p>
    </div>

    <div class="d-flex flex-wrap gap-2">
        <?php if ($puedeRegistrarComprobante): ?>
            <a href="#panelRegistroTransferencia"
               class="btn btn-success fw-semibold"
               id="btnIrRegistrarTransferencia"
               onclick="var b = document.getElementById('banco_emisor'); if (b) { b.focus(); }">
                Registrar transferencia
            </a>
        <?php endif; ?>
        <a href="<?= e(url('tickets.descargar', ['id' => (int) $op['id']])) ?>"
           target="_blank"
           class="btn btn-outline-dark">
            Abrir ticket PDF (80 mm)
        </a>
        <a href="<?= e(url('tickets.descargar', ['id' => (int) $op['id'], 'dl' => 1])) ?>"
           class="btn btn-primary">
            Descargar ticket PDF
        </a>
        <a href="<?= e(url('compras')) ?>" class="btn btn-outline-secondary">
            Volver a Comprar
        </a>
    </div>
</div>

<?php if (!empty($errores['general'])): ?>
    <div class="alert alert-danger shadow-sm" role="alert">
        <?php foreach ($errores['general'] as $err): ?>
            <div><?= e($err) ?></div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<div class="row g-4">
    <div class="col-12 col-lg-7">
        <!-- Artículos comprados -->
        <div class="card shadow-sm mb-4">
            <div class="card-header bg-white fw-semibold">Artículos comprados</div>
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

        <?php if ($esTransferencia && $tb !== null): ?>
            <!-- Tarjeta de datos de destino para la transferencia bancaria -->
            <div class="card shadow-sm border-primary mb-4" id="tarjetaDatosTransferencia">
                <div class="card-header bg-primary text-white d-flex justify-content-between align-items-center">
                    <span class="fw-semibold">Datos de destino — Transferencia bancaria</span>
                    <span class="badge bg-light text-primary"><?= e($ctaTransf['etiqueta']) ?></span>
                </div>
                <div class="card-body">
                    <dl class="row mb-0 align-items-center">
                        <dt class="col-sm-4 text-muted">Beneficiario:</dt>
                        <dd class="col-sm-8 fw-semibold"><?= e($tb['beneficiario']) ?></dd>

                        <dt class="col-sm-4 text-muted">Banco receptor:</dt>
                        <dd class="col-sm-8"><?= e($tb['banco_receptor']) ?></dd>

                        <dt class="col-sm-4 text-muted">CLABE (18 dígitos):</dt>
                        <dd class="col-sm-8 d-flex align-items-center gap-2 flex-wrap">
                            <code class="fs-6 fw-bold text-dark" id="valorClabe"><?= e($tb['clabe_receptora']) ?></code>
                            <button type="button"
                                    class="btn btn-outline-primary btn-sm py-0 px-2 btn-copiar-dato"
                                    data-copiar="<?= e($tb['clabe_receptora']) ?>">
                                Copiar CLABE
                            </button>
                        </dd>

                        <dt class="col-sm-4 text-muted">Monto:</dt>
                        <dd class="col-sm-8 fs-5 fw-bold text-primary">$<?= e(number_format((float) $tb['monto_esperado'], 2)) ?></dd>

                        <dt class="col-sm-4 text-muted">Concepto:</dt>
                        <dd class="col-sm-8 d-flex align-items-center gap-2 flex-wrap">
                            <code class="fw-semibold text-dark" id="valorConcepto"><?= e($tb['concepto']) ?></code>
                            <button type="button"
                                    class="btn btn-outline-primary btn-sm py-0 px-2 btn-copiar-dato"
                                    data-copiar="<?= e($tb['concepto']) ?>">
                                Copiar concepto
                            </button>
                        </dd>

                        <dt class="col-sm-4 text-muted">Referencia numérica:</dt>
                        <dd class="col-sm-8 d-flex align-items-center gap-2 flex-wrap mb-0">
                            <code class="fs-6 fw-bold text-dark" id="valorReferencia"><?= e($tb['referencia_numerica']) ?></code>
                            <button type="button"
                                    class="btn btn-outline-primary btn-sm py-0 px-2 btn-copiar-dato"
                                    data-copiar="<?= e($tb['referencia_numerica']) ?>">
                                Copiar referencia
                            </button>
                        </dd>
                    </dl>
                </div>
            </div>

            <!-- Formulario para registrar o corregir comprobante de transferencia -->
            <?php if ($puedeRegistrarComprobante): ?>
                <div class="card shadow-sm border-success mb-4" id="panelRegistroTransferencia">
                    <div class="card-header bg-white d-flex justify-content-between align-items-center">
                        <span class="fw-semibold">
                            <?= $estPago === 'Rechazado' ? 'Corregir datos y reenviar comprobante' : 'Registrar comprobante de transferencia' ?>
                        </span>
                        <span class="badge bg-primary">Monto esperado: $<?= e(number_format((float) $tb['monto_esperado'], 2)) ?></span>
                    </div>
                    <div class="card-body">
                        <?php if ($estPago === 'Rechazado' && !empty($tb['motivo_rechazo'])): ?>
                            <div class="alert alert-danger" role="alert">
                                <div class="fw-bold">Tu comprobante anterior fue rechazado:</div>
                                <div><?= e($tb['motivo_rechazo']) ?></div>
                                <div class="small mt-1">
                                    Revisado por <?= e($tb['revisor_nombre'] ?? 'Personal de tienda') ?>
                                    <?= !empty($tb['revisado_en']) ? 'el ' . e($tb['revisado_en']) : '' ?>.
                                    Corrige los datos y vuelve a subir tu comprobante.
                                </div>
                            </div>
                        <?php endif; ?>

                        <div class="alert alert-light border d-flex justify-content-between align-items-center py-2 px-3 mb-3">
                            <span class="small text-muted">Monto esperado por esta compra (<code><?= e($op['folio']) ?></code>):</span>
                            <strong class="fs-5 text-primary">$<?= e(number_format((float) $tb['monto_esperado'], 2)) ?></strong>
                        </div>

                        <form method="POST"
                              action="<?= e(url('transferencias.registrar')) ?>"
                              enctype="multipart/form-data"
                              autocomplete="off">
                            <?= campoCsrf() ?>
                            <input type="hidden" name="operacion_id" value="<?= (int) $op['id'] ?>">

                            <div class="row g-3">
                                <div class="col-12 col-md-6">
                                    <label for="banco_emisor" class="form-label fw-semibold">Banco emisor <span class="text-danger">*</span></label>
                                    <input type="text"
                                           id="banco_emisor"
                                           name="banco_emisor"
                                           maxlength="100"
                                           class="form-control<?= claseInvalida($errores, 'banco_emisor') ?>"
                                           value="<?= e($valoresTransferencia['banco_emisor'] ?? ($tb['banco_emisor'] ?? '')) ?>"
                                           placeholder="Ejemplo: Banorte, BBVA, Santander..."
                                           required>
                                    <?= mensajesError($errores, 'banco_emisor') ?>
                                </div>

                                <div class="col-12 col-md-6">
                                    <label for="fecha_pago" class="form-label fw-semibold">Fecha del pago <span class="text-danger">*</span></label>
                                    <input type="date"
                                           id="fecha_pago"
                                           name="fecha_pago"
                                           class="form-control<?= claseInvalida($errores, 'fecha_pago') ?>"
                                           value="<?= e($valoresTransferencia['fecha_pago'] ?? ($tb['fecha_pago'] ?? date('Y-m-d'))) ?>"
                                           required>
                                    <?= mensajesError($errores, 'fecha_pago') ?>
                                </div>

                                <div class="col-12">
                                    <label for="clave_rastreo" class="form-label fw-semibold">Clave de rastreo <span class="text-danger">*</span></label>
                                    <input type="text"
                                           id="clave_rastreo"
                                           name="clave_rastreo"
                                           maxlength="80"
                                           class="form-control font-monospace text-uppercase<?= claseInvalida($errores, 'clave_rastreo') ?>"
                                           value="<?= e($valoresTransferencia['clave_rastreo'] ?? ($tb['clave_rastreo'] ?? '')) ?>"
                                           placeholder="Ejemplo: SPEI20261201000123456"
                                           required>
                                    <div class="form-text">Campo independiente de la referencia numérica (<code><?= e($tb['referencia_numerica']) ?></code>).</div>
                                    <?= mensajesError($errores, 'clave_rastreo') ?>
                                </div>

                                <div class="col-12">
                                    <label for="comprobante" class="form-label fw-semibold">Comprobante (PDF, JPG o PNG, máx. 5 MB) <span class="text-danger">*</span></label>
                                    <input type="file"
                                           id="comprobante"
                                           name="comprobante"
                                           accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png"
                                           class="form-control<?= claseInvalida($errores, 'comprobante') ?>"
                                           required>
                                    <?= mensajesError($errores, 'comprobante') ?>
                                </div>

                                <div class="col-12">
                                    <button type="submit" class="btn btn-success w-100 fw-semibold" id="btnEnviarComprobante">
                                        <?= $estPago === 'Rechazado' ? 'Reenviar comprobante de transferencia' : 'Registrar transferencia' ?>
                                    </button>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    </div>

    <div class="col-12 col-lg-5">
        <div class="card shadow-sm mb-4">
            <div class="card-header bg-white fw-semibold">Información del pago</div>
            <div class="card-body">
                <dl class="row mb-0">
                    <dt class="col-5 text-muted">Folio:</dt>
                    <dd class="col-7"><code><?= e($op['folio']) ?></code></dd>

                    <dt class="col-5 text-muted">Cliente:</dt>
                    <dd class="col-7"><?= e($op['cliente_nombre']) ?></dd>

                    <?php if (!empty($op['empleado_nombre'])): ?>
                        <dt class="col-5 text-muted"><?= $esTransferencia ? 'Validó pago:' : 'Cobró en caja:' ?></dt>
                        <dd class="col-7"><?= e($op['empleado_nombre']) ?></dd>
                    <?php endif; ?>

                    <dt class="col-5 text-muted">Método:</dt>
                    <dd class="col-7 fw-semibold"><?= e($op['metodo_pago']) ?></dd>

                    <dt class="col-5 text-muted">Estado:</dt>
                    <dd class="col-7">
                        <span class="badge <?= $badgeEstado[0] ?>"><?= e($badgeEstado[1]) ?></span>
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
                    <?php elseif ($esTransferencia && $tb !== null): ?>
                        <dt class="col-5 text-muted">Referencia numérica:</dt>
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
                            <dt class="col-5 text-muted">Clave de rastreo:</dt>
                            <dd class="col-7"><code><?= e($tb['clave_rastreo']) ?></code></dd>
                        <?php endif; ?>

                        <?php if (!empty($tb['enviado_en'])): ?>
                            <dt class="col-5 text-muted">Enviado el:</dt>
                            <dd class="col-7 small"><?= e($tb['enviado_en']) ?></dd>
                        <?php endif; ?>

                        <?php if (!empty($tb['revisado_en'])): ?>
                            <dt class="col-5 text-muted">Revisado por:</dt>
                            <dd class="col-7 small">
                                <?= e($tb['revisor_nombre'] ?? '—') ?><br>
                                <span class="text-muted"><?= e($tb['revisado_en']) ?></span>
                            </dd>
                        <?php endif; ?>

                        <?php if (!empty($tb['resolucion'])): ?>
                            <dt class="col-5 text-muted">Resolución:</dt>
                            <dd class="col-7 small fw-semibold"><?= e($tb['resolucion']) ?></dd>
                        <?php endif; ?>

                        <?php if (!empty($tb['comprobante_archivo'])): ?>
                            <dt class="col-5 text-muted">Comprobante:</dt>
                            <dd class="col-7 d-flex flex-wrap gap-1">
                                <a href="<?= e(url('transferencias.comprobante', ['id' => (int) $op['id']])) ?>"
                                   target="_blank"
                                   class="btn btn-sm btn-outline-primary">
                                    Ver comprobante
                                </a>
                                <a href="<?= e(url('transferencias.comprobante', ['id' => (int) $op['id'], 'dl' => 1])) ?>"
                                   class="btn btn-sm btn-outline-secondary">
                                    Descargar
                                </a>
                            </dd>
                        <?php endif; ?>
                    <?php endif; ?>
                </dl>
            </div>
        </div>
    </div>
</div>
