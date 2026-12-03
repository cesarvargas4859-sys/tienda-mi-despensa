<?php
$esEdicion = ($modo ?? 'crear') === 'editar';
$accionUrl = $esEdicion ? url('usuarios.actualizar') : url('usuarios.guardar');
?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <h1 class="h3 mb-0">
        <?= $esEdicion ? 'Modificar usuario' : 'Agregar usuario' ?>
    </h1>
    <a href="<?= e(url('usuarios')) ?>" class="btn btn-outline-secondary">Volver al listado</a>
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
        <form method="POST" action="<?= e($accionUrl) ?>" id="formularioUsuario" autocomplete="off" novalidate>
            <?= campoCsrf() ?>
            <?php if ($esEdicion): ?>
                <input type="hidden" name="id" value="<?= (int) ($valores['id'] ?? 0) ?>">
            <?php endif; ?>

            <div class="row g-3">
                <div class="col-md-6">
                    <label for="usuario" class="form-label">Nombre de usuario <span class="text-danger">*</span></label>
                    <input type="text"
                           class="form-control<?= claseInvalida($errores, 'usuario') ?>"
                           id="usuario"
                           name="usuario"
                           value="<?= e($valores['usuario'] ?? '') ?>"
                           maxlength="50"
                           required>
                    <div class="form-text">De 3 a 50 caracteres: letras sin acentos, números, punto, guion o guion bajo.</div>
                    <?= mensajesError($errores, 'usuario') ?>
                </div>

                <div class="col-md-6">
                    <label for="nombre" class="form-label">Nombre o alias <span class="text-danger">*</span></label>
                    <input type="text"
                           class="form-control<?= claseInvalida($errores, 'nombre') ?>"
                           id="nombre"
                           name="nombre"
                           value="<?= e($valores['nombre'] ?? '') ?>"
                           maxlength="80"
                           required>
                    <?= mensajesError($errores, 'nombre') ?>
                </div>

                <div class="col-md-6">
                    <label for="correo" class="form-label">Correo electrónico <span class="text-danger">*</span></label>
                    <input type="email"
                           class="form-control<?= claseInvalida($errores, 'correo') ?>"
                           id="correo"
                           name="correo"
                           value="<?= e($valores['correo'] ?? '') ?>"
                           maxlength="150"
                           required>
                    <?= mensajesError($errores, 'correo') ?>
                </div>

                <div class="col-md-6">
                    <label for="telefono" class="form-label">Teléfono</label>
                    <input type="tel"
                           class="form-control<?= claseInvalida($errores, 'telefono') ?>"
                           id="telefono"
                           name="telefono"
                           value="<?= e($valores['telefono'] ?? '') ?>"
                           maxlength="20">
                    <?= mensajesError($errores, 'telefono') ?>
                </div>

                <div class="col-md-4">
                    <label for="sexo" class="form-label">Sexo</label>
                    <?php $sexoActual = $valores['sexo'] ?? ''; ?>
                    <select class="form-select<?= claseInvalida($errores, 'sexo') ?>" id="sexo" name="sexo">
                        <option value="">Sin especificar</option>
                        <?php foreach (['Femenino', 'Masculino', 'Otro'] as $opcionSexo): ?>
                            <option value="<?= e($opcionSexo) ?>" <?= $sexoActual === $opcionSexo ? 'selected' : '' ?>>
                                <?= e($opcionSexo) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <?= mensajesError($errores, 'sexo') ?>
                </div>

                <div class="col-md-4">
                    <label for="rol" class="form-label">Rol <span class="text-danger">*</span></label>
                    <?php $rolSeleccionado = $valores['rol'] ?? ''; ?>
                    <select class="form-select<?= claseInvalida($errores, 'rol') ?>" id="rol" name="rol" required>
                        <?php if (count($roles) > 1): ?>
                            <option value="">Selecciona un rol</option>
                        <?php endif; ?>
                        <?php foreach ($roles as $opcionRol): ?>
                            <option value="<?= e($opcionRol) ?>" <?= $rolSeleccionado === $opcionRol ? 'selected' : '' ?>>
                                <?= e($opcionRol) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <?php if (!empty($esPropio)): ?>
                        <div class="form-text">No puedes cambiar tu propio rol.</div>
                    <?php endif; ?>
                    <?= mensajesError($errores, 'rol') ?>
                </div>

                <?php if (!empty($puedeCambiarEstado)): ?>
                    <div class="col-md-4">
                        <label for="activo" class="form-label">Estado de la cuenta</label>
                        <?php $activoActual = (int) ($valores['activo'] ?? 1); ?>
                        <select class="form-select" id="activo" name="activo">
                            <option value="1" <?= $activoActual === 1 ? 'selected' : '' ?>>Activo</option>
                            <option value="0" <?= $activoActual === 0 ? 'selected' : '' ?>>Inactivo</option>
                        </select>
                    </div>
                <?php endif; ?>

                <div class="col-12">
                    <hr class="my-2">
                </div>

                <div class="col-md-6">
                    <label for="clave" class="form-label">
                        <?= $esEdicion ? 'Nueva contraseña (opcional)' : 'Contraseña' ?>
                        <?php if (!$esEdicion): ?><span class="text-danger">*</span><?php endif; ?>
                    </label>
                    <input type="password"
                           class="form-control<?= claseInvalida($errores, 'clave') ?>"
                           id="clave"
                           name="clave"
                           data-validar-clave="1"
                           data-obligatoria="<?= $esEdicion ? '0' : '1' ?>"
                           autocomplete="new-password"
                           <?= $esEdicion ? '' : 'required' ?>>
                    <?php if ($esEdicion): ?>
                        <div class="form-text">Déjala vacía para conservar la contraseña actual.</div>
                    <?php endif; ?>
                    <?= mensajesError($errores, 'clave') ?>

                    <ul class="list-unstyled small mt-2 mb-0" id="requisitosClave">
                        <li data-req="minimo" class="text-muted">• Mínimo 8 caracteres</li>
                        <li data-req="mayuscula" class="text-muted">• Al menos una letra mayúscula (A-Z)</li>
                        <li data-req="minuscula" class="text-muted">• Al menos una letra minúscula (a-z)</li>
                        <li data-req="numero" class="text-muted">• Al menos un número (0-9)</li>
                        <li data-req="simbolo" class="text-muted">• Al menos un símbolo (@ # $ % &amp; * !)</li>
                    </ul>
                </div>

                <div class="col-md-6">
                    <label for="clave_confirmacion" class="form-label">
                        Confirmar contraseña
                        <?php if (!$esEdicion): ?><span class="text-danger">*</span><?php endif; ?>
                    </label>
                    <input type="password"
                           class="form-control<?= claseInvalida($errores, 'clave_confirmacion') ?>"
                           id="clave_confirmacion"
                           name="clave_confirmacion"
                           autocomplete="new-password"
                           <?= $esEdicion ? '' : 'required' ?>>
                    <?= mensajesError($errores, 'clave_confirmacion') ?>
                </div>

                <div class="col-12 d-flex gap-2 pt-2">
                    <button type="submit" class="btn btn-primary">
                        <?= $esEdicion ? 'Guardar cambios' : 'Registrar usuario' ?>
                    </button>
                    <a href="<?= e(url('usuarios')) ?>" class="btn btn-outline-secondary">Cancelar</a>
                </div>
            </div>
        </form>
    </div>
</div>
