<?php
$esCliente = ($meta['rol'] ?? '') === Permisos::CLIENTE;
$seccionActual = $seccion ?? 'ventas';
$tipoActual = $periodo['tipo_periodo'] ?? 'mes';
$usaFiltroFecha = in_array($seccionActual, ['ventas', 'devoluciones', 'garantias'], true);

$paramsExport = [
    'seccion'      => $seccionActual,
    'tipo_periodo' => $tipoActual,
    'fecha'        => $periodo['fecha'] ?? '',
    'semana'       => $periodo['semana'] ?? '',
    'mes'          => $periodo['mes'] ?? '',
];
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-3">
    <div>
        <div class="text-uppercase text-muted small fw-semibold"><?= e($meta['nombre_tienda']) ?></div>
        <h1 class="h3 mb-1"><?= e($meta['titulo_reporte']) ?></h1>
        <p class="text-muted small mb-0">
            Usuario: <strong><?= e($meta['usuario_nombre']) ?></strong> (<code><?= e($meta['usuario_cuenta']) ?></code> &mdash; <?= e($meta['rol']) ?>)
            | Periodo: <strong><?= e($meta['periodo_etiqueta']) ?></strong>
        </p>
    </div>

    <div class="d-flex flex-wrap gap-2">
        <a href="<?= e(url('reportes.pdf', $paramsExport)) ?>"
           class="btn btn-danger fw-semibold"
           id="btnDescargarPdf">
            Descargar PDF
        </a>
        <a href="<?= e(url('reportes.excel', $paramsExport)) ?>"
           class="btn btn-success fw-semibold"
           id="btnDescargarExcel">
            Descargar Excel
        </a>
    </div>
</div>

<!-- Pestañas de reportes disponibles según permisos del rol -->
<ul class="nav nav-pills mb-3 gap-1">
    <?php foreach (($seccionesPermitidas ?? ['ventas' => 'Ventas']) as $claveSec => $etiquetaSec): ?>
        <li class="nav-item">
            <a class="nav-link<?= $seccionActual === $claveSec ? ' active fw-semibold' : ' bg-white border' ?>"
               href="<?= e(url('reportes', ['seccion' => $claveSec] + ($usaFiltroFecha ? ['tipo_periodo' => $tipoActual, 'fecha' => $periodo['fecha'], 'semana' => $periodo['semana'], 'mes' => $periodo['mes']] : []))) ?>">
                <?= e($etiquetaSec) ?>
            </a>
        </li>
    <?php endforeach; ?>
</ul>

<?php if ($usaFiltroFecha): ?>
    <!-- Formulario de filtro por Día, Semana (Lunes a Domingo) o Mes -->
    <div class="card shadow-sm mb-4">
        <div class="card-header bg-white fw-semibold">
            Filtrar por periodo <?= in_array($seccionActual, ['devoluciones', 'garantias'], true) ? '(por fecha de la venta original)' : '' ?>
        </div>
        <div class="card-body">
            <form method="GET" action="index.php" id="formFiltroReportes" class="row g-3 align-items-end">
                <input type="hidden" name="r" value="reportes">
                <input type="hidden" name="seccion" value="<?= e($seccionActual) ?>">

                <div class="col-12 col-md-4">
                    <label class="form-label fw-semibold d-block">Tipo de periodo</label>
                    <div class="btn-group w-100" role="group" aria-label="Tipo de periodo">
                        <input type="radio" class="btn-check" name="tipo_periodo" id="tipoDia" value="dia"
                               <?= $tipoActual === 'dia' ? 'checked' : '' ?>>
                        <label class="btn btn-outline-primary" for="tipoDia">Día</label>

                        <input type="radio" class="btn-check" name="tipo_periodo" id="tipoSemana" value="semana"
                               <?= $tipoActual === 'semana' ? 'checked' : '' ?>>
                        <label class="btn btn-outline-primary" for="tipoSemana">Semana (Lun-Dom)</label>

                        <input type="radio" class="btn-check" name="tipo_periodo" id="tipoMes" value="mes"
                               <?= $tipoActual === 'mes' ? 'checked' : '' ?>>
                        <label class="btn btn-outline-primary" for="tipoMes">Mes</label>
                    </div>
                </div>

                <div class="col-12 col-md-5">
                    <div id="grupoSelectorDia" class="<?= $tipoActual === 'dia' ? '' : 'd-none' ?>">
                        <label for="inputFechaDia" class="form-label fw-semibold">Selecciona el día</label>
                        <input type="date"
                               id="inputFechaDia"
                               name="fecha"
                               value="<?= e($periodo['fecha']) ?>"
                               class="form-control">
                    </div>

                    <div id="grupoSelectorSemana" class="<?= $tipoActual === 'semana' ? '' : 'd-none' ?>">
                        <label for="inputFechaSemana" class="form-label fw-semibold">Selecciona la semana (Lunes a Domingo)</label>
                        <input type="week"
                               id="inputFechaSemana"
                               name="semana"
                               value="<?= e($periodo['semana']) ?>"
                               class="form-control">
                    </div>

                    <div id="grupoSelectorMes" class="<?= $tipoActual === 'mes' ? '' : 'd-none' ?>">
                        <label for="inputFechaMes" class="form-label fw-semibold">Selecciona el mes</label>
                        <input type="month"
                               id="inputFechaMes"
                               name="mes"
                               value="<?= e($periodo['mes']) ?>"
                               class="form-control">
                    </div>
                </div>

                <div class="col-12 col-md-3 d-flex gap-2">
                    <button type="submit" class="btn btn-primary flex-grow-1 fw-semibold">Consultar</button>
                    <a href="<?= e(url('reportes', ['seccion' => $seccionActual])) ?>" class="btn btn-outline-secondary">Mes actual</a>
                </div>
            </form>
        </div>
    </div>
