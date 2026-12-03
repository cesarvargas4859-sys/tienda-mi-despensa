<?php
$dv = $devolucion;
$revGar = $dv['revision_garantia'];
$garVinc = $dv['garantia_vinculada'];
$est = (string) $dv['estado'];
$transiciones = $dv['transiciones_disponibles'] ?? [];

$badgeEstado = match ($est) {
    'Pendiente'   => 'bg-warning text-dark',
    'En revisión' => 'bg-info text-dark',
    'Aprobada'    => 'bg-primary',
    'Completada'  => 'bg-success',
    'Rechazada'   => 'bg-danger',
    default       => 'bg-secondary',
};
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <div class="text-uppercase text-muted small fw-semibold">Solicitud de devolución</div>
        <h1 class="h3 mb-1">
            Folio <code><?= e($dv['folio_devolucion']) ?></code>
            <span class="badge <?= $badgeEstado ?> ms-2"><?= e($est) ?></span>
        </h1>
        <p class="text-muted small mb-0">
            Ticket original: <code><?= e($dv['folio_venta']) ?></code>
            | Fecha de compra: <strong><?= e($dv['fecha_compra']) ?></strong>
            | Solicitud iniciada: <strong><?= e($dv['fecha']) ?></strong>
        </p>
    </div>
    <div class="d-flex gap-2">
        <?php if (!empty($puedeGestionar)): ?>
            <a href="#panelRevisarGarantia" class="btn btn-outline-primary fw-semibold">
                Revisar garantía
            </a>
        <?php endif; ?>
        <a href="<?= e(url('devoluciones')) ?>" class="btn btn-outline-secondary">
            Volver a Devoluciones
        </a>
    </div>
</div>

<!-- Flujo visual de estados -->
<div class="card shadow-sm mb-4">
    <div class="card-body py-3">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 text-center small">
            <?php
            $pasos = ['Pendiente', 'En revisión', $est === 'Rechazada' ? 'Rechazada' : 'Aprobada', 'Completada'];
            foreach ($pasos as $idxPaso => $nombrePaso):
                $activo = $est === $nombrePaso;
                $colorPaso = $activo
                    ? ($nombrePaso === 'Rechazada' ? 'bg-danger text-white' : 'bg-primary text-white')
                    : 'bg-light text-muted border';
            ?>
                <div class="flex-fill py-2 px-3 rounded fw-semibold <?= $colorPaso ?>">
                    <?= ($idxPaso + 1) . '. ' . e($nombrePaso) ?>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
</div>

