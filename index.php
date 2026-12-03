<?php
declare(strict_types=1);

require __DIR__ . '/app/core/bootstrap.php';

Sesion::iniciar();

$rutas = [
    // Autenticación y panel
    'login'                  => [AuthController::class, 'formulario'],
    'login.entrar'           => [AuthController::class, 'entrar'],
    'salir'                  => [AuthController::class, 'salir'],
    'inicio'                 => [PanelController::class, 'inicio'],

    // Primera etapa: administración de usuarios y productos
    'usuarios'               => [UsuarioController::class, 'index'],
    'usuarios.nuevo'         => [UsuarioController::class, 'nuevo'],
    'usuarios.guardar'       => [UsuarioController::class, 'guardar'],
    'usuarios.editar'        => [UsuarioController::class, 'editar'],
    'usuarios.actualizar'    => [UsuarioController::class, 'actualizar'],
    'usuarios.eliminar'      => [UsuarioController::class, 'eliminar'],
    'productos'              => [ProductoController::class, 'index'],
    'productos.nuevo'        => [ProductoController::class, 'nuevo'],
    'productos.guardar'      => [ProductoController::class, 'guardar'],
    'productos.editar'       => [ProductoController::class, 'editar'],
    'productos.actualizar'   => [ProductoController::class, 'actualizar'],
    'productos.eliminar'     => [ProductoController::class, 'eliminar'],

    // Segunda etapa: ventas (empleado/admin), compras (cliente) y tickets PDF
    'ventas'                 => [VentaController::class, 'index'],
    'ventas.agregar'         => [VentaController::class, 'agregar'],
    'ventas.actualizar'      => [VentaController::class, 'actualizarItem'],
    'ventas.quitar'          => [VentaController::class, 'quitarItem'],
    'ventas.vaciar'          => [VentaController::class, 'vaciar'],
    'ventas.confirmar'       => [VentaController::class, 'confirmar'],
    'ventas.cobrarPendiente' => [VentaController::class, 'cobrarPendiente'],
    'ventas.ver'             => [VentaController::class, 'ver'],

    'compras'                => [CompraController::class, 'index'],
    'compras.agregar'        => [CompraController::class, 'agregar'],
    'compras.actualizar'     => [CompraController::class, 'actualizarItem'],
    'compras.quitar'         => [CompraController::class, 'quitarItem'],
    'compras.vaciar'         => [CompraController::class, 'vaciar'],
    'compras.confirmar'      => [CompraController::class, 'confirmar'],
    'compras.ver'            => [CompraController::class, 'ver'],

    'tickets.descargar'      => [TicketController::class, 'descargar'],

    // Tercera etapa: Devoluciones, Garantías y Reportes (PDF y Excel)
    'devoluciones'                 => [DevolucionController::class, 'index'],
    'devoluciones.guardar'         => [DevolucionController::class, 'guardar'],
    'devoluciones.ver'             => [DevolucionController::class, 'ver'],
    'devoluciones.cambiarEstado'   => [DevolucionController::class, 'cambiarEstado'],
    'devoluciones.aplicarGarantia' => [DevolucionController::class, 'aplicarGarantia'],

    'garantias'                    => [GarantiaController::class, 'index'],
    'garantias.registrar'          => [GarantiaController::class, 'registrar'],
    'garantias.aplicar'            => [GarantiaController::class, 'aplicar'],

    // Transferencias bancarias (registro de comprobante, revisión y descarga restringida)
    'transferencias'               => [TransferenciaController::class, 'index'],
    'transferencias.registrar'     => [TransferenciaController::class, 'registrar'],
    'transferencias.confirmar'     => [TransferenciaController::class, 'confirmar'],
    'transferencias.rechazar'      => [TransferenciaController::class, 'rechazar'],
    'transferencias.comprobante'   => [TransferenciaController::class, 'comprobante'],

    'reportes'                     => [ReporteController::class, 'index'],
    'reportes.pdf'           => [ReporteController::class, 'pdf'],
    'reportes.excel'         => [ReporteController::class, 'excel'],
];

$rutaPorDefecto = Sesion::usuarioId() !== null ? 'inicio' : 'login';
$ruta = isset($_GET['r']) && is_string($_GET['r']) ? trim($_GET['r']) : $rutaPorDefecto;

try {
    if (!isset($rutas[$ruta])) {
        Vista::error(404, 'La página solicitada no existe.');
        exit;
    }

    [$claseControlador, $metodo] = $rutas[$ruta];
    (new $claseControlador())->$metodo();
} catch (PDOException $e) {
    error_log('Error de base de datos: ' . $e->getMessage());
    Vista::error(
        500,
        'No fue posible comunicarse con la base de datos en este momento. Verifica el servicio e intenta nuevamente.'
    );
} catch (Throwable $e) {
    error_log('Error inesperado: ' . $e->getMessage());
    Vista::error(500, 'Ocurrió un error inesperado al procesar la solicitud.');
}
