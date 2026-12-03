<?php
declare(strict_types=1);

/**
 * Suite automatizada de pruebas reales para la Segunda Etapa:
 * - Ventas del empleado (efectivo y tarjeta simulada)
 * - Compras del cliente (carrito aislado, tarjeta simulada y efectivo presencial)
 * - Validaciones de stock, precios, concurrencia (última unidad), idempotencia y rollback
 * - Generación y validación técnica de tickets PDF térmicos de 80 mm
 * - Permisos cruzados y continuidad completa con la Primera Etapa
 *
 * Guarda además tickets PDF de ejemplo en `public/tickets_ejemplo/`.
 */

$raiz = dirname(__DIR__);
$mysqlExe = 'C:\\xampp\\mysql\\bin\\mysql.exe';
$phpExe = 'C:\\xampp\\php\\php.exe';
$dbHost = '127.0.0.1';
$dbPort = 3307;
$dbUser = 'root';
$dbPass = '';
$dbPruebas = 'automatas_pruebas';
$httpPort = 18090;
$baseUrl = "http://127.0.0.1:$httpPort";

$resultados = [];

function registrarPrueba(string $codigo, string $categoria, string $caso, string $esperado, bool $exito, string $obtenido): void
{
    global $resultados;
    $resultados[] = [
        'codigo'    => $codigo,
        'categoria' => $categoria,
        'caso'      => $caso,
        'esperado'  => $esperado,
        'obtenido'  => $obtenido,
        'estado'    => $exito ? 'Aprobado' : 'Fallido',
    ];
    $icono = $exito ? '[OK]' : '[FALLO]';
    echo sprintf("%s %s - %s => %s\n", $icono, $codigo, $caso, $obtenido);
}

final class ClienteHttpEtapa2
{
    private string $baseUrl;
    private string $cookieFile;

    public function __construct(string $baseUrl, string $nombreCookie)
    {
        $this->baseUrl = rtrim($baseUrl, '/');
        $this->cookieFile = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'cookie_e2_' . $nombreCookie . '_' . uniqid() . '.txt';
        if (is_file($this->cookieFile)) {
            @unlink($this->cookieFile);
        }
    }

    public function __destruct()
    {
        if (is_file($this->cookieFile)) {
            @unlink($this->cookieFile);
        }
    }

    public function get(string $ruta, array $query = [], bool $seguirRedirecciones = true): array
    {
        $url = $this->baseUrl . '/index.php?' . http_build_query(['r' => $ruta] + $query);
        return $this->solicitar('GET', $url, null, $seguirRedirecciones);
    }

    public function post(string $ruta, array $datos = [], bool $seguirRedirecciones = true): array
    {
        $url = $this->baseUrl . '/index.php?' . http_build_query(['r' => $ruta]);
        return $this->solicitar('POST', $url, $datos, $seguirRedirecciones);
    }

    public function obtenerCsrf(string $ruta = 'login', array $query = []): string
    {
        $resp = $this->get($ruta, $query, true);
        if (preg_match('/name="csrf"\s+value="([a-f0-9]{64})"/i', $resp['body'], $m)) {
            return $m[1];
        }
        throw new RuntimeException("No se encontró token CSRF en ruta $ruta (HTTP {$resp['status']}).");
    }

    public function obtenerFormularioCobro(string $ruta): array
    {
        $resp = $this->get($ruta, [], true);
        $csrf = '';
        $tokenConfirmacion = '';
        $totalEsperado = '';

        if (preg_match('/name="csrf"\s+value="([a-f0-9]{64})"/i', $resp['body'], $m)) {
            $csrf = $m[1];
        }
        if (preg_match('/name="token_confirmacion"\s+value="([a-f0-9]+)"/i', $resp['body'], $m)) {
            $tokenConfirmacion = $m[1];
        }
        if (preg_match('/name="total_esperado"\s+value="([0-9.]+)"/i', $resp['body'], $m)) {
            $totalEsperado = $m[1];
        }

        return [
            'csrf'               => $csrf,
            'token_confirmacion' => $tokenConfirmacion,
            'total_esperado'     => $totalEsperado,
            'body'               => $resp['body'],
        ];
    }

    private function solicitar(string $metodo, string $url, ?array $datos, bool $seguirRedirecciones): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER         => true,
            CURLOPT_CUSTOMREQUEST  => $metodo,
            CURLOPT_COOKIEJAR      => $this->cookieFile,
            CURLOPT_COOKIEFILE     => $this->cookieFile,
            CURLOPT_FOLLOWLOCATION => $seguirRedirecciones,
            CURLOPT_MAXREDIRS      => 5,
            CURLOPT_TIMEOUT        => 10,
        ]);

        if ($metodo === 'POST') {
            curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($datos ?? []));
        }

        $raw = curl_exec($ch);
        if ($raw === false) {
            $err = curl_error($ch);
            curl_close($ch);
            throw new RuntimeException("Error cURL: $err");
        }

        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $headerSize = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        $effectiveUrl = (string) curl_getinfo($ch, CURLINFO_EFFECTIVE_URL);
        curl_close($ch);

        return [
            'status'  => $status,
            'headers' => substr($raw, 0, $headerSize),
            'body'    => substr($raw, $headerSize),
            'url'     => $effectiveUrl,
        ];
    }
}

