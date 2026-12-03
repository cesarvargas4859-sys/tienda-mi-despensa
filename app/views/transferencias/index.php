<?php
$filtroActual = $filtroEstado ?? 'En revisión';
$cta = $cuentaReceptora ?? TransferenciaModel::obtenerConfigCuenta();
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
    <div>
        <h1 class="h3 mb-1">
            Transferencias en revisión
            <?php if (($enRevisionCount ?? 0) > 0): ?>
                <span class="badge bg-info text-dark ms-1"><?= (int) $enRevisionCount ?> por revisar</span>
            <?php endif; ?>
        </h1>
        <p class="text-muted small mb-0">
            Revisa los comprobantes enviados por clientes, verifica referencia y clave de rastreo, y confirma o rechaza el pago.
        </p>
    </div>
    <div class="card border-0 shadow-sm px-3 py-2 bg-white small">
        <div class="d-flex align-items-center gap-2">
            <span class="badge bg-info text-dark"><?= e($cta['etiqueta']) ?></span>
            <strong><?= e($cta['banco_receptor']) ?></strong>
            <span class="text-muted">CLABE: <code><?= e($cta['clabe']) ?></code></span>
        </div>
    </div>
</div>

<!-- Filtros rápidos por estado -->
<ul class="nav nav-pills mb-3 gap-1">
    <?php
    $pestanas = [
        'En revisión'       => 'En revisión',
        'Pendiente de pago' => 'Pendientes de pago',
        'Rechazado'         => 'Rechazadas',
        'Confirmado'        => 'Confirmadas',
        'Todas'             => 'Todas',
    ];
    foreach ($pestanas as $val => $etq):
    ?>
        <li class="nav-item">
            <a class="nav-link<?= $filtroActual === $val ? ' active fw-semibold' : ' bg-white border' ?>"
               href="<?= e(url('transferencias', ['estado' => $val])) ?>">
                <?= e($etq) ?>
                <?php if ($val === 'En revisión' && ($enRevisionCount ?? 0) > 0): ?>
                    <span class="badge bg-light text-primary ms-1"><?= (int) $enRevisionCount ?></span>
                <?php endif; ?>
            </a>
        </li>
    <?php endforeach; ?>
</ul>

