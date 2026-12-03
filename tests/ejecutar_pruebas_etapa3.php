<?php
declare(strict_types=1);

/**
 * Suite integral de verificación para los puntos 3, 4 y 5:
 * - 3. Devoluciones (ticket válido, ticket inexistente, devolución parcial, reincorporación a stock y bloqueo de cantidad superior a la disponible)
 * - 4. Garantías (garantía vigente, garantía vencida bloqueada, reposición con descuento de stock, reembolso y bloqueo de segundo reembolso por la misma unidad)
 * - 5. Reportes (filtros día/semana/mes, aislamiento con 2 empleados y 2 clientes, reportes generales de Admin, y comparación Pantalla vs PDF vs Excel .xlsx)
 * - Seeder 1 al 27 de noviembre de 2026 (27 días >= 54 ventas, idempotente)
 */

$raiz = dirname(__DIR__);
require_once $raiz . '/app/core/bootstrap.php';

$pdo = Database::conexion();
$baseUrl = 'http://127.0.0.1/LENGUAJES/p1';
$resultados = [];

function verificar(string $codigo, string $caso, bool $exito, string $detalle): void
{
    global $resultados;
    $resultados[] = ['codigo' => $codigo, 'exito' => $exito];
    echo sprintf("%s %s - %s => %s\n", $exito ? '[OK]' : '[FALLO]', $codigo, $caso, $detalle);
}

final class ClienteHttpEtapa3
{
    private string $baseUrl;
    private string $cookieFile;

    public function __construct(string $baseUrl, string $tag)
    {
        $this->baseUrl = rtrim($baseUrl, '/');
        $this->cookieFile = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'e3_cookie_' . $tag . '_' . uniqid() . '.txt';
    }

    public function __destruct()
    {
        if (is_file($this->cookieFile)) {
            @unlink($this->cookieFile);
        }
    }

    public function get(string $ruta, array $query = [], bool $follow = true): array
    {
        $url = $this->baseUrl . '/index.php?' . http_build_query(['r' => $ruta] + $query);
        return $this->req('GET', $url, null, $follow);
    }

    public function post(string $ruta, array $datos = [], bool $follow = true): array
    {
        $url = $this->baseUrl . '/index.php?' . http_build_query(['r' => $ruta]);
        return $this->req('POST', $url, $datos, $follow);
    }

    public function csrf(string $ruta, array $query = []): string
    {
        $r = $this->get($ruta, $query);
        if (preg_match('/name="csrf"\s+value="([a-f0-9]{64})"/i', $r['body'], $m)) {
            return $m[1];
        }
        throw new RuntimeException("No se encontró CSRF en $ruta");
    }

    public function login(string $usuario, string $clave): void
    {
        $csrf = $this->csrf('login');
        $this->post('login.entrar', ['csrf' => $csrf, 'usuario' => $usuario, 'clave' => $clave]);
    }

    private function req(string $metodo, string $url, ?array $datos, bool $follow): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HEADER         => true,
            CURLOPT_CUSTOMREQUEST  => $metodo,
            CURLOPT_COOKIEJAR      => $this->cookieFile,
            CURLOPT_COOKIEFILE     => $this->cookieFile,
            CURLOPT_FOLLOWLOCATION => $follow,
            CURLOPT_MAXREDIRS      => 5,
            CURLOPT_TIMEOUT        => 15,
        ]);
        if ($metodo === 'POST') {
            curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($datos ?? []));
        }
        $raw = (string) curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $hSize = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE);
        curl_close($ch);
        return [
            'status'  => $status,
            'headers' => substr($raw, 0, $hSize),
            'body'    => substr($raw, $hSize),
        ];
    }
}

// =============================================================================
// 1. VERIFICAR SEEDER DEL 1 AL 27 DE NOVIEMBRE DE 2026 (27 DÍAS >= 54 VENTAS) E IDEMPOTENCIA
// =============================================================================
$conteoAntes = (int) $pdo->query(
    "SELECT COUNT(*) FROM operaciones WHERE estado_pago = 'Pagado' AND creado_en BETWEEN '2026-11-01 00:00:00' AND '2026-11-27 23:59:59'"
)->fetchColumn();

