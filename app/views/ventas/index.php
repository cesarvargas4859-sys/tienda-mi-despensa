<div class="row g-4">
    <!-- Columna izquierda: buscador y productos disponibles -->
    <div class="col-12 col-lg-7">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <div>
                <h1 class="h3 mb-0">Punto de venta</h1>
                <p class="text-muted small mb-0">Atiende: <strong><?= e($usuarioActual['nombre']) ?></strong> (<?= e($usuarioActual['rol']) ?>)</p>
            </div>
            <a href="#historialVentas" class="btn btn-outline-secondary btn-sm">Ver historial de operaciones</a>
        </div>

        <div class="card shadow-sm mb-3">
            <div class="card-body">
                <form method="GET" action="index.php" class="row g-2 align-items-center">
                    <input type="hidden" name="r" value="ventas">
                    <div class="col-12 col-sm-8">
                        <label for="busquedaVentaProd" class="visually-hidden">Buscar producto</label>
                        <input type="search"
                               id="busquedaVentaProd"
                               name="q"
                               value="<?= e($busqueda ?? '') ?>"
                               maxlength="100"
                               class="form-control"
                               placeholder="Buscar producto por código, nombre o proveedor...">
                    </div>
                    <div class="col-12 col-sm-4 d-flex gap-2">
                        <button type="submit" class="btn btn-outline-primary flex-grow-1">Buscar</button>
                        <?php if (($busqueda ?? '') !== ''): ?>
                            <a href="<?= e(url('ventas')) ?>" class="btn btn-outline-secondary">Limpiar</a>
                        <?php endif; ?>
                    </div>
                </form>
            </div>
        </div>

        <div class="card shadow-sm">
            <div class="card-header bg-white fw-semibold">Productos disponibles</div>
            <div class="card-body p-0">
                <?php if (empty($productos)): ?>
                    <div class="p-4 text-center text-muted">No se encontraron productos disponibles.</div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-striped table-hover align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>Código</th>
                                    <th>Producto</th>
                                    <th class="text-end">Precio</th>
                                    <th class="text-end">Stock</th>
                                    <th style="width: 170px;" class="text-end">Agregar</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($productos as $p): ?>
                                    <?php $stock = (int) $p['cantidad']; ?>
                                    <tr>
                                        <td><code><?= e($p['cod_barras']) ?></code></td>
                                        <td>
                                            <div class="fw-semibold"><?= e($p['nombre']) ?></div>
                                            <?php if (!empty($p['especificaciones'])): ?>
                                                <div class="text-muted small"><?= e($p['especificaciones']) ?></div>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-end fw-semibold">$<?= e(number_format((float) $p['costo_venta'], 2)) ?></td>
                                        <td class="text-end">
                                            <?php if ($stock > 0): ?>
                                                <span class="badge bg-success"><?= $stock ?></span>
                                            <?php else: ?>
                                                <span class="badge bg-secondary">Agotado</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-end">
                                            <?php if ($stock > 0): ?>
                                                <form method="POST" action="<?= e(url('ventas.agregar')) ?>" class="d-flex gap-1 justify-content-end">
                                                    <?= campoCsrf() ?>
                                                    <input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
                                                    <input type="number"
                                                           name="cantidad"
                                                           value="1"
                                                           min="1"
                                                           max="<?= $stock ?>"
                                                           step="1"
                                                           class="form-control form-control-sm text-center"
                                                           style="width: 68px;"
                                                           aria-label="Cantidad"
                                                           required>
                                                    <button type="submit" class="btn btn-sm btn-primary">+</button>
                                                </form>
                                            <?php else: ?>
                                                <span class="text-muted small">Sin existencias</span>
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
    </div>

    <!-- Columna derecha: lista de venta y formulario de cobro -->
    <div class="col-12 col-lg-5">
        <div class="card shadow-sm mb-3">
            <div class="card-header bg-white d-flex justify-content-between align-items-center">
                <span class="fw-semibold">Lista de venta actual</span>
                <?php if (!empty($carrito)): ?>
                    <form method="POST" action="<?= e(url('ventas.vaciar')) ?>" class="m-0">
                        <?= campoCsrf() ?>
                        <button type="submit" class="btn btn-sm btn-outline-danger">Vaciar lista</button>
                    </form>
                <?php endif; ?>
            </div>

            <div class="card-body">
                <?php if (!empty($avisosPrecio) || !empty($errores['cambio_precio'])): ?>
                    <div class="alert alert-warning" role="alert">
                        <strong>Actualización de precios detectada:</strong>
                        <?php foreach (array_merge($avisosPrecio ?? [], $errores['cambio_precio'] ?? []) as $aviso): ?>
                            <div><?= e($aviso) ?></div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <?php if (!empty($erroresStock) || !empty($errores['carrito']) || !empty($errores['general']) || !empty($errores['total'])): ?>
                    <div class="alert alert-danger" role="alert">
                        <?php foreach (array_merge($erroresStock ?? [], $errores['carrito'] ?? [], $errores['general'] ?? [], $errores['total'] ?? []) as $err): ?>
                            <div><?= e($err) ?></div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <?php if (empty($carrito)): ?>
                    <p class="text-muted text-center my-3">No hay productos en la lista de venta.</p>
                <?php else: ?>
                    <div class="table-responsive mb-3">
                        <table class="table table-sm align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>Producto</th>
                                    <th class="text-center" style="width: 115px;">Cant.</th>
                                    <th class="text-end">P. Unit.</th>
                                    <th class="text-end">Subtotal</th>
                                    <th></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($carrito as $item): ?>
                                    <tr>
                                        <td>
                                            <div class="fw-semibold small"><?= e($item['nombre']) ?></div>
                                            <div class="text-muted" style="font-size: 0.75rem;">Stock: <?= (int) $item['existencias'] ?></div>
                                        </td>
                                        <td>
                                            <form method="POST" action="<?= e(url('ventas.actualizar')) ?>" class="d-flex gap-1">
                                                <?= campoCsrf() ?>
                                                <input type="hidden" name="id" value="<?= (int) $item['producto_id'] ?>">
                                                <input type="number"
                                                       name="cantidad"
                                                       value="<?= (int) $item['cantidad'] ?>"
                                                       min="1"
                                                       max="<?= (int) $item['existencias'] ?>"
                                                       step="1"
                                                       class="form-control form-control-sm text-center"
                                                       aria-label="Cantidad">
                                                <button type="submit" class="btn btn-sm btn-outline-secondary" title="Actualizar">✓</button>
                                            </form>
                                        </td>
                                        <td class="text-end small">$<?= e($item['precio_unitario']) ?></td>
                                        <td class="text-end fw-semibold small">$<?= e($item['subtotal']) ?></td>
                                        <td class="text-end">
                                            <form method="POST" action="<?= e(url('ventas.quitar')) ?>" class="m-0">
                                                <?= campoCsrf() ?>
                                                <input type="hidden" name="id" value="<?= (int) $item['producto_id'] ?>">
                                                <button type="submit" class="btn btn-sm btn-outline-danger" title="Quitar">✕</button>
                                            </form>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                            <tfoot>
                                <tr class="table-light">
                                    <th colspan="3" class="text-end fs-5">Total a pagar:</th>
                                    <th colspan="2" class="text-end fs-5 text-primary">$<span id="totalOperacionTexto"><?= e($desglosePago['total_pagar'] ?? $total) ?></span></th>
                                </tr>
                            </tfoot>
                        </table>
                    </div>

                    <!-- Formulario de confirmación y cobro -->
                    <form method="POST"
                          action="<?= e(url('ventas.confirmar')) ?>"
                          id="formularioCobro"
                          data-total="<?= e($total) ?>"
                          data-modulo="venta"
                          autocomplete="off"
                          novalidate>
                        <?= campoCsrf() ?>
                        <input type="hidden" name="token_confirmacion" value="<?= e($tokenConfirmacion) ?>">
                        <input type="hidden" name="total_esperado" id="inputTotalEsperado" value="<?= e($desglosePago['total_pagar'] ?? $total) ?>">

                        <div class="mb-3">
                            <label for="cliente_id" class="form-label">Cliente asociado</label>
                            <?php $clienteSel = (string) ($valoresPago['cliente_id'] ?? ''); ?>
                            <select class="form-select<?= claseInvalida($errores, 'cliente_id') ?>" id="cliente_id" name="cliente_id">
                                <option value="">Público general (sin cuenta)</option>
                                <?php foreach ($clientes as $c): ?>
                                    <option value="<?= (int) $c['id'] ?>" <?= $clienteSel === (string) $c['id'] ? 'selected' : '' ?>>
                                        <?= e($c['nombre']) ?> (<?= e($c['usuario']) ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <?= mensajesError($errores, 'cliente_id') ?>
                        </div>

                        <?php $metodoActual = $valoresPago['metodo_pago'] ?? 'Efectivo'; ?>
                        <div class="mb-3">
                            <label class="form-label d-block">Método de pago <span class="text-danger">*</span></label>
                            <div class="btn-group w-100" role="group" aria-label="Método de pago">
                                <input type="radio" class="btn-check" name="metodo_pago" id="metodoEfectivo" value="Efectivo"
                                       <?= $metodoActual === 'Efectivo' ? 'checked' : '' ?>>
                                <label class="btn btn-outline-primary" for="metodoEfectivo">Efectivo</label>

                                <input type="radio" class="btn-check" name="metodo_pago" id="metodoTarjeta" value="Tarjeta"
                                       <?= $metodoActual === 'Tarjeta' ? 'checked' : '' ?>>
                                <label class="btn btn-outline-primary" for="metodoTarjeta">Tarjeta</label>
                            </div>
                            <?= mensajesError($errores, 'metodo_pago') ?>
                        </div>

                        <!-- Panel de pago en efectivo -->
                        <div id="seccionEfectivo" class="<?= $metodoActual === 'Efectivo' ? '' : 'd-none' ?> border rounded p-3 bg-light mb-3">
                            <div class="d-flex justify-content-between mb-2">
                                <span>Total a cobrar:</span>
                                <strong>$<?= e($total) ?></strong>
                            </div>
                            <div class="mb-2">
                                <label for="monto_recibido" class="form-label">Dinero recibido ($) <span class="text-danger">*</span></label>
                                <input type="number"
                                       step="0.01"
                                       min="0"
                                       class="form-control<?= claseInvalida($errores, 'monto_recibido') ?>"
                                       id="monto_recibido"
                                       name="monto_recibido"
                                       value="<?= e($valoresPago['monto_recibido'] ?? '') ?>"
                                       placeholder="Ejemplo: <?= e($total) ?>">
                                <?= mensajesError($errores, 'monto_recibido') ?>
                            </div>
                            <div id="estadoCambioEfectivo" class="small fw-semibold text-muted mt-2">
                                Ingresa el importe recibido para calcular el cambio.
                            </div>
                        </div>

                        <!-- Panel de pago con tarjeta -->
                        <?php
                        $bancoInicial = (string) ($desglosePago['banco'] ?? '');
                        $estadoPrefijo = (string) ($desglosePago['estado'] ?? 'incompleto');
                        $claseInsignia = $estadoPrefijo === 'reconocido'
                            ? 'bg-primary'
                            : ($estadoPrefijo === 'no_reconocido' ? 'bg-danger' : 'bg-secondary');
                        $textoInsignia = $bancoInicial !== '' ? $bancoInicial : 'Tarjeta';
                        ?>
                        <div id="seccionTarjeta" class="<?= $metodoActual === 'Tarjeta' ? '' : 'd-none' ?> tarjeta-pago-box border rounded-3 p-3 mb-3">
                            <div class="d-flex justify-content-between align-items-center mb-3 pb-2 border-bottom">
                                <span class="fw-semibold small text-uppercase text-secondary">Datos de la tarjeta</span>
                                <span id="insigniaMarcaTarjeta" class="badge <?= $claseInsignia ?>"><?= e($textoInsignia) ?></span>
                            </div>

                            <div class="mb-3">
                                <label for="numero_tarjeta" class="form-label small fw-semibold mb-1">Número de tarjeta (formato 0000-0000-0000-0000) <span class="text-danger">*</span></label>
                                <input type="text"
                                       inputmode="numeric"
                                       maxlength="19"
                                       class="form-control font-monospace formato-tarjeta-input<?= claseInvalida($errores, 'numero_tarjeta') ?>"
                                       id="numero_tarjeta"
                                       name="numero_tarjeta"
                                       value="<?= e($valoresPago['numero_tarjeta'] ?? '') ?>"
                                       autocomplete="off"
                                       placeholder="0000-0000-0000-0000">
                                <?= mensajesError($errores, 'numero_tarjeta') ?>
                                <div class="d-flex justify-content-between align-items-center small mt-1">
                                    <span class="text-muted">Banco o etiqueta:</span>
                                    <strong id="bancoTarjetaTexto" class="<?= $estadoPrefijo === 'no_reconocido' ? 'text-danger' : 'text-dark' ?>"><?= e($bancoInicial) ?></strong>
                                </div>
                            </div>

                            <div class="mb-3">
                                <label for="titular_tarjeta" class="form-label small fw-semibold mb-1">Nombre del titular</label>
                                <input type="text"
                                       maxlength="80"
                                       class="form-control text-uppercase<?= claseInvalida($errores, 'titular_tarjeta') ?>"
                                       id="titular_tarjeta"
                                       name="titular_tarjeta"
                                       placeholder="NOMBRE COMO APARECE EN LA TARJETA"
                                       value="<?= e($valoresPago['titular_tarjeta'] ?? '') ?>"
                                       autocomplete="off">
                                <?= mensajesError($errores, 'titular_tarjeta') ?>
                            </div>

                            <div class="row g-2">
                                <div class="col-6">
                                    <label for="vencimiento_tarjeta" class="form-label small fw-semibold mb-1">Fecha de vencimiento</label>
                                    <input type="text"
                                           inputmode="numeric"
                                           maxlength="5"
                                           placeholder="12/30"
                                           class="form-control font-monospace text-center<?= claseInvalida($errores, 'vencimiento_tarjeta') ?>"
                                           id="vencimiento_tarjeta"
                                           name="vencimiento_tarjeta"
                                           value="<?= e($valoresPago['vencimiento_tarjeta'] ?? '') ?>"
                                           autocomplete="off">
                                    <?= mensajesError($errores, 'vencimiento_tarjeta') ?>
                                </div>
                                <div class="col-6">
                                    <label for="cvv_tarjeta" class="form-label small fw-semibold mb-1">CVV</label>
                                    <input type="password"
                                           inputmode="numeric"
                                           maxlength="4"
                                           placeholder="123"
                                           class="form-control font-monospace text-center<?= claseInvalida($errores, 'cvv_tarjeta') ?>"
                                           id="cvv_tarjeta"
                                           name="cvv_tarjeta"
                                           autocomplete="off">
                                    <?= mensajesError($errores, 'cvv_tarjeta') ?>
                                </div>
                            </div>

                            <!-- Desglose de importes y recargo antes de confirmar -->
                            <div class="small mt-3 pt-2 border-top">
                                <div class="d-flex justify-content-between mb-1">
                                    <span class="text-muted">Importe de los productos:</span>
                                    <strong>$<span id="importeProductosTexto"><?= e($total) ?></span></strong>
                                </div>
                                <div class="d-flex justify-content-between mb-1">
                                    <span class="text-muted">Porcentaje de recargo:</span>
                                    <strong id="porcentajeRecargoTexto"><?= e($desglosePago['porcentaje_recargo'] ?? '0.00') ?> %</strong>
                                </div>
                                <div class="d-flex justify-content-between mb-1">
                                    <span class="text-muted">Importe del recargo:</span>
                                    <strong>$<span id="importeRecargoTexto"><?= e($desglosePago['importe_recargo'] ?? '0.00') ?></span></strong>
                                </div>
                                <div class="d-flex justify-content-between align-items-center pt-1 border-top">
                                    <span class="fw-semibold text-dark">Total a pagar:</span>
                                    <strong class="text-primary fs-6">$<span id="totalConRecargoTexto"><?= e($desglosePago['total_pagar'] ?? $total) ?></span></strong>
                                </div>
                            </div>
                        </div>

                        <button type="submit" class="btn btn-success w-100 fw-semibold" id="botonConfirmarOperacion">
                            Confirmar y registrar venta ($<?= e($desglosePago['total_pagar'] ?? $total) ?>)
                        </button>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- Historial de operaciones / cobros presenciales pendientes -->
<div class="card shadow-sm mt-4" id="historialVentas">
    <div class="card-header bg-white d-flex flex-wrap justify-content-between align-items-center gap-2">
        <div>
            <h2 class="h5 mb-0">
                <?= !empty($verTodas) ? 'Todas las operaciones registradas' : 'Mis ventas y cobros presenciales pendientes' ?>
            </h2>
        </div>
        <form method="GET" action="index.php" class="d-flex gap-2">
            <input type="hidden" name="r" value="ventas">
            <input type="search"
                   name="q_hist"
                   value="<?= e($busquedaHist ?? '') ?>"
                   class="form-control form-control-sm"
                   placeholder="Buscar folio o cliente...">
            <button type="submit" class="btn btn-sm btn-outline-primary">Filtrar</button>
            <?php if (($busquedaHist ?? '') !== ''): ?>
                <a href="<?= e(url('ventas')) ?>" class="btn btn-sm btn-outline-secondary">Limpiar</a>
            <?php endif; ?>
        </form>
    </div>
    <div class="card-body p-0">
        <?php if (empty($operaciones)): ?>
            <div class="p-4 text-center text-muted">Aún no hay operaciones registradas.</div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-striped table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Folio</th>
                            <th>Tipo</th>
                            <th>Fecha</th>
                            <th>Cliente</th>
                            <th>Atendió</th>
                            <th>Método</th>
                            <th>Estado</th>
                            <th class="text-end">Total</th>
                            <th class="text-end">Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($operaciones as $op): ?>
                            <tr>
                                <td class="fw-semibold"><code><?= e($op['folio']) ?></code></td>
                                <td><?= e($op['tipo']) ?></td>
                                <td class="small"><?= e($op['creado_en']) ?></td>
                                <td><?= e($op['cliente_nombre'] ?? 'Público general') ?></td>
                                <td><?= e($op['empleado_nombre'] ?? '—') ?></td>
                                <td>
                                    <?= e($op['metodo_pago']) ?>
                                    <?php if ($op['metodo_pago'] === 'Tarjeta' && !empty($op['tarjeta_marca'])): ?>
                                        <span class="text-muted small">(<?= e($op['tarjeta_marca']) ?> ****<?= e($op['tarjeta_ultimos4']) ?>)</span>
                                    <?php elseif ($op['metodo_pago'] === 'Transferencia bancaria' && !empty($op['referencia_numerica'])): ?>
                                        <div class="text-muted small">Ref.: <code><?= e($op['referencia_numerica']) ?></code></div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php
                                    $estV = (string) $op['estado_pago'];
                                    $badgeV = match ($estV) {
                                        'Pagado'            => ['bg-success', 'Pagado'],
                                        'Confirmado'        => ['bg-success', 'Confirmado'],
                                        'Pendiente'         => ['bg-warning text-dark', 'Pendiente en caja'],
                                        'Pendiente de pago' => ['bg-warning text-dark', 'Pendiente de pago'],
                                        'En revisión'       => ['bg-info text-dark', 'En revisión'],
                                        'Rechazado'         => ['bg-danger', 'Rechazado'],
                                        default             => ['bg-secondary', $estV],
                                    };
                                    ?>
                                    <span class="badge <?= $badgeV[0] ?>"><?= e($badgeV[1]) ?></span>
                                </td>
                                <td class="text-end fw-semibold">$<?= e(number_format((float) $op['total'], 2)) ?></td>
                                <td class="text-end text-nowrap">
                                    <?php if ($op['metodo_pago'] === 'Transferencia bancaria' && $estV === 'En revisión'): ?>
                                        <a href="<?= e(url('transferencias', ['estado' => 'En revisión'])) ?>"
                                           class="btn btn-sm btn-info text-dark fw-semibold">
                                            Revisar pago
                                        </a>
                                    <?php endif; ?>
                                    <a href="<?= e(url('ventas.ver', ['id' => (int) $op['id']])) ?>"
                                       class="btn btn-sm btn-outline-primary">
                                        <?= $estV === 'Pendiente' ? 'Cobrar / Ver' : 'Ver resumen' ?>
                                    </a>
                                    <a href="<?= e(url('tickets.descargar', ['id' => (int) $op['id'], 'dl' => 1])) ?>"
                                       class="btn btn-sm btn-outline-dark">
                                        Ticket PDF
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