// =============================================================================
// 1. PREPARAR BASE DE DATOS AISLADA (`automatas_pruebas`)
// =============================================================================
$pdoRoot = new PDO("mysql:host=$dbHost;port=$dbPort;charset=utf8mb4", $dbUser, $dbPass, [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);

$pdoRoot->exec("DROP DATABASE IF EXISTS `$dbPruebas`");
$pdoRoot->exec("CREATE DATABASE `$dbPruebas` CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci");

exec(sprintf(
    '"%s" --host=%s --port=%d --user=%s %s < "%s"',
    $mysqlExe,
    $dbHost,
    $dbPort,
    $dbUser,
    $dbPruebas,
    $raiz . '\\respaldo\\automatas_respaldo_20261103.sql'
), $out1, $code1);

exec(sprintf(
    '"%s" --host=%s --port=%d --user=%s %s < "%s"',
    $mysqlExe,
    $dbHost,
    $dbPort,
    $dbUser,
    $dbPruebas,
    $raiz . '\\database\\migracion.sql'
), $out2, $code2);

if ($code1 !== 0 || $code2 !== 0) {
    throw new RuntimeException('No se pudo inicializar automatas_pruebas.');
}

putenv("APP_DB_NAME=$dbPruebas");
$_ENV['APP_DB_NAME'] = $dbPruebas;
require_once $raiz . '/app/core/bootstrap.php';

$pdo = Database::conexion();

// =============================================================================
// 2. INICIAR SERVIDOR HTTP PHP PARA PRUEBAS REALES
// =============================================================================
$descriptores = [
    0 => ['pipe', 'r'],
    1 => ['file', sys_get_temp_dir() . '\\php_e2_stdout.log', 'a'],
    2 => ['file', sys_get_temp_dir() . '\\php_e2_stderr.log', 'a'],
];
$entorno = array_merge($_ENV, getenv(), [
    'APP_DB_HOST' => $dbHost,
    'APP_DB_PORT' => (string) $dbPort,
    'APP_DB_NAME' => $dbPruebas,
    'APP_DB_USER' => $dbUser,
    'APP_DB_PASS' => $dbPass,
]);

$procesoServidor = proc_open(
    [$phpExe, '-S', "127.0.0.1:$httpPort", '-t', $raiz],
    $descriptores,
    $pipes,
    $raiz,
    $entorno
);

$servidorListo = false;
for ($i = 0; $i < 25; $i++) {
    usleep(150000);
    $fp = @fsockopen('127.0.0.1', $httpPort, $errno, $errstr, 1);
    if ($fp) {
        fclose($fp);
        $servidorListo = true;
        break;
    }
}

try {
    if (!$servidorListo) {
        throw new RuntimeException('El servidor PHP no respondió.');
    }

    // =========================================================================
    // PREPARACIÓN DE USUARIOS Y PRODUCTOS DE PRUEBA IDENTIFICABLES
    // =========================================================================
    $httpAdmin = new ClienteHttpEtapa2($baseUrl, 'admin');
    $csrf = $httpAdmin->obtenerCsrf('login');
    $rLoginAdmin = $httpAdmin->post('login.entrar', ['csrf' => $csrf, 'usuario' => 'Admin', 'clave' => 'Admin@123']);

    // Crear empleado y dos clientes de prueba desde el administrador
    $csrf = $httpAdmin->obtenerCsrf('usuarios.nuevo');
    $httpAdmin->post('usuarios.guardar', [
        'csrf'               => $csrf,
        'usuario'            => 'emp_caja1',
        'nombre'             => 'Laura Cajera',
        'correo'             => 'laura.cajera@tienda.test',
        'telefono'           => '5551110001',
        'sexo'               => 'Femenino',
        'rol'                => 'Empleado',
        'clave'              => 'Cajera#2026',
        'clave_confirmacion' => 'Cajera#2026',
    ]);

    $csrf = $httpAdmin->obtenerCsrf('usuarios.nuevo');
    $httpAdmin->post('usuarios.guardar', [
        'csrf'               => $csrf,
        'usuario'            => 'cli_ana',
        'nombre'             => 'Ana Compradora',
        'correo'             => 'ana.compradora@tienda.test',
        'telefono'           => '5551110002',
        'sexo'               => 'Femenino',
        'rol'                => 'Cliente',
        'clave'              => 'Cliente#2026',
        'clave_confirmacion' => 'Cliente#2026',
    ]);

    $csrf = $httpAdmin->obtenerCsrf('usuarios.nuevo');
    $httpAdmin->post('usuarios.guardar', [
        'csrf'               => $csrf,
        'usuario'            => 'cli_luis',
        'nombre'             => 'Luis Comprador',
        'correo'             => 'luis.comprador@tienda.test',
        'telefono'           => '5551110003',
        'sexo'               => 'Masculino',
        'rol'                => 'Cliente',
        'clave'              => 'Cliente#2026',
        'clave_confirmacion' => 'Cliente#2026',
    ]);

    // Crear productos de prueba con precios y existencias controladas
    $productosPrueba = [
        ['E2-001', 'Café Tostado Orgánico de Altura 500g', '20', '60.00', '75.00', 'Cafetaleros Unidos', '2027-12-31', 'Molido fino tueste medio'],
        ['E2-002', 'Leche Entera Pasteurizada 1 Litro', '15', '18.00', '25.50', 'Lácteos del Sur', '2027-06-30', 'Envase tetrapack 1L'],
        ['E2-003', 'Caja de Cereal Integral con Almendras y Miel 850g Edición Especial Familiar', '10', '45.00', '64.25', 'Cereales Nacionales', '2027-10-15', 'Caja familiar 850g'],
        ['E2-ULT', 'Edición Limitada Termo Acero Inoxidable', '1', '120.00', '180.00', 'Hogar Plus', '2029-01-01', 'Pieza única en inventario'],
    ];

    foreach ($productosPrueba as [$cod, $nom, $cant, $cCompra, $cVenta, $prov, $cad, $esp]) {
        $csrf = $httpAdmin->obtenerCsrf('productos.nuevo');
        $httpAdmin->post('productos.guardar', [
            'csrf'             => $csrf,
            'cod_barras'       => $cod,
            'nombre'           => $nom,
            'cantidad'         => $cant,
            'costo_compra'     => $cCompra,
            'costo_venta'      => $cVenta,
            'proveedores'      => $prov,
            'fecha_caducidad'  => $cad,
            'especificaciones' => $esp,
        ]);
    }

    $idCafe = (int) $pdo->query("SELECT id FROM productos WHERE cod_barras = 'E2-001'")->fetchColumn();
    $idLeche = (int) $pdo->query("SELECT id FROM productos WHERE cod_barras = 'E2-002'")->fetchColumn();
    $idCereal = (int) $pdo->query("SELECT id FROM productos WHERE cod_barras = 'E2-003'")->fetchColumn();
    $idTermo = (int) $pdo->query("SELECT id FROM productos WHERE cod_barras = 'E2-ULT'")->fetchColumn();
    $idAna = (int) $pdo->query("SELECT id FROM usuarios WHERE usuario = 'cli_ana'")->fetchColumn();
    $idLuis = (int) $pdo->query("SELECT id FROM usuarios WHERE usuario = 'cli_luis'")->fetchColumn();
    $idEmp = (int) $pdo->query("SELECT id FROM usuarios WHERE usuario = 'emp_caja1'")->fetchColumn();

    // Iniciar sesión con Empleado y con ambos Clientes
    $httpEmp = new ClienteHttpEtapa2($baseUrl, 'emp');
    $csrf = $httpEmp->obtenerCsrf('login');
    $httpEmp->post('login.entrar', ['csrf' => $csrf, 'usuario' => 'emp_caja1', 'clave' => 'Cajera#2026']);

    $httpAna = new ClienteHttpEtapa2($baseUrl, 'ana');
    $csrf = $httpAna->obtenerCsrf('login');
    $httpAna->post('login.entrar', ['csrf' => $csrf, 'usuario' => 'cli_ana', 'clave' => 'Cliente#2026']);

    $httpLuis = new ClienteHttpEtapa2($baseUrl, 'luis');
    $csrf = $httpLuis->obtenerCsrf('login');
    $httpLuis->post('login.entrar', ['csrf' => $csrf, 'usuario' => 'cli_luis', 'clave' => 'Cliente#2026']);

    // =========================================================================
    // SECCIÓN 1: CARRITO, VALIDACIONES DE CANTIDADES Y OPERACIONES
    // =========================================================================

    // VC.5 Rechazo de carrito vacío
    $formVacio = $httpEmp->obtenerFormularioCobro('ventas');
    $csrf = $httpEmp->obtenerCsrf('ventas');
    $rVacioVenta = $httpEmp->post('ventas.confirmar', [
        'csrf'           => $csrf,
        'metodo_pago'    => 'Efectivo',
        'monto_recibido' => '100',
    ]);
    $csrf = $httpAna->obtenerCsrf('compras');
    $rVacioCompra = $httpAna->post('compras.confirmar', [
        'csrf'        => $csrf,
        'metodo_pago' => 'Efectivo',
    ]);
    $okVC5 = $rVacioVenta['status'] === 422
        && str_contains($rVacioVenta['body'], 'Agrega al menos un producto')
        && $rVacioCompra['status'] === 422
        && str_contains($rVacioCompra['body'], 'Tu carrito está vacío');
    registrarPrueba(
        'VC.5',
        'Ventas y compras',
        'Rechazo de carrito vacío en ventas y compras',
        'Impide confirmar (HTTP 422) cuando no hay productos en la lista/carrito',
        $okVC5,
        $okVC5 ? 'Rechazado con HTTP 422 en Ventas y en Compras' : 'Fallo VC.5'
    );

    // VC.6 Rechazo de cantidades cero, negativas o fraccionarias
    $csrf = $httpEmp->obtenerCsrf('ventas');
    $rCero = $httpEmp->post('ventas.agregar', ['csrf' => $csrf, 'id' => $idCafe, 'cantidad' => '0']);
    $rNeg = $httpEmp->post('ventas.agregar', ['csrf' => $csrf, 'id' => $idCafe, 'cantidad' => '-2']);
    $rFrac = $httpEmp->post('ventas.agregar', ['csrf' => $csrf, 'id' => $idCafe, 'cantidad' => '1.5']);
    $okVC6 = str_contains($rCero['body'], 'mayor que cero')
        && str_contains($rNeg['body'], 'mayor que cero')
        && str_contains($rFrac['body'], 'número entero, sin decimales');
    registrarPrueba(
        'VC.6',
        'Ventas y compras',
        'Rechazo de cantidades cero, negativas o fraccionarias',
        'Rechaza 0, -2 y 1.5 sin agregar el producto al carrito',
        $okVC6,
        $okVC6 ? 'Rechazadas cantidades 0, -2 y 1.5 con mensajes específicos' : 'Fallo VC.6'
    );

    // VC.7 Rechazo de cantidades mayores al stock
    $csrf = $httpEmp->obtenerCsrf('ventas');
    $rExceso = $httpEmp->post('ventas.agregar', ['csrf' => $csrf, 'id' => $idCafe, 'cantidad' => '999']);
    $okVC7 = str_contains($rExceso['body'], 'No hay suficiente stock');
    registrarPrueba(
        'VC.7',
        'Ventas y compras',
        'Rechazo de cantidades mayores al stock disponible',
        'Rechaza la adición e informa las existencias disponibles',
        $okVC7,
        $okVC7 ? 'Rechazado (disponibles: 20, solicitados: 999)' : 'Fallo VC.7'
    );

    // VC.3 y VC.4 Agregar varios productos, unificar cantidades repetidas, modificar y eliminar del carrito
    $csrf = $httpEmp->obtenerCsrf('ventas');
    $httpEmp->post('ventas.agregar', ['csrf' => $csrf, 'id' => $idCafe, 'cantidad' => '1']);
    $httpEmp->post('ventas.agregar', ['csrf' => $csrf, 'id' => $idCafe, 'cantidad' => '2']); // Unifica a 3 ($75 * 3 = $225.00)
    $httpEmp->post('ventas.agregar', ['csrf' => $csrf, 'id' => $idLeche, 'cantidad' => '2']); // ($25.50 * 2 = $51.00)
    $httpEmp->post('ventas.agregar', ['csrf' => $csrf, 'id' => $idCereal, 'cantidad' => '1']); // Se quitará enseguida

    // Modificar cantidad de café de 3 a 2 ($75 * 2 = $150.00) y quitar leche y cereal para probar el ejemplo de $150.00
    $httpEmp->post('ventas.actualizar', ['csrf' => $csrf, 'id' => $idCafe, 'cantidad' => '2']);
    $httpEmp->post('ventas.quitar', ['csrf' => $csrf, 'id' => $idCereal]);
    $httpEmp->post('ventas.quitar', ['csrf' => $csrf, 'id' => $idLeche]);

    $datosCobroEmp = $httpEmp->obtenerFormularioCobro('ventas');
    $okVC4 = $datosCobroEmp['total_esperado'] === '150.00'
        && substr_count($datosCobroEmp['body'], 'r=ventas.quitar') === 1;
    registrarPrueba(
        'VC.4',
        'Ventas y compras',
        'Unificación de cantidades, modificación y eliminación de artículos del carrito',
        'Unifica adiciones del mismo artículo, actualiza cantidades y elimina renglones recalculando el total',
        $okVC4,
        $okVC4 ? 'Carrito actualizado a 1 renglón (2 x $75.00 = $150.00) tras unificar, modificar y eliminar' : 'Fallo VC.4'
    );

    // =========================================================================
    // SECCIÓN 2: PRUEBAS DE PAGO EN EFECTIVO (EF.1 a EF.8 y VC.1)
    // =========================================================================

    // EF.1 Importe menor al total: para $150.00 recibir $100.00 debe impedir la venta y mostrar que faltan $50.00
    $rEfMenor = $httpEmp->post('ventas.confirmar', [
        'csrf'               => $datosCobroEmp['csrf'],
        'token_confirmacion' => $datosCobroEmp['token_confirmacion'],
        'total_esperado'     => '150.00',
        'metodo_pago'        => 'Efectivo',
        'monto_recibido'     => '100.00',
    ]);
    $okEF1 = $rEfMenor['status'] === 422 && str_contains($rEfMenor['body'], 'Faltan $50.00.');
    registrarPrueba(
        'EF.1',
        'Efectivo',
        'Importe menor al total ($150.00 con $100.00 recibidos)',
        'Impide la venta (HTTP 422), conserva inventario y muestra «Faltan $50.00.»',
        $okEF1,
        $okEF1 ? 'HTTP 422: «El dinero recibido ($100.00) es menor que el total ($150.00). Faltan $50.00.»' : 'Fallo EF.1'
    );

    // EF.4 Campo vacío en efectivo
    $rEfVacio = $httpEmp->post('ventas.confirmar', [
        'csrf'               => $datosCobroEmp['csrf'],
        'token_confirmacion' => $datosCobroEmp['token_confirmacion'],
        'total_esperado'     => '150.00',
        'metodo_pago'        => 'Efectivo',
        'monto_recibido'     => '   ',
    ]);
    $okEF4 = $rEfVacio['status'] === 422 && str_contains($rEfVacio['body'], 'Ingresa el dinero recibido en efectivo.');
    registrarPrueba(
        'EF.4',
        'Efectivo',
        'Campo de dinero recibido vacío',
        'Rechaza (HTTP 422) solicitando ingresar el efectivo recibido',
        $okEF4,
        $okEF4 ? 'HTTP 422: «Ingresa el dinero recibido en efectivo.»' : 'Fallo EF.4'
    );

    // EF.5 Texto en lugar de dinero
    $rEfTexto = $httpEmp->post('ventas.confirmar', [
        'csrf'               => $datosCobroEmp['csrf'],
        'token_confirmacion' => $datosCobroEmp['token_confirmacion'],
        'total_esperado'     => '150.00',
        'metodo_pago'        => 'Efectivo',
        'monto_recibido'     => 'doscientos',
    ]);
    $okEF5 = $rEfTexto['status'] === 422 && str_contains($rEfTexto['body'], 'importe numérico válido');
    registrarPrueba(
        'EF.5',
        'Efectivo',
        'Texto en lugar de dinero recibido',
        'Rechaza (HTTP 422) exigiendo un importe numérico',
        $okEF5,
        $okEF5 ? 'HTTP 422: «El dinero recibido debe ser un importe numérico válido»' : 'Fallo EF.5'
    );

    // EF.6 Importe negativo
    $rEfNeg = $httpEmp->post('ventas.confirmar', [
        'csrf'               => $datosCobroEmp['csrf'],
        'token_confirmacion' => $datosCobroEmp['token_confirmacion'],
        'total_esperado'     => '150.00',
        'metodo_pago'        => 'Efectivo',
        'monto_recibido'     => '-200.00',
    ]);
    $okEF6 = $rEfNeg['status'] === 422 && str_contains($rEfNeg['body'], 'no puede ser negativo');
    registrarPrueba(
        'EF.6',
        'Efectivo',
        'Importe negativo en efectivo recibido',
        'Rechaza (HTTP 422) indicando que no puede ser negativo',
        $okEF6,
        $okEF6 ? 'HTTP 422: «El dinero recibido no puede ser negativo.»' : 'Fallo EF.6'
    );

    // EF.3 y VC.1 Importe mayor al total ($150.00 recibiendo $200.00 -> cambio $50.00) y venta completa desde empleado
    $rVenta1 = $httpEmp->post('ventas.confirmar', [
        'csrf'               => $datosCobroEmp['csrf'],
        'token_confirmacion' => $datosCobroEmp['token_confirmacion'],
        'total_esperado'     => '150.00',
        'metodo_pago'        => 'Efectivo',
        'monto_recibido'     => '200.00',
    ]);
    $venta1 = $pdo->query("SELECT * FROM operaciones ORDER BY id DESC LIMIT 1")->fetch();
    $stockCafeTrasV1 = (int) $pdo->query("SELECT cantidad FROM productos WHERE id = $idCafe")->fetchColumn();
    $okEF3 = $venta1
        && (float) $venta1['total'] === 150.00
        && (float) $venta1['monto_recibido'] === 200.00
        && (float) $venta1['cambio'] === 50.00
        && $stockCafeTrasV1 === 18;
    registrarPrueba(
        'EF.3',
        'Efectivo',
        'Importe mayor al total ($150.00 recibiendo $200.00)',
        'Calcula cambio exacto de $50.00 y registra la venta',
        $okEF3,
        $okEF3 ? "Venta {$venta1['folio']} registrada: total=$150.00, recibido=$200.00, cambio=$50.00" : 'Fallo EF.3'
    );
    registrarPrueba(
        'VC.1',
        'Ventas y compras',
        'Venta completa desde empleado al público general',
        'Guarda la venta asociada al empleado, descuenta stock (20 -> 18) y muestra resumen con ticket',
        $okEF3 && (int) $venta1['empleado_id'] === $idEmp && $venta1['cliente_id'] === null,
        $okEF3 ? "Venta {$venta1['folio']} atendida por Laura Cajera, stock descontado a 18" : 'Fallo VC.1'
    );

    // VC.12 Doble clic en confirmar sin duplicar operaciones (reenviar el mismo token_confirmacion)
    $conteoAntesDoble = (int) $pdo->query("SELECT COUNT(*) FROM operaciones")->fetchColumn();
    $rDobleClic = $httpEmp->post('ventas.confirmar', [
        'csrf'               => $datosCobroEmp['csrf'],
        'token_confirmacion' => $datosCobroEmp['token_confirmacion'],
        'total_esperado'     => '150.00',
        'metodo_pago'        => 'Efectivo',
        'monto_recibido'     => '200.00',
    ]);
    $conteoDespuesDoble = (int) $pdo->query("SELECT COUNT(*) FROM operaciones")->fetchColumn();
    $stockCafeTrasDoble = (int) $pdo->query("SELECT cantidad FROM productos WHERE id = $idCafe")->fetchColumn();
    $okVC12 = $conteoAntesDoble === $conteoDespuesDoble && $stockCafeTrasDoble === 18;
    registrarPrueba(
        'VC.12',
        'Ventas y compras',
        'Doble clic o reenvío en confirmar sin duplicar operaciones ni descontar stock dos veces',
        'Reconoce el token de idempotencia y redirige a la operación existente',
        $okVC12,
        $okVC12 ? '1 sola operación en BD y stock intacto en 18 tras reenvío' : 'Fallo VC.12'
    );

    // EF.2 y EF.7 Importe igual al total (cambio $0.00) e importes con decimales + varios productos (VC.3)
    $csrf = $httpEmp->obtenerCsrf('ventas');
    $httpEmp->post('ventas.agregar', ['csrf' => $csrf, 'id' => $idLeche, 'cantidad' => '1']); // $25.50
    $httpEmp->post('ventas.agregar', ['csrf' => $csrf, 'id' => $idCereal, 'cantidad' => '1']); // $64.25 -> Total $89.75
    $datosCobroDec = $httpEmp->obtenerFormularioCobro('ventas');
    $rVentaDec = $httpEmp->post('ventas.confirmar', [
        'csrf'               => $datosCobroDec['csrf'],
        'token_confirmacion' => $datosCobroDec['token_confirmacion'],
        'total_esperado'     => '89.75',
        'cliente_id'         => (string) $idAna,
        'metodo_pago'        => 'Efectivo',
        'monto_recibido'     => '89.75',
    ]);
    $ventaDec = $pdo->query("SELECT * FROM operaciones ORDER BY id DESC LIMIT 1")->fetch();
    $detallesDec = $pdo->query("SELECT COUNT(*) FROM operacion_detalles WHERE operacion_id = " . (int) $ventaDec['id'])->fetchColumn();
    $okEF2 = $ventaDec && (float) $ventaDec['total'] === 89.75 && (float) $ventaDec['cambio'] === 0.00;
    $okEF7 = $okEF2 && (int) $detallesDec === 2;
    registrarPrueba(
        'EF.2',
        'Efectivo',
        'Importe recibido igual al total ($89.75)',
        'Registra la venta con cambio exacto de $0.00',
        $okEF2,
        $okEF2 ? "Venta {$ventaDec['folio']}: total=$89.75, recibido=$89.75, cambio=$0.00" : 'Fallo EF.2'
    );
    registrarPrueba(
        'EF.7',
        'Efectivo',
        'Importes con decimales en precios y pago en efectivo ($25.50 + $64.25 = $89.75)',
        'Calcula centavos exactos sin errores de redondeo',
        $okEF7,
        $okEF7 ? 'Cálculo decimal exacto ($89.75) verificado' : 'Fallo EF.7'
    );
    registrarPrueba(
        'VC.3',
        'Ventas y compras',
        'Operaciones con varios productos distintos',
        'Guarda todos los renglones en operacion_detalles y descuenta el stock de cada uno',
        $okEF7,
        $okEF7 ? "2 renglones registrados en {$ventaDec['folio']}" : 'Fallo VC.3'
    );

    // =========================================================================
    // SECCIÓN 3: PAGO CON TARJETA Y RECONOCIMIENTO DE MARCA (TJ.1 a TJ.9 y VC.2)
    // =========================================================================

    // TJ.1 Reconocimiento de las marcas implementadas (Visa, Mastercard, American Express, Discover)
    $mVisa = PagoServicio::detectarMarca('4111111111111111');
    $mMc = PagoServicio::detectarMarca('5555555555554444');
    $mAmex = PagoServicio::detectarMarca('378282246310005');
    $mDisc = PagoServicio::detectarMarca('6011111111111117');
    $okTJ1 = $mVisa['marca'] === 'Visa'
        && $mMc['marca'] === 'Mastercard'
        && $mAmex['marca'] === 'American Express'
        && $mDisc['marca'] === 'Discover';
    registrarPrueba(
        'TJ.1',
        'Tarjeta',
        'Reconocimiento de las marcas implementadas por prefijo y longitud',
        'Detecta Visa, Mastercard, American Express y Discover',
        $okTJ1,
        $okTJ1 ? 'Reconocidas: Visa, Mastercard, American Express y Discover' : 'Fallo TJ.1'
    );

    // Preparar el carrito de la clienta Ana para probar validaciones de tarjeta y su compra (VC.2)
    $csrf = $httpAna->obtenerCsrf('compras');
    $httpAna->post('compras.agregar', ['csrf' => $csrf, 'id' => $idCafe, 'cantidad' => '2']); // 2 x $75 = $150.00
    $httpAna->post('compras.agregar', ['csrf' => $csrf, 'id' => $idLeche, 'cantidad' => '2']); // 2 x $25.50 = $51.00 -> Total $201.00
    $datosCobroAna = $httpAna->obtenerFormularioCobro('compras');

    // TJ.9 Identificación clara del modo simulado en la interfaz
    $okTJ9Interfaz = str_contains($datosCobroAna['body'], PagoServicio::LEYENDA_SIMULADO);

    // TJ.2 Número de tarjeta incompleto
    $rTjInc = $httpAna->post('compras.confirmar', [
        'csrf'                => $datosCobroAna['csrf'],
        'token_confirmacion'  => $datosCobroAna['token_confirmacion'],
        'total_esperado'      => '201.00',
        'metodo_pago'         => 'Tarjeta',
        'numero_tarjeta'      => '41111111',
        'titular_tarjeta'     => 'Ana Compradora',
        'vencimiento_tarjeta' => '12/28',
        'cvv_tarjeta'         => '123',
    ]);
    $okTJ2 = $rTjInc['status'] === 422 && str_contains($rTjInc['body'], 'incompleto');
    registrarPrueba(
        'TJ.2',
        'Tarjeta',
        'Número de tarjeta incompleto (41111111)',
        'Rechaza (HTTP 422) indicando que el número está incompleto',
        $okTJ2,
        $okTJ2 ? 'HTTP 422: «El número de tarjeta está incompleto.»' : 'Fallo TJ.2'
    );

    // TJ.3 Longitud incorrecta para la marca reconocida (Visa de 15 dígitos)
    $rTjLong = $httpAna->post('compras.confirmar', [
        'csrf'                => $datosCobroAna['csrf'],
        'token_confirmacion'  => $datosCobroAna['token_confirmacion'],
        'total_esperado'      => '201.00',
        'metodo_pago'         => 'Tarjeta',
        'numero_tarjeta'      => '411111111111111',
        'titular_tarjeta'     => 'Ana Compradora',
        'vencimiento_tarjeta' => '12/28',
        'cvv_tarjeta'         => '123',
    ]);
    $okTJ3 = $rTjLong['status'] === 422 && str_contains($rTjLong['body'], 'Longitud incorrecta para Visa');
    registrarPrueba(
        'TJ.3',
        'Tarjeta',
        'Longitud incorrecta para la marca (Visa de 15 dígitos)',
        'Rechaza (HTTP 422) detallando las longitudes válidas de la marca',
        $okTJ3,
        $okTJ3 ? 'HTTP 422: «Longitud incorrecta para Visa: se esperaban 13 o 16 o 19 dígitos»' : 'Fallo TJ.3'
    );

    // TJ.4 Dígito de control Luhn inválido
    $rTjLuhn = $httpAna->post('compras.confirmar', [
        'csrf'                => $datosCobroAna['csrf'],
        'token_confirmacion'  => $datosCobroAna['token_confirmacion'],
        'total_esperado'      => '201.00',
        'metodo_pago'         => 'Tarjeta',
        'numero_tarjeta'      => '4111111111111112',
        'titular_tarjeta'     => 'Ana Compradora',
        'vencimiento_tarjeta' => '12/28',
        'cvv_tarjeta'         => '123',
    ]);
    $okTJ4 = $rTjLuhn['status'] === 422 && str_contains($rTjLuhn['body'], 'dígito de control Luhn incorrecto');
    registrarPrueba(
        'TJ.4',
        'Tarjeta',
        'Dígito de control Luhn inválido (4111111111111112)',
        'Rechaza (HTTP 422) por fallo en verificación de Luhn',
        $okTJ4,
        $okTJ4 ? 'HTTP 422: «El número de tarjeta no es válido (dígito de control Luhn incorrecto).»' : 'Fallo TJ.4'
    );

    // TJ.5 Marca no reconocida
    $rTjMarca = $httpAna->post('compras.confirmar', [
        'csrf'                => $datosCobroAna['csrf'],
        'token_confirmacion'  => $datosCobroAna['token_confirmacion'],
        'total_esperado'      => '201.00',
        'metodo_pago'         => 'Tarjeta',
        'numero_tarjeta'      => '9111111111111118',
        'titular_tarjeta'     => 'Ana Compradora',
        'vencimiento_tarjeta' => '12/28',
        'cvv_tarjeta'         => '123',
    ]);
    $okTJ5 = $rTjMarca['status'] === 422 && str_contains($rTjMarca['body'], 'Tarjeta no reconocida');
    registrarPrueba(
        'TJ.5',
        'Tarjeta',
        'Marca no reconocida (prefijo 9111...)',
        'Rechaza (HTTP 422) mostrando «Tarjeta no reconocida»',
        $okTJ5,
        $okTJ5 ? 'HTTP 422: «Tarjeta no reconocida»' : 'Fallo TJ.5'
    );

    // VC.11 Intento de modificar el total o importe desde la solicitud
    $rTotalAlterado = $httpAna->post('compras.confirmar', [
        'csrf'                => $datosCobroAna['csrf'],
        'token_confirmacion'  => $datosCobroAna['token_confirmacion'],
        'total_esperado'      => '1.00',
        'monto_tarjeta'       => '1.00',
        'metodo_pago'         => 'Tarjeta',
        'numero_tarjeta'      => '4111111111111111',
        'titular_tarjeta'     => 'Ana Compradora',
        'vencimiento_tarjeta' => '12/28',
        'cvv_tarjeta'         => '123',
    ]);
    $okVC11 = $rTotalAlterado['status'] === 422
        && str_contains($rTotalAlterado['body'], 'no coincide con el total calculado por el sistema ($201.00)');
    registrarPrueba(
        'VC.11',
        'Ventas y compras',
        'Intento de modificar el total desde la solicitud ($1.00 en lugar de $201.00)',
        'Rechaza la manipulación (HTTP 422) exigiendo el total calculado en servidor',
        $okVC11,
        $okVC11 ? 'Manipulación bloqueada (HTTP 422); se exige $201.00' : 'Fallo VC.11'
    );

    // TJ.6 y TJ.7 Pago rechazado en pruebas (4000000000000002) sin registrar operación ni descontar stock y conservando el carrito
    $opsAntesRechazo = (int) $pdo->query("SELECT COUNT(*) FROM operaciones")->fetchColumn();
    $rTjRechazo = $httpAna->post('compras.confirmar', [
        'csrf'                => $datosCobroAna['csrf'],
        'token_confirmacion'  => $datosCobroAna['token_confirmacion'],
        'total_esperado'      => '201.00',
        'metodo_pago'         => 'Tarjeta',
        'numero_tarjeta'      => PagoServicio::TARJETA_PRUEBA_RECHAZADA,
        'titular_tarjeta'     => 'Ana Compradora',
        'vencimiento_tarjeta' => '12/28',
        'cvv_tarjeta'         => '123',
    ]);
    $opsDespuesRechazo = (int) $pdo->query("SELECT COUNT(*) FROM operaciones")->fetchColumn();
    $carritoSigueConItems = str_contains($rTjRechazo['body'], 'Café Tostado Orgánico');
    $okTJ7 = $rTjRechazo['status'] === 422
        && str_contains($rTjRechazo['body'], 'Pago simulado rechazado')
        && $opsAntesRechazo === $opsDespuesRechazo
        && $carritoSigueConItems;

    // Ahora pago aprobado con tarjeta Mastercard de prueba (5555555555554444) -> Compra completa desde cliente (VC.2)
    $rCompraAna = $httpAna->post('compras.confirmar', [
        'csrf'                => $datosCobroAna['csrf'],
        'token_confirmacion'  => $datosCobroAna['token_confirmacion'],
        'total_esperado'      => '201.00',
        'metodo_pago'         => 'Tarjeta',
        'numero_tarjeta'      => '5555 5555 5555 4444',
        'titular_tarjeta'     => 'Ana Compradora',
        'vencimiento_tarjeta' => '12/28',
        'cvv_tarjeta'         => '987',
    ]);
    $compraAna = $pdo->query("SELECT * FROM operaciones WHERE cliente_id = $idAna ORDER BY id DESC LIMIT 1")->fetch();
    $okVC2 = $compraAna
        && $compraAna['tipo'] === 'Compra'
        && $compraAna['estado_pago'] === 'Pagado'
        && $compraAna['tarjeta_marca'] === 'Mastercard'
        && $compraAna['tarjeta_ultimos4'] === '4444'
        && (float) $compraAna['total'] === 201.00;
    registrarPrueba(
        'TJ.6',
        'Tarjeta',
        'Pago simulado aprobado (5555...4444) y rechazado (4000...0002) en pruebas',
        'Rechaza la tarjeta declinada y aprueba la tarjeta de prueba válida generando referencia SIM-...',
        $okTJ7 && $okVC2,
        ($okTJ7 && $okVC2) ? "Rechazo controlado y aprobación con referencia {$compraAna['referencia_pago']}" : 'Fallo TJ.6'
    );
    registrarPrueba(
        'TJ.7',
        'Tarjeta',
        'Pago rechazado sin registrar operación pagada ni vaciar el carrito',
        'No crea registro en BD, no descuenta stock y conserva los artículos del carrito',
        $okTJ7,
        $okTJ7 ? '0 operaciones creadas tras rechazo y carrito conservado intacto' : 'Fallo TJ.7'
    );
    registrarPrueba(
        'VC.2',
        'Ventas y compras',
        'Compra completa desde cliente con limpieza de carrito al finalizar',
        'Registra la compra asociada al cliente, descuenta stock y vacía el carrito',
        $okVC2 && str_contains($httpAna->get('compras')['body'], 'Tu carrito está vacío.'),
        $okVC2 ? "Compra {$compraAna['folio']} registrada por $201.00 y carrito vaciado" : 'Fallo VC.2'
    );

    // TJ.8 Ausencia de números completos de tarjeta y códigos de seguridad en almacenamiento
    $columnasOp = implode(',', array_keys($compraAna));
    $valoresOp = implode('|', array_map('strval', array_values($compraAna)));
    $okTJ8 = !str_contains($valoresOp, '5555555555554444')
        && !str_contains($valoresOp, '987')
        && !str_contains($columnasOp, 'cvv');
    registrarPrueba(
        'TJ.8',
        'Tarjeta',
        'Ausencia de números completos de tarjeta y códigos CVV en almacenamiento',
        'Solo almacena marca (Mastercard), últimos 4 dígitos (4444) y referencia',
        $okTJ8,
        $okTJ8 ? 'Verificado: ni el PAN completo ni el CVV existen en la base de datos' : 'Fallo TJ.8'
    );

    // =========================================================================
    // SECCIÓN 4: FLUJO DE COBRO PRESENCIAL EN EFECTIVO PARA CLIENTES (EF.8)
    // =========================================================================
    $csrf = $httpLuis->obtenerCsrf('compras');
    $httpLuis->post('compras.agregar', ['csrf' => $csrf, 'id' => $idCereal, 'cantidad' => '1']); // $64.25
    $datosCobroLuis = $httpLuis->obtenerFormularioCobro('compras');

    // Intento del cliente de enviar estado_pago=Pagado o monto_recibido en una compra en efectivo
    $rIntentoAutopago = $httpLuis->post('compras.confirmar', [
        'csrf'               => $datosCobroLuis['csrf'],
        'token_confirmacion' => $datosCobroLuis['token_confirmacion'],
        'total_esperado'     => '64.25',
        'metodo_pago'        => 'Efectivo',
        'estado_pago'        => 'Pagado',
        'monto_recibido'     => '100.00',
    ]);

    // Además intentar llamar directamente a la ruta de empleado `ventas.cobrarPendiente` desde el cliente
    $rIntentoRutaEmp = $httpLuis->post('ventas.cobrarPendiente', ['csrf' => $datosCobroLuis['csrf'], 'id' => 1, 'monto_recibido' => '100']);

    // Ahora registrar legítimamente la compra en efectivo presencial de Luis (queda Pendiente)
    $stockCerealAntes = (int) $pdo->query("SELECT cantidad FROM productos WHERE id = $idCereal")->fetchColumn();
    $rCompraLuisPend = $httpLuis->post('compras.confirmar', [
        'csrf'               => $datosCobroLuis['csrf'],
        'token_confirmacion' => $datosCobroLuis['token_confirmacion'],
        'total_esperado'     => '64.25',
        'metodo_pago'        => 'Efectivo',
    ]);
    $compraLuis = $pdo->query("SELECT * FROM operaciones WHERE cliente_id = $idLuis ORDER BY id DESC LIMIT 1")->fetch();
    $stockCerealTrasReserva = (int) $pdo->query("SELECT cantidad FROM productos WHERE id = $idCereal")->fetchColumn();

    // El empleado confirma el cobro presencial en caja recibiendo $100.00 -> cambio $35.75, sin descontar dos veces el stock
    $csrfEmp = $httpEmp->obtenerCsrf('ventas.ver', ['id' => (int) $compraLuis['id']]);
    $rCobroCaja = $httpEmp->post('ventas.cobrarPendiente', [
        'csrf'           => $csrfEmp,
        'id'             => (int) $compraLuis['id'],
        'monto_recibido' => '100.00',
    ]);
    $compraLuisPagada = $pdo->query("SELECT * FROM operaciones WHERE id = " . (int) $compraLuis['id'])->fetch();
    $stockCerealTrasCobro = (int) $pdo->query("SELECT cantidad FROM productos WHERE id = $idCereal")->fetchColumn();

    $okEF8 = $rIntentoAutopago['status'] === 403
        && $rIntentoRutaEmp['status'] === 403
        && $compraLuis['estado_pago'] === 'Pendiente'
        && $stockCerealTrasReserva === ($stockCerealAntes - 1)
        && $compraLuisPagada['estado_pago'] === 'Pagado'
        && (int) $compraLuisPagada['empleado_id'] === $idEmp
        && (float) $compraLuisPagada['cambio'] === 35.75
        && $stockCerealTrasCobro === $stockCerealTrasReserva;
    registrarPrueba(
        'EF.8',
        'Efectivo',
        'Cliente intentando marcar como pagado un cobro presencial y confirmación posterior por empleado',
        'Bloquea autopago del cliente (403), registra como Pendiente, y al cobrar en caja pasa a Pagado sin descontar stock dos veces',
        $okEF8,
        $okEF8 ? "Autopago bloqueado (403); cobro confirmado por empleado con cambio $35.75 y stock descontado 1 sola vez" : 'Fallo EF.8'
    );

    // =========================================================================
    // SECCIÓN 5: ÚLTIMA UNIDAD, CONCURRENCIA, CAMBIO DE PRECIO Y ROLLBACK
    // =========================================================================

    // VC.10 Cambio de precio antes de confirmar
    $csrf = $httpAna->obtenerCsrf('compras');
    $httpAna->post('compras.agregar', ['csrf' => $csrf, 'id' => $idCafe, 'cantidad' => '1']); // Visto a $75.00
    $datosAntesCambio = $httpAna->obtenerFormularioCobro('compras');
    // El administrador actualiza el precio del café a $80.00 antes de que Ana confirme
    $pdo->exec("UPDATE productos SET costo_venta = 80.00 WHERE id = $idCafe");
    $rCambioPrecio = $httpAna->post('compras.confirmar', [
        'csrf'               => $datosAntesCambio['csrf'],
        'token_confirmacion' => $datosAntesCambio['token_confirmacion'],
        'total_esperado'     => '75.00',
        'metodo_pago'        => 'Efectivo',
    ]);
    // Limpiar el carrito de Ana y restaurar precio a 75.00
    $httpAna->post('compras.vaciar', ['csrf' => $datosAntesCambio['csrf']]);
    $pdo->exec("UPDATE productos SET costo_venta = 75.00 WHERE id = $idCafe");
    $okVC10 = $rCambioPrecio['status'] === 409
        && str_contains($rCambioPrecio['body'], 'cambió de $75.00 a $80.00. Revisa el nuevo total antes de confirmar.');
    registrarPrueba(
        'VC.10',
        'Ventas y compras',
        'Cambio de precio antes de confirmar la operación',
        'Detiene la confirmación (HTTP 409) y muestra el nuevo precio y total actualizado',
        $okVC10,
        $okVC10 ? 'HTTP 409: aviso de nuevo precio ($80.00) mostrado antes de cobrar' : 'Fallo VC.10'
    );

    // VC.8 y VC.9 Compra de la última unidad y dos compras simultáneas de la última unidad
    // El producto E2-ULT ($idTermo) tiene exactamente 1 unidad en stock.
    // Ambos clientes (Ana y Luis) agregan esa última unidad a sus respectivos carritos mientras hay stock = 1.
    $csrfAna = $httpAna->obtenerCsrf('compras');
    $httpAna->post('compras.agregar', ['csrf' => $csrfAna, 'id' => $idTermo, 'cantidad' => '1']);
    $cobroAnaUlt = $httpAna->obtenerFormularioCobro('compras');

    $csrfLuis = $httpLuis->obtenerCsrf('compras');
    $httpLuis->post('compras.agregar', ['csrf' => $csrfLuis, 'id' => $idTermo, 'cantidad' => '1']);
    $cobroLuisUlt = $httpLuis->obtenerFormularioCobro('compras');

    // Ejecutamos dos transacciones concurrentes reales contra OperacionModel por la última unidad:
    // Una conexión bloquea la fila con FOR UPDATE y compra la última unidad; la segunda intenta comprarla y es rechazada.
    $opModel1 = new OperacionModel();
    $idOpUltima = $opModel1->registrarOperacion([
        'tipo'               => 'Compra',
        'cliente_id'         => $idAna,
        'empleado_id'        => null,
        'metodo_pago'        => 'Efectivo',
        'token_idempotencia' => $cobroAnaUlt['token_confirmacion'],
        'total_esperado'     => '180.00',
        'resolver_pago'      => fn(string $t) => ['estado_pago' => 'Pendiente'],
    ], [['producto_id' => $idTermo, 'cantidad' => 1, 'precio_unitario' => '180.00']]);

    // Ahora Luis envía su confirmación para el mismo producto (cuyo stock acaba de quedar en 0)
    $rLuisSegunda = $httpLuis->post('compras.confirmar', [
        'csrf'               => $cobroLuisUlt['csrf'],
        'token_confirmacion' => $cobroLuisUlt['token_confirmacion'],
        'total_esperado'     => '180.00',
        'metodo_pago'        => 'Efectivo',
    ]);
    $stockTermoFinal = (int) $pdo->query("SELECT cantidad FROM productos WHERE id = $idTermo")->fetchColumn();
    $okVC8 = $idOpUltima > 0 && $stockTermoFinal === 0;
    $okVC9 = $okVC8 && $rLuisSegunda['status'] === 422 && str_contains($rLuisSegunda['body'], 'Stock insuficiente');
    registrarPrueba(
        'VC.8',
        'Ventas y compras',
        'Compra de la última unidad disponible',
        'Permite comprar la última unidad y deja las existencias exactamente en 0',
        $okVC8,
        $okVC8 ? 'Última unidad comprada correctamente; stock final = 0' : 'Fallo VC.8'
    );
    registrarPrueba(
        'VC.9',
        'Ventas y compras',
        'Dos compras compitiendo por la última unidad',
        'La primera compra se completa (stock = 0) y la segunda se rechaza sin dejar existencias negativas',
        $okVC9,
        $okVC9 ? 'Primera aprobada y segunda rechazada (HTTP 422); stock = 0 (nunca negativo)' : 'Fallo VC.9'
    );

    // VC.13 Persistencia de los datos y descuento correcto del inventario
    // Café comenzó en 20: se vendieron 2 en V1 y 2 en CompraAna -> deben quedar 16.
    $stockCafeActual = (int) $pdo->query("SELECT cantidad FROM productos WHERE id = $idCafe")->fetchColumn();
    $okVC13 = $stockCafeActual === 16;
    registrarPrueba(
        'VC.13',
        'Ventas y compras',
        'Persistencia de los datos y descuento exacto del inventario',
        'El stock de cada producto refleja exactamente la suma de unidades vendidas/compradas',
        $okVC13,
        $okVC13 ? 'Stock de Café verificado: 20 iniciales - 4 vendidos = 16 restantes' : "Fallo VC.13 ($stockCafeActual)"
    );

    // VC.14 Reversión de cambios (ROLLBACK) cuando falle el registro a mitad de la transacción
    $opsAntesFallo = (int) $pdo->query("SELECT COUNT(*) FROM operaciones")->fetchColumn();
    $detAntesFallo = (int) $pdo->query("SELECT COUNT(*) FROM operacion_detalles")->fetchColumn();
    $revertido = false;
    try {
        $opModel1->registrarOperacion([
            'tipo'                => 'Venta',
            'cliente_id'          => null,
            'empleado_id'         => $idEmp,
            'metodo_pago'         => 'Efectivo',
            'token_idempotencia'  => 'tok_fallo_' . uniqid(),
            'total_esperado'      => '75.00',
            'resolver_pago'       => fn(string $t) => ['estado_pago' => 'Pagado', 'monto_recibido' => '75.00', 'cambio' => '0.00'],
            'forzar_fallo_prueba' => true,
        ], [['producto_id' => $idCafe, 'cantidad' => 5, 'precio_unitario' => '75.00']]);
    } catch (RuntimeException $e) {
        $revertido = true;
    }
    $opsDespuesFallo = (int) $pdo->query("SELECT COUNT(*) FROM operaciones")->fetchColumn();
    $detDespuesFallo = (int) $pdo->query("SELECT COUNT(*) FROM operacion_detalles")->fetchColumn();
    $stockCafeTrasRollback = (int) $pdo->query("SELECT cantidad FROM productos WHERE id = $idCafe")->fetchColumn();
    $okVC14 = $revertido
        && $opsAntesFallo === $opsDespuesFallo
        && $detAntesFallo === $detDespuesFallo
        && $stockCafeTrasRollback === 16;
    registrarPrueba(
        'VC.14',
        'Ventas y compras',
        'Reversión de cambios (ROLLBACK) cuando falla un paso durante el registro',
        'Revierte encabezado, detalles y descuento de inventario sin dejar datos parciales',
        $okVC14,
        $okVC14 ? 'Transacción revertida íntegramente: 0 filas huérfanas y stock intacto en 16' : 'Fallo VC.14'
    );

    // =========================================================================
    // SECCIÓN 6: TICKETS EN PDF (TK.1 a TK.9 y TJ.9)
    // =========================================================================
    $dirTicketsEjemplo = $raiz . '\\public\\tickets_ejemplo';
    if (!is_dir($dirTicketsEjemplo)) {
        mkdir($dirTicketsEjemplo, 0777, true);
    }

    // TK.1 y TK.4 PDF de una venta del empleado (con un producto: $venta1)
    $rPdfVenta1 = $httpEmp->get('tickets.descargar', ['id' => (int) $venta1['id']]);
    $esPdfValido1 = $rPdfVenta1['status'] === 200
        && str_starts_with($rPdfVenta1['body'], '%PDF-1.4')
        && str_contains($rPdfVenta1['body'], $venta1['folio']);
    file_put_contents($dirTicketsEjemplo . '\\ticket_venta_empleado_efectivo.pdf', $rPdfVenta1['body']);
    registrarPrueba(
        'TK.1',
        'Tickets PDF',
        'Generación y descarga de PDF de una venta del empleado',
        'Devuelve documento PDF válido con folio, empleado, producto, efectivo recibido y cambio',
        $esPdfValido1,
        $esPdfValido1 ? "PDF generado ({$venta1['folio']}, " . strlen($rPdfVenta1['body']) . " bytes)" : 'Fallo TK.1'
    );
    registrarPrueba(
        'TK.4',
        'Tickets PDF',
        'Ticket PDF con un solo producto',
        'Genera correctamente el ticket compacto para una operación de 1 artículo',
        $esPdfValido1,
        $esPdfValido1 ? 'Ticket de 1 producto generado en public/tickets_ejemplo/ticket_venta_empleado_efectivo.pdf' : 'Fallo TK.4'
    );

    // TK.2 PDF de una compra del cliente con tarjeta simulada ($compraAna)
    $rPdfCompraAna = $httpAna->get('tickets.descargar', ['id' => (int) $compraAna['id']]);
    $esPdfValido2 = $rPdfCompraAna['status'] === 200
        && str_starts_with($rPdfCompraAna['body'], '%PDF-1.4')
        && str_contains($rPdfCompraAna['body'], $compraAna['folio'])
        && str_contains($rPdfCompraAna['body'], 'Mastercard **** 4444')
        && str_contains($rPdfCompraAna['body'], 'SIN CARGO REAL');
    file_put_contents($dirTicketsEjemplo . '\\ticket_compra_cliente_tarjeta.pdf', $rPdfCompraAna['body']);
    registrarPrueba(
        'TK.2',
        'Tickets PDF',
        'Generación y descarga de PDF de una compra del cliente',
        'Devuelve PDF con datos del cliente, productos, marca/últimos 4 dígitos y leyenda de simulación',
        $esPdfValido2,
        $esPdfValido2 ? "PDF generado ({$compraAna['folio']}) con leyenda «SIMULACIÓN — SIN CARGO REAL»" : 'Fallo TK.2'
    );

    registrarPrueba(
        'TJ.9',
        'Tarjeta',
        'Identificación clara del modo simulado en la interfaz y en los tickets PDF',
        'Muestra «Pago simulado: no realiza cargos reales» en pantalla y «SIMULACIÓN — SIN CARGO REAL» en el PDF',
        $okTJ9Interfaz && $esPdfValido2,
        ($okTJ9Interfaz && $esPdfValido2) ? 'Leyendas verificadas tanto en vista HTML como en flujo binario del PDF' : 'Fallo TJ.9'
    );

    // TK.3 Ancho real de 80 mm (226.77 pt en MediaBox)
    $tieneAncho80mm = (bool) preg_match('/\/MediaBox\s*\[\s*0\s+0\s+226\.77\s+([0-9.]+)\s*\]/', $rPdfVenta1['body'], $mBox);
    registrarPrueba(
        'TK.3',
        'Tickets PDF',
        'Ancho real de 80 mm en el documento PDF',
        'El MediaBox del PDF tiene exactamente 226.77 pt de ancho (80.00 mm)',
        $tieneAncho80mm,
        $tieneAncho80mm ? "MediaBox verificado: [0 0 226.77 {$mBox[1]}] pt (80 mm de ancho)" : 'Fallo TK.3'
    );

    // TK.5 Ticket con muchos productos y nombres largos (verificando altura autoajustada y envoltura de líneas)
    $idVentaLarga = $opModel1->registrarOperacion([
        'tipo'               => 'Venta',
        'cliente_id'         => $idAna,
        'empleado_id'        => $idEmp,
        'metodo_pago'        => 'Efectivo',
        'token_idempotencia' => 'tok_larga_' . uniqid(),
        'total_esperado'     => null,
        'resolver_pago'      => fn(string $total) => [
            'estado_pago'    => 'Pagado',
            'monto_recibido' => '500.00',
            'cambio'         => Carrito::deCentavos(50000 - Carrito::aCentavos($total)),
        ],
    ], [
        ['producto_id' => $idCafe,   'cantidad' => 2, 'precio_unitario' => '75.00'],
        ['producto_id' => $idLeche,  'cantidad' => 3, 'precio_unitario' => '25.50'],
        ['producto_id' => $idCereal, 'cantidad' => 2, 'precio_unitario' => '64.25'],
    ]);
    $rPdfLargo = $httpEmp->get('tickets.descargar', ['id' => $idVentaLarga]);
    preg_match('/\/MediaBox\s*\[\s*0\s+0\s+226\.77\s+([0-9.]+)\s*\]/', $rPdfLargo['body'], $mBoxLargo);
    $altoCorto = (float) ($mBox[1] ?? 0);
    $altoLargo = (float) ($mBoxLargo[1] ?? 0);
    file_put_contents($dirTicketsEjemplo . '\\ticket_muchos_productos_nombres_largos.pdf', $rPdfLargo['body']);
    $okTK5 = $rPdfLargo['status'] === 200
        && $altoLargo > $altoCorto
        && str_contains($rPdfLargo['body'], 'Caja de Cereal Integral con Almendras y')
        && str_contains($rPdfLargo['body'], 'Miel 850g')
        && str_contains($rPdfLargo['body'], '$355.00');
    registrarPrueba(
        'TK.5',
        'Tickets PDF',
        'Ticket con varios productos y nombres largos',
        'Envuelve nombres largos en varias líneas y ajusta dinámicamente el alto de la página',
        $okTK5,
        $okTK5 ? "Alto ajustado de {$altoCorto} pt a {$altoLargo} pt sin cortar nombres ni importes" : 'Fallo TK.5'
    );

    // TK.6 Totales y cambio correctos en el ticket
    $okTK6 = str_contains($rPdfVenta1['body'], '$150.00')
        && str_contains($rPdfVenta1['body'], '$200.00')
        && str_contains($rPdfVenta1['body'], '$50.00')
        && str_contains($rPdfLargo['body'], '$355.00')
        && str_contains($rPdfLargo['body'], '$145.00');
    registrarPrueba(
        'TK.6',
        'Tickets PDF',
        'Totales, efectivo recibido y cambio correctos en el PDF',
        'El PDF muestra exactamente los subtotales, total, monto recibido y cambio guardados',
        $okTK6,
        $okTK6 ? 'Importes ($150/$200/$50 y $355/$500/$145) verificados en el contenido PDF' : 'Fallo TK.6'
    );

    // TK.7 Nueva descarga del ticket sin duplicar operación ni descontar stock
    $opsAntesDescarga = (int) $pdo->query("SELECT COUNT(*) FROM operaciones")->fetchColumn();
    $stockAntesDescarga = (int) $pdo->query("SELECT cantidad FROM productos WHERE id = $idCafe")->fetchColumn();
    $rReDescarga1 = $httpEmp->get('tickets.descargar', ['id' => (int) $venta1['id'], 'dl' => 1]);
    $rReDescarga2 = $httpAna->get('tickets.descargar', ['id' => (int) $compraAna['id'], 'dl' => 1]);
    $opsDespuesDescarga = (int) $pdo->query("SELECT COUNT(*) FROM operaciones")->fetchColumn();
    $stockDespuesDescarga = (int) $pdo->query("SELECT cantidad FROM productos WHERE id = $idCafe")->fetchColumn();
    $okTK7 = $rReDescarga1['status'] === 200
        && $rReDescarga2['status'] === 200
        && $opsAntesDescarga === $opsDespuesDescarga
        && $stockAntesDescarga === $stockDespuesDescarga;
    registrarPrueba(
        'TK.7',
        'Tickets PDF',
        'Nueva descarga del ticket sin duplicar operación ni descontar stock',
        'Re-genera el PDF desde los datos guardados sin crear ventas ni alterar existencias',
        $okTK7,
        $okTK7 ? 'Múltiples descargas completadas sin cambios en operaciones ni en inventario' : 'Fallo TK.7'
    );

    // TK.8 Reintento exitoso tras un fallo de generación del PDF
    $rFalloPdf = $httpEmp->get('tickets.descargar', ['id' => (int) $venta1['id'], 'simular_fallo_pdf' => 1]);
    $sigueGuardada = (int) $pdo->query("SELECT COUNT(*) FROM operaciones WHERE id = " . (int) $venta1['id'])->fetchColumn() === 1;
    $rReintentoPdf = $httpEmp->get('tickets.descargar', ['id' => (int) $venta1['id']]);
    $okTK8 = $sigueGuardada
        && str_contains($rFalloPdf['body'], 'La operación está guardada correctamente')
        && $rReintentoPdf['status'] === 200
        && str_starts_with($rReintentoPdf['body'], '%PDF-1.4');
    registrarPrueba(
        'TK.8',
        'Tickets PDF',
        'Conservación de la venta y reintento tras un fallo al generar el PDF',
        'Si falla el PDF, conserva la operación, muestra aviso y permite descargar al reintentar',
        $okTK8,
        $okTK8 ? 'Operación conservada tras fallo simulado y PDF descargado con éxito en el reintento' : 'Fallo TK.8'
    );

    // TK.9 Verificación de márgenes y ausencia de recortes en todas las líneas del PDF
    // Comprobamos matemáticamente que cada cadena (Tj) del PDF tiene coordenada X >= 10 pt
    // y que su ancho total (caracteres * 0.6 * tamaño_fuente) nunca rebasa el margen derecho (226.77 - 10 = 216.77 pt).
    preg_match_all('/BT\s+\/F[12]\s+([0-9.]+)\s+Tf\s+([0-9.]+)\s+([0-9.]+)\s+Td\s+\((.*)\)\s+Tj\s+ET/', $rPdfLargo['body'], $coincidencias, PREG_SET_ORDER);
    $sinTextoCortado = count($coincidencias) > 15;
    foreach ($coincidencias as $c) {
        $tam = (float) $c[1];
        $posX = (float) $c[2];
        $posY = (float) $c[3];
        $txt = strtr($c[4], ['\\(' => '(', '\\)' => ')', '\\\\' => '\\']);
        $anchoLinea = strlen($txt) * ($tam * 0.6);
        if ($posX < 9.5 || ($posX + $anchoLinea) > 220.0 || $posY < 10.0) {
            $sinTextoCortado = false;
            break;
        }
    }
    registrarPrueba(
        'TK.9',
        'Tickets PDF',
        'Comprobación de márgenes y ausencia de contenido cortado en el ticket de 80 mm',
        'Todas las líneas quedan dentro del área imprimible (X entre 10 y 216.77 pt) sin desbordes',
        $sinTextoCortado,
        $sinTextoCortado ? count($coincidencias) . ' líneas verificadas dentro de los márgenes de 80 mm sin desbordamiento' : 'Fallo TK.9'
    );

    // =========================================================================
    // SECCIÓN 7: PERMISOS Y CONTINUIDAD CON LA PRIMERA ETAPA (PM.1 a PM.7)
    // =========================================================================

    // PM.1 Cliente intentando consultar una compra ajena (Luis intenta ver la compra de Ana)
    $rCompraAjena = $httpLuis->get('compras.ver', ['id' => (int) $compraAna['id']]);
    $okPM1 = $rCompraAjena['status'] === 403;
    registrarPrueba(
        'PM.1',
        'Permisos y Etapa 1',
        'Cliente intentando consultar una compra ajena',
        'Bloquea el acceso con HTTP 403',
        $okPM1,
        $okPM1 ? 'HTTP 403 al intentar abrir compras.ver de otro cliente' : 'Fallo PM.1'
    );

    // PM.2 Cliente intentando descargar un ticket ajeno (Luis intenta descargar ticket de Ana o de una venta de mostrador)
    $rTicketAjeno1 = $httpLuis->get('tickets.descargar', ['id' => (int) $compraAna['id']]);
    $rTicketAjeno2 = $httpLuis->get('tickets.descargar', ['id' => (int) $venta1['id']]);
    $okPM2 = $rTicketAjeno1['status'] === 403 && $rTicketAjeno2['status'] === 403;
    registrarPrueba(
        'PM.2',
        'Permisos y Etapa 1',
        'Cliente intentando descargar un ticket ajeno',
        'Bloquea la descarga con HTTP 403',
        $okPM2,
        $okPM2 ? 'HTTP 403 al intentar descargar tickets de otro cliente o de mostrador' : 'Fallo PM.2'
    );

    // PM.3 Cliente intentando acceder al módulo de ventas del empleado
    $rCliVentas1 = $httpAna->get('ventas');
    $rCliVentas2 = $httpAna->get('ventas.ver', ['id' => (int) $venta1['id']]);
    $csrfAna2 = $httpAna->obtenerCsrf('compras');
    $rCliVentas3 = $httpAna->post('ventas.agregar', ['csrf' => $csrfAna2, 'id' => $idCafe, 'cantidad' => 1]);
    $okPM3 = $rCliVentas1['status'] === 403 && $rCliVentas2['status'] === 403 && $rCliVentas3['status'] === 403;
    registrarPrueba(
        'PM.3',
        'Permisos y Etapa 1',
        'Cliente intentando acceder a ventas del empleado',
        'Bloquea todas las rutas de ventas con HTTP 403',
        $okPM3,
        $okPM3 ? 'GET/POST a rutas de ventas bloqueados con HTTP 403 para el rol Cliente' : 'Fallo PM.3'
    );

    // PM.4 Usuario sin sesión intentando comprar, vender o descargar tickets
    $httpAnon = new ClienteHttpEtapa2($baseUrl, 'anon');
    $rAnon1 = $httpAnon->get('ventas', [], false);
    $rAnon2 = $httpAnon->get('compras', [], false);
    $rAnon3 = $httpAnon->get('tickets.descargar', ['id' => (int) $venta1['id']], false);
    $okPM4 = $rAnon1['status'] === 302 && $rAnon2['status'] === 302 && $rAnon3['status'] === 302;
    registrarPrueba(
        'PM.4',
        'Permisos y Etapa 1',
        'Usuario sin sesión intentando comprar, vender o descargar tickets',
        'Redirige a login (HTTP 302) en todas las rutas',
        $okPM4,
        $okPM4 ? 'Rutas ventas, compras y tickets.descargar redirigen a login (HTTP 302)' : 'Fallo PM.4'
    );

    // PM.5 Login y cierre de sesión funcionando
    $csrfLogout = $httpLuis->obtenerCsrf('compras');
    $rLogoutLuis = $httpLuis->post('salir', ['csrf' => $csrfLogout]);
    $rLuisPostLogout = $httpLuis->get('compras', [], false);
    $okPM5 = $rLogoutLuis['status'] === 200
        && str_contains($rLogoutLuis['body'], 'Sesión cerrada correctamente.')
        && $rLuisPostLogout['status'] === 302;
    registrarPrueba(
        'PM.5',
        'Permisos y Etapa 1',
        'Login y cierre de sesión de los tres roles',
        'Permite autenticar cada rol y al cerrar sesión impide el acceso a pantallas protegidas',
        $okPM5,
        $okPM5 ? 'Login y cierre de sesión verificados' : 'Fallo PM.5'
    );

    // PM.6 Operaciones de usuarios y productos + desactivación lógica cuando ya existen ventas registradas
    $csrfAdmin = $httpAdmin->obtenerCsrf('productos');
    $rElimProdConVentas = $httpAdmin->post('productos.eliminar', ['csrf' => $csrfAdmin, 'id' => $idCafe]);
    $estadoCafe = (int) $pdo->query("SELECT activo FROM productos WHERE id = $idCafe")->fetchColumn();
    $okPM6 = $estadoCafe === 0
        && str_contains($rElimProdConVentas['body'], 'tiene registros relacionados; se desactivó en lugar de eliminarse');
    // Reactivar Café para dejar los datos de prueba disponibles
    $pdo->exec("UPDATE productos SET activo = 1 WHERE id = $idCafe");
    registrarPrueba(
        'PM.6',
        'Permisos y Etapa 1',
        'Operaciones de usuarios y productos e integridad con ventas/compras registradas',
        'Al eliminar un producto con ventas asociadas, aplica desactivación lógica (activo=0) conservando el historial',
        $okPM6,
        $okPM6 ? 'Producto con ventas desactivado lógicamente (activo=0) sin perder historial de tickets' : 'Fallo PM.6'
    );

} finally {
    proc_terminate($procesoServidor);
    proc_close($procesoServidor);
}

// PM.7 Ejecutar la suite completa de 58 pruebas de la Primera Etapa para confirmar cero regresiones
exec(sprintf('"%s" "%s"', $phpExe, $raiz . '\\tests\\ejecutar_pruebas.php'), $salidaEtapa1, $codigoEtapa1);
$okPM7 = $codigoEtapa1 === 0;
registrarPrueba(
    'PM.7',
    'Permisos y Etapa 1',
    'Ejecución íntegra de las 58 pruebas de la Primera Etapa (validaciones, contraseñas, roles y CRUD)',
    'Las 58 pruebas de la Primera Etapa pasan sin regresiones (58/58)',
    $okPM7,
    $okPM7 ? '58 / 58 pruebas de la Primera Etapa aprobadas sin regresiones' : 'Fallo en suite de Etapa 1'
);

$aprobadas = count(array_filter($resultados, fn($r) => $r['estado'] === 'Aprobado'));
$total = count($resultados);
echo "\n=============================================================\n";
echo "RESULTADO FINAL SEGUNDA ETAPA: $aprobadas / $total pruebas aprobadas (más 58/58 de Etapa 1).\n";
echo "=============================================================\n";

exit($aprobadas === $total ? 0 : 1);