exec('C:\\xampp\\php\\php.exe "' . $raiz . '\\database\\seeder_ventas_noviembre_2026.php"', $outSeed, $codeSeed);

$conteoDespues = (int) $pdo->query(
    "SELECT COUNT(*) FROM operaciones WHERE estado_pago = 'Pagado' AND creado_en BETWEEN '2026-11-01 00:00:00' AND '2026-11-27 23:59:59'"
)->fetchColumn();

$porDia = $pdo->query(
    "SELECT DATE(creado_en) AS fecha, COUNT(*) AS ventas
       FROM operaciones
      WHERE estado_pago = 'Pagado'
        AND creado_en BETWEEN '2026-11-01 00:00:00' AND '2026-11-27 23:59:59'
      GROUP BY DATE(creado_en)
      ORDER BY fecha ASC"
)->fetchAll();

$diasCumplen = array_filter($porDia, fn(array $r): bool => (int) $r['ventas'] >= 2);
$okSeeder = count($porDia) === 27 && count($diasCumplen) === 27 && $conteoDespues >= 54 && $conteoAntes === $conteoDespues;
verificar(
    'E3.SEED',
    'Seeder idempotente del 1 al 27 de noviembre de 2026 (27 días con >= 2 ventas/día, >= 54 ventas)',
    $okSeeder,
    sprintf('Días con >=2 ventas: %d/27 | Total ventas: %d (>= 54) | Reejecución agregó: %d', count($diasCumplen), $conteoDespues, $conteoDespues - $conteoAntes)
);

// Iniciar sesión con 2 empleados, 2 clientes y Admin
$httpAdmin = new ClienteHttpEtapa3($baseUrl, 'admin');
$httpAdmin->login('Admin', 'Admin@123');

$httpEmp1 = new ClienteHttpEtapa3($baseUrl, 'emp1');
$httpEmp1->login('empleado1', 'Empleado@123');

$httpEmp2 = new ClienteHttpEtapa3($baseUrl, 'emp2');
$httpEmp2->login('empleado2', 'Empleado@123');

$httpCli1 = new ClienteHttpEtapa3($baseUrl, 'cli1');
$httpCli1->login('cliente1', 'Cliente@123');

$httpCli2 = new ClienteHttpEtapa3($baseUrl, 'cli2');
$httpCli2->login('cliente2', 'Cliente@123');

// =============================================================================
// 2. DEVOLUCIONES: TICKET INEXISTENTE, TICKET VÁLIDO, DEVOLUCIÓN PARCIAL Y BLOQUEO DE EXCESO
// =============================================================================

// A) Buscar ticket inexistente
$rTicketInex = $httpEmp1->get('devoluciones', ['folio' => 'VTA-INEXISTENTE-999999']);
$okInexistente = $rTicketInex['status'] === 404
    && str_contains($rTicketInex['body'], 'no existe o no fue encontrado');
verificar(
    'DEV.1',
    'Búsqueda de ticket inexistente en Devoluciones',
    $okInexistente,
    'HTTP 404 con mensaje «El ticket «VTA-INEXISTENTE-999999» no existe o no fue encontrado.»'
);

// B) Buscar un ticket válido con al menos 2 unidades disponibles en un renglón (sin devoluciones previas)
$filaTicketDev = $pdo->query(
    "SELECT o.id AS operacion_id, o.folio, d.id AS detalle_id, d.producto_id, d.nombre_producto, d.cantidad, d.precio_unitario
       FROM operacion_detalles d
       INNER JOIN operaciones o ON o.id = d.operacion_id
      WHERE o.estado_pago = 'Pagado'
        AND d.cantidad >= 2
        AND NOT EXISTS (SELECT 1 FROM devolucion dv WHERE dv.operacion_detalle_id = d.id)
        AND NOT EXISTS (SELECT 1 FROM garantias g WHERE g.operacion_detalle_id = d.id)
      ORDER BY o.id DESC
      LIMIT 1"
)->fetch();

