<?php
$rolActual = $usuarioActual['rol'] ?? '';
$esCliente = $rolActual === Permisos::CLIENTE;
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <h1 class="h3 mb-1"><?= $esCliente ? 'Mis devoluciones' : 'Gestión de devoluciones' ?></h1>
        <p class="text-muted small mb-0">
            <?= $esCliente
                ? 'Inicia una solicitud de devolución sobre tus compras y consulta el avance y resolución de cada trámite.'
                : 'Inicia solicitudes de devolución por ticket, revisa garantías, cambia el estado del trámite y actualiza el inventario.' ?>
        </p>
    </div>
    <div class="d-flex gap-2">
        <a href="#seccionIniciarDevolucion"
           class="btn btn-primary fw-semibold"
           id="btnIrIniciarDevolucion"
           onclick="var inp = document.getElementById('inputFolioTicket'); if (inp) { inp.focus(); }">
            + Iniciar devolución
        </a>
        <a href="#historialDevoluciones" class="btn btn-outline-secondary">
            Ver listado de devoluciones
        </a>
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

<!-- Sección para iniciar una devolución buscando por folio o seleccionando del historial -->
<div class="card shadow-sm mb-4 border-primary" id="seccionIniciarDevolucion">
    <div class="card-header bg-primary text-white d-flex justify-content-between align-items-center">
        <span class="fw-semibold">Iniciar devolución &mdash; Paso 1: Seleccionar ticket o compra</span>
        <span class="badge bg-light text-primary"><?= e($rolActual) ?></span>
    </div>
    <div class="card-body">
        <div class="row g-3 align-items-end">
            <!-- Búsqueda por número o clave de ticket -->
            <div class="col-12 col-lg-6">
                <form method="GET" action="index.php" class="row g-2 align-items-end">
                    <input type="hidden" name="r" value="devoluciones">
                    <div class="col-12 col-sm-8">
                        <label for="inputFolioTicket" class="form-label small fw-semibold mb-1">
                            Buscar por número o clave de ticket
                        </label>
                        <input type="search"
                               id="inputFolioTicket"
                               name="folio"
                               value="<?= e($folioBusqueda ?? '') ?>"
                               maxlength="40"
                               class="form-control font-monospace"
                               placeholder="Ejemplo: VTA-20261125-000055"
                               required>
                    </div>
                    <div class="col-12 col-sm-4 d-flex gap-1">
                        <button type="submit" class="btn btn-primary flex-grow-1 fw-semibold">Buscar</button>
                        <?php if (($folioBusqueda ?? '') !== ''): ?>
                            <a href="<?= e(url('devoluciones')) ?>" class="btn btn-outline-secondary">Limpiar</a>
                        <?php endif; ?>
                    </div>
                </form>
            </div>

            <!-- Selección directa desde el historial accesible del usuario -->
            <div class="col-12 col-lg-6">
                <form method="GET" action="index.php" class="row g-2 align-items-end">
                    <input type="hidden" name="r" value="devoluciones">
                    <div class="col-12 col-sm-8">
                        <label for="selectHistorialOperacion" class="form-label small fw-semibold mb-1">
                            <?= $esCliente ? 'O selecciona una compra de tu historial' : 'O selecciona una venta disponible' ?>
                        </label>
                        <select id="selectHistorialOperacion" name="folio" class="form-select" required>
                            <option value="">-- Selecciona un ticket (<?= count($operacionesDisponibles ?? []) ?> disponibles) --</option>
                            <?php foreach (($operacionesDisponibles ?? []) as $opDisp): ?>
                                <option value="<?= e($opDisp['folio']) ?>" <?= ($folioBusqueda ?? '') === $opDisp['folio'] ? 'selected' : '' ?>>
                                    <?= e($opDisp['folio']) ?> &mdash; <?= e(substr((string) $opDisp['creado_en'], 0, 16)) ?>
                                    ($<?= e(number_format((float) $opDisp['total'], 2)) ?>)
                                    <?= !$esCliente && !empty($opDisp['cliente_nombre']) ? ' - ' . e($opDisp['cliente_nombre']) : '' ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-12 col-sm-4">
                        <button type="submit" class="btn btn-outline-primary w-100 fw-semibold">
                            Cargar ticket
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- Paso 2: Productos del ticket seleccionado y formulario para iniciar la devolución -->
<?php if (!empty($venta)): ?>
    <div class="card shadow-sm mb-4 border-success">
        <div class="card-header bg-white d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div>
                <span class="fw-bold">Paso 2: Elegir productos del ticket <code><?= e($venta['folio']) ?></code></span>
                <span class="text-muted small ms-2">Fecha de compra: <strong><?= e($venta['creado_en']) ?></strong></span>
            </div>
            <div>
                <span class="badge bg-<?= $venta['estado_pago'] === 'Pagado' ? 'success' : 'warning text-dark' ?>">
                    <?= e($venta['estado_pago']) ?> (<?= e($venta['metodo_pago']) ?>)
                </span>
                <span class="fw-bold ms-2">Total original: $<?= e(number_format((float) $venta['total'], 2)) ?></span>
            </div>
        </div>

        <div class="card-body">
            <div class="row g-2 small text-muted mb-3">
                <div class="col-12 col-md-6">
                    Cliente: <strong class="text-dark"><?= e($venta['cliente_nombre'] ?? 'Público general') ?></strong>
                </div>
                <div class="col-12 col-md-6">
                    Atendió: <strong class="text-dark"><?= e($venta['empleado_nombre'] ?? 'Compra en línea') ?></strong>
                </div>
            </div>

            <?php if ((int) $venta['total_disponible_devolver'] === 0): ?>
                <div class="alert alert-info mb-3" role="alert">
                    <strong>Sin unidades disponibles:</strong> Todos los productos de este ticket ya tienen una devolución activa o fueron reembolsados en su totalidad.
                </div>
            <?php endif; ?>

            <form method="POST" action="<?= e(url('devoluciones.guardar')) ?>" autocomplete="off">
                <?= campoCsrf() ?>
                <input type="hidden" name="operacion_id" value="<?= (int) $venta['id'] ?>">
                <input type="hidden" name="folio" value="<?= e($venta['folio']) ?>">

                <div class="table-responsive mb-3">
                    <table class="table table-bordered align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th style="width: 45px;" class="text-center">Elegir</th>
                                <th>Producto</th>
                                <th class="text-center">Cantidad comprada</th>
                                <th class="text-end">Precio pagado</th>
                                <th class="text-center">En trámite / devueltas</th>
                                <th class="text-center">Unidades disponibles</th>
                                <th style="width: 125px;" class="text-center">Cant. a devolver</th>
                                <?php if (!empty($puedeGestionar)): ?>
                                    <th style="width: 185px;">Condición física</th>
                                <?php endif; ?>
                                <th>Motivo de la devolución</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($venta['detalles'] as $det): ?>
                                <?php
                                $detId = (int) $det['id'];
                                $disp = (int) $det['disponible_devolver'];
                                $yaDev = (int) $det['cantidad_devuelta'] + (int) $det['cantidad_reembolsada_garantia'];
                                ?>
                                <tr class="<?= $disp === 0 ? 'table-light text-muted' : '' ?>">
                                    <td class="text-center">
                                        <?php if ($disp > 0): ?>
                                            <input type="checkbox"
                                                   class="form-check-input"
                                                   name="seleccionados[<?= $detId ?>]"
                                                   value="1"
                                                   checked>
                                        <?php else: ?>
                                            <span>&mdash;</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <div class="fw-semibold"><?= e($det['nombre_producto']) ?></div>
                                        <div class="small text-muted">
                                            <?php if (!empty($det['cod_barras'])): ?>
                                                <code><?= e($det['cod_barras']) ?></code> &mdash;
                                            <?php endif; ?>
                                            Garantía: <?= (int) ($det['garantia_dias'] ?? 30) ?> días
                                        </div>
                                    </td>
                                    <td class="text-center fw-semibold"><?= (int) $det['cantidad_comprada'] ?></td>
                                    <td class="text-end">$<?= e(number_format((float) $det['precio_unitario'], 2)) ?></td>
                                    <td class="text-center"><?= $yaDev ?></td>
                                    <td class="text-center">
                                        <?php if ($disp > 0): ?>
                                            <span class="badge bg-success"><?= $disp ?></span>
                                        <?php else: ?>
                                            <span class="badge bg-secondary">0</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($disp > 0): ?>
                                            <input type="number"
                                                   name="cantidades[<?= $detId ?>]"
                                                   value="1"
                                                   min="1"
                                                   max="<?= $disp ?>"
                                                   step="1"
                                                   class="form-control form-control-sm text-center">
                                        <?php else: ?>
                                            <span class="small d-block text-center">Sin disponibles</span>
                                        <?php endif; ?>
                                    </td>
                                    <?php if (!empty($puedeGestionar)): ?>
                                        <td>
                                            <?php if ($disp > 0): ?>
                                                <select name="apto_venta[<?= $detId ?>]" class="form-select form-select-sm">
                                                    <option value="1" selected>Apto (Reincorporar al completar)</option>
                                                    <option value="0">Dañado (No sumar stock)</option>
                                                </select>
                                            <?php else: ?>
                                                <span class="small">&mdash;</span>
                                            <?php endif; ?>
                                        </td>
                                    <?php endif; ?>
                                    <td>
                                        <?php if ($disp > 0): ?>
                                            <input type="text"
                                                   name="motivos[<?= $detId ?>]"
                                                   maxlength="200"
                                                   class="form-control form-control-sm"
                                                   placeholder="Motivo específico para este producto...">
                                        <?php else: ?>
                                            <span class="small">Ya devuelto o en solicitud activa</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <?php if ((int) $venta['total_disponible_devolver'] > 0): ?>
                    <div class="row g-2 align-items-end">
                        <div class="col-12 col-md-8">
                            <label for="inputMotivoGeneral" class="form-label small fw-semibold mb-1">
                                Motivo de la devolución <span class="text-danger">*</span>
                            </label>
                            <input type="text"
                                   id="inputMotivoGeneral"
                                   name="motivo_general"
                                   maxlength="200"
                                   class="form-control"
                                   placeholder="Describe el motivo de la solicitud (ej. Producto con defecto, empaque dañado, cambio...)">
                        </div>
                        <div class="col-12 col-md-4">
                            <button type="submit" class="btn btn-success w-100 fw-semibold" id="btnConfirmarInicioDevolucion">
                                Iniciar devolución (Guardar como Pendiente)
                            </button>
                        </div>
                    </div>
                <?php endif; ?>
            </form>
        </div>
    </div>
