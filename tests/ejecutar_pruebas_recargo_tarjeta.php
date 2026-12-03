<?php
declare(strict_types=1);

/**
 * Pruebas reales automatizadas para la Modificación de la Segunda Etapa:
 * - Identificación de tarjeta por prefijo (7 prefijos académicos)
 * - Cálculo de recargo (0.0008, 0.0010, 0.0015) y redondeo a 2 decimales
 * - Rechazo de prefijo desconocido («Prefijo no reconocido»)
 * - Limpieza cuando quedan menos de 4 dígitos y actualización al cambiar prefijo
 * - Cambio de Tarjeta a Efectivo (recargo cero y validación de cambio)
 * - Coincidencia exacta entre Pantalla, Base de Datos y Ticket PDF en Ventas y Compras
 */

$raiz = dirname(__DIR__);
$mysqlExe = 'C:\\xampp\\mysql\\bin\\mysql.exe';
$phpExe = 'C:\\xampp\\php\\php.exe';
$dbHost = '127.0.0.1';
$dbPort = 3307;
$dbUser = 'root';
$dbPass = '';
$dbPruebas = 'automatas_pruebas';
$httpPort = 18092;
$baseUrl = "http://127.0.0.1:$httpPort";

$resultados = [];

function registrarPrueba(string $codigo, string $caso, bool $exito, string $detalle): void
{
    global $resultados;
    $resultados[] = [
        'codigo'  => $codigo,
        'caso'    => $caso,
        'exito'   => $exito,
        'detalle' => $detalle,
    ];
    echo sprintf("%s %s - %s => %s\n", $exito ? '[OK]' : '[FALLO]', $codigo, $caso, $detalle);
}

final class ClienteHttpRecargo
{
    private string $baseUrl;
    private string $cookieFile;

    public function __construct(string $baseUrl, string $nombreCookie)
    {
        $this->baseUrl = rtrim($baseUrl, '/');
        $this->cookieFile = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'cookie_rec_' . $nombreCookie . '_' . uniqid() . '.txt';
    }

    public function __destruct()
    {
        if (is_file($this->cookieFile)) {
            @unlink($this->cookieFile);
        }
    }

    public function get(string $ruta, array $query = []): array
    {
        $url = $this->baseUrl . '/index.php?' . http_build_query(['r' => $ruta] + $query);
        return $this->solicitar('GET', $url);
    }

    public function post(string $ruta, array $datos = []): array
    {
        $url = $this->baseUrl . '/index.php?' . http_build_query(['r' => $ruta]);
        return $this->solicitar('POST', $url, $datos);
    }

    public function obtenerCsrf(string $ruta = 'login', array $query = []): string
    {
        $resp = $this->get($ruta, $query);
        if (preg_match('/name="csrf"\s+value="([a-f0-9]{64})"/i', $resp['body'], $m)) {
            return $m[1];
        }
        throw new RuntimeException("No se encontró CSRF en $ruta");
    }

    public function obtenerFormularioCobro(string $ruta): array
    {
        $resp = $this->get($ruta);
        preg_match('/name="csrf"\s+value="([a-f0-9]{64})"/i', $resp['body'], $mCsrf);
        preg_match('/name="token_confirmacion"\s+value="([a-f0-9]+)"/i', $resp['body'], $mTok);
        preg_match('/name="total_esperado"[^>]*value="([0-9.]+)"/i', $resp['body'], $mTot);
        return [
            'csrf'               => $mCsrf[1] ?? '',
            'token_confirmacion' => $mTok[1] ?? '',
            'total_esperado'     => $mTot[1] ?? '',
            'body'               => $resp['body'],
        ];
    }