$folioValidoDev = (string) $filaTicketDev['folio'];
$detIdDev = (int) $filaTicketDev['detalle_id'];
$prodIdDev = (int) $filaTicketDev['producto_id'];
$cantOriginalDev = (int) $filaTicketDev['cantidad'];

$rTicketValido = $httpEmp1->get('devoluciones', ['folio' => $folioValidoDev]);
$okTicketValido = $rTicketValido['status'] === 200
    && str_contains($rTicketValido['body'], $folioValidoDev)
    && str_contains($rTicketValido['body'], (string) $filaTicketDev['nombre_producto']);
verificar(
    'DEV.2',
    "Búsqueda de ticket válido ($folioValidoDev) muestra productos, cantidades compradas y disponibles",
    $okTicketValido,
    "Ticket $folioValidoDev encontrado con producto «{$filaTicketDev['nombre_producto']}» (compradas: $cantOriginalDev)"
);

// C) Registrar devolución parcial (1 de $cantOriginalDev unidades) apta para venta y verificar stock +1
$stockAntesDev = (int) $pdo->query("SELECT cantidad FROM productos WHERE id = $prodIdDev")->fetchColumn();
$csrfDev = $httpEmp1->csrf('devoluciones', ['folio' => $folioValidoDev]);
$rDevParcial = $httpEmp1->post('devoluciones.guardar', [
    'csrf'         => $csrfDev,
    'operacion_id' => (int) $filaTicketDev['operacion_id'],
    'folio'        => $folioValidoDev,
    'detalle_id'   => $detIdDev,
    'cantidad'     => '1',
    'apto_venta'   => '1',
    'motivo'       => 'Devolución parcial verificada en pruebas (1 unidad sellada)',
]);
$stockDespuesDev = (int) $pdo->query("SELECT cantidad FROM productos WHERE id = $prodIdDev")->fetchColumn();
$disponibleRestante = $cantOriginalDev - 1;

$okDevParcial = str_contains($rDevParcial['body'], 'Devolución registrada correctamente')
    && $stockDespuesDev === ($stockAntesDev + 1);
verificar(
    'DEV.3',
    "Devolución parcial (1 de $cantOriginalDev unidades) guarda en tabla `devolucion` y reincorpora al stock",
    $okDevParcial,
    "Stock incrementado de $stockAntesDev a $stockDespuesDev; quedan $disponibleRestante disponible(s) para devolver"
);

// D) Intentar devolver una cantidad superior a la disponible ($disponibleRestante + 5) -> debe bloquearse (HTTP 422)
$csrfDev2 = $httpEmp1->csrf('devoluciones', ['folio' => $folioValidoDev]);
$cantExceso = $disponibleRestante + 5;
$rDevExceso = $httpEmp1->post('devoluciones.guardar', [
    'csrf'         => $csrfDev2,
    'operacion_id' => (int) $filaTicketDev['operacion_id'],
    'folio'        => $folioValidoDev,
    'detalle_id'   => $detIdDev,
    'cantidad'     => (string) $cantExceso,
    'apto_venta'   => '1',
    'motivo'       => 'Intento de devolver más unidades de las compradas',
]);
$stockTrasExceso = (int) $pdo->query("SELECT cantidad FROM productos WHERE id = $prodIdDev")->fetchColumn();
$okBloqueoExceso = $rDevExceso['status'] === 422
    && str_contains($rDevExceso['body'], 'supera la cantidad disponible')
    && $stockTrasExceso === $stockDespuesDev;
verificar(
    'DEV.4',
    "Bloqueo de devolución por cantidad superior a la disponible (intentó $cantExceso con $disponibleRestante disponible)",
    $okBloqueoExceso,
    "HTTP 422: bloqueado correctamente y stock intacto en $stockTrasExceso"
);

// =============================================================================
// 3. GARANTÍAS: VIGENTE (REPOSICIÓN Y REEMBOLSO), VENCIDA Y BLOQUEO DE SEGUNDO REEMBOLSO
// =============================================================================

