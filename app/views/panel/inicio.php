<?php
$rol = $usuarioActual['rol'];
?>
<div class="mb-4">
    <h1 class="h3 mb-1">Bienvenido, <?= e($usuarioActual['nombre']) ?></h1>
    <p class="text-muted mb-0">
        Sesión iniciada como <strong><?= e($rol) ?></strong>. Selecciona una sección para continuar.
    </p>
</div>

<div class="row g-4">
    <?php if (!empty($verUsuarios)): ?>
        <div class="col-12 col-md-6 col-lg-4">
            <div class="card h-100 shadow-sm">
                <div class="card-body d-flex flex-column">
                    <h2 class="h5 card-title">Administración de usuarios</h2>
                    <p class="card-text text-muted flex-grow-1">
                        <?php if ($rol === Permisos::ADMIN): ?>
                            Consulta, busca, registra, modifica y elimina cuentas de empleados y clientes.
                        <?php else: ?>
                            Consulta y busca usuarios registrados, o agrega nuevas cuentas de clientes.
                        <?php endif; ?>
                    </p>
                    <div class="d-flex flex-wrap gap-2 mt-2">
                        <a href="<?= e(url('usuarios')) ?>" class="btn btn-primary">Ver usuarios</a>
                        <?php if (!empty($crearUsuarios)): ?>
                            <a href="<?= e(url('usuarios.nuevo')) ?>" class="btn btn-outline-primary">Agregar usuario</a>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <div class="col-12 col-md-6 col-lg-4">
        <div class="card h-100 shadow-sm">
            <div class="card-body d-flex flex-column">
                <h2 class="h5 card-title">
                    <?= $rol === Permisos::CLIENTE ? 'Catálogo de productos' : 'Administración de productos' ?>
                </h2>
                <p class="card-text text-muted flex-grow-1">
                    <?php if ($rol === Permisos::ADMIN): ?>
                        Consulta, busca, agrega, modifica y elimina productos del inventario.
                    <?php elseif ($rol === Permisos::EMPLEADO): ?>
                        Consulta y busca productos del inventario, o registra nuevos productos.
                    <?php else: ?>
                        Consulta y busca los productos disponibles en la tienda.
                    <?php endif; ?>
                </p>
                <div class="d-flex flex-wrap gap-2 mt-2">
                    <a href="<?= e(url('productos')) ?>" class="btn btn-primary">Ver productos</a>
                    <?php if (!empty($crearProductos)): ?>
                        <a href="<?= e(url('productos.nuevo')) ?>" class="btn btn-outline-primary">Agregar producto</a>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <?php if (!empty($operarVentas)): ?>
        <div class="col-12 col-md-6 col-lg-4">
            <div class="card h-100 shadow-sm border-primary">
                <div class="card-body d-flex flex-column">
                    <h2 class="h5 card-title">Ventas y caja</h2>
                    <p class="card-text text-muted flex-grow-1">
                        Registra ventas en mostrador (efectivo o tarjeta), confirma cobros presenciales pendientes y descarga tickets en PDF de 80 mm.
                    </p>
                    <div class="d-flex flex-wrap gap-2 mt-2">
                        <a href="<?= e(url('ventas')) ?>" class="btn btn-primary">Ir a Ventas</a>
                    </div>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <?php if (!empty($revisarTransferencias)): ?>
        <div class="col-12 col-md-6 col-lg-4">
            <div class="card h-100 shadow-sm border-info">
                <div class="card-body d-flex flex-column">
                    <h2 class="h5 card-title">Transferencias en revisión</h2>
                    <p class="card-text text-muted flex-grow-1">
                        Revisa los comprobantes de transferencia bancaria enviados por clientes, valida referencia y clave de rastreo, y confirma o rechaza el pago.
                    </p>
                    <div class="d-flex flex-wrap gap-2 mt-2">
                        <a href="<?= e(url('transferencias')) ?>" class="btn btn-info text-dark fw-semibold">Revisar transferencias</a>
                    </div>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <?php if (!empty($operarDevoluciones)): ?>
        <div class="col-12 col-md-6 col-lg-4">
            <div class="card h-100 shadow-sm">
                <div class="card-body d-flex flex-column">
                    <h2 class="h5 card-title">Devoluciones</h2>
                    <p class="card-text text-muted flex-grow-1">
                        Busca una venta por número de ticket, registra devoluciones parciales o totales y reincorpora unidades aptas al inventario.
                    </p>
                    <div class="d-flex flex-wrap gap-2 mt-2">
                        <a href="<?= e(url('devoluciones')) ?>" class="btn btn-outline-primary">Ir a Devoluciones</a>
                    </div>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <?php if (!empty($operarGarantias)): ?>
        <div class="col-12 col-md-6 col-lg-4">
            <div class="card h-100 shadow-sm">
                <div class="card-body d-flex flex-column">
                    <h2 class="h5 card-title">Garantías</h2>
                    <p class="card-text text-muted flex-grow-1">
                        Busca ventas por ticket, consulta vigencia y condiciones por producto y tramita garantías por reposición o reembolso.
                    </p>
                    <div class="d-flex flex-wrap gap-2 mt-2">
                        <a href="<?= e(url('garantias')) ?>" class="btn btn-outline-primary">Ir a Garantías</a>
                    </div>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <?php if (!empty($operarCompras)): ?>
        <div class="col-12 col-md-6 col-lg-4">
            <div class="card h-100 shadow-sm border-primary">
                <div class="card-body d-flex flex-column">
                    <h2 class="h5 card-title">Comprar y mis pedidos</h2>
                    <p class="card-text text-muted flex-grow-1">
                        Agrega productos a tu carrito, realiza el pago, consulta tus compras anteriores y descarga tus tickets en PDF.
                    </p>
                    <div class="d-flex flex-wrap gap-2 mt-2">
                        <a href="<?= e(url('compras')) ?>" class="btn btn-primary">Ir a Comprar</a>
                    </div>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <?php if (!empty($verReportes)): ?>
        <div class="col-12 col-md-6 col-lg-4">
            <div class="card h-100 shadow-sm border-success">
                <div class="card-body d-flex flex-column">
                    <h2 class="h5 card-title">Mis reportes</h2>
                    <p class="card-text text-muted flex-grow-1">
                        <?= $rol === Permisos::CLIENTE
                            ? 'Filtra tus compras por día, semana o mes y descarga tu «Reporte de mis compras» en formato PDF o Excel (.xlsx).'
                            : 'Filtra tus ventas registradas por día, semana o mes y descarga tu «Reporte de mis ventas» en formato PDF o Excel (.xlsx).' ?>
                    </p>
                    <div class="d-flex flex-wrap gap-2 mt-2">
                        <a href="<?= e(url('reportes')) ?>" class="btn btn-success">Ir a Mis reportes</a>
                    </div>
                </div>
            </div>
        </div>
    <?php endif; ?>
</div>
