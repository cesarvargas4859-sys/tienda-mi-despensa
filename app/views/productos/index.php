<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <h1 class="h3 mb-0">Productos</h1>
        <p class="text-muted small mb-0">
            <?= !empty($esPersonal) ? 'Inventario registrado en la tienda' : 'Productos disponibles en la tienda' ?>
        </p>
    </div>

    <?php if (!empty($puedeCrear)): ?>
        <a href="<?= e(url('productos.nuevo')) ?>" class="btn btn-primary">
            + Agregar producto
        </a>
    <?php endif; ?>
</div>

<div class="card shadow-sm mb-4">
    <div class="card-body">
        <form method="GET" action="index.php" class="row g-2 align-items-center">
            <input type="hidden" name="r" value="productos">
            <div class="col-12 col-sm-8 col-md-9">
                <label for="busquedaProductos" class="visually-hidden">Buscar producto</label>
                <input type="search"
                       id="busquedaProductos"
                       name="q"
                       value="<?= e($busqueda ?? '') ?>"
                       maxlength="100"
                       class="form-control"
                       placeholder="Buscar por código, nombre, proveedor o especificaciones...">
            </div>
            <div class="col-12 col-sm-4 col-md-3 d-flex gap-2">
                <button type="submit" class="btn btn-outline-primary flex-grow-1">Buscar</button>
                <?php if (($busqueda ?? '') !== ''): ?>
                    <a href="<?= e(url('productos')) ?>" class="btn btn-outline-secondary">Limpiar</a>
                <?php endif; ?>
            </div>
        </form>
    </div>
</div>

<div class="card shadow-sm">
    <div class="card-body p-0">
        <?php if (empty($productos)): ?>
            <div class="p-4 text-center text-muted">
                No se encontraron productos<?= ($busqueda ?? '') !== '' ? ' para la búsqueda indicada' : '' ?>.
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-striped table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <?php if (!empty($esPersonal)): ?>
                                <th>ID</th>
                            <?php endif; ?>
                            <th>Código</th>
                            <th>Nombre</th>
                            <th>Especificaciones</th>
                            <?php if (!empty($esPersonal)): ?>
                                <th>Proveedor</th>
                            <?php endif; ?>
                            <th>Caducidad</th>
                            <th class="text-end">Existencias</th>
                            <?php if (!empty($esPersonal)): ?>
                                <th class="text-end">Costo compra</th>
                            <?php endif; ?>
                            <th class="text-end">Precio venta</th>
                            <?php if (!empty($esPersonal)): ?>
                                <th>Estado</th>
                            <?php endif; ?>
                            <?php if (!empty($puedeEditar) || !empty($puedeEliminar)): ?>
                                <th class="text-end">Acciones</th>
                            <?php endif; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($productos as $p): ?>
                            <tr>
                                <?php if (!empty($esPersonal)): ?>
                                    <td><?= (int) $p['id'] ?></td>
                                <?php endif; ?>
                                <td><code><?= e($p['cod_barras']) ?></code></td>
                                <td class="fw-semibold"><?= e($p['nombre']) ?></td>
                                <td><?= e($p['especificaciones'] ?? '—') ?></td>
                                <?php if (!empty($esPersonal)): ?>
                                    <td><?= e($p['proveedores'] ?? '—') ?></td>
                                <?php endif; ?>
                                <td><?= e($p['fecha_caducidad'] ?? '—') ?></td>
                                <td class="text-end"><?= (int) $p['cantidad'] ?></td>
                                <?php if (!empty($esPersonal)): ?>
                                    <td class="text-end">$<?= e(number_format((float) $p['costo_compra'], 2)) ?></td>
                                <?php endif; ?>
                                <td class="text-end fw-semibold">$<?= e(number_format((float) $p['costo_venta'], 2)) ?></td>
                                <?php if (!empty($esPersonal)): ?>
                                    <td>
                                        <?php if ((int) $p['activo'] === 1): ?>
                                            <span class="badge bg-success">Activo</span>
                                        <?php else: ?>
                                            <span class="badge bg-danger">Inactivo</span>
                                        <?php endif; ?>
                                    </td>
                                <?php endif; ?>
                                <?php if (!empty($puedeEditar) || !empty($puedeEliminar)): ?>
                                    <td class="text-end text-nowrap">
                                        <?php if (!empty($puedeEditar)): ?>
                                            <a href="<?= e(url('productos.editar', ['id' => (int) $p['id']])) ?>"
                                               class="btn btn-sm btn-warning">
                                                Modificar
                                            </a>
                                        <?php endif; ?>

                                        <?php if (!empty($puedeEliminar)): ?>
                                            <form method="POST"
                                                  action="<?= e(url('productos.eliminar')) ?>"
                                                  class="d-inline form-confirmar-eliminar"
                                                  data-nombre="<?= e($p['nombre']) ?>"
                                                  data-tipo="el producto">
                                                <?= campoCsrf() ?>
                                                <input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
                                                <button type="submit" class="btn btn-sm btn-danger">
                                                    Eliminar
                                                </button>
                                            </form>
                                        <?php endif; ?>
                                    </td>
                                <?php endif; ?>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>