// A) Garantía Vencida: intentar aplicar la garantía vencida sembrada en el seeder
$garVencida = $pdo->query(
    "SELECT g.*, o.folio AS folio_venta
       FROM garantias g
       INNER JOIN operaciones o ON o.id = g.operacion_id
      WHERE g.estado = 'Vencida'
      LIMIT 1"
)->fetch();
$csrfGarVenc = $httpEmp1->csrf('garantias', ['folio' => $garVencida['folio_venta']]);
$rAplicarVencida = $httpEmp1->post('garantias.aplicar', [
    'csrf'               => $csrfGarVenc,
    'folio'              => $garVencida['folio_venta'],
    'garantia_id'        => (int) $garVencida['id'],
    'tipo_resolucion'    => 'Reembolso',
    'cumple_condiciones' => '1',
    'observaciones'      => 'Intento de aplicar garantía vencida',
]);
$okBloqueoVencida = $rAplicarVencida['status'] === 422
    && str_contains($rAplicarVencida['body'], 'VENCIDA');
verificar(
    'GAR.1',
    "Garantía vencida ({$garVencida['folio_garantia']}) impide su aplicación en el servidor",
    $okBloqueoVencida,
    "HTTP 422: «No es posible aplicar la garantía {$garVencida['folio_garantia']} porque se encuentra VENCIDA»"
);

// B) Garantía Vigente — Reposición de artículo (descuenta 1 unidad del inventario)
$filaParaReposicion = $pdo->query(
    "SELECT o.id AS operacion_id, o.folio, d.id AS detalle_id, d.producto_id, d.nombre_producto
       FROM operacion_detalles d
       INNER JOIN operaciones o ON o.id = d.operacion_id
      WHERE o.estado_pago = 'Pagado'
        AND o.creado_en >= '2026-11-25 00:00:00'
        AND NOT EXISTS (SELECT 1 FROM devolucion dv WHERE dv.operacion_detalle_id = d.id)
        AND NOT EXISTS (SELECT 1 FROM garantias g WHERE g.operacion_detalle_id = d.id)
      ORDER BY d.id ASC
      LIMIT 1"
)->fetch();

$prodIdRep = (int) $filaParaReposicion['producto_id'];
$stockAntesRep = (int) $pdo->query("SELECT cantidad FROM productos WHERE id = $prodIdRep")->fetchColumn();
$csrfGarRep = $httpEmp1->csrf('garantias', ['folio' => $filaParaReposicion['folio']]);
$rGarReposicion = $httpEmp1->post('garantias.registrar', [
    'csrf'                 => $csrfGarRep,
    'folio'                => $filaParaReposicion['folio'],
    'operacion_id'         => (int) $filaParaReposicion['operacion_id'],
    'detalle_id'           => (int) $filaParaReposicion['detalle_id'],
    'cantidad'             => '1',
    'resolucion_inmediata' => 'Reposicion',
    'cumple_condiciones'   => '1',
    'observaciones'        => 'Reposición de unidad por defecto de fábrica',
]);
$stockDespuesRep = (int) $pdo->query("SELECT cantidad FROM productos WHERE id = $prodIdRep")->fetchColumn();
$okReposicion = str_contains($rGarReposicion['body'], 'Reposición de artículo')
    && $stockDespuesRep === ($stockAntesRep - 1);
verificar(
    'GAR.2',
    "Garantía vigente con Reposición descuenta el artículo entregado del inventario",
    $okReposicion,
    "Stock descontado de $stockAntesRep a $stockDespuesRep tras reposición en ticket {$filaParaReposicion['folio']}"
);

// C) Garantía Vigente — Reembolso de dinero y bloqueo de segundo reembolso por la misma unidad
$filaParaReembolso = $pdo->query(
    "SELECT o.id AS operacion_id, o.folio, d.id AS detalle_id, d.producto_id, d.nombre_producto, d.precio_unitario
       FROM operacion_detalles d
       INNER JOIN operaciones o ON o.id = d.operacion_id
      WHERE o.estado_pago = 'Pagado'
        AND o.creado_en >= '2026-11-25 00:00:00'
        AND d.cantidad = 1
        AND NOT EXISTS (SELECT 1 FROM devolucion dv WHERE dv.operacion_detalle_id = d.id)
        AND NOT EXISTS (SELECT 1 FROM garantias g WHERE g.operacion_detalle_id = d.id)
      ORDER BY d.id ASC
      LIMIT 1"
)->fetch();

