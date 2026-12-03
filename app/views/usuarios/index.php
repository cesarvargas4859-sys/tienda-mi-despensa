<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <div>
        <h1 class="h3 mb-0">Usuarios</h1>
        <p class="text-muted small mb-0">Listado de cuentas registradas en el sistema</p>
    </div>

    <?php if (!empty($puedeCrear)): ?>
        <a href="<?= e(url('usuarios.nuevo')) ?>" class="btn btn-primary">
            + Agregar usuario
        </a>
    <?php endif; ?>
</div>

<div class="card shadow-sm mb-4">
    <div class="card-body">
        <form method="GET" action="index.php" class="row g-2 align-items-center">
            <input type="hidden" name="r" value="usuarios">
            <div class="col-12 col-sm-8 col-md-9">
                <label for="busquedaUsuarios" class="visually-hidden">Buscar usuario</label>
                <input type="search"
                       id="busquedaUsuarios"
                       name="q"
                       value="<?= e($busqueda ?? '') ?>"
                       maxlength="100"
                       class="form-control"
                       placeholder="Buscar por usuario, nombre, correo o rol...">
            </div>
            <div class="col-12 col-sm-4 col-md-3 d-flex gap-2">
                <button type="submit" class="btn btn-outline-primary flex-grow-1">Buscar</button>
                <?php if (($busqueda ?? '') !== ''): ?>
                    <a href="<?= e(url('usuarios')) ?>" class="btn btn-outline-secondary">Limpiar</a>
                <?php endif; ?>
            </div>
        </form>
    </div>
</div>

<div class="card shadow-sm">
    <div class="card-body p-0">
        <?php if (empty($usuarios)): ?>
            <div class="p-4 text-center text-muted">
                No se encontraron usuarios<?= ($busqueda ?? '') !== '' ? ' para la búsqueda indicada' : '' ?>.
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-striped table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>ID</th>
                            <th>Usuario</th>
                            <th>Nombre / Alias</th>
                            <th>Correo</th>
                            <th>Teléfono</th>
                            <th>Sexo</th>
                            <th>Rol</th>
                            <th>Estado</th>
                            <?php if (!empty($puedeEditar) || !empty($puedeEliminar)): ?>
                                <th class="text-end">Acciones</th>
                            <?php endif; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($usuarios as $u): ?>
                            <tr>
                                <td><?= (int) $u['id'] ?></td>
                                <td class="fw-semibold"><?= e($u['usuario']) ?></td>
                                <td><?= e($u['nombre']) ?></td>
                                <td><?= e($u['correo']) ?></td>
                                <td><?= e($u['telefono'] ?? '—') ?></td>
                                <td><?= e($u['sexo'] ?? '—') ?></td>
                                <td>
                                    <?php
                                        $colorRol = match ($u['rol']) {
                                            Permisos::ADMIN    => 'bg-dark',
                                            Permisos::EMPLEADO => 'bg-info text-dark',
                                            default            => 'bg-secondary',
                                        };
                                    ?>
                                    <span class="badge <?= $colorRol ?>"><?= e($u['rol']) ?></span>
                                </td>
                                <td>
                                    <?php if ((int) $u['activo'] === 1): ?>
                                        <span class="badge bg-success">Activo</span>
                                    <?php else: ?>
                                        <span class="badge bg-danger">Inactivo</span>
                                    <?php endif; ?>
                                </td>
                                <?php if (!empty($puedeEditar) || !empty($puedeEliminar)): ?>
                                    <td class="text-end text-nowrap">
                                        <?php if (!empty($puedeEditar)): ?>
                                            <a href="<?= e(url('usuarios.editar', ['id' => (int) $u['id']])) ?>"
                                               class="btn btn-sm btn-warning">
                                                Modificar
                                            </a>
                                        <?php endif; ?>

                                        <?php if (!empty($puedeEliminar) && (int) $u['id'] !== (int) $usuarioActual['id']): ?>
                                            <form method="POST"
                                                  action="<?= e(url('usuarios.eliminar')) ?>"
                                                  class="d-inline form-confirmar-eliminar"
                                                  data-nombre="<?= e($u['usuario']) ?>"
                                                  data-tipo="el usuario">
                                                <?= campoCsrf() ?>
                                                <input type="hidden" name="id" value="<?= (int) $u['id'] ?>">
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