    private function solicitar(string $metodo, string $url, ?array $datos = null): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER         => true,
            CURLOPT_CUSTOMREQUEST  => $metodo,
            CURLOPT_COOKIEJAR      => $this->cookieFile,
            CURLOPT_COOKIEFILE     => $this->cookieFile,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS      => 5,
            CURLOPT_TIMEOUT        => 10,
        ]);
        if ($metodo === 'POST') {
            curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($datos ?? []));
        }
        $raw = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $headerSize = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        curl_close($ch);
        return [
            'status'  => $status,
            'headers' => substr((string) $raw, 0, $headerSize),
            'body'    => substr((string) $raw, $headerSize),
        ];
    }
}

// 1. Preparar BD de pruebas aislada
$pdoRoot = new PDO("mysql:host=$dbHost;port=$dbPort;charset=utf8mb4", $dbUser, $dbPass, [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);
$pdoRoot->exec("DROP DATABASE IF EXISTS `$dbPruebas`");
$pdoRoot->exec("CREATE DATABASE `$dbPruebas` CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci");

exec(sprintf('"%s" --host=%s --port=%d --user=%s %s < "%s"', $mysqlExe, $dbHost, $dbPort, $dbUser, $dbPruebas, $raiz . '\\database\\estructura_final.sql'), $o1, $c1);
if ($c1 !== 0) {
    throw new RuntimeException('Error al cargar estructura_final.sql');
}

putenv("APP_DB_NAME=$dbPruebas");
$_ENV['APP_DB_NAME'] = $dbPruebas;
require_once $raiz . '/app/core/bootstrap.php';
$pdo = Database::conexion();

// Crear empleado, cliente y productos de $100.00 y $1000.00
$pdo->prepare('INSERT INTO usuarios (usuario, nombre, clave_hash, correo, telefono, sexo, rol_id, activo) VALUES (?, ?, ?, ?, ?, ?, ?, 1)')
    ->execute(['emp_prueba', 'Empleado Caja', password_hash('Empleado@123', PASSWORD_DEFAULT), 'emp@tienda.test', '5550001111', 'Masculino', 2]);
$pdo->prepare('INSERT INTO usuarios (usuario, nombre, clave_hash, correo, telefono, sexo, rol_id, activo) VALUES (?, ?, ?, ?, ?, ?, ?, 1)')
    ->execute(['cli_prueba', 'Cliente Comprador', password_hash('Cliente@123', PASSWORD_DEFAULT), 'cli@tienda.test', '5550002222', 'Femenino', 3]);

$pdo->prepare('INSERT INTO productos (cod_barras, nombre, cantidad, proveedores, especificaciones, fecha_caducidad, costo_compra, costo_venta, activo) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1)')
    ->execute(['PROD-100', 'Producto Base Cien Pesos', 100, 'Proveedor Uno', 'Importe exacto $100.00', '2028-12-31', '60.00', '100.00']);
$idProd100 = (int) $pdo->lastInsertId();

$pdo->prepare('INSERT INTO productos (cod_barras, nombre, cantidad, proveedores, especificaciones, fecha_caducidad, costo_compra, costo_venta, activo) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1)')
    ->execute(['PROD-1000', 'Producto Base Mil Pesos', 100, 'Proveedor Uno', 'Importe exacto $1000.00', '2028-12-31', '600.00', '1000.00']);
$idProd1000 = (int) $pdo->lastInsertId();

// 2. Iniciar servidor HTTP PHP para pruebas reales
$descriptores = [
    0 => ['pipe', 'r'],
    1 => ['file', sys_get_temp_dir() . '\\php_rec_stdout.log', 'a'],
    2 => ['file', sys_get_temp_dir() . '\\php_rec_stderr.log', 'a'],
];
$entorno = array_merge($_ENV, getenv(), [
    'APP_DB_HOST' => $dbHost,
    'APP_DB_PORT' => (string) $dbPort,
    'APP_DB_NAME' => $dbPruebas,
    'APP_DB_USER' => $dbUser,
    'APP_DB_PASS' => $dbPass,
]);
$proc = proc_open([$phpExe, '-S', "127.0.0.1:$httpPort", '-t', $raiz], $descriptores, $pipes, $raiz, $entorno);
for ($i = 0; $i < 25; $i++) {
    usleep(150000);
    $fp = @fsockopen('127.0.0.1', $httpPort, $e1, $e2, 1);
    if ($fp) {
        fclose($fp);
        break;
    }
}

try {
    // =========================================================================
    // PRUEBA 1: Cambio de prefijo mientras se escribe y menos de 4 dígitos
    // =========================================================================
    $menosDe4 = PagoServicio::identificarPrefijo('112');
    $p1000 = PagoServicio::identificarPrefijo('1000-1234');
    $p1111 = PagoServicio::identificarPrefijo('1111-1234');
    $p1123 = PagoServicio::identificarPrefijo('1123-1234');
    $pDesc = PagoServicio::identificarPrefijo('9876-1234');

    $okDinamico = $menosDe4['estado'] === 'incompleto' && $menosDe4['banco'] === '' && $menosDe4['porcentaje'] === '0.00'
        && $p1000['banco'] === 'Banorte' && $p1000['porcentaje'] === '0.08'
        && $p1111['banco'] === 'Banco Azteca' && $p1111['porcentaje'] === '0.10'
        && $p1123['banco'] === 'Otro' && $p1123['porcentaje'] === '0.15'
        && $pDesc['estado'] === 'no_reconocido' && $pDesc['banco'] === 'Prefijo no reconocido';

    registrarPrueba(
        'PR.1',
        'Menos de 4 dígitos limpia resultado y cambio de prefijo actualiza banco y recargo',
        $okDinamico,
        "112=>limpio (''), 1000=>Banorte (0.08%), 1111=>Banco Azteca (0.10%), 1123=>Otro (0.15%), 9876=>Prefijo no reconocido"
    );

    // =========================================================================
    // PRUEBA 2: Los 7 prefijos en Ventas y Compras con coincidencia Pantalla / BD / Ticket PDF
    // =========================================================================
    $httpEmp = new ClienteHttpRecargo($baseUrl, 'emp');
    $csrf = $httpEmp->obtenerCsrf('login');
    $httpEmp->post('login.entrar', ['csrf' => $csrf, 'usuario' => 'emp_prueba', 'clave' => 'Empleado@123']);

    $httpCli = new ClienteHttpRecargo($baseUrl, 'cli');
    $csrf = $httpCli->obtenerCsrf('login');
    $httpCli->post('login.entrar', ['csrf' => $csrf, 'usuario' => 'cli_prueba', 'clave' => 'Cliente@123']);

    $casosPrefijos = [
        ['prefijo' => '1000', 'banco' => 'Banorte',          'porcentaje' => '0.08', 'rec100' => '0.08', 'tot100' => '100.08', 'rec1000' => '0.80', 'tot1000' => '1000.80', 'modulo' => 'venta'],
        ['prefijo' => '1100', 'banco' => 'BBVA',             'porcentaje' => '0.08', 'rec100' => '0.08', 'tot100' => '100.08', 'rec1000' => '0.80', 'tot1000' => '1000.80', 'modulo' => 'compra'],
        ['prefijo' => '1110', 'banco' => 'Banamex',          'porcentaje' => '0.08', 'rec100' => '0.08', 'tot100' => '100.08', 'rec1000' => '0.80', 'tot1000' => '1000.80', 'modulo' => 'venta'],
        ['prefijo' => '1111', 'banco' => 'Banco Azteca',     'porcentaje' => '0.10', 'rec100' => '0.10', 'tot100' => '100.10', 'rec1000' => '1.00', 'tot1000' => '1001.00', 'modulo' => 'compra'],
        ['prefijo' => '1112', 'banco' => 'Santander',        'porcentaje' => '0.10', 'rec100' => '0.10', 'tot100' => '100.10', 'rec1000' => '1.00', 'tot1000' => '1001.00', 'modulo' => 'venta'],
        ['prefijo' => '1122', 'banco' => 'American Express', 'porcentaje' => '0.10', 'rec100' => '0.10', 'tot100' => '100.10', 'rec1000' => '1.00', 'tot1000' => '1001.00', 'modulo' => 'compra'],
        ['prefijo' => '1123', 'banco' => 'Otro',             'porcentaje' => '0.15', 'rec100' => '0.15', 'tot100' => '100.15', 'rec1000' => '1.50', 'tot1000' => '1001.50', 'modulo' => 'venta'],
    ];

    foreach ($casosPrefijos as $idx => $c) {
        $pref = $c['prefijo'];
        $ult4 = sprintf('%04d', 2001 + $idx);
        $numTarjeta = "{$pref}-5678-9012-{$ult4}";

        // Comprobar cálculo directo para $100.00 y $1000.00
        $d100 = PagoServicio::calcularDesglose('100.00', 'Tarjeta', $numTarjeta);
        $d1000 = PagoServicio::calcularDesglose('1000.00', 'Tarjeta', $numTarjeta);

        $esVenta = $c['modulo'] === 'venta';
        $clienteHttp = $esVenta ? $httpEmp : $httpCli;
        $rutaBase = $esVenta ? 'ventas' : 'compras';

        $csrf = $clienteHttp->obtenerCsrf($rutaBase);
        $clienteHttp->post("$rutaBase.agregar", ['csrf' => $csrf, 'id' => $idProd100, 'cantidad' => '1']);
        $form = $clienteHttp->obtenerFormularioCobro($rutaBase);

        $rConfirmar = $clienteHttp->post("$rutaBase.confirmar", [
            'csrf'                => $form['csrf'],
            'token_confirmacion'  => $form['token_confirmacion'],
            'total_esperado'      => $c['tot100'],
            'metodo_pago'         => 'Tarjeta',
            'numero_tarjeta'      => $numTarjeta,
            'titular_tarjeta'     => 'USUARIO PRUEBA',
            'vencimiento_tarjeta' => '12/30',
            'cvv_tarjeta'         => '123',
        ]);

        $op = $pdo->query('SELECT * FROM operaciones ORDER BY id DESC LIMIT 1')->fetch();
        $rTicket = $clienteHttp->get('tickets.descargar', ['id' => (int) $op['id']]);

        $coincidePantalla = str_contains($rConfirmar['body'], $c['banco'])
            && str_contains($rConfirmar['body'], '$' . $c['tot100']);
        $coincideBd = $op['tarjeta_banco'] === $c['banco']
            && $op['tarjeta_ultimos4'] === $ult4
            && $op['subtotal_productos'] === '100.00'
            && $op['recargo_porcentaje'] === $c['porcentaje']
            && $op['recargo_importe'] === $c['rec100']
            && $op['total'] === $c['tot100'];
        $coincidePdf = str_starts_with($rTicket['body'], '%PDF-1.4')
            && str_contains($rTicket['body'], $c['banco'])
            && str_contains($rTicket['body'], '**** ' . $ult4)
            && str_contains($rTicket['body'], $c['porcentaje'] . ' %')
            && str_contains($rTicket['body'], '$' . $c['rec100'])
            && str_contains($rTicket['body'], '$' . $c['tot100']);

        $okPrefijo = $d100['importe_recargo'] === $c['rec100']
            && $d1000['importe_recargo'] === $c['rec1000']
            && $coincidePantalla && $coincideBd && $coincidePdf;

        registrarPrueba(
            'PR.2.' . ($idx + 1),
            "Prefijo {$pref} ({$c['banco']} - {$c['porcentaje']}%) en " . ucfirst($c['modulo']),
            $okPrefijo,
            "Base=$100.00 | Recargo=\${$op['recargo_importe']} (en $1000=>\${$d1000['importe_recargo']}) | Total=\${$op['total']} | PDF y BD coinciden"
        );
    }

    // =========================================================================
    // PRUEBA 3: Prefijo desconocido muestra «Prefijo no reconocido» e impide confirmar
    // =========================================================================
    $csrf = $httpCli->obtenerCsrf('compras');
    $httpCli->post('compras.agregar', ['csrf' => $csrf, 'id' => $idProd100, 'cantidad' => '1']);
    $formRechazo = $httpCli->obtenerFormularioCobro('compras');
    $opsAntes = (int) $pdo->query('SELECT COUNT(*) FROM operaciones')->fetchColumn();

    $rNoReconocido = $httpCli->post('compras.confirmar', [
        'csrf'               => $formRechazo['csrf'],
        'token_confirmacion' => $formRechazo['token_confirmacion'],
        'total_esperado'     => '100.00',
        'metodo_pago'        => 'Tarjeta',
        'numero_tarjeta'     => '9999-1111-2222-3333',
    ]);
    $opsDespues = (int) $pdo->query('SELECT COUNT(*) FROM operaciones')->fetchColumn();

    $okRechazo = $rNoReconocido['status'] === 422
        && str_contains($rNoReconocido['body'], 'Prefijo no reconocido')
        && $opsAntes === $opsDespues;

    registrarPrueba(
        'PR.3',
        'Prefijo desconocido (9999-1111-2222-3333) muestra «Prefijo no reconocido» e impide confirmar',
        $okRechazo,
        "HTTP {$rNoReconocido['status']} con leyenda «Prefijo no reconocido» y 0 operaciones registradas"
    );

    // =========================================================================
    // PRUEBA 4: Cambio de Tarjeta a Efectivo (recargo 0.00 y validación de cambio)
    // =========================================================================
    $csrf = $httpEmp->obtenerCsrf('ventas');
    $httpEmp->post('ventas.agregar', ['csrf' => $csrf, 'id' => $idProd100, 'cantidad' => '1']);
    $formEf = $httpEmp->obtenerFormularioCobro('ventas');

    // Aun si en el formulario quedó escrito un número de tarjeta con prefijo 1123, al elegir Efectivo el recargo es 0.00
    $rVentaEfectivo = $httpEmp->post('ventas.confirmar', [
        'csrf'               => $formEf['csrf'],
        'token_confirmacion' => $formEf['token_confirmacion'],
        'total_esperado'     => '100.00',
        'metodo_pago'        => 'Efectivo',
        'monto_recibido'     => '150.00',
        'numero_tarjeta'     => '1123-0000-0000-9999',
    ]);
    $opEf = $pdo->query('SELECT * FROM operaciones ORDER BY id DESC LIMIT 1')->fetch();
    $rTicketEf = $httpEmp->get('tickets.descargar', ['id' => (int) $opEf['id']]);

    $okEfectivo = $opEf['metodo_pago'] === 'Efectivo'
        && $opEf['subtotal_productos'] === '100.00'
        && $opEf['recargo_porcentaje'] === '0.00'
        && $opEf['recargo_importe'] === '0.00'
        && $opEf['total'] === '100.00'
        && $opEf['monto_recibido'] === '150.00'
        && $opEf['cambio'] === '50.00'
        && $opEf['tarjeta_banco'] === null
        && str_contains($rTicketEf['body'], '0.00 %')
        && str_contains($rTicketEf['body'], '$50.00');

    registrarPrueba(
        'PR.4',
        'Cambio de Tarjeta a Efectivo aplica recargo cero ($0.00) y conserva cálculo de cambio',
        $okEfectivo,
        "Efectivo: Subtotal=\$100.00, Recargo=\$0.00 (0.00%), Total=\$100.00, Recibido=\$150.00, Cambio=\$50.00"
    );
} finally {
    if (is_resource($proc)) {
        proc_terminate($proc);
        proc_close($proc);
    }
    $pdoRoot->exec("DROP DATABASE IF EXISTS `$dbPruebas`");
}

$fallos = array_filter($resultados, fn($r) => !$r['exito']);
echo "\nTotal pruebas ejecutadas: " . count($resultados) . " | Fallos: " . count($fallos) . "\n";
exit(empty($fallos) ? 0 : 1);