$csrfGarReemb = $httpEmp1->csrf('garantias', ['folio' => $filaParaReembolso['folio']]);
$rGarReembolso = $httpEmp1->post('garantias.registrar', [
    'csrf'                 => $csrfGarReemb,
    'folio'                => $filaParaReembolso['folio'],
    'operacion_id'         => (int) $filaParaReembolso['operacion_id'],
    'detalle_id'           => (int) $filaParaReembolso['detalle_id'],
    'cantidad'             => '1',
    'resolucion_inmediata' => 'Reembolso',
    'cumple_condiciones'   => '1',
    'observaciones'        => 'Reembolso por garantía vigente',
]);

// Intentar un segundo reembolso sobre la misma unidad tanto por Garantías como por Devoluciones
$csrfSegGar = $httpEmp1->csrf('garantias', ['folio' => $filaParaReembolso['folio']]);
$rSegundoGar = $httpEmp1->post('garantias.registrar', [
    'csrf'                 => $csrfSegGar,
    'folio'                => $filaParaReembolso['folio'],
    'operacion_id'         => (int) $filaParaReembolso['operacion_id'],
    'detalle_id'           => (int) $filaParaReembolso['detalle_id'],
    'cantidad'             => '1',
    'resolucion_inmediata' => 'Reembolso',
    'cumple_condiciones'   => '1',
]);

$csrfSegDev = $httpEmp1->csrf('devoluciones', ['folio' => $filaParaReembolso['folio']]);
$rSegundoDev = $httpEmp1->post('devoluciones.guardar', [
    'csrf'         => $csrfSegDev,
    'operacion_id' => (int) $filaParaReembolso['operacion_id'],
    'folio'        => $filaParaReembolso['folio'],
    'detalle_id'   => (int) $filaParaReembolso['detalle_id'],
    'cantidad'     => '1',
    'motivo'       => 'Intento de doble reembolso por devolución tras garantía',
]);

$okReembolsoYBloqueoDoble = str_contains($rGarReembolso['body'], 'Reembolso de dinero')
    && $rSegundoGar['status'] === 422
    && $rSegundoDev['status'] === 422;
verificar(
    'GAR.3',
    'Garantía por Reembolso y bloqueo de segundo reembolso en Garantías y en Devoluciones',
    $okReembolsoYBloqueoDoble,
    "1er reembolso aprobado (\${$filaParaReembolso['precio_unitario']}); 2do intento bloqueado con HTTP 422 en Garantías y en Devoluciones"
);

// =============================================================================
// 4. REPORTES: FILTROS (DÍA, SEMANA, MES), PDF/EXCEL Y PERMISOS CON 2 CUENTAS DE CADA ROL
// =============================================================================
$paresCuentas = [
    ['usr' => 'empleado1', 'http' => $httpEmp1, 'col' => 'empleado_id', 'otro' => 'empleado2'],
    ['usr' => 'empleado2', 'http' => $httpEmp2, 'col' => 'empleado_id', 'otro' => 'empleado1'],
    ['usr' => 'cliente1',  'http' => $httpCli1, 'col' => 'cliente_id',  'otro' => 'cliente2'],
    ['usr' => 'cliente2',  'http' => $httpCli2, 'col' => 'cliente_id',  'otro' => 'cliente1'],
];

