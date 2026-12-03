<div class="row g-4">
    <!-- Columna izquierda: catálogo de productos disponibles -->
    <div class="col-12 col-lg-7">
        <div class="d-flex justify-content-between align-items-center mb-3">
            <div>
                <h1 class="h3 mb-0">Comprar productos</h1>
                <p class="text-muted small mb-0">Agrega productos disponibles a tu carrito personal</p>
            </div>
            <a href="#misCompras" class="btn btn-outline-secondary btn-sm">Mis compras anteriores</a>
        </div>

        <div class="card shadow-sm mb-3">
            <div class="card-body">
                <form method="GET" action="index.php" class="row g-2 align-items-center">
                    <input type="hidden" name="r" value="compras">
                    <div class="col-12 col-sm-8">
                        <label for="busquedaCompraProd" class="visually-hidden">Buscar producto</label>
                        <input type="search"
                               id="busquedaCompraProd"
                               name="q"
                               value="<?= e($busqueda ?? '') ?>"
                               maxlength="100"
                               class="form-control"
                               placeholder="Buscar producto por código, nombre o especificaciones...">
                    </div>
                    <div class="col-12 col-sm-4 d-flex gap-2">
                        <button type="submit" class="btn btn-outline-primary flex-grow-1">Buscar</button>
                        <?php if (($busqueda ?? '') !== ''): ?>
                            <a href="<?= e(url('compras')) ?>" class="btn btn-outline-secondary">Limpiar</a>
                        <?php endif; ?>
                    </div>
                </form>
            </div>
        </div>

        <div class="card shadow-sm">
            <div class="card-header bg-white fw-semibold">Catálogo disponible</div>
            <div class="card-body p-0">
                <?php if (empty($productos)): ?>
                    <div class="p-4 text-center text-muted">No se encontraron productos disponibles.</div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-striped table-hover align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>Producto</th>
                                    <th>Caducidad</th>
                                    <th class="text-end">Precio</th>
                                    <th class="text-end">Disponibles</th>
                                    <th style="width: 175px;" class="text-end">Agregar al carrito</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($productos as $p): ?>
                                    <?php $stock = (int) $p['cantidad']; ?>
                                    <tr>
                                        <td>
                                            <div class="fw-semibold"><?= e($p['nombre']) ?></div>
                                            <div class="text-muted small">
                                                <code><?= e($p['cod_barras']) ?></code>
                                                <?php if (!empty($p['especificaciones'])): ?>
                                                    &mdash; <?= e($p['especificaciones']) ?>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                        <td class="small"><?= e($p['fecha_caducidad'] ?? '—') ?></td>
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
                                                <form method="POST" action="<?= e(url('compras.agregar')) ?>" class="d-flex gap-1 justify-content-end">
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
                                                    <button type="submit" class="btn btn-sm btn-primary">+ Carrito</button>
                                                </form>
                                            <?php else: ?>
                                                <span class="text-muted small">No disponible</span>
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

    <!-- Columna derecha: carrito del cliente y confirmación -->
    <div class="col-12 col-lg-5">
        <div class="card shadow-sm mb-3">
            <div class="card-header bg-white d-flex justify-content-between align-items-center">
                <span class="fw-semibold">Mi carrito de compras</span>
                <?php if (!empty($carrito)): ?>
                    <form method="POST" action="<?= e(url('compras.vaciar')) ?>" class="m-0">
                        <?= campoCsrf() ?>
                        <button type="submit" class="btn btn-sm btn-outline-danger">Vaciar carrito</button>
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
                    <p class="text-muted text-center my-3">Tu carrito está vacío.</p>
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
                                            <div class="text-muted" style="font-size: 0.75rem;">Disponibles: <?= (int) $item['existencias'] ?></div>
                                        </td>
                                        <td>
                                            <form method="POST" action="<?= e(url('compras.actualizar')) ?>" class="d-flex gap-1">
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
                                            <form method="POST" action="<?= e(url('compras.quitar')) ?>" class="m-0">
                                                <?= campoCsrf() ?>
                                                <input type="hidden" name="id" value="<?= (int) $item['producto_id'] ?>">
                                                <button type="submit" class="btn btn-sm btn-outline-danger" title="Eliminar">✕</button>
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

                    <form method="POST"
                          action="<?= e(url('compras.confirmar')) ?>"
                          id="formularioCobro"
                          data-total="<?= e($total) ?>"
                          data-modulo="compra"
                          autocomplete="off"
                          novalidate>
                        <?= campoCsrf() ?>
                        <input type="hidden" name="token_confirmacion" value="<?= e($tokenConfirmacion) ?>">
                        <input type="hidden" name="total_esperado" id="inputTotalEsperado" value="<?= e($desglosePago['total_pagar'] ?? $total) ?>">

                        <?php $metodoActual = $valoresPago['metodo_pago'] ?? 'Tarjeta'; ?>
                        <div class="mb-3">
                            <label class="form-label d-block">Método de pago <span class="text-danger">*</span></label>
                            <div class="btn-group w-100" role="group" aria-label="Método de pago">
                                <input type="radio" class="btn-check" name="metodo_pago" id="metodoTarjeta" value="Tarjeta"
                                       <?= $metodoActual === 'Tarjeta' ? 'checked' : '' ?>>
                                <label class="btn btn-outline-primary btn-sm py-2" for="metodoTarjeta">Tarjeta</label>

                                <input type="radio" class="btn-check" name="metodo_pago" id="metodoEfectivo" value="Efectivo"
                                       <?= $metodoActual === 'Efectivo' ? 'checked' : '' ?>>
                                <label class="btn btn-outline-primary btn-sm py-2" for="metodoEfectivo">Efectivo en caja</label>

                                <input type="radio" class="btn-check" name="metodo_pago" id="metodoTransferencia" value="Transferencia bancaria"
                                       <?= $metodoActual === 'Transferencia bancaria' ? 'checked' : '' ?>>
                                <label class="btn btn-outline-primary btn-sm py-2" for="metodoTransferencia">Transferencia bancaria</label>
                            </div>
                            <?= mensajesError($errores, 'metodo_pago') ?>
                        </div>

                        <!-- Pago con tarjeta -->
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

                        <!-- Pago presencial en efectivo -->
                        <div id="seccionEfectivo" class="<?= $metodoActual === 'Efectivo' ? '' : 'd-none' ?> border rounded p-3 bg-light mb-3">
                            <div class="alert alert-warning py-2 px-3 small mb-0">
                                <strong>Cobro presencial en caja:</strong> tu pedido se registrará por <strong>$<?= e($total) ?></strong> (recargo $0.00) con estado <strong>Pendiente</strong> y se apartarán tus productos hasta que un empleado confirme tu pago en efectivo en el mostrador.
                            </div>
                        </div>

                        <!-- Pago por transferencia bancaria (datos de cuenta destino) -->
                        <?php $ctaTransf = $cuentaTransferencia ?? TransferenciaModel::obtenerConfigCuenta(); ?>
                        <div id="seccionTransferencia" class="<?= $metodoActual === 'Transferencia bancaria' ? '' : 'd-none' ?> border rounded-3 p-3 bg-light mb-3">
                            <div class="d-flex justify-content-between align-items-center mb-2 pb-2 border-bottom">
                                <span class="fw-semibold small text-uppercase text-secondary">Datos para transferencia bancaria</span>
                                <span class="badge bg-info text-dark"><?= e($ctaTransf['etiqueta']) ?></span>
                            </div>

                            <dl class="row small mb-2">
                                <dt class="col-5 text-muted">Beneficiario:</dt>
                                <dd class="col-7 fw-semibold mb-1"><?= e($ctaTransf['beneficiario']) ?></dd>

                                <dt class="col-5 text-muted">Banco receptor:</dt>
                                <dd class="col-7 mb-1"><?= e($ctaTransf['banco_receptor']) ?></dd>

                                <dt class="col-5 text-muted">CLABE (18 dígitos):</dt>
                                <dd class="col-7 mb-1 d-flex align-items-center gap-1 flex-wrap">
                                    <code class="fw-bold text-dark"><?= e($ctaTransf['clabe']) ?></code>
                                    <button type="button"
                                            class="btn btn-outline-secondary btn-sm py-0 px-2 btn-copiar-dato"
                                            data-copiar="<?= e($ctaTransf['clabe']) ?>">
                                        Copiar
                                    </button>
                                </dd>

                                <dt class="col-5 text-muted">Monto:</dt>
                                <dd class="col-7 fw-bold text-primary mb-1">$<?= e($total) ?></dd>

                                <dt class="col-5 text-muted">Concepto:</dt>
                                <dd class="col-7 text-muted mb-1">Se generará con el folio al confirmar</dd>

                                <dt class="col-5 text-muted">Referencia numérica:</dt>
                                <dd class="col-7 text-muted mb-0">Se asignará (7 dígitos) al confirmar</dd>
                            </dl>

                            <div class="alert alert-info py-2 px-3 small mb-0">
                                Tu compra se guardará con estado <strong>Pendiente de pago</strong>. Al confirmar verás tu concepto y referencia numérica con botones para copiar y el formulario para subir tu comprobante.
                            </div>
                        </div>

                        <button type="submit" class="btn btn-success w-100 fw-semibold" id="botonConfirmarOperacion">
                            Confirmar compra ($<?= e($desglosePago['total_pagar'] ?? $total) ?>)
                        </button>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- Historial de compras del cliente -->
