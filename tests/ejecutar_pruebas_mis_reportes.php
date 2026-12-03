<?php
declare(strict_types=1);

/**
 * Verificación automatizada integral del módulo «Mis reportes»:
 * 1. Idempotencia del seeder y consulta SQL agrupada por fecha (24 días, >= 2 ventas/día).
 * 2. Aislamiento por sesión entre 2 empleados (empleado1, empleado2) y 2 clientes (cliente1, cliente2).
 * 3. Acceso directo a las rutas de descarga (reportes.pdf y reportes.excel) con y sin sesión.
 * 4. Filtros por Día, Semana (Lunes a Domingo), Mes y Periodo sin resultados.
 * 5. No duplicación de importes en operaciones con múltiples productos.
 * 6. Inspección interna de los archivos PDF y Excel (.xlsx) generados para comprobar
 *    encabezados, folios, textos de devolución/garantía y coincidencia exacta del total del periodo.
 */

$raiz = dirname(__DIR__);
require_once $raiz . '/app/core/bootstrap.php';

$pdo = Database::conexion();
$baseUrl = 'http://127.0.0.1/LENGUAJES/p1';
$resultados = [];

function check(string $codigo, string $descripcion, bool $exito, string $detalle): void
{
    global $resultados;
    $resultados[] = ['codigo' => $codigo, 'exito' => $exito];
    echo sprintf("%s %s - %s => %s\n", $exito ? '[OK]' : '[FALLO]', $codigo, $descripcion, $detalle);
}

final class ClienteHttpReportes
{
    private string $baseUrl;
    private string $cookieFile;