<?php endif; ?>

<!-- Tarjeta de resumen del periodo -->
<div class="row g-3 mb-4">
    <div class="col-12 col-md-4">
        <div class="card shadow-sm border-0 bg-white h-100">
            <div class="card-body">
                <div class="text-muted small">Periodo consultado</div>
                <div class="fw-semibold mt-1"><?= e($meta['periodo_etiqueta']) ?></div>
            </div>
        </div>
    </div>
    <div class="col-12 col-md-4">
        <div class="card shadow-sm border-0 bg-white h-100">
            <div class="card-body">
                <div class="text-muted small">Registros encontrados</div>
                <div class="h4 fw-bold mb-0 mt-1"><?= (int) $conteoOperaciones ?></div>
            </div>
        </div>
    </div>
    <div class="col-12 col-md-4">
        <div class="card shadow-sm border-primary bg-white h-100">
            <div class="card-body">
                <div class="text-muted small">
                    <?= $seccionActual === 'usuarios' ? 'Total usuarios' : ($seccionActual === 'productos' ? 'Valor de inventario activo' : ($seccionActual === 'ventas' ? 'Total ventas pagadas / confirmadas' : 'Total del periodo')) ?>
                </div>
                <div class="h4 fw-bold text-primary mb-0 mt-1">
                    <?php if ($seccionActual === 'usuarios'): ?>
                        <?= (int) $conteoOperaciones ?>
                    <?php else: ?>
                        $<?= e(number_format((float) $totalPeriodo, 2)) ?>
                    <?php endif; ?>
                </div>
                <?php if ($seccionActual === 'ventas'): ?>
                    <div class="text-muted small mt-1"><?= (int) ($conteoPagadas ?? $conteoOperaciones) ?> confirmada(s) de <?= (int) $conteoOperaciones ?></div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- Tabla de resultados según sección -->