<?php endif; ?>

<!-- Listado de solicitudes de devolución con acceso a su detalle -->
<div class="card shadow-sm" id="historialDevoluciones">
    <div class="card-header bg-white d-flex justify-content-between align-items-center">
        <span class="fw-semibold">
            <?= $esCliente ? 'Mis solicitudes de devolución' : 'Listado de solicitudes de devolución' ?>
        </span>
        <span class="text-muted small"><?= count($recientes ?? []) ?> registro(s)</span>
    </div>
    <div class="card-body p-0">
        <?php if (empty($recientes)): ?>
            <div class="p-4 text-center text-muted">Aún no hay solicitudes de devolución registradas.</div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-striped table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Folio Devolución</th>
                            <th>Ticket Venta</th>
                            <th>Fecha Solicitud</th>
                            <th>Producto</th>
                            <th class="text-center">Cant.</th>
                            <th class="text-end">Importe</th>
                            <th class="text-center">Estado</th>
                            <th>Motivo / Garantía</th>
                            <th class="text-end">Detalle</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($recientes as $r): ?>
                            <?php
                            $est = (string) ($r['estado'] ?? 'Pendiente');
                            $badgeClass = match ($est) {
                                'Pendiente'   => 'bg-warning text-dark',
                                'En revisión' => 'bg-info text-dark',
                                'Aprobada'    => 'bg-primary',
                                'Completada'  => 'bg-success',
                                'Rechazada'   => 'bg-danger',
                                default       => 'bg-secondary',
                            };
                            ?>
                            <tr>
                                <td class="fw-semibold"><code><?= e($r['folio_devolucion']) ?></code></td>
                                <td><code><?= e($r['folio_venta']) ?></code></td>
                                <td class="small text-nowrap"><?= e($r['fecha']) ?></td>
                                <td class="fw-semibold"><?= e($r['nombre_producto']) ?></td>
                                <td class="text-center"><?= (int) $r['cantidad'] ?></td>
                                <td class="text-end fw-semibold">$<?= e(number_format((float) $r['importe_devuelto'], 2)) ?></td>
                                <td class="text-center">
                                    <span class="badge <?= $badgeClass ?>"><?= e($est) ?></span>
                                </td>
                                <td class="small">
                                    <div><?= e($r['motivo']) ?></div>
                                    <?php if (!empty($r['folio_garantia'])): ?>
                                        <div class="text-primary fw-semibold">
                                            Garantía <?= e($r['folio_garantia']) ?>: <?= e($r['garantia_resolucion'] ?? $r['garantia_estado']) ?>
                                        </div>
                                    <?php endif; ?>
                                    <?php if ($est === 'Rechazada' && !empty($r['motivo_rechazo'])): ?>
                                        <div class="text-danger">Motivo rechazo: <?= e($r['motivo_rechazo']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end text-nowrap">
                                    <a href="<?= e(url('devoluciones.ver', ['id' => (int) $r['id']])) ?>"
                                       class="btn btn-sm btn-outline-primary fw-semibold">
                                        <?= !empty($puedeGestionar) ? 'Abrir detalle / Gestionar' : 'Ver detalle' ?>
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>
