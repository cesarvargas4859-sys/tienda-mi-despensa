<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <h1 class="h3 mb-1">Garantías por ticket</h1>
        <p class="text-muted small mb-0">
            Busca una venta por número o código de ticket para registrar o aplicar garantías (reposición de artículo o devolución de dinero).
        </p>
    </div>
    <a href="#historialGarantias" class="btn btn-outline-secondary btn-sm">Ver garantías registradas</a>
</div>

<!-- Buscador de venta por folio de ticket -->
<div class="card shadow-sm mb-4">
    <div class="card-header bg-white fw-semibold">Buscar venta por número o código de ticket</div>
    <div class="card-body">
        <form method="GET" action="index.php" class="row g-2 align-items-center">
            <input type="hidden" name="r" value="garantias">
            <div class="col-12 col-md-8">
                <label for="inputFolioGarantia" class="visually-hidden">Folio del ticket</label>
                <input type="search"
                       id="inputFolioGarantia"
                       name="folio"
                       value="<?= e($folioBusqueda ?? '') ?>"
                       maxlength="40"
                       class="form-control font-monospace"
                       placeholder="Ejemplo: VTA-20261124-000054 o CMP-20261124-000015"
                       required>
            </div>
            <div class="col-12 col-md-4 d-flex gap-2">
                <button type="submit" class="btn btn-primary flex-grow-1 fw-semibold">Buscar ticket</button>
                <?php if (($folioBusqueda ?? '') !== ''): ?>
                    <a href="<?= e(url('garantias')) ?>" class="btn btn-outline-secondary">Limpiar</a>
                <?php endif; ?>
            </div>
        </form>
    </div>
</div>

<?php if (!empty($avisoBusqueda)): ?>
    <div class="alert alert-warning shadow-sm" role="alert">
        <strong>Ticket no encontrado:</strong> <?= e($avisoBusqueda) ?>
    </div>
<?php endif; ?>

