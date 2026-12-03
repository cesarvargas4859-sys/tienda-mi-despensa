<?php
declare(strict_types=1);

/**
 * Seeder idempotente de ventas de prueba del 1 al 27 de noviembre de 2026 (27 días >= 54 ventas),
 * con ejemplos de devoluciones parciales y garantías vigentes, vencidas y aplicadas.
 *
 * Ejecución por consola:
 *   C:\xampp\php\php.exe database/seeder_ventas_noviembre_2026.php
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Este script solo puede ejecutarse desde la línea de comandos.');
}

require dirname(__DIR__) . '/app/core/bootstrap.php';

$pdo = Database::conexion();
$operacionModel = new OperacionModel();
$devolucionModel = new DevolucionModel();
$garantiaModel = new GarantiaModel();

// 1. Asegurar que existan 2 empleados y 2 clientes de prueba activos
$usuariosPrueba = [
    ['empleado1', 'Empleado de Prueba', 'Empleado@123', 'empleado1@tienda.local', '5551000001', 'Femenino',  2],
    ['empleado2', 'Carlos Vendedor',    'Empleado@123', 'empleado2@tienda.local', '5551000003', 'Masculino', 2],
    ['cliente1',  'Cliente de Prueba',  'Cliente@123',  'cliente1@tienda.local',  '5551000002', 'Masculino', 3],
    ['cliente2',  'María Compradora',   'Cliente@123',  'cliente2@tienda.local',  '5551000004', 'Femenino',  3],
];

$idsUsuarios = [];
foreach ($usuariosPrueba as [$usr, $nom, $clv, $cor, $tel, $sex, $rolId]) {
    $st = $pdo->prepare('SELECT id FROM usuarios WHERE usuario = ?');
    $st->execute([$usr]);
    $idExistente = $st->fetchColumn();

    if ($idExistente === false) {
        $ins = $pdo->prepare(
            'INSERT INTO usuarios (usuario, nombre, clave_hash, correo, telefono, sexo, rol_id, activo)
             VALUES (?, ?, ?, ?, ?, ?, ?, 1)'
        );
        $ins->execute([$usr, $nom, password_hash($clv, PASSWORD_DEFAULT), $cor, $tel, $sex, $rolId]);
        $idsUsuarios[$usr] = (int) $pdo->lastInsertId();
    } else {
        $pdo->prepare('UPDATE usuarios SET activo = 1, rol_id = ? WHERE id = ?')->execute([$rolId, (int) $idExistente]);
        $idsUsuarios[$usr] = (int) $idExistente;
    }
}

$empleadosIds = [$idsUsuarios['empleado1'], $idsUsuarios['empleado2']];
$clientesIds = [$idsUsuarios['cliente1'], $idsUsuarios['cliente2']];

// 2. Asegurar productos activos, existencias y condiciones de garantía variadas (10, 30 y 60 días)
$productos = $pdo->query('SELECT id, cod_barras, nombre, cantidad, costo_venta FROM productos WHERE activo = 1 ORDER BY id ASC')->fetchAll();
if (count($productos) < 3) {
    throw new RuntimeException('Se requieren al menos 3 productos activos. Ejecuta primero database/inicializar.php.');
}

foreach ($productos as $idx => $p) {
    if ((int) $p['cantidad'] < 120) {
        $pdo->prepare('UPDATE productos SET cantidad = cantidad + 150 WHERE id = ?')->execute([(int) $p['id']]);
    }
    $diasGarantia = ($idx % 3 === 0) ? 10 : (($idx % 3 === 1) ? 30 : 60);
    $condGarantia = "Garantía de {$diasGarantia} días contra defectos de origen o empaque presentando ticket de compra.";
    $pdo->prepare('UPDATE productos SET garantia_dias = ?, garantia_condiciones = ? WHERE id = ?')
        ->execute([$diasGarantia, $condGarantia, (int) $p['id']]);
}

$productos = $pdo->query('SELECT id, cod_barras, nombre, cantidad, costo_venta, garantia_dias FROM productos WHERE activo = 1 ORDER BY id ASC')->fetchAll();
$numProductos = count($productos);
$prefijosTarjeta = ['1000', '1100', '1110', '1111', '1112', '1122', '1123'];

// 3. Recorrer los 27 días calendario del 1 al 27 de noviembre de 2026 (mínimo 2 ventas/día => >= 54 ventas)
$creadasTotal = 0;
$resumenDias = [];

$stContar = $pdo->prepare(
    "SELECT COUNT(*)
       FROM operaciones
      WHERE estado_pago = 'Pagado'
        AND creado_en >= ?
        AND creado_en <= ?"
);

for ($dia = 1; $dia <= 27; $dia++) {
    $fechaStr = sprintf('2026-11-%02d', $dia);
    $inicioDia = $fechaStr . ' 00:00:00';
    $finDia = $fechaStr . ' 23:59:59';

    $stContar->execute([$inicioDia, $finDia]);
    $existentes = (int) $stContar->fetchColumn();
    $faltantes = max(0, 2 - $existentes);
    $creadasHoy = 0;

    for ($slot = 0; $slot < $faltantes; $slot++) {
        $indiceGlobal = ($dia - 1) * 2 + $slot;

        $empleadoId = $empleadosIds[($dia + $slot) % count($empleadosIds)];
        $clienteId = $clientesIds[($dia + $slot * 2) % count($clientesIds)];

        $p1 = $productos[$indiceGlobal % $numProductos];
        $p2 = $productos[($indiceGlobal + 3) % $numProductos];

        // Asegurar cantidad >= 2 en el primer producto para permitir devoluciones parciales
        $cant1 = ($slot === 0) ? 2 : 1;
        $precio1 = Carrito::formatearMoneda((string) $p1['costo_venta']);
        $items = [
            [
                'producto_id'     => (int) $p1['id'],
                'nombre'          => $p1['nombre'],
                'cantidad'        => $cant1,
                'precio_unitario' => $precio1,
            ],
        ];

        if ((int) $p2['id'] !== (int) $p1['id']) {
            $precio2 = Carrito::formatearMoneda((string) $p2['costo_venta']);
            $items[] = [
                'producto_id'     => (int) $p2['id'],
                'nombre'          => $p2['nombre'],
                'cantidad'        => 2,
                'precio_unitario' => $precio2,
            ];
        }

        $usarTarjeta = (($dia + $slot) % 2 === 1);
        $metodoPago = $usarTarjeta ? 'Tarjeta' : 'Efectivo';
        $prefijo = $prefijosTarjeta[$indiceGlobal % count($prefijosTarjeta)];
        $ult4 = sprintf('%04d', 3000 + $indiceGlobal);
        $numeroTarjeta = "{$prefijo}-4500-8900-{$ult4}";

        $tokenSeed = sprintf('seed-nov2026-%s-slot%d-e%d', $fechaStr, $existentes + $slot + 1, $empleadoId);

        $operacionId = $operacionModel->registrarOperacion([
            'tipo'               => 'Venta',
            'cliente_id'         => $clienteId,
            'empleado_id'        => $empleadoId,
            'metodo_pago'        => $metodoPago,
            'token_idempotencia' => $tokenSeed,
            'resolver_pago'      => function (string $importeAutoritativo) use ($metodoPago, $numeroTarjeta): array {
                if ($metodoPago === 'Efectivo') {
                    $totalFl = (float) $importeAutoritativo;
                    $recibidoFl = ceil(($totalFl + 10.0) / 50.0) * 50.0;
                    $ef = PagoServicio::validarEfectivo($importeAutoritativo, number_format($recibidoFl, 2, '.', ''));
                    return [
                        'estado_pago'        => 'Pagado',
                        'porcentaje_recargo' => '0.00',
                        'importe_recargo'    => '0.00',
                        'total_cobrado'      => $ef['total_cobrado'],
                        'monto_recibido'     => $ef['monto_recibido'],
                        'cambio'             => $ef['cambio'],
                    ];
                }

                $tj = PagoServicio::validarTarjetaSimulada([
                    'numero_tarjeta'      => $numeroTarjeta,
                    'titular_tarjeta'     => 'CLIENTE DE PRUEBA',
                    'vencimiento_tarjeta' => '12/30',
                    'cvv_tarjeta'         => '123',
                ], $importeAutoritativo);

                return [
                    'estado_pago'        => 'Pagado',
                    'porcentaje_recargo' => $tj['porcentaje_recargo'],
                    'importe_recargo'    => $tj['importe_recargo'],
                    'total_cobrado'      => $tj['total_cobrado'],
                    'tarjeta_banco'      => $tj['banco'],
                    'tarjeta_marca'      => $tj['marca'],
                    'tarjeta_ultimos4'   => $tj['ultimos4'],
                    'referencia_pago'    => $tj['referencia'],
                ];
            },
        ], $items);

        $hora = $slot === 0 ? '10:25:00' : '16:45:00';
        $fechaHora = $fechaStr . ' ' . $hora;
        $folioFecha = sprintf('VTA-%s-%06d', str_replace('-', '', $fechaStr), $operacionId);

        $pdo->prepare(
            'UPDATE operaciones
                SET folio = ?,
                    creado_en = ?,
                    pagado_en = ?
              WHERE id = ?'
        )->execute([$folioFecha, $fechaHora, $fechaHora, $operacionId]);

        $creadasHoy++;
        $creadasTotal++;
    }

    $stContar->execute([$inicioDia, $finDia]);
    $finalDia = (int) $stContar->fetchColumn();
    $resumenDias[] = sprintf('%s => antes: %d | creadas: %d | total válidas: %d', $fechaStr, $existentes, $creadasHoy, $finalDia);
}

// 4. Sembrar ejemplos idempotentes de Devolución Parcial y Garantías (Vigente, Vencida y Aplicada)
$conteoDevoluciones = (int) $pdo->query('SELECT COUNT(*) FROM devolucion')->fetchColumn();
if ($conteoDevoluciones === 0) {
    // Buscar una venta del 20 de noviembre con al menos un detalle de cantidad >= 2 para devolución parcial (1 de 2)
    $detParcial = $pdo->query(
        "SELECT d.id AS detalle_id, d.operacion_id, d.cantidad, o.empleado_id
           FROM operacion_detalles d
           INNER JOIN operaciones o ON o.id = d.operacion_id
          WHERE o.estado_pago = 'Pagado'
            AND o.creado_en >= '2026-11-18 00:00:00'
            AND d.cantidad >= 2
          ORDER BY o.creado_en ASC
          LIMIT 1"
    )->fetch();

    if ($detParcial) {
        $devolucionModel->registrarDevolucion(
            (int) $detParcial['operacion_id'],
            [[
                'detalle_id' => (int) $detParcial['detalle_id'],
                'cantidad'   => 1,
                'motivo'     => 'Devolución parcial de prueba (1 de ' . (int) $detParcial['cantidad'] . ' unidades, empaque sellado)',
                'apto_venta' => true,
            ]],
            (int) ($detParcial['empleado_id'] ?: $idsUsuarios['empleado1']),
            '2026-11-25 11:30:00'
        );
    }
}

$conteoGarantias = (int) $pdo->query('SELECT COUNT(*) FROM garantias')->fetchColumn();
if ($conteoGarantias === 0) {
    // A) Garantía VENCIDA: sobre una venta del 2026-11-02 con duración de 10 días (venció el 2026-11-12)
    $detVencida = $pdo->query(
        "SELECT d.id AS detalle_id, d.operacion_id, o.empleado_id
           FROM operacion_detalles d
           INNER JOIN operaciones o ON o.id = d.operacion_id
          WHERE o.estado_pago = 'Pagado'
            AND DATE(o.creado_en) = '2026-11-02'
          ORDER BY d.id ASC
          LIMIT 1"
    )->fetch();
    if ($detVencida) {
        $garantiaModel->registrarGarantia(
            (int) $detVencida['operacion_id'],
            (int) $detVencida['detalle_id'],
            1,
            (int) ($detVencida['empleado_id'] ?: $idsUsuarios['empleado1']),
            10,
            'Garantía de prueba con cobertura de 10 días (Vencida al 2026-11-27)',
            '2026-11-27 10:00:00'
        );
    }

    // B) Garantía VIGENTE: sobre una venta del 2026-11-25 con duración de 30 días (vence el 2026-12-25)
    $detVigente = $pdo->query(
        "SELECT d.id AS detalle_id, d.operacion_id, o.empleado_id
           FROM operacion_detalles d
           INNER JOIN operaciones o ON o.id = d.operacion_id
          WHERE o.estado_pago = 'Pagado'
            AND DATE(o.creado_en) = '2026-11-25'
          ORDER BY d.id ASC
          LIMIT 1"
    )->fetch();
    if ($detVigente) {
        $garantiaModel->registrarGarantia(
            (int) $detVigente['operacion_id'],
            (int) $detVigente['detalle_id'],
            1,
            (int) ($detVigente['empleado_id'] ?: $idsUsuarios['empleado1']),
            30,
            'Garantía vigente registrada lista para consulta o trámite',
            '2026-11-26 12:00:00'
        );
    }

    // C) Garantía APLICADA (Reposición): sobre una venta del 2026-11-22
    $detAplicada = $pdo->query(
        "SELECT d.id AS detalle_id, d.operacion_id, o.empleado_id
           FROM operacion_detalles d
           INNER JOIN operaciones o ON o.id = d.operacion_id
          WHERE o.estado_pago = 'Pagado'
            AND DATE(o.creado_en) = '2026-11-22'
          ORDER BY d.id ASC
          LIMIT 1"
    )->fetch();
    if ($detAplicada) {
        $usrAte = (int) ($detAplicada['empleado_id'] ?: $idsUsuarios['empleado2']);
        $gReg = $garantiaModel->registrarGarantia(
            (int) $detAplicada['operacion_id'],
            (int) $detAplicada['detalle_id'],
            1,
            $usrAte,
            30,
            'Defecto de empaque reportado dentro de vigencia',
            '2026-11-24 15:00:00'
        );
        $garantiaModel->aplicarGarantia(
            (int) $gReg['id'],
            'Reposicion',
            true,
            $usrAte,
            'Se entregó artículo nuevo del inventario',
            null,
            '2026-11-24 15:20:00'
        );
    }
}

echo "=== Seeder de ventas del 1 al 27 de noviembre de 2026 ===\n";
echo "Nuevas ventas generadas en esta ejecución: $creadasTotal\n";
foreach ($resumenDias as $linea) {
    echo "  $linea\n";
}