<div class="row g-4">
    <!-- Columna izquierda: información de la devolución, revisión de garantía e historial -->
    <div class="col-12 col-lg-7">
        <!-- Datos del producto y de la solicitud -->
        <div class="card shadow-sm mb-4">
            <div class="card-header bg-white fw-semibold">Información del producto y de la solicitud</div>
            <div class="card-body">
                <dl class="row mb-0">
                    <dt class="col-sm-4 text-muted">Folio de devolución:</dt>
                    <dd class="col-sm-8"><code><?= e($dv['folio_devolucion']) ?></code></dd>

                    <dt class="col-sm-4 text-muted">Ticket de venta:</dt>
                    <dd class="col-sm-8"><code><?= e($dv['folio_venta']) ?></code> (Compra: <?= e($dv['fecha_compra']) ?>)</dd>

                    <dt class="col-sm-4 text-muted">Cliente:</dt>
                    <dd class="col-sm-8"><?= e($dv['cliente_nombre'] ?? 'Público general') ?></dd>

                    <dt class="col-sm-4 text-muted">Inició solicitud:</dt>
                    <dd class="col-sm-8"><?= e($dv['solicitante_nombre'] ?? '—') ?> (<code><?= e($dv['solicitante_usuario'] ?? '') ?></code>)</dd>

                    <dt class="col-sm-4 text-muted">Producto:</dt>
                    <dd class="col-sm-8 fw-bold">
                        <?= e($dv['nombre_producto']) ?>
                        <?php if (!empty($dv['cod_barras'])): ?>
                            <span class="text-muted fw-normal">(<code><?= e($dv['cod_barras']) ?></code>)</span>
                        <?php endif; ?>
                    </dd>

                    <dt class="col-sm-4 text-muted">Cantidad solicitada:</dt>
                    <dd class="col-sm-8">
                        <strong><?= (int) $dv['cantidad'] ?></strong> de <?= (int) $dv['cantidad_comprada'] ?> comprada(s)
                        (Precio unitario pagado: $<?= e(number_format((float) $dv['precio_pagado'], 2)) ?>)
                    </dd>

                    <dt class="col-sm-4 text-muted">Importe de devolución:</dt>
                    <dd class="col-sm-8 fw-bold text-primary">$<?= e(number_format((float) $dv['importe_devuelto'], 2)) ?></dd>

                    <dt class="col-sm-4 text-muted">Motivo inicial:</dt>
                    <dd class="col-sm-8"><?= e($dv['motivo']) ?></dd>

                    <dt class="col-sm-4 text-muted">Estado actual:</dt>
                    <dd class="col-sm-8">
                        <span class="badge <?= $badgeEstado ?>"><?= e($est) ?></span>
                        <?php if ((int) $dv['reincorporado_stock'] === 1): ?>
                            <span class="badge bg-success ms-1">Stock reincorporado (+<?= (int) $dv['cantidad'] ?>)</span>
                        <?php endif; ?>
                    </dd>

                    <?php if ($est === 'Rechazada' && !empty($dv['motivo_rechazo'])): ?>
                        <dt class="col-sm-4 text-danger">Motivo de rechazo:</dt>
                        <dd class="col-sm-8 text-danger fw-semibold"><?= e($dv['motivo_rechazo']) ?></dd>
                    <?php endif; ?>

                    <?php if (!empty($dv['observaciones_resolucion'])): ?>
                        <dt class="col-sm-4 text-muted">Resolución / Observación:</dt>
                        <dd class="col-sm-8"><?= e($dv['observaciones_resolucion']) ?></dd>
                    <?php endif; ?>
                </dl>
            </div>
        </div>

        <!-- Panel «Revisar garantía» del producto -->
        <div class="card shadow-sm mb-4 border-info" id="panelRevisarGarantia">
            <div class="card-header bg-white d-flex justify-content-between align-items-center">
                <span class="fw-semibold">Revisión de garantía del producto</span>
                <?php
                $estCob = (string) $revGar['estado_cobertura'];
                $badgeCob = match ($estCob) {
                    'Vigente'       => 'bg-success',
                    'Aplicada'      => 'bg-primary',
                    'Vencida'       => 'bg-danger',
                    'Sin cobertura' => 'bg-secondary',
                    default         => 'bg-secondary',
                };
                ?>
                <span class="badge <?= $badgeCob ?>">Garantía: <?= e($estCob) ?></span>
            </div>
            <div class="card-body">
                <?php if (!empty($errores['garantia'])): ?>
                    <div class="alert alert-danger" role="alert">
                        <?php foreach ($errores['garantia'] as $errG): ?>
                            <div><?= e($errG) ?></div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <dl class="row small mb-3">
                    <dt class="col-sm-4 text-muted">Fecha de compra:</dt>
                    <dd class="col-sm-8"><?= e($revGar['fecha_compra']) ?></dd>

                    <dt class="col-sm-4 text-muted">Duración configurada:</dt>
                    <dd class="col-sm-8"><?= (int) $revGar['duracion_dias'] ?> días</dd>

                    <dt class="col-sm-4 text-muted">Fecha de vencimiento:</dt>
                    <dd class="col-sm-8 fw-bold"><?= e($revGar['fecha_vencimiento']) ?></dd>

                    <dt class="col-sm-4 text-muted">Condiciones de cobertura:</dt>
                    <dd class="col-sm-8"><?= e($revGar['condiciones']) ?></dd>
                </dl>

                <?php if (!empty($garVinc) && $garVinc['estado'] === 'Aplicada'): ?>
                    <div class="alert alert-success mb-0">
                        <div><strong>Garantía aplicada:</strong> <code><?= e($garVinc['folio_garantia']) ?></code> &mdash; <?= e($garVinc['resolucion']) ?></div>
                        <div class="small mt-1">
                            Fecha de aplicación: <?= e($garVinc['fecha_aplicacion']) ?>
                            | Atendió: <?= e($garVinc['usuario_atendio_nombre'] ?? '—') ?>
                            <?php if (!empty($garVinc['observaciones'])): ?>
                                | Obs.: <?= e($garVinc['observaciones']) ?>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php elseif (!empty($revGar['motivo_no_procede'])): ?>
                    <div class="alert alert-warning mb-0">
                        <strong>La garantía no procede:</strong> <?= e($revGar['motivo_no_procede']) ?>
                    </div>
                <?php elseif (!empty($puedeGestionar) && !empty($revGar['puede_aplicar'])): ?>
                    <form method="POST" action="<?= e(url('devoluciones.aplicarGarantia')) ?>" class="border rounded p-3 bg-light">
                        <?= campoCsrf() ?>
                        <input type="hidden" name="id" value="<?= (int) $dv['id'] ?>">

                        <h3 class="h6 fw-bold mb-2">Aplicar garantía vinculada a esta devolución</h3>
                        <div class="mb-2">
                            <label for="tipo_resolucion" class="form-label small fw-semibold mb-1">Resolución de garantía <span class="text-danger">*</span></label>
                            <select name="tipo_resolucion" id="tipo_resolucion" class="form-select form-select-sm" required>
                                <option value="Reposicion">Reposición del artículo (descuenta <?= (int) $dv['cantidad'] ?> unidad(es) de inventario)</option>
                                <option value="Reembolso">Reembolso del importe pagado ($<?= e(number_format((float) $dv['importe_devuelto'], 2)) ?>)</option>
                            </select>
                        </div>

                        <?php if (!empty($productos)): ?>
                            <div class="mb-2">
                                <label for="producto_entregado_id" class="form-label small fw-semibold mb-1">Artículo a entregar (en caso de reposición)</label>
                                <select name="producto_entregado_id" id="producto_entregado_id" class="form-select form-select-sm">
                                    <?php foreach ($productos as $pr): ?>
                                        <option value="<?= (int) $pr['id'] ?>" <?= (int) $pr['id'] === (int) $dv['producto_id'] ? 'selected' : '' ?>>
                                            <?= e($pr['nombre']) ?> (Stock: <?= (int) $pr['cantidad'] ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        <?php endif; ?>

                        <div class="mb-2">
                            <label for="obsGarantia" class="form-label small fw-semibold mb-1">Observaciones de garantía</label>
                            <input type="text"
                                   id="obsGarantia"
                                   name="observaciones"
                                   maxlength="220"
                                   class="form-control form-control-sm"
                                   placeholder="Describe el dictamen y resolución de la garantía...">
                        </div>

                        <div class="form-check small mb-3">
                            <input type="checkbox"
                                   class="form-check-input"
                                   name="cumple_condiciones"
                                   id="chkCumpleCondicionesGar"
                                   value="1"
                                   checked>
                            <label class="form-check-label" for="chkCumpleCondicionesGar">
                                El producto cumple las condiciones de cobertura registradas
                            </label>
                        </div>

                        <button type="submit" class="btn btn-primary btn-sm w-100 fw-semibold">
                            Aplicar garantía y completar trámite
                        </button>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Columna derecha: Cambiar estado (solo Empleado/Admin) e Historial de seguimiento -->
    <div class="col-12 col-lg-5">
        <?php if (!empty($puedeGestionar)): ?>
            <div class="card shadow-sm mb-4 border-primary">
                <div class="card-header bg-primary text-white fw-semibold">
                    Cambiar estado de la devolución
                </div>
                <div class="card-body">
                    <?php if (!empty($errores['estado'])): ?>
                        <div class="alert alert-danger" role="alert">
                            <?php foreach ($errores['estado'] as $errE): ?>
                                <div><?= e($errE) ?></div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>

                    <?php if (empty($transiciones)): ?>
                        <div class="alert alert-secondary mb-0 small">
                            Esta solicitud ya se encuentra en un estado final (<strong><?= e($est) ?></strong>) y no admite más cambios de estado.
                        </div>
                    <?php else: ?>
                        <form method="POST" action="<?= e(url('devoluciones.cambiarEstado')) ?>" autocomplete="off">
                            <?= campoCsrf() ?>
                            <input type="hidden" name="id" value="<?= (int) $dv['id'] ?>">

                            <div class="mb-3">
                                <label for="selectNuevoEstado" class="form-label fw-semibold">
                                    Siguiente estado (desde «<?= e($est) ?>») <span class="text-danger">*</span>
                                </label>
                                <select name="nuevo_estado" id="selectNuevoEstado" class="form-select" required>
                                    <?php foreach ($transiciones as $sig): ?>
                                        <option value="<?= e($sig) ?>"><?= e($sig) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <?php if (in_array('Completada', $transiciones, true)): ?>
                                <div class="mb-3">
                                    <label for="selectAptoCompletar" class="form-label fw-semibold">
                                        Efecto en inventario al completar
                                    </label>
                                    <select name="apto_venta" id="selectAptoCompletar" class="form-select">
                                        <option value="1" <?= (int) $dv['apto_venta'] === 1 ? 'selected' : '' ?>>
                                            Apto para venta &mdash; Reincorporar +<?= (int) $dv['cantidad'] ?> al stock y reembolsar $<?= e(number_format((float) $dv['importe_devuelto'], 2)) ?>
                                        </option>
                                        <option value="0" <?= (int) $dv['apto_venta'] === 0 ? 'selected' : '' ?>>
                                            Dañado / No apto &mdash; Solo reembolsar $<?= e(number_format((float) $dv['importe_devuelto'], 2)) ?> (no sumar al stock)
                                        </option>
                                    </select>
                                </div>
                            <?php endif; ?>

                            <div class="mb-3">
                                <label for="inputObservacionEstado" class="form-label fw-semibold">
                                    Observación / Motivo (obligatorio si se rechaza)
                                </label>
                                <textarea name="observacion"
                                          id="inputObservacionEstado"
                                          rows="3"
                                          maxlength="250"
                                          class="form-control"
                                          placeholder="Indica la observación del cambio de estado o el motivo en caso de rechazo..."></textarea>
                            </div>

                            <button type="submit" class="btn btn-success w-100 fw-semibold">
                                Cambiar estado
                            </button>
                        </form>
                    <?php endif; ?>
                </div>
            </div>
        <?php endif; ?>

        <!-- Bitácora / Historial de cambios de estado -->
        <div class="card shadow-sm">
            <div class="card-header bg-white fw-semibold">
                Historial de seguimiento y cambios de estado
            </div>
            <div class="card-body p-0">
                <?php if (empty($dv['historial'])): ?>
                    <div class="p-3 text-muted small">Sin movimientos registrados.</div>
                <?php else: ?>
                    <ul class="list-group list-group-flush">
                        <?php foreach ($dv['historial'] as $h): ?>
                            <li class="list-group-item">
                                <div class="d-flex justify-content-between align-items-center mb-1">
                                    <span class="fw-bold small">
                                        <?php if (!empty($h['estado_anterior'])): ?>
                                            <?= e($h['estado_anterior']) ?> &rarr;
                                        <?php endif; ?>
                                        <span class="text-primary"><?= e($h['estado_nuevo']) ?></span>
                                    </span>
                                    <span class="text-muted" style="font-size: 0.78rem;"><?= e($h['fecha']) ?></span>
                                </div>
                                <div class="small mb-1"><?= e($h['observacion']) ?></div>
                                <div class="text-muted" style="font-size: 0.75rem;">
                                    Por: <strong><?= e($h['usuario_nombre']) ?></strong> (<?= e($h['usuario_rol']) ?>)
                                </div>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