<div class="card shadow-sm mt-4" id="misCompras">
    <div class="card-header bg-white d-flex flex-wrap justify-content-between align-items-center gap-2">
        <h2 class="h5 mb-0">Mis compras anteriores</h2>
        <form method="GET" action="index.php" class="d-flex gap-2">
            <input type="hidden" name="r" value="compras">
            <input type="search"
                   name="q_hist"
                   value="<?= e($busquedaHist ?? '') ?>"
                   class="form-control form-control-sm"
                   placeholder="Buscar por folio...">
            <button type="submit" class="btn btn-sm btn-outline-primary">Filtrar</button>
            <?php if (($busquedaHist ?? '') !== ''): ?>
                <a href="<?= e(url('compras')) ?>" class="btn btn-sm btn-outline-secondary">Limpiar</a>
            <?php endif; ?>
        </form>
    </div>
    <div class="card-body p-0">
        <?php if (empty($compras)): ?>
            <div class="p-4 text-center text-muted">Aún no has realizado compras con esta cuenta.</div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-striped table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Folio</th>
                            <th>Fecha</th>
                            <th>Método de pago</th>
                            <th>Estado del pago</th>
                            <th class="text-end">Total</th>
                            <th class="text-end">Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($compras as $c): ?>
                            <tr>
                                <td class="fw-semibold"><code><?= e($c['folio']) ?></code></td>
                                <td class="small"><?= e($c['creado_en']) ?></td>
                                <td>
                                    <?= e($c['metodo_pago']) ?>
                                    <?php if ($c['metodo_pago'] === 'Tarjeta' && !empty($c['tarjeta_marca'])): ?>
                                        <span class="text-muted small">(<?= e($c['tarjeta_marca']) ?> ****<?= e($c['tarjeta_ultimos4']) ?>)</span>
                                    <?php elseif ($c['metodo_pago'] === 'Transferencia bancaria' && !empty($c['referencia_numerica'])): ?>
                                        <div class="text-muted small">Ref. num.: <code><?= e($c['referencia_numerica']) ?></code></div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php
                                    $estPago = (string) $c['estado_pago'];
                                    $badgePago = match ($estPago) {
                                        'Pagado'            => ['bg-success', 'Pagado'],
                                        'Confirmado'        => ['bg-success', 'Confirmado'],
                                        'Pendiente'         => ['bg-warning text-dark', 'Pendiente de pago en caja'],
                                        'Pendiente de pago' => ['bg-warning text-dark', 'Pendiente de pago'],
                                        'En revisión'       => ['bg-info text-dark', 'En revisión'],
                                        'Rechazado'         => ['bg-danger', 'Rechazado'],
                                        default             => ['bg-secondary', $estPago],
                                    };
                                    ?>
                                    <span class="badge <?= $badgePago[0] ?>"><?= e($badgePago[1]) ?></span>
                                    <?php if ($estPago === 'Rechazado' && !empty($c['motivo_rechazo'])): ?>
                                        <div class="text-danger small mt-1"><?= e($c['motivo_rechazo']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end fw-semibold">$<?= e(number_format((float) $c['total'], 2)) ?></td>
                                <td class="text-end text-nowrap">
                                    <?php if ($c['metodo_pago'] === 'Transferencia bancaria' && in_array($estPago, ['Pendiente de pago', 'Rechazado'], true)): ?>
                                        <a href="<?= e(url('compras.ver', ['id' => (int) $c['id']])) ?>#panelRegistroTransferencia"
                                           class="btn btn-sm btn-primary fw-semibold">
                                            <?= $estPago === 'Rechazado' ? 'Corregir transferencia' : 'Registrar transferencia' ?>
                                        </a>
                                    <?php else: ?>
                                        <a href="<?= e(url('compras.ver', ['id' => (int) $c['id']])) ?>"
                                           class="btn btn-sm btn-outline-primary">
                                            Ver resumen
                                        </a>
                                    <?php endif; ?>
                                    <a href="<?= e(url('tickets.descargar', ['id' => (int) $c['id'], 'dl' => 1])) ?>"
                                       class="btn btn-sm btn-outline-dark">
                                        Descargar ticket PDF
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
