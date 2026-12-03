<?php
declare(strict_types=1);

/**
 * Script de inicialización idempotente para roles y administrador preestablecido.
 * Se puede ejecutar por consola:
 *   C:\xampp\php\php.exe database/inicializar.php
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Este script solo puede ejecutarse desde la línea de comandos.');
}

require_once dirname(__DIR__) . '/app/core/bootstrap.php';

$pdo = Database::conexion();

// 1. Asegurar roles base
$pdo->exec(
    "INSERT INTO roles (id, nombre) VALUES
        (1, 'Administrador'),
        (2, 'Empleado'),
        (3, 'Cliente')
     ON DUPLICATE KEY UPDATE nombre = VALUES(nombre)"
);

// 2. Asegurar administrador preestablecido sin duplicarlo
$consulta = $pdo->prepare('SELECT id, rol_id, activo, clave_hash FROM usuarios WHERE usuario = ?');
$consulta->execute(['Admin']);
$admin = $consulta->fetch();

$claveInicial = 'Admin@123';
$hashAnteriorInaccesible = '$2y$10$PuwXiJKekvckjJX5e1gIHevgDH/.9AqwZLnNoPMrxLcppH..NR.ii';

if (!$admin) {
    $insertar = $pdo->prepare(
        'INSERT INTO usuarios (usuario, nombre, clave_hash, correo, telefono, sexo, rol_id, activo)
         VALUES (?, ?, ?, ?, ?, ?, 1, 1)'
    );
    $insertar->execute([
        'Admin',
        'Administrador',
        password_hash($claveInicial, PASSWORD_DEFAULT),
        'cesar1234@gmail.com',
        '24324324234',
        'Masculino',
    ]);
    echo "Administrador preestablecido creado (usuario: Admin).\n";
} else {
    $nuevoHash = ($admin['clave_hash'] === $hashAnteriorInaccesible)
        ? password_hash($claveInicial, PASSWORD_DEFAULT)
        : $admin['clave_hash'];

    $actualizar = $pdo->prepare(
        'UPDATE usuarios SET rol_id = 1, activo = 1, clave_hash = ? WHERE id = ?'
    );
    $actualizar->execute([$nuevoHash, $admin['id']]);
    echo "Administrador preestablecido verificado (ID: {$admin['id']}, sin duplicados).\n";
}

// 3. Asegurar cuentas de prueba identificables (Empleado y Cliente) sin alterar cuentas reales
$cuentasPrueba = [
    ['empleado1', 'Empleado de Prueba', 'Empleado@123', 'empleado1@tienda.local', '5551000001', 'Femenino', 2],
    ['cliente1',  'Cliente de Prueba',  'Cliente@123',  'cliente1@tienda.local',  '5551000002', 'Masculino', 3],
];

foreach ($cuentasPrueba as [$usr, $nom, $clv, $cor, $tel, $sex, $rolId]) {
    $existe = $pdo->prepare('SELECT id FROM usuarios WHERE usuario = ?');
    $existe->execute([$usr]);
    if (!$existe->fetch()) {
        $ins = $pdo->prepare(
            'INSERT INTO usuarios (usuario, nombre, clave_hash, correo, telefono, sexo, rol_id, activo)
             VALUES (?, ?, ?, ?, ?, ?, ?, 1)'
        );
        $ins->execute([$usr, $nom, password_hash($clv, PASSWORD_DEFAULT), $cor, $tel, $sex, $rolId]);
        echo "Cuenta de prueba creada: $usr\n";
    } else {
        echo "Cuenta de prueba verificada: $usr\n";
    }
}

// 4. Asegurar productos adicionales de muestra sin duplicar ni alterar los existentes
$productosMuestra = [
    ['75010001', 'Leche Entera 1 Litro',            40, 'Lácteos del Sur',       'Envase tetrapack 1 L',                '2027-06-30', '19.50', '26.00'],
    ['75010002', 'Arroz Blanco Extra 1 kg',         50, 'Granos Selectos',       'Bolsa de 1 kg grano largo',           '2028-03-15', '17.00', '24.50'],
    ['75010003', 'Frijol Negro Seleccionado 1 kg',  35, 'Granos Selectos',       'Bolsa de 1 kg limpio',                '2028-04-20', '28.00', '38.00'],
    ['75010004', 'Aceite Vegetal Comestible 900 ml',30, 'Aceites del Norte',     'Botella PET 900 ml',                  '2027-11-30', '31.00', '43.50'],
    ['75010005', 'Café Tostado y Molido 400 g',     25, 'Cafetaleros Unidos',    'Frasco de vidrio 400 g tueste medio', '2028-01-15', '68.00', '92.00'],
    ['75010006', 'Atún en Agua Lata 140 g',         60, 'Mariscos del Pacífico', 'Lata abre fácil 140 g drenado 100 g', '2029-05-10', '14.50', '21.00'],
    ['75010007', 'Pan de Caja Blanco Grande 680 g', 20, 'Panificadora Central',  'Paquete familiar rebanado 680 g',     '2027-02-28', '32.00', '45.00'],
    ['75010008', 'Azúcar Estándar 1 kg',            45, 'Ingenio del Valle',     'Bolsa de 1 kg',                       '2028-08-01', '21.00', '29.00'],
    ['75010009', 'Pasta para Sopa Espagueti 200 g', 70, 'Pastas La Espiga',      'Paquete 200 g sémola de trigo',       '2028-09-12', '7.50',  '12.50'],
    ['75010010', 'Detergente en Polvo Multiusos 1 kg', 30, 'Limpieza Total',     'Bolsa biodegradable 1 kg',            '2029-12-31', '29.00', '42.00'],
    ['75010011', 'Paquete Especial Despensa 1 pza', 50, 'Distribuidora Central', 'Artículo con precio exacto de $100.00','2028-12-31', '70.00', '100.00'],
];

foreach ($productosMuestra as [$codigo, $nombre, $cantidad, $proveedor, $especificaciones, $caducidad, $compra, $venta]) {
    $existeProd = $pdo->prepare('SELECT id FROM productos WHERE cod_barras = ?');
    $existeProd->execute([$codigo]);
    if (!$existeProd->fetch()) {
        $insProd = $pdo->prepare(
            'INSERT INTO productos
                (cod_barras, nombre, cantidad, proveedores, especificaciones, fecha_caducidad, costo_compra, costo_venta, activo)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1)'
        );
        $insProd->execute([$codigo, $nombre, $cantidad, $proveedor, $especificaciones, $caducidad, $compra, $venta]);
        echo "Producto agregado: [$codigo] $nombre (\$$venta)\n";
    } else {
        echo "Producto ya existente: [$codigo] $nombre\n";
    }
}