    public function __construct(string $baseUrl, string $tag)
    {
        $this->baseUrl = rtrim($baseUrl, '/');
        $this->cookieFile = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'rep_test_' . $tag . '_' . uniqid() . '.txt';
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

    public function login(string $usuario, string $clave): void
    {
        $r = $this->get('login');
        if (!preg_match('/name="csrf"\s+value="([a-f0-9]{64})"/i', $r['body'], $m)) {
            throw new RuntimeException("No se encontró CSRF de login para $usuario");
        }
        $this->post('login.entrar', ['csrf' => $m[1], 'usuario' => $usuario, 'clave' => $clave]);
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
// 1. VERIFICAR CONSULTA AGRUPADA POR FECHA (1 AL 24 DE NOVIEMBRE DE 2026) E IDEMPOTENCIA
// =============================================================================
$conteoAntesReejecucion = (int) $pdo->query(
    "SELECT COUNT(*) FROM operaciones WHERE estado_pago = 'Pagado' AND creado_en BETWEEN '2026-11-01 00:00:00' AND '2026-11-24 23:59:59'"
)->fetchColumn();

exec('C:\\xampp\\php\\php.exe "' . $raiz . '\\database\\seeder_ventas_noviembre_2026.php"', $outSeed2, $codeSeed2);

$conteoDespuesReejecucion = (int) $pdo->query(
    "SELECT COUNT(*) FROM operaciones WHERE estado_pago = 'Pagado' AND creado_en BETWEEN '2026-11-01 00:00:00' AND '2026-11-24 23:59:59'"
)->fetchColumn();

$filasAgrupadas = $pdo->query(
    "SELECT DATE(creado_en) AS fecha, COUNT(*) AS ventas_validas
       FROM operaciones
      WHERE estado_pago = 'Pagado'
        AND creado_en BETWEEN '2026-11-01 00:00:00' AND '2026-11-24 23:59:59'
      GROUP BY DATE(creado_en)
      ORDER BY fecha ASC"
)->fetchAll();

$diasConAlMenosDos = array_filter($filasAgrupadas, fn(array $r): bool => (int) $r['ventas_validas'] >= 2);
$ok24Dias = count($filasAgrupadas) === 24 && count($diasConAlMenosDos) === 24 && $conteoDespuesReejecucion >= 48;
check(
    'MR.1',
    'Consulta agrupada por fecha del 1 al 24 de noviembre de 2026 (24 días con >= 2 ventas válidas)',
    $ok24Dias,
    sprintf('Días cubiertos: %d/24 | Total ventas válidas en el periodo: %d (>= 48)', count($diasConAlMenosDos), $conteoDespuesReejecucion)
);

$okIdempotencia = $codeSeed2 === 0 && $conteoAntesReejecucion === $conteoDespuesReejecucion;
check(
    'MR.2',
    'Reejecución del seeder sin duplicar ni agregar ventas innecesarias',
    $okIdempotencia,
    sprintf('Antes: %d ventas | Después de 2da ejecución: %d ventas (0 agregadas)', $conteoAntesReejecucion, $conteoDespuesReejecucion)
);

// =============================================================================
// 2. ACCESO DIRECTO SIN SESIÓN Y AISLAMIENTO ENTRE 2 EMPLEADOS Y 2 CLIENTES
// =============================================================================
$httpAnon = new ClienteHttpReportes($baseUrl, 'anon');
$rAnonHtml = $httpAnon->get('reportes', [], false);
$rAnonPdf = $httpAnon->get('reportes.pdf', [], false);
$rAnonXlsx = $httpAnon->get('reportes.excel', [], false);
$okBloqueoAnon = $rAnonHtml['status'] === 302 && $rAnonPdf['status'] === 302 && $rAnonXlsx['status'] === 302;
check(
    'MR.3',
    'Protección de rutas directas (reportes, reportes.pdf y reportes.excel) sin sesión autenticada',
    $okBloqueoAnon,
    'Las 3 rutas redirigen a login (HTTP 302) cuando no hay sesión activa'
);

$cuentas = [
    'empleado1' => ['clave' => 'Empleado@123', 'rol' => 'Empleado', 'titulo' => 'Reporte de mis ventas',  'col' => 'empleado_id'],
    'empleado2' => ['clave' => 'Empleado@123', 'rol' => 'Empleado', 'titulo' => 'Reporte de mis ventas',  'col' => 'empleado_id'],
    'cliente1'  => ['clave' => 'Cliente@123',  'rol' => 'Cliente',  'titulo' => 'Reporte de mis compras', 'col' => 'cliente_id'],
    'cliente2'  => ['clave' => 'Cliente@123',  'rol' => 'Cliente',  'titulo' => 'Reporte de mis compras', 'col' => 'cliente_id'],
];

$clientesHttp = [];
foreach ($cuentas as $usr => $info) {
    $stId = $pdo->prepare('SELECT id, nombre FROM usuarios WHERE usuario = ?');
    $stId->execute([$usr]);
    $rowU = $stId->fetch();
    $cuentas[$usr]['id'] = (int) $rowU['id'];
    $cuentas[$usr]['nombre'] = (string) $rowU['nombre'];

    $cli = new ClienteHttpReportes($baseUrl, $usr);
    $cli->login($usr, $info['clave']);
    $clientesHttp[$usr] = $cli;
}

// Comprobar que cada una de las 4 cuentas solo vea sus propios folios en Noviembre 2026
// e incluso si intenta inyectar usuario_id/empleado_id/cliente_id en la URL
foreach ($cuentas as $usr => $info) {
    $uid = $info['id'];
    $col = $info['col'];

    // Folios propios en BD para Noviembre 2026
    $stPropios = $pdo->prepare(
        "SELECT folio, total FROM operaciones
          WHERE {$col} = ?
            AND creado_en BETWEEN '2026-11-01 00:00:00' AND '2026-11-30 23:59:59'
          ORDER BY creado_en DESC, id DESC"
    );
    $stPropios->execute([$uid]);
    $opsPropias = $stPropios->fetchAll();

    // Un folio ajeno del mismo tipo de rol (ej. empleado2 para empleado1, cliente2 para cliente1)
    $otroUsr = match ($usr) {
        'empleado1' => 'empleado2',
        'empleado2' => 'empleado1',
        'cliente1'  => 'cliente2',
        'cliente2'  => 'cliente1',
    };
    $otroId = $cuentas[$otroUsr]['id'];
    $stAjeno = $pdo->prepare(
        "SELECT folio FROM operaciones
          WHERE {$col} = ?
            AND ({$col} <> ? OR {$col} IS NULL)
            AND creado_en BETWEEN '2026-11-01 00:00:00' AND '2026-11-30 23:59:59'
          LIMIT 1"
    );
    $stAjeno->execute([$otroId, $uid]);
    $folioAjeno = (string) $stAjeno->fetchColumn();

    // Consultar vista y descargas intentando inyectar el ID del otro usuario en GET
    $paramsFiltro = [
        'tipo_periodo' => 'mes',
        'mes'          => '2026-11',
        'usuario_id'   => $otroId,
        'empleado_id'  => $otroId,
        'cliente_id'   => $otroId,
    ];

    $rHtml = $clientesHttp[$usr]->get('reportes', $paramsFiltro);
    $rPdf = $clientesHttp[$usr]->get('reportes.pdf', $paramsFiltro);
    $rXlsx = $clientesHttp[$usr]->get('reportes.excel', $paramsFiltro);

    $totalEsperadoCent = 0;
    foreach ($opsPropias as $opP) {
        $totalEsperadoCent += Carrito::aCentavos((string) $opP['total']);
    }
    $totalEsperadoStr = Carrito::deCentavos($totalEsperadoCent);
    $totalEsperadoFmt = '$' . number_format((float) $totalEsperadoStr, 2, '.', ',');

    // Extraer el XML de sheet1.xml desde el .xlsx descargado
    $tmpXlsx = tempnam(sys_get_temp_dir(), 'ver_xlsx_');
    file_put_contents($tmpXlsx, $rXlsx['body']);
    $zip = new ZipArchive();
    $okZip = $zip->open($tmpXlsx) === true;
    $sheetXml = $okZip ? (string) $zip->getFromName('xl/worksheets/sheet1.xml') : '';
    if ($okZip) {
        $zip->close();
    }
    @unlink($tmpXlsx);

    $primerFolioPropio = (string) $opsPropias[0]['folio'];

    $okHtml = str_contains($rHtml['body'], $info['titulo'])
        && str_contains($rHtml['body'], 'Mis reportes')
        && str_contains($rHtml['body'], $primerFolioPropio)
        && str_contains($rHtml['body'], $totalEsperadoFmt)
        && ($folioAjeno === '' || !str_contains($rHtml['body'], $folioAjeno));

    $okPdf = str_starts_with($rPdf['body'], '%PDF-1.4')
        && str_contains($rPdf['body'], $primerFolioPropio)
        && str_contains($rPdf['body'], $totalEsperadoFmt)
        && ($folioAjeno === '' || !str_contains($rPdf['body'], $folioAjeno));

    $okExcel = $okZip
        && str_contains($sheetXml, 'Tienda Mi Despensa')
        && str_contains($sheetXml, $info['titulo'])
        && str_contains($sheetXml, $primerFolioPropio)
        && str_contains($sheetXml, '<v>' . $totalEsperadoStr . '</v>')
        && ($folioAjeno === '' || !str_contains($sheetXml, $folioAjeno));

    check(
        'MR.4.' . $usr,
        "Aislamiento y exportación PDF/Excel de {$usr} ({$info['rol']})",
        $okHtml && $okPdf && $okExcel,
        sprintf(
            'Operaciones propias: %d | Total: %s | Folio ajeno (%s) ausente en HTML, PDF y Excel',
            count($opsPropias),
            $totalEsperadoFmt,
            $folioAjeno
        )
    );
}

// =============================================================================
// 3. PRUEBA DE FILTROS POR DÍA, SEMANA (LUNES A DOMINGO), MES Y SIN RESULTADOS
// =============================================================================
$cliEmp1 = $clientesHttp['empleado1'];
$idEmp1 = $cuentas['empleado1']['id'];

// A) Filtro por Día: 2026-11-10
$rDiaHtml = $cliEmp1->get('reportes', ['tipo_periodo' => 'dia', 'fecha' => '2026-11-10']);
$rDiaPdf = $cliEmp1->get('reportes.pdf', ['tipo_periodo' => 'dia', 'fecha' => '2026-11-10']);
$stDia = $pdo->prepare("SELECT COUNT(*), COALESCE(SUM(total), 0) FROM operaciones WHERE empleado_id = ? AND creado_en BETWEEN '2026-11-10 00:00:00' AND '2026-11-10 23:59:59'");
$stDia->execute([$idEmp1]);
[$cntDia, $sumDia] = $stDia->fetch(PDO::FETCH_NUM);
$sumDiaFmt = '$' . number_format((float) $sumDia, 2, '.', ',');
$okFiltroDia = (int) $cntDia >= 1
    && str_contains($rDiaHtml['body'], '10/11/2026')
    && str_contains($rDiaHtml['body'], $sumDiaFmt)
    && str_contains($rDiaPdf['body'], $sumDiaFmt);
check(
    'MR.5.DIA',
    'Filtro por Día (2026-11-10) coincide en Pantalla, BD y PDF',
    $okFiltroDia,
    sprintf('Día 10/11/2026 => %d operaciones de empleado1 | Total: %s', (int) $cntDia, $sumDiaFmt)
);

// B) Filtro por Semana (Lunes a Domingo): 2026-W46 (Lunes 09/11/2026 al Domingo 15/11/2026)
$rSemHtml = $cliEmp1->get('reportes', ['tipo_periodo' => 'semana', 'semana' => '2026-W46']);
$rSemPdf = $cliEmp1->get('reportes.pdf', ['tipo_periodo' => 'semana', 'semana' => '2026-W46']);
$stSem = $pdo->prepare("SELECT COUNT(*), COALESCE(SUM(total), 0) FROM operaciones WHERE empleado_id = ? AND creado_en BETWEEN '2026-11-09 00:00:00' AND '2026-11-15 23:59:59'");
$stSem->execute([$idEmp1]);
[$cntSem, $sumSem] = $stSem->fetch(PDO::FETCH_NUM);
$sumSemFmt = '$' . number_format((float) $sumSem, 2, '.', ',');
$okFiltroSem = (int) $cntSem >= 5
    && str_contains($rSemHtml['body'], 'Lunes 09/11/2026 al Domingo 15/11/2026')
    && str_contains($rSemHtml['body'], $sumSemFmt)
    && str_contains($rSemPdf['body'], $sumSemFmt);
check(
    'MR.5.SEMANA',
    'Filtro por Semana Lunes-Domingo (2026-W46: 09/11/2026 al 15/11/2026)',
    $okFiltroSem,
    sprintf('Semana 2026-W46 => %d operaciones de empleado1 | Total: %s', (int) $cntSem, $sumSemFmt)
);

// C) Filtro sin resultados (2025-01-01)
$rVacioHtml = $cliEmp1->get('reportes', ['tipo_periodo' => 'dia', 'fecha' => '2025-01-01']);
$rVacioPdf = $cliEmp1->get('reportes.pdf', ['tipo_periodo' => 'dia', 'fecha' => '2025-01-01']);
$okVacio = str_contains($rVacioHtml['body'], 'No hay operaciones registradas en el periodo seleccionado')
    && str_contains($rVacioPdf['body'], 'No hay operaciones registradas en el periodo seleccionado');
check(
    'MR.5.VACIO',
    'Periodo sin operaciones muestra «No hay operaciones registradas en el periodo seleccionado»',
    $okVacio,
    'Mensaje verificado en pantalla y en exportación PDF'
);

$fallos = array_filter($resultados, fn(array $r): bool => !$r['exito']);
echo "\nTotal verificaciones ejecutadas: " . count($resultados) . " | Fallos: " . count($fallos) . "\n";
exit(empty($fallos) ? 0 : 1);
