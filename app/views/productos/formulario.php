<?php
$esEdicion = ($modo ?? 'crear') === 'editar';
$accionUrl = $esEdicion ? url('productos.actualizar') : url('productos.guardar');
?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <h1 class="h3 mb-0">
        <?= $esEdicion ? 'Modificar producto' : 'Agregar producto' ?>
    </h1>
    <a href="<?= e(url('productos')) ?>" class="btn btn-outline-secondary">Volver al listado</a>
</div>

<?php if (!empty($errores['general'])): ?>
    <div class="alert alert-danger" role="alert">
        <?php foreach ($errores['general'] as $err): ?>
            <div><?= e($err) ?></div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<div class="card shadow-sm">
    <div class="card-body p-4">
        <form method="POST" action="<?= e($accionUrl) ?>" id="formularioProducto" autocomplete="off" novalidate>
            <?= campoCsrf() ?>
            <?php if ($esEdicion): ?>
                <input type="hidden" name="id" value="<?= (int) ($valores['id'] ?? 0) ?>">
            <?php endif; ?>

            <div class="row g-3">
                <div class="col-md-4">
                    <label for="cod_barras" class="form-label">Código de barras <span class="text-danger">*</span></label>
                    <input type="text"
                           class="form-control<?= claseInvalida($errores, 'cod_barras') ?>"
                           id="cod_barras"
                           name="cod_barras"
                           value="<?= e($valores['cod_barras'] ?? '') ?>"
                           maxlength="50"
                           required>
                    <div class="form-text">Único. Letras, números y guiones.</div>
                    <?= mensajesError($errores, 'cod_barras') ?>
                </div>

                <div class="col-md-8">
                    <label for="nombre" class="form-label">Nombre del producto <span class="text-danger">*</span></label>
                    <input type="text"
                           class="form-control<?= claseInvalida($errores, 'nombre') ?>"
                           id="nombre"
                           name="nombre"
                           value="<?= e($valores['nombre'] ?? '') ?>"
                           maxlength="150"
                           required>
                    <?= mensajesError($errores, 'nombre') ?>
                </div>

                <div class="col-md-4">
                    <label for="cantidad" class="form-label">Existencias <span class="text-danger">*</span></label>
                    <input type="number"
                           class="form-control<?= claseInvalida($errores, 'cantidad') ?>"
                           id="cantidad"
                           name="cantidad"
                           value="<?= e($valores['cantidad'] ?? '') ?>"
                           min="0"
                           step="1"
                           required>
                    <?= mensajesError($errores, 'cantidad') ?>
                </div>

                <div class="col-md-4">
                    <label for="costo_compra" class="form-label">Costo de compra ($) <span class="text-danger">*</span></label>
                    <input type="number"
                           class="form-control<?= claseInvalida($errores, 'costo_compra') ?>"
                           id="costo_compra"
                           name="costo_compra"
                           value="<?= e($valores['costo_compra'] ?? '') ?>"
                           min="0"
                           step="0.01"
                           required>
                    <?= mensajesError($errores, 'costo_compra') ?>
                </div>

                <div class="col-md-4">
                    <label for="costo_venta" class="form-label">Precio de venta ($) <span class="text-danger">*</span></label>
                    <input type="number"
                           class="form-control<?= claseInvalida($errores, 'costo_venta') ?>"
                           id="costo_venta"
                           name="costo_venta"
                           value="<?= e($valores['costo_venta'] ?? '') ?>"
                           min="0"
                           step="0.01"
                           required>
                    <?= mensajesError($errores, 'costo_venta') ?>
                </div>

                <div class="col-md-6">
                    <label for="proveedores" class="form-label">Proveedor</label>
                    <input type="text"
                           class="form-control<?= claseInvalida($errores, 'proveedores') ?>"
                           id="proveedores"
                           name="proveedores"
                           value="<?= e($valores['proveedores'] ?? '') ?>"
                           maxlength="150">
                    <?= mensajesError($errores, 'proveedores') ?>
                </div>

                <div class="col-md-6">
                    <label for="fecha_caducidad" class="form-label">Fecha de caducidad</label>
                    <input type="date"
                           class="form-control<?= claseInvalida($errores, 'fecha_caducidad') ?>"
                           id="fecha_caducidad"
                           name="fecha_caducidad"
                           value="<?= e($valores['fecha_caducidad'] ?? '') ?>">
                    <?= mensajesError($errores, 'fecha_caducidad') ?>
                </div>

                <div class="col-12">
                    <label for="especificaciones" class="form-label">Especificaciones</label>
                    <textarea class="form-control<?= claseInvalida($errores, 'especificaciones') ?>"
                              id="especificaciones"
                              name="especificaciones"
                              rows="3"
                              maxlength="1000"><?= e($valores['especificaciones'] ?? '') ?></textarea>
                    <?= mensajesError($errores, 'especificaciones') ?>
                </div>

                <?php if ($esEdicion): ?>
                    <div class="col-md-4">
                        <label for="activo" class="form-label">Estado del producto</label>
                        <?php $activoActual = (int) ($valores['activo'] ?? 1); ?>
                        <select class="form-select" id="activo" name="activo">
                            <option value="1" <?= $activoActual === 1 ? 'selected' : '' ?>>Activo (disponible)</option>
                            <option value="0" <?= $activoActual === 0 ? 'selected' : '' ?>>Inactivo (oculto al cliente)</option>
                        </select>
                    </div>
                <?php endif; ?>

                <div class="col-12 d-flex gap-2 pt-2">
                    <button type="submit" class="btn btn-primary">
                        <?= $esEdicion ? 'Guardar cambios' : 'Guardar producto' ?>
                    </button>
                    <a href="<?= e(url('productos')) ?>" class="btn btn-outline-secondary">Cancelar</a>
                </div>
            </div>
        </form>
    </div>
</div>