<?php if (!empty($errores['general'])): ?>
    <div class="alert alert-danger shadow-sm" role="alert">
        <?php foreach ($errores['general'] as $err): ?>
            <div><?= e($err) ?></div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php if (!empty($venta)): ?>
    <div class="card shadow-sm mb-4 border-primary">
        <div class="card-header bg-white d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div>
                <span class="fw-bold">Ticket: <code><?= e($venta['folio']) ?></code></span>
                <span class="text-muted small ms-2">Fecha de compra: <strong><?= e($venta['creado_en']) ?></strong></span>
            </div>
            <div>
                <span class="badge bg-<?= $venta['estado_pago'] === 'Pagado' ? 'success' : 'warning text-dark' ?>">
                    <?= e($venta['estado_pago']) ?>
                </span>
                <span class="fw-bold ms-2">Total: $<?= e(number_format((float) $venta['total'], 2)) ?></span>
            </div>
        </div>

        <div class="card-body">
            <h2 class="h6 fw-bold mb-2">1. Productos del ticket y condiciones de garantía configuradas</h2>
            <div class="table-responsive mb-3">
                <table class="table table-bordered align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Producto</th>
                            <th class="text-center">Compradas</th>
                            <th class="text-center">Disponibles</th>
                            <th class="text-center">Duración</th>
                            <th class="text-center">Vencimiento</th>
                            <th class="text-center">Cobertura</th>
                            <th>Condiciones aplicables</th>
                            <th style="width: 310px;">Registrar / Tramitar garantía</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($venta['detalles'] as $det): ?>
                            <?php
                            $disp = (int) $det['disponible_garantia'];
                            $cob = (string) $det['estado_cobertura'];
                            ?>
                            <tr>
                                <td>
                                    <div class="fw-semibold"><?= e($det['nombre_producto']) ?></div>
                                    <div class="small text-muted">$<?= e(number_format((float) $det['precio_unitario'], 2)) ?> c/u</div>
                                </td>
                                <td class="text-center"><?= (int) $det['cantidad'] ?></td>
                                <td class="text-center">
                                    <span class="badge bg-<?= $disp > 0 ? 'success' : 'secondary' ?>"><?= $disp ?></span>
                                </td>
                                <td class="text-center"><?= (int) $det['garantia_dias'] ?> días</td>
                                <td class="text-center small text-nowrap"><?= e($det['fecha_vencimiento']) ?></td>
                                <td class="text-center">
                                    <span class="badge bg-<?= $cob === 'Vigente' ? 'success' : 'danger' ?>"><?= e($cob) ?></span>
                                </td>
                                <td class="small"><?= e($det['garantia_condiciones']) ?></td>
                                <td>
                                    <?php if ($disp > 0): ?>
                                        <form method="POST" action="<?= e(url('garantias.registrar')) ?>" class="d-flex flex-column gap-1">
                                            <?= campoCsrf() ?>
                                            <input type="hidden" name="folio" value="<?= e($venta['folio']) ?>">
                                            <input type="hidden" name="operacion_id" value="<?= (int) $venta['id'] ?>">
                                            <input type="hidden" name="detalle_id" value="<?= (int) $det['id'] ?>">

                                            <div class="d-flex gap-1">
                                                <input type="number"
                                                       name="cantidad"
                                                       value="1"
                                                       min="1"
                                                       max="<?= $disp ?>"
                                                       class="form-control form-control-sm text-center"
                                                       style="width: 65px;"
                                                       title="Cantidad">
                                                <select name="resolucion_inmediata" class="form-select form-select-sm">
                                                    <option value="SoloRegistrar">Solo registrar póliza</option>
                                                    <option value="Reposicion">Aplicar: Reposición de artículo</option>
                                                    <option value="Reembolso">Aplicar: Devolución de dinero</option>
                                                </select>
                                            </div>
                                            <input type="text"
                                                   name="observaciones"
                                                   maxlength="200"
                                                   class="form-control form-control-sm"
                                                   placeholder="Observaciones del trámite...">
                                            <div class="form-check small">
                                                <input type="checkbox"
                                                       class="form-check-input"
                                                       name="cumple_condiciones"
                                                       id="chkCond<?= (int) $det['id'] ?>"
                                                       value="1"
                                                       checked>
                                                <label class="form-check-label" for="chkCond<?= (int) $det['id'] ?>">
                                                    Cumple condiciones de garantía
                                                </label>
                                            </div>
                                            <button type="submit" class="btn btn-sm btn-primary fw-semibold">
                                                Guardar garantía
                                            </button>
                                        </form>
                                    <?php else: ?>
                                        <span class="text-muted small">Sin unidades disponibles (ya devueltas o con garantía aplicada)</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <?php if (!empty($venta['garantias'])): ?>
                <hr class="my-4">
                <h3 class="h6 fw-bold mb-2">2. Garantías registradas sobre este ticket</h3>
                <div class="table-responsive">
                    <table class="table table-sm table-striped align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Folio Garantía</th>
                                <th>Producto</th>
                                <th class="text-center">Cant.</th>
                                <th>Compra / Vence</th>
                                <th class="text-center">Estado</th>
                                <th>Resolución / Observaciones</th>
                                <th style="width: 290px;">Tramitar / Aplicar</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($venta['garantias'] as $g): ?>
                                <?php
                                $badgeClase = $g['estado'] === 'Vigente'
                                    ? 'bg-success'
                                    : ($g['estado'] === 'Aplicada' ? 'bg-primary' : 'bg-danger');
                                ?>
                                <tr>
                                    <td><code><?= e($g['folio_garantia']) ?></code></td>
                                    <td class="fw-semibold"><?= e($g['nombre_producto']) ?></td>
                                    <td class="text-center"><?= (int) $g['cantidad'] ?></td>
                                    <td class="small">
                                        <div>Compra: <?= e(substr((string) $g['fecha_compra'], 0, 10)) ?></div>
                                        <div>Vence: <strong><?= e($g['fecha_vencimiento']) ?></strong> (<?= (int) $g['duracion_dias'] ?>d)</div>
                                    </td>
                                    <td class="text-center">
                                        <span class="badge <?= $badgeClase ?>"><?= e($g['estado']) ?></span>
                                    </td>
                                    <td class="small">
                                        <?php if ($g['estado'] === 'Aplicada'): ?>
                                            <div class="fw-semibold text-primary"><?= e($g['resolucion']) ?></div>
                                            <div>Fecha aplicación: <?= e($g['fecha_aplicacion']) ?></div>
                                            <div>Atendió: <?= e($g['usuario_atendio_nombre'] ?? '—') ?></div>
                                        <?php else: ?>
                                            <div class="text-muted"><?= e($g['condiciones']) ?></div>
                                        <?php endif; ?>
                                        <?php if (!empty($g['observaciones'])): ?>
                                            <div class="text-muted">Obs.: <?= e($g['observaciones']) ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($g['estado'] === 'Vigente'): ?>
                                            <form method="POST" action="<?= e(url('garantias.aplicar')) ?>" class="d-flex flex-column gap-1">
                                                <?= campoCsrf() ?>
                                                <input type="hidden" name="folio" value="<?= e($venta['folio']) ?>">
                                                <input type="hidden" name="garantia_id" value="<?= (int) $g['id'] ?>">

                                                <select name="tipo_resolucion" class="form-select form-select-sm" required>
                                                    <option value="Reposicion">Reposición del artículo</option>
                                                    <option value="Reembolso">Devolución del dinero ($<?= e(number_format((float) $g['precio_unitario'] * (int) $g['cantidad'], 2)) ?>)</option>
                                                </select>
                                                <input type="text"
                                                       name="observaciones"
                                                       maxlength="200"
                                                       class="form-control form-control-sm"
                                                       placeholder="Observaciones de resolución...">
                                                <div class="form-check small">
                                                    <input type="checkbox"
                                                           class="form-check-input"
                                                           name="cumple_condiciones"
                                                           id="chkAp<?= (int) $g['id'] ?>"
                                                           value="1"
                                                           checked>
                                                    <label class="form-check-label" for="chkAp<?= (int) $g['id'] ?>">
                                                        Cumple condiciones registradas
                                                    </label>
                                                </div>
                                                <button type="submit" class="btn btn-sm btn-success fw-semibold">
                                                    Aplicar garantía
                                                </button>
                                            </form>
                                        <?php elseif ($g['estado'] === 'Vencida'): ?>
                                            <span class="text-danger small fw-semibold">Cobertura vencida (no procede aplicación)</span>
                                        <?php else: ?>
                                            <span class="text-success small fw-semibold">Trámite finalizado</span>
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
<?php endif; ?>

