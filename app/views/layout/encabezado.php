<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($tituloPagina ?? 'Tienda') ?> - Sistema de Tienda</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="public/css/estilos.css?v=<?= @filemtime(RAIZ_DIR . '/public/css/estilos.css') ?: time() ?>" rel="stylesheet">
</head>
<body class="bg-light d-flex flex-column min-vh-100">

<?php if (!empty($usuarioActual)): ?>
    <?php
        $rutaActual = $_GET['r'] ?? 'inicio';
        $rolUsuario = $usuarioActual['rol'];
    ?>
    <nav class="navbar navbar-expand-lg navbar-dark bg-primary shadow-sm">
        <div class="container">
            <a class="navbar-brand fw-semibold" href="<?= e(url('inicio')) ?>">Sistema de Tienda</a>

            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#menuPrincipal"
                    aria-controls="menuPrincipal" aria-expanded="false" aria-label="Mostrar menú">
                <span class="navbar-toggler-icon"></span>
            </button>

            <div class="collapse navbar-collapse" id="menuPrincipal">
                <ul class="navbar-nav me-auto mb-2 mb-lg-0">
                    <li class="nav-item">
                        <a class="nav-link<?= $rutaActual === 'inicio' ? ' active' : '' ?>"
                           href="<?= e(url('inicio')) ?>">Inicio</a>
                    </li>
                    <?php if (Permisos::puede($rolUsuario, 'usuarios.ver')): ?>
                        <li class="nav-item">
                            <a class="nav-link<?= str_starts_with($rutaActual, 'usuarios') ? ' active' : '' ?>"
                               href="<?= e(url('usuarios')) ?>">Usuarios</a>
                        </li>
                    <?php endif; ?>
                    <li class="nav-item">
                        <a class="nav-link<?= str_starts_with($rutaActual, 'productos') ? ' active' : '' ?>"
                           href="<?= e(url('productos')) ?>">Productos</a>
                    </li>
                    <?php if (Permisos::puede($rolUsuario, 'ventas.operar')): ?>
                        <li class="nav-item">
                            <a class="nav-link<?= str_starts_with($rutaActual, 'ventas') ? ' active' : '' ?>"
                               href="<?= e(url('ventas')) ?>">Ventas</a>
                        </li>
                    <?php endif; ?>
                    <?php if (Permisos::puede($rolUsuario, 'transferencias.revisar')): ?>
                        <li class="nav-item">
                            <a class="nav-link<?= str_starts_with($rutaActual, 'transferencias') ? ' active' : '' ?>"
                               href="<?= e(url('transferencias')) ?>">Transferencias</a>
                        </li>
                    <?php endif; ?>
                    <?php if (Permisos::puede($rolUsuario, 'devoluciones.operar')): ?>
                        <li class="nav-item">
                            <a class="nav-link<?= str_starts_with($rutaActual, 'devoluciones') ? ' active' : '' ?>"
                               href="<?= e(url('devoluciones')) ?>">Devoluciones</a>
                        </li>
                    <?php endif; ?>
                    <?php if (Permisos::puede($rolUsuario, 'garantias.operar')): ?>
                        <li class="nav-item">
                            <a class="nav-link<?= str_starts_with($rutaActual, 'garantias') ? ' active' : '' ?>"
                               href="<?= e(url('garantias')) ?>">Garantías</a>
                        </li>
                    <?php endif; ?>
                    <?php if (Permisos::puede($rolUsuario, 'compras.operar')): ?>
                        <li class="nav-item">
                            <a class="nav-link<?= str_starts_with($rutaActual, 'compras') ? ' active' : '' ?>"
                               href="<?= e(url('compras')) ?>">Comprar</a>
                        </li>
                    <?php endif; ?>
                    <?php if (Permisos::puede($rolUsuario, 'reportes.ver')): ?>
                        <li class="nav-item">
                            <a class="nav-link<?= str_starts_with($rutaActual, 'reportes') ? ' active' : '' ?>"
                               href="<?= e(url('reportes')) ?>">Mis reportes</a>
                        </li>
                    <?php endif; ?>
                </ul>

                <div class="d-flex align-items-center gap-3">
                    <span class="text-white small">
                        <strong><?= e($usuarioActual['nombre']) ?></strong>
                        (<?= e($usuarioActual['usuario']) ?>)
                        <span class="badge bg-light text-primary ms-1"><?= e($rolUsuario) ?></span>
                    </span>

                    <form method="POST" action="<?= e(url('salir')) ?>" class="m-0">
                        <?= campoCsrf() ?>
                        <button type="submit" class="btn btn-outline-light btn-sm">Cerrar sesión</button>
                    </form>
                </div>
            </div>
        </div>
    </nav>
<?php endif; ?>

<main class="container py-4 flex-grow-1">
    <?php if (!empty($flash)): ?>
        <?php foreach ($flash as $aviso): ?>
            <div class="alert alert-<?= e($aviso['tipo']) ?> alert-dismissible fade show" role="alert">
                <?= e($aviso['mensaje']) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Cerrar"></button>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