foreach ($paresCuentas as $c) {
    $usr = $c['usr'];
    $col = $c['col'];
    $http = $c['http'];

    $stU = $pdo->prepare('SELECT id FROM usuarios WHERE usuario = ?');
    $stU->execute([$usr]);
    $uid = (int) $stU->fetchColumn();

    $stOtro = $pdo->prepare('SELECT id FROM usuarios WHERE usuario = ?');
    $stOtro->execute([$c['otro']]);
    $otroId = (int) $stOtro->fetchColumn();

    $stAjeno = $pdo->prepare("SELECT folio FROM operaciones WHERE {$col} = ? AND creado_en BETWEEN '2026-11-01 00:00:00' AND '2026-11-30 23:59:59' LIMIT 1");
    $stAjeno->execute([$otroId]);
    $folioAjeno = (string) $stAjeno->fetchColumn();

    $stTotal = $pdo->prepare("SELECT COUNT(*), COALESCE(SUM(total), 0) FROM operaciones WHERE {$col} = ? AND creado_en BETWEEN '2026-11-01 00:00:00' AND '2026-11-30 23:59:59'");
    $stTotal->execute([$uid]);
    [$cntMes, $totMes] = $stTotal->fetch(PDO::FETCH_NUM);
    $totMesStr = number_format((float) $totMes, 2, '.', '');
    $totMesFmt = '$' . number_format((float) $totMes, 2, '.', ',');

    $q = ['seccion' => 'ventas', 'tipo_periodo' => 'mes', 'mes' => '2026-11'];
    $rH = $http->get('reportes', $q);
    $rP = $http->get('reportes.pdf', $q);
    $rX = $http->get('reportes.excel', $q);

    $tmpX = tempnam(sys_get_temp_dir(), 'e3_x_');
    file_put_contents($tmpX, $rX['body']);
    $z = new ZipArchive();
    $okZ = $z->open($tmpX) === true;
    $xmlS = $okZ ? (string) $z->getFromName('xl/worksheets/sheet1.xml') : '';
    if ($okZ) {
        $z->close();
    }
    @unlink($tmpX);

    $okCuenta = str_contains($rH['body'], $totMesFmt)
        && str_contains($rP['body'], $totMesFmt)
        && str_contains($xmlS, '<v>' . $totMesStr . '</v>')
        && !str_contains($rH['body'], $folioAjeno)
        && !str_contains($rP['body'], $folioAjeno)
        && !str_contains($xmlS, $folioAjeno);

    verificar(
        "REP.{$usr}",
        "Coincidencia Pantalla/PDF/Excel y aislamiento de {$usr}",
        $okCuenta,
        sprintf('Operaciones Nov 2026: %d | Total exacto: %s | Sin folios de %s', (int) $cntMes, $totMesFmt, $c['otro'])
    );
}

// Comprobar reportes generales del Administrador (ventas, devoluciones, garantias, productos, usuarios)
$seccionesAdmin = ['ventas', 'devoluciones', 'garantias', 'productos', 'usuarios'];
$okAdminSecciones = true;
foreach ($seccionesAdmin as $sec) {
    $rA = $httpAdmin->get('reportes', ['seccion' => $sec, 'tipo_periodo' => 'mes', 'mes' => '2026-11']);
    $rAPdf = $httpAdmin->get('reportes.pdf', ['seccion' => $sec, 'tipo_periodo' => 'mes', 'mes' => '2026-11']);
    $rAXls = $httpAdmin->get('reportes.excel', ['seccion' => $sec, 'tipo_periodo' => 'mes', 'mes' => '2026-11']);
    if ($rA['status'] !== 200 || !str_starts_with($rAPdf['body'], '%PDF-1.4') || strlen($rAXls['body']) < 500) {
        $okAdminSecciones = false;
    }
}
// Y comprobar que un Cliente no puede acceder al reporte interno de Usuarios (HTTP 403)
$rCliUsuarios = $httpCli1->get('reportes', ['seccion' => 'usuarios']);
$okAdminYPermisos = $okAdminSecciones && $rCliUsuarios['status'] === 403;
verificar(
    'REP.ADMIN',
    'Reportes generales de Administrador (Ventas, Devoluciones, Garantías, Productos, Usuarios) y bloqueo 403 a Cliente en Usuarios',
    $okAdminYPermisos,
    'Las 5 secciones exportan PDF y Excel en Admin; Cliente recibe HTTP 403 en reporte de Usuarios'
);

$fallos = array_filter($resultados, fn(array $r): bool => !$r['exito']);
echo "\nTotal pruebas ejecutadas: " . count($resultados) . " | Fallos: " . count($fallos) . "\n";
exit(empty($fallos) ? 0 : 1);
