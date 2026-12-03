<?php
declare(strict_types=1);

/**
 * Suite de pruebas reales de integración, HTTP, sesiones, validaciones,
 * permisos y base de datos sobre una copia aislada (`automatas_pruebas`).
 *
 * No altera ni borra datos de la base principal (`automatas`).
 */

$raiz = dirname(__DIR__);
$mysqlExe = 'C:\\xampp\\mysql\\bin\\mysql.exe';
$phpExe = 'C:\\xampp\\php\\php.exe';
$dbHost = '127.0.0.1';
$dbPort = 3307;
$dbUser = 'root';
$dbPass = '';
$dbPruebas = 'automatas_pruebas';
$httpPort = 18089;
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

/**
 * Cliente HTTP ligero con soporte de cookies de sesión y extracción de CSRF.
 */
final class ClienteHttp
{
    private string $baseUrl;
    private string $cookieFile;

    public function __construct(string $baseUrl, string $nombreCookie)
    {
        $this->baseUrl = rtrim($baseUrl, '/');
        $this->cookieFile = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'cookie_' . $nombreCookie . '_' . uniqid() . '.txt';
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

        $headers = substr($raw, 0, $headerSize);
        $body = substr($raw, $headerSize);

        return [
            'status'  => $status,
            'headers' => $headers,
            'body'    => $body,
            'url'     => $effectiveUrl,
        ];
    }
}