<!-- Historial reciente de garantías -->
<div class="card shadow-sm" id="historialGarantias">
    <div class="card-header bg-white fw-semibold">Garantías registradas en el sistema</div>
    <div class="card-body p-0">
        <?php if (empty($recientes)): ?>
            <div class="p-4 text-center text-muted">Aún no hay garantías registradas.</div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-striped table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Folio Garantía</th>
                            <th>Ticket Venta</th>
                            <th>Producto</th>
                            <th class="text-center">Cant.</th>
                            <th>Vencimiento</th>
                            <th class="text-center">Estado</th>
                            <th>Resolución</th>
                            <th class="text-end">Reembolso</th>
                            <th>Atendió</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($recientes as $r): ?>
                            <?php
                            $bCls = $r['estado'] === 'Vigente'
                                ? 'bg-success'
                                : ($r['estado'] === 'Aplicada' ? 'bg-primary' : 'bg-danger');
                            ?>
                            <tr>
                                <td><code><?= e($r['folio_garantia']) ?></code></td>
                                <td>
                                    <a href="<?= e(url('garantias', ['folio' => $r['folio_venta']])) ?>">
                                        <code><?= e($r['folio_venta']) ?></code>
                                    </a>
                                </td>
                                <td class="fw-semibold"><?= e($r['nombre_producto']) ?></td>
                                <td class="text-center"><?= (int) $r['cantidad'] ?></td>
                                <td class="small"><?= e($r['fecha_vencimiento']) ?> (<?= (int) $r['duracion_dias'] ?>d)</td>
                                <td class="text-center">
                                    <span class="badge <?= $bCls ?>"><?= e($r['estado']) ?></span>
                                </td>
                                <td class="small">
                                    <?= e($r['resolucion'] ?? 'Pendiente de trámite') ?>
                                    <?php if (!empty($r['fecha_aplicacion'])): ?>
                                        <div class="text-muted">Aplicada: <?= e($r['fecha_aplicacion']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end fw-semibold">
                                    $<?= e(number_format((float) $r['importe_reembolsado'], 2)) ?>
                                </td>
                                <td class="small"><?= e($r['usuario_atendio_nombre'] ?? ($r['usuario_registro_nombre'] ?? '—')) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>