<div class="card shadow-sm">
    <div class="card-header bg-white d-flex justify-content-between align-items-center">
        <span class="fw-semibold">
            <?= $filtroActual === 'Todas' ? 'Todas las transferencias bancarias' : 'Transferencias — ' . e($filtroActual) ?>
        </span>
        <span class="text-muted small"><?= count($transferencias ?? []) ?> registro(s)</span>
    </div>
    <div class="card-body p-0">
        <?php if (empty($transferencias)): ?>
            <div class="p-5 text-center text-muted">
                No hay transferencias bancarias en el estado seleccionado.
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-striped table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Folio de venta</th>
                            <th>Cliente</th>
                            <th class="text-end">Total</th>
                            <th>Banco emisor y fecha</th>
                            <th>Referencia / Clave de rastreo</th>
                            <th>Comprobante</th>
                            <th class="text-center">Estado / Revisión</th>
                            <th style="width: 270px;">Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($transferencias as $t): ?>
                            <?php
                            $est = (string) $t['estado'];
                            $badgeCls = match ($est) {
                                'En revisión'       => 'bg-info text-dark',
                                'Pendiente de pago' => 'bg-warning text-dark',
                                'Confirmado'        => 'bg-success',
                                'Rechazado'         => 'bg-danger',
                                default             => 'bg-secondary',
                            };
                            $opId = (int) $t['operacion_id'];
                            ?>
                            <tr>
                                <td>
                                    <a href="<?= e(url('ventas.ver', ['id' => $opId])) ?>" class="fw-semibold">
                                        <code><?= e($t['folio_venta']) ?></code>
                                    </a>
                                    <div class="text-muted small"><?= e($t['fecha_venta']) ?></div>
                                </td>
                                <td>
                                    <div class="fw-semibold"><?= e($t['cliente_nombre'] ?? '—') ?></div>
                                    <div class="text-muted small"><code><?= e($t['cliente_usuario'] ?? '') ?></code></div>
                                </td>
                                <td class="text-end fw-bold text-primary text-nowrap">
                                    $<?= e(number_format((float) $t['total_venta'], 2)) ?>
                                </td>
                                <td class="small">
                                    <?php if (!empty($t['banco_emisor'])): ?>
                                        <div class="fw-semibold"><?= e($t['banco_emisor']) ?></div>
                                        <div class="text-muted">Fecha pago: <?= e($t['fecha_pago']) ?></div>
                                    <?php else: ?>
                                        <span class="text-muted">Sin registrar aún</span>
                                    <?php endif; ?>
                                </td>
                                <td class="small">
                                    <div>Ref. numérica: <code><?= e($t['referencia_numerica']) ?></code></div>
                                    <div>
                                        Clave rastreo:
                                        <?php if (!empty($t['clave_rastreo'])): ?>
                                            <code class="fw-semibold"><?= e($t['clave_rastreo']) ?></code>
                                        <?php else: ?>
                                            <span class="text-muted">—</span>
                                        <?php endif; ?>
                                    </div>
                                </td>
                                <td class="small text-nowrap">
                                    <?php if (!empty($t['comprobante_archivo'])): ?>
                                        <div class="d-flex flex-column gap-1">
                                            <a href="<?= e(url('transferencias.comprobante', ['id' => $opId])) ?>"
                                               target="_blank"
                                               class="btn btn-sm btn-outline-primary">
                                                Ver comprobante
                                            </a>
                                            <a href="<?= e(url('transferencias.comprobante', ['id' => $opId, 'dl' => 1])) ?>"
                                               class="btn btn-sm btn-outline-secondary">
                                                Descargar
                                            </a>
                                        </div>
                                    <?php else: ?>
                                        <span class="text-muted">Sin archivo</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-center small">
                                    <span class="badge <?= $badgeCls ?>"><?= e($est) ?></span>
                                    <?php if (!empty($t['revisor_nombre'])): ?>
                                        <div class="text-muted mt-1">
                                            <?= e($t['revisor_nombre']) ?><br>
                                            <?= e($t['revisado_en']) ?>
                                        </div>
                                    <?php endif; ?>
                                    <?php if (!empty($t['resolucion'])): ?>
                                        <div class="mt-1 <?= $est === 'Rechazado' ? 'text-danger' : 'text-success' ?> fw-semibold">
                                            <?= e($t['resolucion']) ?>
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($est === 'En revisión'): ?>
                                        <div class="d-flex flex-column gap-2">
                                            <form method="POST"
                                                  action="<?= e(url('transferencias.confirmar')) ?>"
                                                  class="form-confirmar-una-vez m-0">
                                                <?= campoCsrf() ?>
                                                <input type="hidden" name="operacion_id" value="<?= $opId ?>">
                                                <button type="submit" class="btn btn-sm btn-success w-100 fw-semibold">
                                                    Confirmar pago
                                                </button>
                                            </form>

                                            <form method="POST"
                                                  action="<?= e(url('transferencias.rechazar')) ?>"
                                                  class="border rounded p-2 bg-light m-0">
                                                <?= campoCsrf() ?>
                                                <input type="hidden" name="operacion_id" value="<?= $opId ?>">
                                                <label for="motivo_rechazo_<?= $opId ?>" class="visually-hidden">Motivo de rechazo</label>
                                                <input type="text"
                                                       id="motivo_rechazo_<?= $opId ?>"
                                                       name="motivo_rechazo"
                                                       maxlength="250"
                                                       class="form-control form-control-sm mb-1"
                                                       placeholder="Motivo del rechazo (obligatorio)..."
                                                       required>
                                                <button type="submit" class="btn btn-sm btn-outline-danger w-100 fw-semibold">
                                                    Rechazar pago
                                                </button>
                                            </form>
                                        </div>
                                    <?php elseif ($est === 'Confirmado'): ?>
                                        <a href="<?= e(url('tickets.descargar', ['id' => $opId, 'dl' => 1])) ?>"
                                           class="btn btn-sm btn-outline-dark w-100">
                                            Descargar ticket PDF
                                        </a>
                                    <?php elseif ($est === 'Rechazado'): ?>
                                        <span class="text-muted small">En espera de corrección y reenvío por el cliente</span>
                                    <?php else: ?>
                                        <span class="text-muted small">En espera de comprobante del cliente</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>