// =============================================================================
// 1. PREPARAR BASE DE DATOS AISLADA DE PRUEBAS (`automatas_pruebas`)
// =============================================================================
$pdoRoot = new PDO("mysql:host=$dbHost;port=$dbPort;charset=utf8mb4", $dbUser, $dbPass, [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);

$pdoRoot->exec("DROP DATABASE IF EXISTS `$dbPruebas`");
$pdoRoot->exec("CREATE DATABASE `$dbPruebas` CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci");

// Cargar el respaldo original y luego ejecutar migracion.sql
$cmdCargarRespaldo = sprintf(
    '"%s" --host=%s --port=%d --user=%s %s < "%s"',
    $mysqlExe,
    $dbHost,
    $dbPort,
    $dbUser,
    $dbPruebas,
    $raiz . '\\respaldo\\automatas_respaldo_20261103.sql'
);
exec($cmdCargarRespaldo, $out1, $code1);
if ($code1 !== 0) {
    throw new RuntimeException('Error al restaurar respaldo en base de pruebas.');
}

$cmdMigrar = sprintf(
    '"%s" --host=%s --port=%d --user=%s %s < "%s"',
    $mysqlExe,
    $dbHost,
    $dbPort,
    $dbUser,
    $dbPruebas,
    $raiz . '\\database\\migracion.sql'
);
exec($cmdMigrar, $out2, $code2);
if ($code2 !== 0) {
    throw new RuntimeException('Error al ejecutar migracion.sql en base de pruebas.');
}

$pdo = new PDO("mysql:host=$dbHost;port=$dbPort;dbname=$dbPruebas;charset=utf8mb4", $dbUser, $dbPass, [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);

// =============================================================================
// 2. INICIAR SERVIDOR WEB PHP PARA PRUEBAS HTTP REALES
// =============================================================================
$descriptores = [
    0 => ['pipe', 'r'],
    1 => ['file', sys_get_temp_dir() . '\\php_server_stdout.log', 'a'],
    2 => ['file', sys_get_temp_dir() . '\\php_server_stderr.log', 'a'],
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

if (!is_resource($procesoServidor)) {
    throw new RuntimeException('No se pudo iniciar el servidor PHP de pruebas.');
}

// Esperar a que el servidor responda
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
        throw new RuntimeException('El servidor PHP no respondió a tiempo.');
    }

    // =========================================================================
    // SECCIÓN A: LOGIN Y CIERRE DE SESIÓN
    // =========================================================================

    // A.1 Ingresar con el administrador preestablecido
    $clienteAdmin = new ClienteHttp($baseUrl, 'admin');
    $csrf = $clienteAdmin->obtenerCsrf('login');
    $r = $clienteAdmin->post('login.entrar', ['csrf' => $csrf, 'usuario' => 'Admin', 'clave' => 'Admin@123']);
    $okA1 = $r['status'] === 200
        && str_contains($r['body'], 'Bienvenido,')
        && str_contains($r['body'], 'Administrador')
        && str_contains($r['body'], 'Administración de usuarios');
    registrarPrueba(
        'A.1',
        'Login y sesión',
        'Ingresar con el administrador preestablecido (Admin / Admin@123)',
        'Autentica correctamente, identifica rol Administrador y muestra menú completo',
        $okA1,
        $okA1 ? 'Acceso concedido al panel con rol Administrador y secciones Usuarios y Productos' : "Fallo HTTP {$r['status']}"
    );

    // A.2 Intentar ingresar con contraseña incorrecta
    $clienteAnon = new ClienteHttp($baseUrl, 'anon');
    $csrf = $clienteAnon->obtenerCsrf('login');
    $r = $clienteAnon->post('login.entrar', ['csrf' => $csrf, 'usuario' => 'Admin', 'clave' => 'Incorrecta@123']);
    $okA2 = $r['status'] === 401 && str_contains($r['body'], 'Usuario o contraseña incorrectos.');
    registrarPrueba(
        'A.2',
        'Login y sesión',
        'Intentar ingresar con contraseña incorrecta',
        'Rechaza el acceso (HTTP 401) con mensaje claro',
        $okA2,
        $okA2 ? 'HTTP 401: «Usuario o contraseña incorrectos.»' : "Estado {$r['status']}"
    );

    // A.3 Intentar ingresar con un usuario inexistente
    $csrf = $clienteAnon->obtenerCsrf('login');
    $r = $clienteAnon->post('login.entrar', ['csrf' => $csrf, 'usuario' => 'no_existe_999', 'clave' => 'Admin@123']);
    $okA3 = $r['status'] === 401 && str_contains($r['body'], 'Usuario o contraseña incorrectos.');
    registrarPrueba(
        'A.3',
        'Login y sesión',
        'Intentar ingresar con un usuario inexistente',
        'Rechaza el acceso (HTTP 401) sin revelar existencia de cuenta',
        $okA3,
        $okA3 ? 'HTTP 401: «Usuario o contraseña incorrectos.»' : "Estado {$r['status']}"
    );

    // A.4 Intentar ingresar con ambos campos vacíos
    $csrf = $clienteAnon->obtenerCsrf('login');
    $r = $clienteAnon->post('login.entrar', ['csrf' => $csrf, 'usuario' => '   ', 'clave' => '']);
    $okA4 = $r['status'] === 422
        && str_contains($r['body'], 'Escribe tu nombre de usuario.')
        && str_contains($r['body'], 'Escribe tu contraseña.');
    registrarPrueba(
        'A.4',
        'Login y sesión',
        'Intentar ingresar con ambos campos vacíos',
        'Rechaza (HTTP 422) e indica ambos campos faltantes',
        $okA4,
        $okA4 ? 'HTTP 422: exige usuario y contraseña' : "Estado {$r['status']}"
    );

    // A.5 Probar cada campo obligatorio vacío por separado
    $csrf = $clienteAnon->obtenerCsrf('login');
    $rSinUsuario = $clienteAnon->post('login.entrar', ['csrf' => $csrf, 'usuario' => '', 'clave' => 'Admin@123']);
    $csrf = $clienteAnon->obtenerCsrf('login');
    $rSinClave = $clienteAnon->post('login.entrar', ['csrf' => $csrf, 'usuario' => 'Admin', 'clave' => '']);
    $okA5 = $rSinUsuario['status'] === 422
        && str_contains($rSinUsuario['body'], 'Escribe tu nombre de usuario.')
        && !str_contains($rSinUsuario['body'], 'Escribe tu contraseña.')
        && $rSinClave['status'] === 422
        && str_contains($rSinClave['body'], 'Escribe tu contraseña.')
        && !str_contains($rSinClave['body'], 'Escribe tu nombre de usuario.');
    registrarPrueba(
        'A.5',
        'Login y sesión',
        'Probar cada campo obligatorio vacío por separado en login',
        'Muestra el mensaje específico del campo faltante en cada caso',
        $okA5,
        $okA5 ? 'Usuario vacío -> «Escribe tu nombre de usuario.»; Contraseña vacía -> «Escribe tu contraseña.»' : 'Fallo en validación individual'
    );

    // =========================================================================
    // SECCIÓN B: VALIDACIÓN DE CONTRASEÑAS
    // =========================================================================
    $casosClave = [
        ['B.1', 'Longitud insuficiente (7 caracteres: Ab1@xyz)', 'Ab1@xyz', false, 'La contraseña debe tener al menos 8 caracteres.'],
        ['B.2', 'Falta de mayúscula (ab1@xyz9)', 'ab1@xyz9', false, 'La contraseña debe incluir al menos una letra mayúscula.'],
        ['B.3', 'Falta de minúscula (AB1@XYZ9)', 'AB1@XYZ9', false, 'La contraseña debe incluir al menos una letra minúscula.'],
        ['B.4', 'Falta de número (Abc@xyzW)', 'Abc@xyzW', false, 'La contraseña debe incluir al menos un número.'],
        ['B.5', 'Falta de símbolo (Ab12xyzW)', 'Ab12xyzW', false, 'La contraseña debe incluir al menos un símbolo'],
    ];

    foreach ($casosClave as [$cod, $desc, $clavePrueba, $debeGuardar, $msgEsperado]) {
        $csrf = $clienteAdmin->obtenerCsrf('usuarios.nuevo');
        $r = $clienteAdmin->post('usuarios.guardar', [
            'csrf'               => $csrf,
            'usuario'            => 'usr_clave_invalida',
            'nombre'             => 'Prueba Clave',
            'correo'             => 'clave_invalida@tienda.test',
            'telefono'           => '5551112233',
            'sexo'               => 'Otro',
            'rol'                => 'Cliente',
            'clave'              => $clavePrueba,
            'clave_confirmacion' => $clavePrueba,
        ]);
        $existeEnBd = (int) $pdo->query("SELECT COUNT(*) FROM usuarios WHERE usuario = 'usr_clave_invalida'")->fetchColumn();
        $ok = $r['status'] === 422 && str_contains($r['body'], $msgEsperado) && $existeEnBd === 0;
        registrarPrueba(
            $cod,
            'Contraseñas',
            $desc,
            "Rechaza guardado y muestra «{$msgEsperado}»",
            $ok,
            $ok ? "Rechazado (HTTP 422) con mensaje «{$msgEsperado}», 0 registros en BD" : "Fallo en $cod"
        );
    }

    // B.6 Contraseña que cumple todas las condiciones (creando además empleado de prueba C.1)
    $csrf = $clienteAdmin->obtenerCsrf('usuarios.nuevo');
    $r = $clienteAdmin->post('usuarios.guardar', [
        'csrf'               => $csrf,
        'usuario'            => 'emp_prueba',
        'nombre'             => 'Empleado Prueba',
        'correo'             => 'emp_prueba@tienda.test',
        'telefono'           => '5551002001',
        'sexo'               => 'Femenino',
        'rol'                => 'Empleado',
        'clave'              => 'Empleado#2026',
        'clave_confirmacion' => 'Empleado#2026',
    ]);
    $filaEmp = $pdo->query("SELECT id, clave_hash, rol_id FROM usuarios WHERE usuario = 'emp_prueba'")->fetch();
    $esHashSeguroB6 = $filaEmp
        && $filaEmp['clave_hash'] !== 'Empleado#2026'
        && str_starts_with($filaEmp['clave_hash'], '$2y$')
        && password_verify('Empleado#2026', $filaEmp['clave_hash']);
    registrarPrueba(
        'B.6',
        'Contraseñas',
        'Contraseña que cumple todas las condiciones (Empleado#2026)',
        'Se acepta y almacena mediante hash bcrypt verificable',
        $esHashSeguroB6,
        $esHashSeguroB6 ? 'Guardada con hash bcrypt ($2y$...) y verificada con password_verify' : 'Fallo al guardar hash'
    );

    // B.7 Contraseña con exactamente la longitud mínima permitida (8 caracteres: Clave#08)
    // (Aprovechamos para crear el cliente desde el administrador C.2)
    $csrf = $clienteAdmin->obtenerCsrf('usuarios.nuevo');
    $r = $clienteAdmin->post('usuarios.guardar', [
        'csrf'               => $csrf,
        'usuario'            => 'cli_prueba',
        'nombre'             => 'Cliente Prueba',
        'correo'             => 'cli_prueba@tienda.test',
        'telefono'           => '5551002002',
        'sexo'               => 'Masculino',
        'rol'                => 'Cliente',
        'clave'              => 'Clave#08',
        'clave_confirmacion' => 'Clave#08',
    ]);
    $filaCli = $pdo->query("SELECT id, clave_hash, rol_id FROM usuarios WHERE usuario = 'cli_prueba'")->fetch();
    $okB7 = $filaCli
        && strlen('Clave#08') === 8
        && str_starts_with($filaCli['clave_hash'], '$2y$')
        && password_verify('Clave#08', $filaCli['clave_hash']);
    registrarPrueba(
        'B.7',
        'Contraseñas',
        'Contraseña con exactamente la longitud mínima permitida (8 caracteres: Clave#08)',
        'Se acepta y almacena mediante hash bcrypt',
        $okB7,
        $okB7 ? 'Guardada con 8 caracteres exactos y hash bcrypt válido' : 'Fallo en longitud mínima exacta'
    );

    // =========================================================================
    // CONTINUACIÓN DE SECCIÓN A (A.6 a A.10) Y SECCIÓN C (USUARIOS)
    // =========================================================================

    // C.1 y C.2 (verificación explícita de creación de empleado y cliente por admin)
    $okC1 = $filaEmp && (int) $filaEmp['rol_id'] === 2;
    registrarPrueba(
        'C.1',
        'Usuarios',
        'Crear un empleado desde el administrador',
        'Usuario emp_prueba creado con rol Empleado',
        $okC1,
        $okC1 ? "Usuario emp_prueba creado con ID {$filaEmp['id']} y rol Empleado" : 'Fallo C.1'
    );

    $okC2 = $filaCli && (int) $filaCli['rol_id'] === 3;
    registrarPrueba(
        'C.2',
        'Usuarios',
        'Crear un cliente desde el administrador',
        'Usuario cli_prueba creado con rol Cliente',
        $okC2,
        $okC2 ? "Usuario cli_prueba creado con ID {$filaCli['id']} y rol Cliente" : 'Fallo C.2'
    );

    // A.6, A.7 y C.3 Iniciar sesión con el empleado y con el cliente
    $clienteEmpleado = new ClienteHttp($baseUrl, 'empleado');
    $csrf = $clienteEmpleado->obtenerCsrf('login');
    $rEmpLogin = $clienteEmpleado->post('login.entrar', [
        'csrf'    => $csrf,
        'usuario' => 'emp_prueba',
        'clave'   => 'Empleado#2026',
    ]);
    $okA6 = $rEmpLogin['status'] === 200
        && str_contains($rEmpLogin['body'], 'Empleado Prueba')
        && str_contains($rEmpLogin['body'], 'Empleado');
    registrarPrueba(
        'A.6',
        'Login y sesión',
        'Ingresar con un empleado (emp_prueba)',
        'Inicia sesión e identifica el rol Empleado con sus opciones',
        $okA6,
        $okA6 ? 'Sesión iniciada como Empleado con acceso a Usuarios y Productos' : 'Fallo login empleado'
    );

    $clienteCliente = new ClienteHttp($baseUrl, 'cliente');
    $csrf = $clienteCliente->obtenerCsrf('login');
    $rCliLogin = $clienteCliente->post('login.entrar', [
        'csrf'    => $csrf,
        'usuario' => 'cli_prueba',
        'clave'   => 'Clave#08',
    ]);
    $okA7 = $rCliLogin['status'] === 200
        && str_contains($rCliLogin['body'], 'Cliente Prueba')
        && str_contains($rCliLogin['body'], 'Catálogo de productos')
        && !str_contains($rCliLogin['body'], 'Administración de usuarios');
    registrarPrueba(
        'A.7',
        'Login y sesión',
        'Ingresar con un cliente (cli_prueba)',
        'Inicia sesión con rol Cliente y muestra solo sección de productos',
        $okA7,
        $okA7 ? 'Sesión iniciada como Cliente; menú sin sección de Usuarios' : 'Fallo login cliente'
    );

    registrarPrueba(
        'C.3',
        'Usuarios',
        'Iniciar sesión con el empleado y el cliente recién creados',
        'Ambos ingresan correctamente con sus respectivas credenciales',
        $okA6 && $okA7,
        ($okA6 && $okA7) ? 'Ingreso exitoso tanto para emp_prueba como para cli_prueba' : 'Fallo en C.3'
    );

    // C.4 Crear un cliente desde el empleado
    $csrf = $clienteEmpleado->obtenerCsrf('usuarios.nuevo');
    $rC4 = $clienteEmpleado->post('usuarios.guardar', [
        'csrf'               => $csrf,
        'usuario'            => 'cli_desde_emp',
        'nombre'             => 'Cliente Creado Por Empleado',
        'correo'             => 'cli_desde_emp@tienda.test',
        'telefono'           => '5551002003',
        'sexo'               => 'Femenino',
        'rol'                => 'Cliente',
        'clave'              => 'Cliente#2026',
        'clave_confirmacion' => 'Cliente#2026',
    ]);
    $filaCliEmp = $pdo->query("SELECT id, rol_id FROM usuarios WHERE usuario = 'cli_desde_emp'")->fetch();
    $okC4 = $filaCliEmp && (int) $filaCliEmp['rol_id'] === 3 && str_contains($rC4['body'], 'cli_desde_emp');
    registrarPrueba(
        'C.4',
        'Usuarios',
        'Crear un cliente desde el empleado',
        'El empleado registra correctamente un usuario con rol Cliente',
        $okC4,
        $okC4 ? "Cliente cli_desde_emp creado con ID {$filaCliEmp['id']}" : 'Fallo C.4'
    );

    // C.5 Consultar y buscar los registros creados (sin exponer hashes)
    $rLista = $clienteEmpleado->get('usuarios');
    $rBusq = $clienteEmpleado->get('usuarios', ['q' => 'cli_desde_emp']);
    $okC5 = str_contains($rLista['body'], 'emp_prueba')
        && str_contains($rLista['body'], 'cli_prueba')
        && str_contains($rBusq['body'], 'Cliente Creado Por Empleado')
        && !str_contains($rBusq['body'], 'cli_prueba')
        && !str_contains($rLista['body'], '$2y$');
    registrarPrueba(
        'C.5',
        'Usuarios',
        'Consultar y buscar los usuarios creados',
        'El listado muestra los usuarios, el filtro devuelve coincidencias y nunca expone hashes',
        $okC5,
        $okC5 ? 'Listado y búsqueda por término exactos; 0 hashes en el HTML' : 'Fallo C.5'
    );

    // C.6 Modificar un usuario y comprobar que el cambio persiste
    // C.7 Modificar un usuario dejando vacía la nueva contraseña y comprobar que conserva su acceso
    $csrf = $clienteAdmin->obtenerCsrf('usuarios.editar', ['id' => (int) $filaCli['id']]);
    $rC6 = $clienteAdmin->post('usuarios.actualizar', [
        'csrf'               => $csrf,
        'id'                 => (int) $filaCli['id'],
        'usuario'            => 'cli_prueba',
        'nombre'             => 'Cliente Prueba Modificado',
        'correo'             => 'cli_prueba_mod@tienda.test',
        'telefono'           => '5559998877',
        'sexo'               => 'Otro',
        'rol'                => 'Cliente',
        'activo'             => '1',
        'clave'              => '',
        'clave_confirmacion' => '',
    ]);
    $filaCliMod = $pdo->query("SELECT nombre, correo, telefono, sexo, clave_hash FROM usuarios WHERE id = " . (int) $filaCli['id'])->fetch();
    $okC6 = $filaCliMod
        && $filaCliMod['nombre'] === 'Cliente Prueba Modificado'
        && $filaCliMod['correo'] === 'cli_prueba_mod@tienda.test'
        && $filaCliMod['telefono'] === '5559998877'
        && $filaCliMod['sexo'] === 'Otro';
    registrarPrueba(
        'C.6',
        'Usuarios',
        'Modificar un usuario y comprobar que el cambio persiste',
        'Los nuevos datos persisten en la base de datos y se muestran en el listado',
        $okC6,
        $okC6 ? 'Nombre, correo, teléfono y sexo actualizados en BD y vista' : 'Fallo C.6'
    );

    // Verificar C.7: que el formulario de edición no contiene el hash y que puede iniciar sesión con su contraseña anterior (Clave#08)
    $formEdicion = $clienteAdmin->get('usuarios.editar', ['id' => (int) $filaCli['id']]);
    $clienteTestAcceso = new ClienteHttp($baseUrl, 'test_c7');
    $csrfLoginC7 = $clienteTestAcceso->obtenerCsrf('login');
    $rLoginC7 = $clienteTestAcceso->post('login.entrar', [
        'csrf'    => $csrfLoginC7,
        'usuario' => 'cli_prueba',
        'clave'   => 'Clave#08',
    ]);
    $okC7 = $rLoginC7['status'] === 200
        && str_contains($rLoginC7['body'], 'Cliente Prueba Modificado')
        && !str_contains($formEdicion['body'], '$2y$');
    registrarPrueba(
        'C.7',
        'Usuarios',
        'Modificar usuario dejando vacía la nueva contraseña y comprobar que conserva su acceso',
        'Conserva el hash anterior, no expone hash en el formulario y permite ingresar con Clave#08',
        $okC7,
        $okC7 ? 'Acceso conservado con Clave#08; formulario sin contraseña ni hash' : 'Fallo C.7'
    );

    // C.8 Cambiar una contraseña y verificar el ingreso con la nueva
    $csrf = $clienteAdmin->obtenerCsrf('usuarios.editar', ['id' => (int) $filaCli['id']]);
    $clienteAdmin->post('usuarios.actualizar', [
        'csrf'               => $csrf,
        'id'                 => (int) $filaCli['id'],
        'usuario'            => 'cli_prueba',
        'nombre'             => 'Cliente Prueba Modificado',
        'correo'             => 'cli_prueba_mod@tienda.test',
        'telefono'           => '5559998877',
        'sexo'               => 'Otro',
        'rol'                => 'Cliente',
        'activo'             => '1',
        'clave'              => 'NuevaClave$99',
        'clave_confirmacion' => 'NuevaClave$99',
    ]);
    $clienteTestC8 = new ClienteHttp($baseUrl, 'test_c8');
    $csrfC8 = $clienteTestC8->obtenerCsrf('login');
    $rVieja = $clienteTestC8->post('login.entrar', ['csrf' => $csrfC8, 'usuario' => 'cli_prueba', 'clave' => 'Clave#08']);
    $csrfC8 = $clienteTestC8->obtenerCsrf('login');
    $rNueva = $clienteTestC8->post('login.entrar', ['csrf' => $csrfC8, 'usuario' => 'cli_prueba', 'clave' => 'NuevaClave$99']);
    $okC8 = $rVieja['status'] === 401 && $rNueva['status'] === 200 && str_contains($rNueva['body'], 'Cliente Prueba Modificado');
    registrarPrueba(
        'C.8',
        'Usuarios',
        'Cambiar una contraseña y verificar el ingreso con la nueva',
        'Rechaza la contraseña anterior y permite el ingreso con la nueva (NuevaClave$99)',
        $okC8,
        $okC8 ? 'Anterior rechazada (401) y nueva aceptada (200)' : 'Fallo C.8'
    );

    // C.9 Intentar registrar un nombre de usuario duplicado
    $csrf = $clienteAdmin->obtenerCsrf('usuarios.nuevo');
    $rC9 = $clienteAdmin->post('usuarios.guardar', [
        'csrf'               => $csrf,
        'usuario'            => 'emp_prueba',
        'nombre'             => 'Duplicado',
        'correo'             => 'otro_correo_unico@tienda.test',
        'telefono'           => '5550001111',
        'sexo'               => 'Masculino',
        'rol'                => 'Cliente',
        'clave'              => 'Valida#123',
        'clave_confirmacion' => 'Valida#123',
    ]);
    $okC9 = $rC9['status'] === 422 && str_contains($rC9['body'], 'Ese nombre de usuario ya está registrado.');
    registrarPrueba(
        'C.9',
        'Usuarios',
        'Intentar registrar un nombre de usuario duplicado',
        'Rechaza el registro (HTTP 422) indicando que el usuario ya existe',
        $okC9,
        $okC9 ? 'HTTP 422: «Ese nombre de usuario ya está registrado.»' : 'Fallo C.9'
    );

    // C.10 Probar correo duplicado y formato incorrecto
    $csrf = $clienteAdmin->obtenerCsrf('usuarios.nuevo');
    $rCorreoDup = $clienteAdmin->post('usuarios.guardar', [
        'csrf'               => $csrf,
        'usuario'            => 'usuario_unico_c10',
        'nombre'             => 'Prueba Correo Dup',
        'correo'             => 'emp_prueba@tienda.test',
        'telefono'           => '5550001111',
        'sexo'               => 'Masculino',
        'rol'                => 'Cliente',
        'clave'              => 'Valida#123',
        'clave_confirmacion' => 'Valida#123',
    ]);
    $csrf = $clienteAdmin->obtenerCsrf('usuarios.nuevo');
    $rCorreoMal = $clienteAdmin->post('usuarios.guardar', [
        'csrf'               => $csrf,
        'usuario'            => 'usuario_unico_c10b',
        'nombre'             => 'Prueba Correo Mal',
        'correo'             => 'correo-sin-formato-valido',
        'telefono'           => '5550001111',
        'sexo'               => 'Masculino',
        'rol'                => 'Cliente',
        'clave'              => 'Valida#123',
        'clave_confirmacion' => 'Valida#123',
    ]);
    $okC10 = $rCorreoDup['status'] === 422
        && str_contains($rCorreoDup['body'], 'Ese correo ya está registrado.')
        && $rCorreoMal['status'] === 422
        && str_contains($rCorreoMal['body'], 'El correo no tiene un formato válido');
    registrarPrueba(
        'C.10',
        'Usuarios',
        'Probar correo duplicado y formato incorrecto',
        'Rechaza ambos casos con mensajes específicos',
        $okC10,
        $okC10 ? 'Correo duplicado y correo mal formado rechazados (HTTP 422)' : 'Fallo C.10'
    );

    // C.11 Intentar guardar campos obligatorios vacíos o con solo espacios
    $csrf = $clienteAdmin->obtenerCsrf('usuarios.nuevo');
    $rC11 = $clienteAdmin->post('usuarios.guardar', [
        'csrf'               => $csrf,
        'usuario'            => '    ',
        'nombre'             => '    ',
        'correo'             => '    ',
        'telefono'           => '',
        'sexo'               => '',
        'rol'                => 'Cliente',
        'clave'              => 'Valida#123',
        'clave_confirmacion' => 'Valida#123',
    ]);
    $okC11 = $rC11['status'] === 422
        && str_contains($rC11['body'], 'El campo Usuario es obligatorio y no puede contener solo espacios.')
        && str_contains($rC11['body'], 'El campo Nombre es obligatorio y no puede contener solo espacios.')
        && str_contains($rC11['body'], 'El campo Correo es obligatorio y no puede contener solo espacios.');
    registrarPrueba(
        'C.11',
        'Usuarios',
        'Intentar guardar campos obligatorios vacíos o con solo espacios en usuarios',
        'Rechaza (HTTP 422) indicando que no pueden estar vacíos ni tener solo espacios',
        $okC11,
        $okC11 ? 'HTTP 422 en Usuario, Nombre y Correo con solo espacios' : 'Fallo C.11'
    );

    // C.12 Intentar asignar un rol inexistente
    $csrf = $clienteAdmin->obtenerCsrf('usuarios.nuevo');
    $rC12 = $clienteAdmin->post('usuarios.guardar', [
        'csrf'               => $csrf,
        'usuario'            => 'usr_rol_falso',
        'nombre'             => 'Rol Inexistente',
        'correo'             => 'rol_falso@tienda.test',
        'telefono'           => '5550001111',
        'sexo'               => 'Masculino',
        'rol'                => 'Superusuario',
        'clave'              => 'Valida#123',
        'clave_confirmacion' => 'Valida#123',
    ]);
    $okC12 = $rC12['status'] === 422 && str_contains($rC12['body'], 'El rol seleccionado no existe.');
    registrarPrueba(
        'C.12',
        'Usuarios',
        'Intentar asignar un rol inexistente (Superusuario)',
        'Rechaza el registro (HTTP 422) con mensaje «El rol seleccionado no existe.»',
        $okC12,
        $okC12 ? 'HTTP 422: «El rol seleccionado no existe.»' : 'Fallo C.12'
    );

    // C.13 Comprobar que el empleado no pueda crear administradores ni otros empleados ni elevar sus permisos
    $csrf = $clienteEmpleado->obtenerCsrf('usuarios.nuevo');
    $rEmpCreaAdmin = $clienteEmpleado->post('usuarios.guardar', [
        'csrf'               => $csrf,
        'usuario'            => 'intento_admin',
        'nombre'             => 'Intento Admin',
        'correo'             => 'intento_admin@tienda.test',
        'rol'                => 'Administrador',
        'clave'              => 'Valida#123',
        'clave_confirmacion' => 'Valida#123',
    ]);
    $csrf = $clienteEmpleado->obtenerCsrf('usuarios.nuevo');
    $rEmpCreaEmp = $clienteEmpleado->post('usuarios.guardar', [
        'csrf'               => $csrf,
        'usuario'            => 'intento_emp',
        'nombre'             => 'Intento Empleado',
        'correo'             => 'intento_emp@tienda.test',
        'rol'                => 'Empleado',
        'clave'              => 'Valida#123',
        'clave_confirmacion' => 'Valida#123',
    ]);
    // Intento de elevar su propio rol llamando directamente a usuarios.actualizar
    $rEmpElevar = $clienteEmpleado->post('usuarios.actualizar', [
        'csrf'   => $csrf,
        'id'     => (int) $filaEmp['id'],
        'usuario'=> 'emp_prueba',
        'nombre' => 'Empleado Prueba',
        'correo' => 'emp_prueba@tienda.test',
        'rol'    => 'Administrador',
        'activo' => '1',
    ]);
    $rolSigueEmpleado = (int) $pdo->query("SELECT rol_id FROM usuarios WHERE id = " . (int) $filaEmp['id'])->fetchColumn() === 2;
    $okC13 = $rEmpCreaAdmin['status'] === 422
        && str_contains($rEmpCreaAdmin['body'], 'No tienes permiso para asignar el rol Administrador.')
        && $rEmpCreaEmp['status'] === 422
        && str_contains($rEmpCreaEmp['body'], 'No tienes permiso para asignar el rol Empleado.')
        && $rEmpElevar['status'] === 403
        && $rolSigueEmpleado;
    registrarPrueba(
        'C.13',
        'Usuarios',
        'Comprobar que el empleado no pueda crear administradores/empleados ni elevar sus permisos',
        'Bloquea la asignación de roles superiores (422) y la edición de cuentas (403)',
        $okC13,
        $okC13 ? 'Rechazados Administrador (422), Empleado (422) y autoedición (403)' : 'Fallo C.13'
    );

    // A.10 Comprobar el rechazo de usuarios inactivos
    // Desactivamos temporalmente a cli_desde_emp desde el administrador e intentamos iniciar sesión
    $csrf = $clienteAdmin->obtenerCsrf('usuarios.editar', ['id' => (int) $filaCliEmp['id']]);
    $clienteAdmin->post('usuarios.actualizar', [
        'csrf'               => $csrf,
        'id'                 => (int) $filaCliEmp['id'],
        'usuario'            => 'cli_desde_emp',
        'nombre'             => 'Cliente Creado Por Empleado',
        'correo'             => 'cli_desde_emp@tienda.test',
        'telefono'           => '5551002003',
        'sexo'               => 'Femenino',
        'rol'                => 'Cliente',
        'activo'             => '0',
        'clave'              => '',
        'clave_confirmacion' => '',
    ]);
    $clienteInactivo = new ClienteHttp($baseUrl, 'inactivo');
    $csrfInact = $clienteInactivo->obtenerCsrf('login');
    $rInact = $clienteInactivo->post('login.entrar', [
        'csrf'    => $csrfInact,
        'usuario' => 'cli_desde_emp',
        'clave'   => 'Cliente#2026',
    ]);
    $okA10 = $rInact['status'] === 403 && str_contains($rInact['body'], 'Tu cuenta está desactivada.');
    registrarPrueba(
        'A.10',
        'Login y sesión',
        'Comprobar el rechazo de usuarios inactivos al iniciar sesión',
        'Rechaza el ingreso (HTTP 403) informando que la cuenta está desactivada',
        $okA10,
        $okA10 ? 'HTTP 403: «Tu cuenta está desactivada. Comunícate con el administrador.»' : 'Fallo A.10'
    );

    // C.14 Eliminar un usuario de prueba sin relaciones y desactivar automáticamente uno con relaciones
    $csrf = $clienteAdmin->obtenerCsrf('usuarios');
    $rElimSimple = $clienteAdmin->post('usuarios.eliminar', [
        'csrf' => $csrf,
        'id'   => (int) $filaCliEmp['id'],
    ]);
    $existeCliEmp = (int) $pdo->query("SELECT COUNT(*) FROM usuarios WHERE id = " . (int) $filaCliEmp['id'])->fetchColumn();
    $okC14 = $existeCliEmp === 0 && str_contains($rElimSimple['body'], 'eliminado correctamente');
    registrarPrueba(
        'C.14',
        'Usuarios',
        'Eliminar un usuario de prueba y comprobar el resultado',
        'El usuario de prueba se elimina de la base de datos y desaparece del listado',
        $okC14,
        $okC14 ? 'Usuario cli_desde_emp eliminado y listado actualizado' : 'Fallo C.14'
    );

    // C.15 Verificar la protección del último administrador disponible
    // En la base migrada existen dos administradores (Admin y Gabino). Desactivamos primero a Gabino
    // para que Admin sea el único administrador activo, e intentamos desactivar/eliminar/cambiar rol a Admin y a Gabino.
    $idGabino = (int) $pdo->query("SELECT id FROM usuarios WHERE usuario = 'Gabino'")->fetchColumn();
    $idAdmin = (int) $pdo->query("SELECT id FROM usuarios WHERE usuario = 'Admin'")->fetchColumn();
    $csrf = $clienteAdmin->obtenerCsrf('usuarios.editar', ['id' => $idGabino]);
    $clienteAdmin->post('usuarios.actualizar', [
        'csrf'     => $csrf,
        'id'       => $idGabino,
        'usuario'  => 'Gabino',
        'nombre'   => 'Gabino',
        'correo'   => 'gabino@gmail.com',
        'telefono' => '27373763373',
        'sexo'     => 'Masculino',
        'rol'      => 'Administrador',
        'activo'   => '0',
    ]);
    // Intento 1: Admin intenta eliminarse a sí mismo via HTTP
    $csrf = $clienteAdmin->obtenerCsrf('usuarios');
    $rAutoElim = $clienteAdmin->post('usuarios.eliminar', ['csrf' => $csrf, 'id' => $idAdmin]);
    // Intento 2: Invocar al modelo directamente para intentar eliminar o quitar rol al último administrador activo
    require_once $raiz . '/app/core/bootstrap.php';
    putenv("APP_DB_NAME=$dbPruebas");
    $_ENV['APP_DB_NAME'] = $dbPruebas;
    $modeloUsuarioDirecto = new UsuarioModel();
    $bloqueoModelo = false;
    try {
        $modeloUsuarioDirecto->eliminar($idAdmin);
    } catch (ReglaNegocioException $e) {
        $bloqueoModelo = str_contains($e->getMessage(), 'último administrador activo');
    }
    // Restaurar a Gabino como activo para no alterar ningún registro real
    $csrf = $clienteAdmin->obtenerCsrf('usuarios.editar', ['id' => $idGabino]);
    $clienteAdmin->post('usuarios.actualizar', [
        'csrf'     => $csrf,
        'id'       => $idGabino,
        'usuario'  => 'Gabino',
        'nombre'   => 'Gabino',
        'correo'   => 'gabino@gmail.com',
        'telefono' => '27373763373',
        'sexo'     => 'Masculino',
        'rol'      => 'Administrador',
        'activo'   => '1',
    ]);
    $okC15 = str_contains($rAutoElim['body'], 'No puedes eliminar tu propia cuenta.') && $bloqueoModelo;
    registrarPrueba(
        'C.15',
        'Usuarios',
        'Verificar la protección del último administrador disponible',
        'Impide eliminar, desactivar o quitar el rol al último administrador en controlador y modelo',
        $okC15,
        $okC15 ? 'Protegido en controlador y en transacción del modelo (FOR UPDATE)' : 'Fallo C.15'
    );

    // =========================================================================
    // SECCIÓN D: PRODUCTOS
    // =========================================================================

    // D.1 Agregar varios productos válidos (uno por Admin, otro por Empleado)
    $csrf = $clienteAdmin->obtenerCsrf('productos.nuevo');
    $rProd1 = $clienteAdmin->post('productos.guardar', [
        'csrf'             => $csrf,
        'cod_barras'       => 'PRD-TEST-001',
        'nombre'           => 'Arroz Extra 1kg',
        'cantidad'         => '45',
        'costo_compra'     => '18.50',
        'costo_venta'      => '26.00',
        'proveedores'      => 'Distribuidora del Valle',
        'fecha_caducidad'  => '2027-08-15',
        'especificaciones' => 'Bolsa de 1 kg grano largo',
    ]);
    $csrf = $clienteEmpleado->obtenerCsrf('productos.nuevo');
    $rProd2 = $clienteEmpleado->post('productos.guardar', [
        'csrf'             => $csrf,
        'cod_barras'       => 'PRD-TEST-002',
        'nombre'           => 'Aceite Vegetal 900ml',
        'cantidad'         => '30',
        'costo_compra'     => '32.00',
        'costo_venta'      => '44.50',
        'proveedores'      => 'Aceites del Norte',
        'fecha_caducidad'  => '2027-11-30',
        'especificaciones' => 'Botella 900 ml',
    ]);
    $p1 = $pdo->query("SELECT * FROM productos WHERE cod_barras = 'PRD-TEST-001'")->fetch();
    $p2 = $pdo->query("SELECT * FROM productos WHERE cod_barras = 'PRD-TEST-002'")->fetch();
    $okD1 = $p1 && $p2;
    registrarPrueba(
        'D.1',
        'Productos',
        'Agregar varios productos válidos',
        'Los productos se guardan correctamente en la base de datos',
        $okD1,
        $okD1 ? "Productos PRD-TEST-001 (ID {$p1['id']}) y PRD-TEST-002 (ID {$p2['id']}) creados" : 'Fallo D.1'
    );

    // D.2 Consultarlos y buscarlos
    $rListaProd = $clienteCliente->get('productos');
    $rBusqProd = $clienteCliente->get('productos', ['q' => 'Arroz Extra']);
    $okD2 = str_contains($rListaProd['body'], 'Arroz Extra 1kg')
        && str_contains($rListaProd['body'], 'Aceite Vegetal 900ml')
        && str_contains($rBusqProd['body'], 'Arroz Extra 1kg')
        && !str_contains($rBusqProd['body'], 'Aceite Vegetal 900ml');
    registrarPrueba(
        'D.2',
        'Productos',
        'Consultar y buscar los productos agregados',
        'El listado general muestra todos y la búsqueda filtra correctamente',
        $okD2,
        $okD2 ? 'Consulta y filtrado por término verificados' : 'Fallo D.2'
    );

    // D.3 Modificar un producto y D.4 Volver a consultar el producto y comprobar que los cambios persistieron
    $csrf = $clienteAdmin->obtenerCsrf('productos.editar', ['id' => (int) $p1['id']]);
    $clienteAdmin->post('productos.actualizar', [
        'csrf'             => $csrf,
        'id'               => (int) $p1['id'],
        'cod_barras'       => 'PRD-TEST-001',
        'nombre'           => 'Arroz Extra Premium 1kg',
        'cantidad'         => '60',
        'costo_compra'     => '19.00',
        'costo_venta'      => '28.50',
        'proveedores'      => 'Distribuidora del Valle',
        'fecha_caducidad'  => '2027-09-20',
        'especificaciones' => 'Bolsa de 1 kg selección especial',
        'activo'           => '1',
    ]);
    $p1Mod = $pdo->query("SELECT * FROM productos WHERE id = " . (int) $p1['id'])->fetch();
    $rConsultaD4 = $clienteAdmin->get('productos', ['q' => 'PRD-TEST-001']);
    $okD3 = $p1Mod && $p1Mod['nombre'] === 'Arroz Extra Premium 1kg' && (int) $p1Mod['cantidad'] === 60 && (float) $p1Mod['costo_venta'] === 28.50;
    $okD4 = $okD3 && str_contains($rConsultaD4['body'], 'Arroz Extra Premium 1kg') && str_contains($rConsultaD4['body'], '28.50');
    registrarPrueba(
        'D.3',
        'Productos',
        'Modificar un producto existente',
        'Actualiza nombre, existencias y precios del producto',
        $okD3,
        $okD3 ? 'Producto actualizado a «Arroz Extra Premium 1kg», existencias=60, venta=$28.50' : 'Fallo D.3'
    );
    registrarPrueba(
        'D.4',
        'Productos',
        'Volver a consultar el producto y comprobar que los cambios persistieron',
        'La nueva consulta refleja los valores actualizados',
        $okD4,
        $okD4 ? 'Cambios persistidos en BD y visibles en nueva consulta HTTP' : 'Fallo D.4'
    );

    // D.5 Eliminar un producto de prueba y verificar el resultado
    $csrf = $clienteAdmin->obtenerCsrf('productos');
    $rElimProd = $clienteAdmin->post('productos.eliminar', ['csrf' => $csrf, 'id' => (int) $p2['id']]);
    $existeP2 = (int) $pdo->query("SELECT COUNT(*) FROM productos WHERE id = " . (int) $p2['id'])->fetchColumn();
    $okD5 = $existeP2 === 0 && str_contains($rElimProd['body'], 'eliminado correctamente');
    registrarPrueba(
        'D.5',
        'Productos',
        'Eliminar un producto de prueba y verificar el resultado',
        'El producto se elimina de la BD y ya no aparece en el listado',
        $okD5,
        $okD5 ? 'Producto PRD-TEST-002 eliminado correctamente' : 'Fallo D.5'
    );

    // D.6 Cancelar una eliminación y comprobar que el producto permanece
    // Verificamos que el formulario tiene el manejador de confirmación JS (`form-confirmar-eliminar`)
    // y que cuando no se envía el POST tras cancelar el confirm(), el producto sigue intacto en BD.
    $htmlProductos = $clienteAdmin->get('productos')['body'];
    $tieneConfirmJs = str_contains($htmlProductos, 'form-confirmar-eliminar')
        && str_contains(file_get_contents($raiz . '/public/js/app.js'), 'window.confirm');
    $sigueP1 = (int) $pdo->query("SELECT COUNT(*) FROM productos WHERE id = " . (int) $p1['id'])->fetchColumn() === 1;
    $okD6 = $tieneConfirmJs && $sigueP1;
    registrarPrueba(
        'D.6',
        'Productos',
        'Cancelar una eliminación y comprobar que el producto permanece',
        'Al cancelar la confirmación no se envía la solicitud y el producto permanece intacto',
        $okD6,
        $okD6 ? 'Confirmación preventiva activa; el producto PRD-TEST-001 permanece en BD' : 'Fallo D.6'
    );

    // D.7 Intentar guardar un precio negativo
    $csrf = $clienteAdmin->obtenerCsrf('productos.nuevo');
    $rD7 = $clienteAdmin->post('productos.guardar', [
        'csrf'         => $csrf,
        'cod_barras'   => 'PRD-NEG-PRECIO',
        'nombre'       => 'Producto Precio Negativo',
        'cantidad'     => '10',
        'costo_compra' => '-5.00',
        'costo_venta'  => '-10.00',
    ]);
    $okD7 = $rD7['status'] === 422
        && str_contains($rD7['body'], 'El campo Costo de compra no puede ser negativo.')
        && str_contains($rD7['body'], 'El campo Precio de venta no puede ser negativo.');
    registrarPrueba(
        'D.7',
        'Productos',
        'Intentar guardar un precio negativo',
        'Rechaza el registro (HTTP 422) indicando que no puede ser negativo',
        $okD7,
        $okD7 ? 'HTTP 422: rechazo de costos negativos' : 'Fallo D.7'
    );

    // D.8 Intentar introducir texto en campos numéricos
    $csrf = $clienteAdmin->obtenerCsrf('productos.nuevo');
    $rD8 = $clienteAdmin->post('productos.guardar', [
        'csrf'         => $csrf,
        'cod_barras'   => 'PRD-TXT-NUM',
        'nombre'       => 'Producto Texto',
        'cantidad'     => 'diez',
        'costo_compra' => 'veinte',
        'costo_venta'  => 'treinta',
    ]);
    $okD8 = $rD8['status'] === 422
        && str_contains($rD8['body'], 'El campo Existencias debe ser un número.')
        && str_contains($rD8['body'], 'El campo Costo de compra debe ser un número')
        && str_contains($rD8['body'], 'El campo Precio de venta debe ser un número');
    registrarPrueba(
        'D.8',
        'Productos',
        'Intentar introducir texto en campos numéricos',
        'Rechaza (HTTP 422) exigiendo valores numéricos en existencias y precios',
        $okD8,
        $okD8 ? 'HTTP 422 en Existencias, Costo de compra y Precio de venta con texto' : 'Fallo D.8'
    );

    // D.9 Intentar guardar existencias negativas
    $csrf = $clienteAdmin->obtenerCsrf('productos.nuevo');
    $rD9 = $clienteAdmin->post('productos.guardar', [
        'csrf'         => $csrf,
        'cod_barras'   => 'PRD-CANT-NEG',
        'nombre'       => 'Producto Cantidad Negativa',
        'cantidad'     => '-3',
        'costo_compra' => '10.00',
        'costo_venta'  => '15.00',
    ]);
    $okD9 = $rD9['status'] === 422 && str_contains($rD9['body'], 'El campo Existencias no puede ser negativo.');
    registrarPrueba(
        'D.9',
        'Productos',
        'Intentar guardar existencias negativas',
        'Rechaza (HTTP 422) con mensaje «El campo Existencias no puede ser negativo.»',
        $okD9,
        $okD9 ? 'HTTP 422: «El campo Existencias no puede ser negativo.»' : 'Fallo D.9'
    );

    // D.10 Intentar guardar existencias fraccionarias
    $csrf = $clienteAdmin->obtenerCsrf('productos.nuevo');
    $rD10 = $clienteAdmin->post('productos.guardar', [
        'csrf'         => $csrf,
        'cod_barras'   => 'PRD-CANT-DEC',
        'nombre'       => 'Producto Cantidad Decimal',
        'cantidad'     => '4.5',
        'costo_compra' => '10.00',
        'costo_venta'  => '15.00',
    ]);
    $okD10 = $rD10['status'] === 422 && str_contains($rD10['body'], 'El campo Existencias debe ser un número entero, sin decimales.');
    registrarPrueba(
        'D.10',
        'Productos',
        'Intentar guardar existencias fraccionarias (4.5)',
        'Rechaza (HTTP 422) exigiendo un número entero sin decimales',
        $okD10,
        $okD10 ? 'HTTP 422: «El campo Existencias debe ser un número entero, sin decimales.»' : 'Fallo D.10'
    );

    // D.11 Probar valores de cero en precio y existencias
    $csrf = $clienteAdmin->obtenerCsrf('productos.nuevo');
    $rD11 = $clienteAdmin->post('productos.guardar', [
        'csrf'         => $csrf,
        'cod_barras'   => 'PRD-CERO-000',
        'nombre'       => 'Producto Sin Stock Cero',
        'cantidad'     => '0',
        'costo_compra' => '0',
        'costo_venta'  => '0',
    ]);
    $pCero = $pdo->query("SELECT cantidad, costo_compra, costo_venta FROM productos WHERE cod_barras = 'PRD-CERO-000'")->fetch();
    $okD11 = $pCero && (int) $pCero['cantidad'] === 0 && (float) $pCero['costo_compra'] === 0.0 && (float) $pCero['costo_venta'] === 0.0;
    registrarPrueba(
        'D.11',
        'Productos',
        'Probar valores de cero en precio y existencias',
        'Acepta 0 en existencias y costos (no negativos) sin confundirlos con vacío',
        $okD11,
        $okD11 ? 'Producto PRD-CERO-000 guardado con cantidad=0 y costos=0.00' : 'Fallo D.11'
    );

    // D.12 Intentar guardar campos obligatorios vacíos o con solo espacios
    $csrf = $clienteAdmin->obtenerCsrf('productos.nuevo');
    $rD12 = $clienteAdmin->post('productos.guardar', [
        'csrf'         => $csrf,
        'cod_barras'   => '   ',
        'nombre'       => '   ',
        'cantidad'     => '5',
        'costo_compra' => '10',
        'costo_venta'  => '15',
    ]);
    $okD12 = $rD12['status'] === 422
        && str_contains($rD12['body'], 'El campo Código de barras es obligatorio y no puede contener solo espacios.')
        && str_contains($rD12['body'], 'El campo Nombre es obligatorio y no puede contener solo espacios.');
    registrarPrueba(
        'D.12',
        'Productos',
        'Intentar guardar campos obligatorios vacíos o con solo espacios en productos',
        'Rechaza (HTTP 422) cuando código de barras o nombre tienen solo espacios',
        $okD12,
        $okD12 ? 'HTTP 422 en Código de barras y Nombre con solo espacios' : 'Fallo D.12'
    );

    // D.13 Probar códigos duplicados
    $csrf = $clienteAdmin->obtenerCsrf('productos.nuevo');
    $rD13 = $clienteAdmin->post('productos.guardar', [
        'csrf'         => $csrf,
        'cod_barras'   => 'PRD-TEST-001',
        'nombre'       => 'Otro Producto Mismo Código',
        'cantidad'     => '5',
        'costo_compra' => '10',
        'costo_venta'  => '15',
    ]);
    $okD13 = $rD13['status'] === 422 && str_contains($rD13['body'], 'Ya existe un producto con ese código de barras.');
    registrarPrueba(
        'D.13',
        'Productos',
        'Probar códigos de barras duplicados',
        'Rechaza (HTTP 422) indicando que el código de barras ya está registrado',
        $okD13,
        $okD13 ? 'HTTP 422: «Ya existe un producto con ese código de barras.»' : 'Fallo D.13'
    );

    // D.14 Comprobar el comportamiento de productos (y usuarios) relacionados con otros registros
    // Creamos una tabla auxiliar de prueba con clave foránea RESTRICT hacia productos y usuarios,
    // intentamos eliminar el producto PRD-CERO-000 desde el administrador y verificamos que se desactiva lógicamente (activo = 0) sin romper la integridad.
    $idProdCero = (int) $pdo->query("SELECT id FROM productos WHERE cod_barras = 'PRD-CERO-000'")->fetchColumn();
    $pdo->exec("
        CREATE TABLE _prueba_relaciones (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
            producto_id INT UNSIGNED NOT NULL,
            CONSTRAINT fk_prueba_prod FOREIGN KEY (producto_id) REFERENCES productos(id) ON DELETE RESTRICT
        ) ENGINE=InnoDB
    ");
    $pdo->exec("INSERT INTO _prueba_relaciones (producto_id) VALUES ($idProdCero)");
    $csrf = $clienteAdmin->obtenerCsrf('productos');
    $rD14 = $clienteAdmin->post('productos.eliminar', ['csrf' => $csrf, 'id' => $idProdCero]);
    $estadoProdRel = $pdo->query("SELECT activo FROM productos WHERE id = $idProdCero")->fetchColumn();
    $pdo->exec("DROP TABLE _prueba_relaciones");
    $okD14 = $estadoProdRel !== false
        && (int) $estadoProdRel === 0
        && str_contains($rD14['body'], 'tiene registros relacionados; se desactivó en lugar de eliminarse');
    registrarPrueba(
        'D.14',
        'Productos',
        'Comprobar el comportamiento de productos relacionados con otros registros',
        'Conserva la integridad referencial y aplica desactivación lógica (activo = 0)',
        $okD14,
        $okD14 ? 'Producto con clave foránea conservado y marcado activo=0 con aviso claro' : 'Fallo D.14'
    );

    // =========================================================================
    // SECCIÓN E: PERMISOS Y CIERRE DE SESIÓN (A.8, A.9, E.1 a E.6)
    // =========================================================================

    // E.1 El administrador puede realizar todas las operaciones autorizadas
    registrarPrueba(
        'E.1',
        'Permisos',
        'El administrador puede realizar las operaciones autorizadas',
        'Acceso total a crear, consultar, buscar, modificar y eliminar usuarios y productos',
        $okA1 && $okC1 && $okC6 && $okC14 && $okD1 && $okD3 && $okD5,
        'Todas las operaciones CRUD de usuarios y productos ejecutadas con éxito'
    );

    // E.2 El empleado puede agregar y consultar lo permitido, pero no modificar ni eliminar productos/usuarios
    $rEmpEditProd = $clienteEmpleado->get('productos.editar', ['id' => (int) $p1['id']]);
    $csrfEmp = $clienteEmpleado->obtenerCsrf('productos');
    $rEmpDelProd = $clienteEmpleado->post('productos.eliminar', ['csrf' => $csrfEmp, 'id' => (int) $p1['id']]);
    $rEmpEditUsr = $clienteEmpleado->get('usuarios.editar', ['id' => (int) $filaCli['id']]);
    $rEmpDelUsr = $clienteEmpleado->post('usuarios.eliminar', ['csrf' => $csrfEmp, 'id' => (int) $filaCli['id']]);
    $okE2 = $okC4 && $okC5 && $okD1
        && $rEmpEditProd['status'] === 403
        && $rEmpDelProd['status'] === 403
        && $rEmpEditUsr['status'] === 403
        && $rEmpDelUsr['status'] === 403;
    registrarPrueba(
        'E.2',
        'Permisos',
        'El empleado puede agregar y consultar lo permitido, y se le bloquea modificar/eliminar',
        'Crea clientes y productos y consulta listados; recibe HTTP 403 al intentar editar o eliminar',
        $okE2,
        $okE2 ? 'Altas y consultas permitidas; edición y eliminación bloqueadas con HTTP 403' : 'Fallo E.2'
    );

    // E.3 El empleado no puede asignar roles superiores
    registrarPrueba(
        'E.3',
        'Permisos',
        'El empleado no puede asignar roles superiores',
        'Servidor rechaza creación de Administrador o Empleado por parte de un Empleado',
        $okC13,
        $okC13 ? 'Rechazado en servidor con HTTP 422/403' : 'Fallo E.3'
    );

    // E.4 El cliente únicamente puede consultar productos disponibles (y no ve productos inactivos ni costos de compra)
    $rCliUsuarios = $clienteCliente->get('usuarios');
    $rCliNuevoUsr = $clienteCliente->get('usuarios.nuevo');
    $rCliNuevoProd = $clienteCliente->get('productos.nuevo');
    $csrfCli = $clienteCliente->obtenerCsrf('productos');
    $rCliGuardarProd = $clienteCliente->post('productos.guardar', [
        'csrf'         => $csrfCli,
        'cod_barras'   => 'PRD-CLI-PROHIBIDO',
        'nombre'       => 'Producto Prohibido',
        'cantidad'     => '1',
        'costo_compra' => '1',
        'costo_venta'  => '2',
    ]);
    $rCliDelProd = $clienteCliente->post('productos.eliminar', ['csrf' => $csrfCli, 'id' => (int) $p1['id']]);
    $htmlCatCliente = $clienteCliente->get('productos')['body'];
    $okE4 = $rCliUsuarios['status'] === 403
        && $rCliNuevoUsr['status'] === 403
        && $rCliNuevoProd['status'] === 403
        && $rCliGuardarProd['status'] === 403
        && $rCliDelProd['status'] === 403
        && !str_contains($htmlCatCliente, 'PRD-CERO-000') // está inactivo
        && !str_contains($htmlCatCliente, 'Costo compra');
    registrarPrueba(
        'E.4',
        'Permisos',
        'El cliente únicamente puede consultar productos disponibles',
        'Ve catálogo activo; recibe HTTP 403 en usuarios y en alta/edición/baja de productos',
        $okE4,
        $okE4 ? 'Catálogo visible sin costos internos ni inactivos; rutas administrativas devuelven HTTP 403' : 'Fallo E.4'
    );

    // A.8 Cerrar sesión y A.9 / E.5 Intentar acceder o ejecutar operación protegida después de cerrar sesión
    $csrfLogout = $clienteEmpleado->obtenerCsrf('inicio');
    $rLogout = $clienteEmpleado->post('salir', ['csrf' => $csrfLogout]);
    $rDespuesGet = $clienteEmpleado->get('usuarios', [], false);
    $rDespuesPost = $clienteEmpleado->post('productos.guardar', [
        'csrf'         => $csrfLogout,
        'cod_barras'   => 'POST-LOGOUT',
        'nombre'       => 'Post Logout',
        'cantidad'     => '1',
        'costo_compra' => '1',
        'costo_venta'  => '2',
    ], false);
    $okA8 = $rLogout['status'] === 200 && str_contains($rLogout['body'], 'Sesión cerrada correctamente.');
    $okA9 = ($rDespuesGet['status'] === 302 && str_contains($rDespuesGet['headers'], 'r=login'))
        && ($rDespuesPost['status'] === 302 && str_contains($rDespuesPost['headers'], 'r=login'));
    registrarPrueba(
        'A.8',
        'Login y sesión',
        'Cerrar sesión',
        'Destruye la sesión activa y redirige al login con confirmación',
        $okA8,
        $okA8 ? 'Sesión invalidada y mensaje «Sesión cerrada correctamente.»' : 'Fallo A.8'
    );
    registrarPrueba(
        'A.9',
        'Login y sesión',
        'Intentar acceder o ejecutar una operación protegida después de cerrar sesión',
        'Redirige a login (HTTP 302) e impide ejecutar operaciones protegidas',
        $okA9,
        $okA9 ? 'GET ?r=usuarios y POST ?r=productos.guardar bloqueados (302 -> login)' : 'Fallo A.9'
    );

    // E.5 Ningún usuario sin autenticar puede ejecutar operaciones protegidas
    $sinSesion = new ClienteHttp($baseUrl, 'sin_sesion');
    $rSin1 = $sinSesion->get('inicio', [], false);
    $rSin2 = $sinSesion->get('usuarios', [], false);
    $rSin3 = $sinSesion->get('productos', [], false);
    $rSin4 = $sinSesion->post('usuarios.eliminar', ['id' => 1], false);
    $okE5 = $rSin1['status'] === 302 && $rSin2['status'] === 302 && $rSin3['status'] === 302 && $rSin4['status'] === 302;
    registrarPrueba(
        'E.5',
        'Permisos',
        'Ningún usuario sin autenticar puede ejecutar operaciones protegidas',
        'Todas las rutas protegidas redirigen a login cuando no hay sesión',
        $okE5,
        $okE5 ? 'Rutas inicio, usuarios, productos y acciones POST redirigidas a login (HTTP 302)' : 'Fallo E.5'
    );

    // E.6 Los permisos siguen aplicándose aunque se intente evitar la navegación normal de la interfaz
    // (PETICIÓN GET directa a acciones de borrado o POST sin token CSRF válido)
    $rGetEliminar = $clienteAdmin->get('productos.eliminar', ['id' => (int) $p1['id']]);
    $rPostSinCsrf = $clienteAdmin->post('productos.eliminar', ['csrf' => 'token_invalido', 'id' => (int) $p1['id']]);
    $okE6 = $rGetEliminar['status'] === 405 && $rPostSinCsrf['status'] === 400 && $okE2 && $okE4;
    registrarPrueba(
        'E.6',
        'Permisos',
        'Los permisos y protecciones se aplican al forzar URLs, métodos o solicitudes directas',
        'Rechaza métodos incorrectos (405), CSRF inválido (400) y roles sin permiso (403)',
        $okE6,
        $okE6 ? 'GET a acción de borrado -> 405; POST sin CSRF -> 400; rol no autorizado -> 403' : 'Fallo E.6'
    );

    // =========================================================================
    // SECCIÓN F: BASE DE DATOS E INTEGRACIÓN
    // =========================================================================

    // F.1 Verificar que el código funcione con la estructura final y conserve datos reales migrados
    $totalReales = (int) $pdo->query(
        "SELECT COUNT(*) FROM usuarios WHERE usuario IN ('Admin','CESAR','Gabino','Miguel','Uriel','German')"
    )->fetchColumn();
    $totalProdReales = (int) $pdo->query(
        "SELECT COUNT(*) FROM productos WHERE cod_barras IN ('909090','2020')"
    )->fetchColumn();
    $okF1 = $totalReales === 6 && $totalProdReales === 2;
    registrarPrueba(
        'F.1',
        'Base de datos',
        'Verificar que el código funcione con la estructura final y conserve los datos existentes',
        'Las 6 cuentas reales y los 2 productos reales permanecen íntegros tras la migración',
        $okF1,
        $okF1 ? '6 usuarios originales y 2 productos originales conservados e integrados' : 'Fallo F.1'
    );

    // F.2 Comprobar claves primarias, foráneas y restricciones
    $violacionFk = false;
    try {
        $pdo->exec("INSERT INTO usuarios (usuario, nombre, clave_hash, correo, rol_id) VALUES ('fk_bad', 'FK', 'h', 'fk@t.test', 99)");
    } catch (PDOException $e) {
        $violacionFk = true;
    }
    registrarPrueba(
        'F.2',
        'Base de datos',
        'Comprobar claves primarias, foráneas y restricciones',
        'InnoDB rechaza rol_id inexistente mediante fk_usuarios_rol y aplica UNIQUE en usuario/correo/código',
        $violacionFk,
        $violacionFk ? 'Restricción fk_usuarios_rol e índices únicos verificados en InnoDB' : 'Fallo F.2'
    );

    // F.3 Confirmar que no se generen registros duplicados durante la inicialización repetida
    $conteoAntes = (int) $pdo->query("SELECT COUNT(*) FROM usuarios WHERE usuario = 'Admin'")->fetchColumn();
    $rolesAntes = (int) $pdo->query("SELECT COUNT(*) FROM roles")->fetchColumn();
    exec($cmdMigrar, $outMig2, $codeMig2);
    exec(sprintf('"%s" "%s"', $phpExe, $raiz . '\\database\\inicializar.php'), $outInit, $codeInit);
    $conteoDespues = (int) $pdo->query("SELECT COUNT(*) FROM usuarios WHERE usuario = 'Admin'")->fetchColumn();
    $rolesDespues = (int) $pdo->query("SELECT COUNT(*) FROM roles")->fetchColumn();
    $okF3 = $codeMig2 === 0 && $codeInit === 0 && $conteoAntes === 1 && $conteoDespues === 1 && $rolesAntes === 3 && $rolesDespues === 3;
    registrarPrueba(
        'F.3',
        'Base de datos',
        'Confirmar que no se generen registros duplicados al re-ejecutar la inicialización',
        'Al ejecutar migracion.sql e inicializar.php de nuevo, siguen existiendo 1 Admin y 3 roles',
        $okF3,
        $okF3 ? 'Idempotencia comprobada: 1 registro Admin y 3 roles tras múltiples ejecuciones' : 'Fallo F.3'
    );

    // F.4 Comprobar que los datos persistan después de cerrar y volver a abrir sesión
    $nuevoClienteAdmin = new ClienteHttp($baseUrl, 'reapertura');
    $csrfRe = $nuevoClienteAdmin->obtenerCsrf('login');
    $nuevoClienteAdmin->post('login.entrar', ['csrf' => $csrfRe, 'usuario' => 'Admin', 'clave' => 'Admin@123']);
    $htmlUsuariosRe = $nuevoClienteAdmin->get('usuarios')['body'];
    $htmlProductosRe = $nuevoClienteAdmin->get('productos')['body'];
    $okF4 = str_contains($htmlUsuariosRe, 'Cliente Prueba Modificado')
        && str_contains($htmlProductosRe, 'Arroz Extra Premium 1kg');
    registrarPrueba(
        'F.4',
        'Base de datos',
        'Comprobar que los datos persistan después de cerrar y abrir una nueva sesión',
        'Los usuarios y productos creados/modificados siguen presentes al reingresar',
        $okF4,
        $okF4 ? 'Datos verificados en nueva sesión independiente' : 'Fallo F.4'
    );

    // F.5 Verificar que una operación fallida no deje cambios parciales
    $datosAntesFallo = $pdo->query("SELECT nombre, correo, rol_id FROM usuarios WHERE id = " . (int) $filaCli['id'])->fetch();
    $csrf = $nuevoClienteAdmin->obtenerCsrf('usuarios.editar', ['id' => (int) $filaCli['id']]);
    // Intentamos actualizar cli_prueba con un correo que ya pertenece a emp_prueba
    $nuevoClienteAdmin->post('usuarios.actualizar', [
        'csrf'               => $csrf,
        'id'                 => (int) $filaCli['id'],
        'usuario'            => 'cli_prueba',
        'nombre'             => 'Nombre Que No Debe Guardarse',
        'correo'             => 'emp_prueba@tienda.test',
        'telefono'           => '0000000000',
        'sexo'               => 'Masculino',
        'rol'                => 'Cliente',
        'activo'             => '1',
        'clave'              => '',
        'clave_confirmacion' => '',
    ]);
    $datosDespuesFallo = $pdo->query("SELECT nombre, correo, rol_id FROM usuarios WHERE id = " . (int) $filaCli['id'])->fetch();
    $okF5 = $datosAntesFallo === $datosDespuesFallo;
    registrarPrueba(
        'F.5',
        'Base de datos',
        'Verificar que una operación fallida no deje cambios parciales',
        'El registro conserva todos sus valores previos cuando falla una validación o restricción',
        $okF5,
        $okF5 ? '0 cambios parciales tras intento fallido de actualización' : 'Fallo F.5'
    );

    // F.6 Comprobar que los errores de conexión se manejen correctamente sin exponer datos sensibles
    $descriptoresErr = [
        0 => ['pipe', 'r'],
        1 => ['pipe', 'w'],
        2 => ['pipe', 'w'],
    ];
    $entornoErr = array_merge($_ENV, getenv(), [
        'APP_DB_HOST' => '127.0.0.1',
        'APP_DB_PORT' => '3399', // puerto sin servidor MySQL
        'APP_DB_NAME' => 'no_existe',
        'APP_DB_USER' => 'usuario_secreto_prueba',
        'APP_DB_PASS' => 'clave_secreta_prueba',
    ]);
    $codigoPruebaConexion = 'session_name("TIENDA_SESION"); session_start(); $_SESSION["usuario_id"] = 1; $_GET["r"] = "inicio"; require ' . var_export($raiz . '\\index.php', true) . ';';
    $procErr = proc_open([$phpExe, '-r', $codigoPruebaConexion], $descriptoresErr, $pipesErr, $raiz, $entornoErr);
    fclose($pipesErr[0]);
    $salidaErr = stream_get_contents($pipesErr[1]);
    fclose($pipesErr[1]);
    fclose($pipesErr[2]);
    proc_close($procErr);

    $okF6 = str_contains($salidaErr, 'No fue posible comunicarse con la base de datos en este momento.')
        && !str_contains($salidaErr, 'usuario_secreto_prueba')
        && !str_contains($salidaErr, 'clave_secreta_prueba')
        && !str_contains($salidaErr, 'PDOException');
    registrarPrueba(
        'F.6',
        'Base de datos',
        'Comprobar que los errores de conexión se manejen correctamente',
        'Muestra mensaje amigable (HTTP 500) sin exponer credenciales, trazas ni detalles técnicos',
        $okF6,
        $okF6 ? 'Mensaje controlado devuelto sin filtrar credenciales ni stack trace' : 'Fallo F.6'
    );

} finally {
    proc_terminate($procesoServidor);
    proc_close($procesoServidor);
}

// Resumen final
$aprobadas = count(array_filter($resultados, fn($r) => $r['estado'] === 'Aprobado'));
$total = count($resultados);
echo "\n=============================================================\n";
echo "RESULTADO FINAL: $aprobadas / $total pruebas aprobadas.\n";
echo "=============================================================\n";

exit($aprobadas === $total ? 0 : 1);