<div class="card shadow-sm">
    <div class="card-header bg-white d-flex justify-content-between align-items-center">
        <span class="fw-semibold"><?= e($meta['titulo_reporte']) ?></span>
        <span class="text-muted small">Generado: <?= e($meta['fecha_generacion']) ?></span>
    </div>
    <div class="card-body p-0">
        <?php if ($seccionActual === 'ventas'): ?>
            <?php if (empty($operaciones)): ?>
                <div class="p-5 text-center text-muted fw-semibold">
                    No hay operaciones registradas en el periodo seleccionado
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Folio</th>
                                <th>Fecha y hora</th>
                                <th>Cliente / Atendió</th>
                                <th>Resumen de productos y trámites</th>
                                <th class="text-end">Total</th>
                                <th class="text-end">Detalle</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($operaciones as $op): ?>
                                <?php
                                $opId = (int) $op['id'];
                                $numProds = count($op['detalles'] ?? []);
                                $listaDevs = $op['devoluciones_lista'] ?? [];
                                $listaGars = $op['garantias_lista'] ?? [];
                                $estOpPago = (string) ($op['estado_pago'] ?? 'Pagado');
                                $esConfirmadaOp = in_array($estOpPago, ['Pagado', 'Confirmado'], true);
                                $badgeOpPago = match ($estOpPago) {
                                    'Pagado'            => ['bg-success', 'Pagado'],
                                    'Confirmado'        => ['bg-success', 'Confirmado'],
                                    'Pendiente'         => ['bg-warning text-dark', 'Pendiente en caja'],
                                    'Pendiente de pago' => ['bg-warning text-dark', 'Pendiente de pago'],
                                    'En revisión'       => ['bg-info text-dark', 'En revisión'],
                                    'Rechazado'         => ['bg-danger', 'Rechazado'],
                                    default             => ['bg-secondary', $estOpPago],
                                };
                                ?>
                                <!-- Fila principal por venta -->
                                <tr>
                                    <td class="fw-semibold">
                                        <code><?= e($op['folio']) ?></code>
                                        <div class="text-muted small">
                                            <?= e($op['metodo_pago']) ?>
                                            <?php if ($op['metodo_pago'] === 'Tarjeta' && !empty($op['tarjeta_banco'])): ?>
                                                (<?= e($op['tarjeta_banco']) ?>)
                                            <?php elseif ($op['metodo_pago'] === 'Transferencia bancaria' && !empty($op['referencia_numerica'])): ?>
                                                (Ref. <?= e($op['referencia_numerica']) ?>)
                                            <?php endif; ?>
                                        </div>
                                        <div class="mt-1">
                                            <span class="badge <?= $badgeOpPago[0] ?>"><?= e($badgeOpPago[1]) ?></span>
                                        </div>
                                    </td>
                                    <td class="small text-nowrap"><?= e($op['creado_en']) ?></td>
                                    <td>
                                        <div class="fw-semibold"><?= e($op['cliente_nombre'] ?? 'Público general') ?></div>
                                        <div class="text-muted small">Atendió: <?= e($op['empleado_nombre'] ?? 'Compra en línea') ?></div>
                                    </td>
                                    <td>
                                        <div class="d-flex flex-wrap gap-1 align-items-center">
                                            <span class="badge bg-secondary"><?= $numProds ?> producto(s)</span>
                                            <?php if (empty($listaDevs)): ?>
                                                <span class="badge bg-light text-secondary border">Sin devolución</span>
                                            <?php else: ?>
                                                <?php foreach ($listaDevs as $dvItem): ?>
                                                    <?php
                                                    $estDv = (string) ($dvItem['estado'] ?? 'Pendiente');
                                                    $clsDv = match ($estDv) {
                                                        'Pendiente'   => 'bg-warning text-dark',
                                                        'En revisión' => 'bg-info text-dark',
                                                        'Aprobada'    => 'bg-primary',
                                                        'Completada'  => 'bg-success',
                                                        'Rechazada'   => 'bg-danger',
                                                        default       => 'bg-secondary',
                                                    };
                                                    ?>
                                                    <a href="<?= e(url('devoluciones.ver', ['id' => (int) $dvItem['id']])) ?>"
                                                       class="badge <?= $clsDv ?> text-decoration-none">
                                                        <?= e($dvItem['folio_devolucion']) ?>: <?= e($estDv) ?>
                                                    </a>
                                                <?php endforeach; ?>
                                            <?php endif; ?>

                                            <?php if (empty($listaGars)): ?>
                                                <span class="badge bg-light text-secondary border">Sin garantía registrada</span>
                                            <?php else: ?>
                                                <?php foreach ($listaGars as $garItem): ?>
                                                    <?php
                                                    $estGr = (string) ($garItem['estado'] ?? 'Vigente');
                                                    $clsGr = $estGr === 'Vigente' ? 'bg-success' : ($estGr === 'Aplicada' ? 'bg-primary' : 'bg-danger');
                                                    ?>
                                                    <span class="badge <?= $clsGr ?>">
                                                        <?= e($garItem['folio_garantia']) ?>: <?= e($estGr) ?>
                                                    </span>
                                                <?php endforeach; ?>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                    <td class="text-end fw-bold text-nowrap">
                                        <span class="<?= $esConfirmadaOp ? '' : 'text-muted' ?>">$<?= e(number_format((float) $op['total'], 2)) ?></span>
                                        <?php if (!$esConfirmadaOp): ?>
                                            <div class="text-muted fw-normal" style="font-size: 0.72rem;">
                                                No sumado (sin confirmar)
                                            </div>
                                        <?php elseif ((float) ($op['recargo_importe'] ?? 0) > 0): ?>
                                            <div class="text-muted fw-normal" style="font-size: 0.75rem;">
                                                Inc. recargo $<?= e(number_format((float) $op['recargo_importe'], 2)) ?>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-end text-nowrap">
                                        <button type="button"
                                                class="btn btn-sm btn-outline-primary"
                                                onclick="var f = document.getElementById('detalleVenta_<?= $opId ?>'); if (f) { f.classList.toggle('d-none'); }">
                                            Ver detalle
                                        </button>
                                        <a href="<?= e(url('devoluciones', ['folio' => $op['folio']])) ?>"
                                           class="btn btn-sm btn-outline-secondary">
                                            Devolución
                                        </a>
                                    </td>
                                </tr>
                                <!-- Subfila con el detalle completo de productos, devoluciones y garantías de la venta -->
                                <tr id="detalleVenta_<?= $opId ?>" class="table-light">
                                    <td colspan="6" class="p-3">
                                        <div class="row g-3 small">
                                            <div class="col-12 col-lg-6">
                                                <div class="fw-bold text-dark mb-1">Productos de la operación <?= e($op['folio']) ?>:</div>
                                                <?php if (empty($op['detalles'])): ?>
                                                    <span class="text-muted">Sin detalle de productos</span>
                                                <?php else: ?>
                                                    <ul class="list-unstyled mb-0">
                                                        <?php foreach ($op['detalles'] as $det): ?>
                                                            <li class="mb-1">
                                                                <span class="fw-semibold"><?= e($det['nombre_producto']) ?></span>
                                                                &mdash;
                                                                <?= (int) $det['cantidad'] ?> &times; $<?= e(number_format((float) $det['precio_unitario'], 2)) ?>
                                                                = <strong>$<?= e(number_format((float) $det['subtotal'], 2)) ?></strong>
                                                            </li>
                                                        <?php endforeach; ?>
                                                    </ul>
                                                <?php endif; ?>
                                            </div>
                                            <div class="col-12 col-lg-3">
                                                <div class="fw-bold text-dark mb-1">Devoluciones vinculadas:</div>
                                                <?php if (empty($listaDevs)): ?>
                                                    <span class="text-muted">Sin devolución</span>
                                                <?php else: ?>
                                                    <?php foreach ($listaDevs as $dvItem): ?>
                                                        <div class="mb-1">
                                                            <a href="<?= e(url('devoluciones.ver', ['id' => (int) $dvItem['id']])) ?>" class="fw-semibold">
                                                                <code><?= e($dvItem['folio_devolucion']) ?></code>
                                                            </a>
                                                            (<strong><?= e($dvItem['estado']) ?></strong>):
                                                            <?= (int) $dvItem['cantidad'] ?>x <?= e($dvItem['nombre_producto']) ?>
                                                            ($<?= e(number_format((float) $dvItem['importe_devuelto'], 2)) ?>)
                                                            <div class="text-muted">Fecha trámite: <?= e($dvItem['fecha']) ?></div>
                                                        </div>
                                                    <?php endforeach; ?>
                                                <?php endif; ?>
                                            </div>
                                            <div class="col-12 col-lg-3">
                                                <div class="fw-bold text-dark mb-1">Garantías vinculadas:</div>
                                                <?php if (empty($listaGars)): ?>
                                                    <span class="text-muted">Sin garantía registrada</span>
                                                <?php else: ?>
                                                    <?php foreach ($listaGars as $garItem): ?>
                                                        <div class="mb-1">
                                                            <code><?= e($garItem['folio_garantia']) ?></code>
                                                            (<strong><?= e($garItem['estado']) ?></strong>):
                                                            <?= (int) $garItem['cantidad'] ?>x <?= e($garItem['nombre_producto']) ?>
                                                            <?php if (!empty($garItem['resolucion'])): ?>
                                                                &mdash; <?= e($garItem['resolucion']) ?>
                                                            <?php endif; ?>
                                                            <div class="text-muted">
                                                                Vence: <?= e($garItem['fecha_vencimiento']) ?> | Trámite: <?= e($garItem['fecha_aplicacion'] ?? $garItem['fecha_registro']) ?>
                                                            </div>
                                                        </div>
                                                    <?php endforeach; ?>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                        <tfoot>
                            <tr class="table-light">
                                <th colspan="4" class="text-end fs-5">Total de ventas pagadas / confirmadas (<?= (int) ($conteoPagadas ?? $conteoOperaciones) ?> de <?= (int) $conteoOperaciones ?> operaciones):</th>
                                <th class="text-end fs-5 text-primary">$<?= e(number_format((float) $totalPeriodo, 2)) ?></th>
                                <th></th>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            <?php endif; ?>

        <?php elseif ($seccionActual === 'devoluciones'): ?>
            <?php if (empty($registros)): ?>
                <div class="p-5 text-center text-muted fw-semibold">
                    No hay operaciones registradas en el periodo seleccionado
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-striped table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Folio Dev.</th>
                                <th>Ticket Venta</th>
                                <th>Fecha Venta Original</th>
                                <th>Fecha Trámite Dev.</th>
                                <th>Producto</th>
                                <th class="text-center">Cant.</th>
                                <th>Motivo</th>
                                <th>Stock</th>
                                <th class="text-end">Importe Devuelto</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($registros as $r): ?>
                                <tr>
                                    <td><code><?= e($r['folio_devolucion']) ?></code></td>
                                    <td><code><?= e($r['folio_venta']) ?></code></td>
                                    <td class="small"><?= e($r['fecha_venta']) ?></td>
                                    <td class="small fw-semibold"><?= e($r['fecha']) ?></td>
                                    <td class="fw-semibold"><?= e($r['nombre_producto']) ?></td>
                                    <td class="text-center"><?= (int) $r['cantidad'] ?></td>
                                    <td class="small"><?= e($r['motivo']) ?></td>
                                    <td>
                                        <span class="badge bg-<?= (int) $r['reincorporado_stock'] === 1 ? 'success' : 'secondary' ?>">
                                            <?= (int) $r['reincorporado_stock'] === 1 ? 'Reincorporado' : 'No apto' ?>
                                        </span>
                                    </td>
                                    <td class="text-end fw-bold text-danger">$<?= e(number_format((float) $r['importe_devuelto'], 2)) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                        <tfoot>
                            <tr class="table-light">
                                <th colspan="8" class="text-end fs-5">Total devuelto en el periodo:</th>
                                <th class="text-end fs-5 text-danger">$<?= e(number_format((float) $totalPeriodo, 2)) ?></th>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            <?php endif; ?>

        <?php elseif ($seccionActual === 'garantias'): ?>
            <?php if (empty($registros)): ?>
                <div class="p-5 text-center text-muted fw-semibold">
                    No hay operaciones registradas en el periodo seleccionado
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-striped table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Folio Garantía</th>
                                <th>Ticket Venta</th>
                                <th>Fecha Venta Original</th>
                                <th>Vencimiento</th>
                                <th>Fecha Trámite</th>
                                <th>Producto</th>
                                <th class="text-center">Estado</th>
                                <th>Resolución</th>
                                <th class="text-end">Reembolso</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($registros as $r): ?>
                                <?php
                                $bCls = $r['estado'] === 'Vigente'
                                    ? 'bg-success'
                                    : ($r['estado'] === 'Aplicada' ? 'bg-primary' : 'bg-danger');
                                ?>
                                <tr>
                                    <td><code><?= e($r['folio_garantia']) ?></code></td>
                                    <td><code><?= e($r['folio_venta']) ?></code></td>
                                    <td class="small"><?= e($r['fecha_venta']) ?></td>
                                    <td class="small"><?= e($r['fecha_vencimiento']) ?> (<?= (int) $r['duracion_dias'] ?>d)</td>
                                    <td class="small fw-semibold"><?= e($r['fecha_aplicacion'] ?? $r['fecha_registro']) ?></td>
                                    <td class="fw-semibold"><?= e($r['nombre_producto']) ?> (x<?= (int) $r['cantidad'] ?>)</td>
                                    <td class="text-center"><span class="badge <?= $bCls ?>"><?= e($r['estado']) ?></span></td>
                                    <td class="small"><?= e($r['resolucion'] ?? 'Pendiente') ?></td>
                                    <td class="text-end fw-bold">$<?= e(number_format((float) $r['importe_reembolsado'], 2)) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                        <tfoot>
                            <tr class="table-light">
                                <th colspan="8" class="text-end fs-5">Total reembolsado por garantías:</th>
                                <th class="text-end fs-5 text-primary">$<?= e(number_format((float) $totalPeriodo, 2)) ?></th>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            <?php endif; ?>

        <?php elseif ($seccionActual === 'productos'): ?>
            <div class="table-responsive">
                <table class="table table-striped table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Código</th>
                            <th>Producto</th>
                            <th class="text-center">Stock</th>
                            <th class="text-end">Costo compra</th>
                            <th class="text-end">Precio venta</th>
                            <th class="text-center">Garantía</th>
                            <th class="text-center">Vendidas</th>
                            <th class="text-center">Devueltas</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($registros as $r): ?>
                            <tr>
                                <td><code><?= e($r['cod_barras']) ?></code></td>
                                <td class="fw-semibold"><?= e($r['nombre']) ?></td>
                                <td class="text-center"><span class="badge bg-success"><?= (int) $r['cantidad'] ?></span></td>
                                <td class="text-end">$<?= e(number_format((float) $r['costo_compra'], 2)) ?></td>
                                <td class="text-end fw-semibold">$<?= e(number_format((float) $r['costo_venta'], 2)) ?></td>
                                <td class="text-center"><?= (int) ($r['garantia_dias'] ?? 30) ?> días</td>
                                <td class="text-center"><?= (int) ($r['unidades_vendidas'] ?? 0) ?></td>
                                <td class="text-center"><?= (int) ($r['unidades_devueltas'] ?? 0) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-striped table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Usuario</th>
                            <th>Nombre</th>
                            <th>Rol</th>
                            <th>Correo</th>
                            <th>Teléfono</th>
                            <th class="text-center">Operaciones</th>
                            <th class="text-center">Estado</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($registros as $r): ?>
                            <tr>
                                <td><code><?= e($r['usuario']) ?></code></td>
                                <td class="fw-semibold"><?= e($r['nombre']) ?></td>
                                <td><span class="badge bg-primary"><?= e($r['rol']) ?></span></td>
                                <td class="small"><?= e($r['correo']) ?></td>
                                <td class="small"><?= e($r['telefono'] ?? '—') ?></td>
                                <td class="text-center"><?= (int) ($r['total_operaciones'] ?? 0) ?></td>
                                <td class="text-center">
                                    <span class="badge bg-<?= (int) $r['activo'] === 1 ? 'success' : 'secondary' ?>">
                                        <?= (int) $r['activo'] === 1 ? 'Activo' : 'Inactivo' ?>
                                    </span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>

        <?php if (($totalPaginas ?? 1) > 1): ?>
            <div class="card-footer bg-white d-flex flex-wrap justify-content-between align-items-center gap-2">
                <span class="small text-muted">
                    Página <?= (int) $paginaActual ?> de <?= (int) $totalPaginas ?>
                    (la descarga de PDF y Excel incluye la totalidad de los <?= (int) $conteoOperaciones ?> registros)
                </span>
                <nav aria-label="Paginación de reportes">
                    <ul class="pagination pagination-sm mb-0">
                        <?php for ($p = 1; $p <= $totalPaginas; $p++): ?>
                            <li class="page-item<?= $p === $paginaActual ? ' active' : '' ?>">
                                <a class="page-link" href="<?= e(url('reportes', $paramsExport + ['p' => $p])) ?>"><?= $p ?></a>
                            </li>
                        <?php endfor; ?>
                    </ul>
                </nav>
            </div>
        <?php endif; ?>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    var radios = document.querySelectorAll('input[name="tipo_periodo"]');
    var gDia = document.getElementById('grupoSelectorDia');
    var gSem = document.getElementById('grupoSelectorSemana');
    var gMes = document.getElementById('grupoSelectorMes');

    function actualizarSelectorPeriodo() {
        var sel = document.querySelector('input[name="tipo_periodo"]:checked');
        var val = sel ? sel.value : 'mes';
        if (gDia) gDia.classList.toggle('d-none', val !== 'dia');
        if (gSem) gSem.classList.toggle('d-none', val !== 'semana');
        if (gMes) gMes.classList.toggle('d-none', val !== 'mes');
    }

    radios.forEach(function (r) {
        r.addEventListener('change', actualizarSelectorPeriodo);
    });
});
</script>
