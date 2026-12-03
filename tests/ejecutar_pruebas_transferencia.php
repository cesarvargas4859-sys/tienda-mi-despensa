<?php
declare(strict_types=1);

/**
 * Suite real de pruebas integrales para el pago por «Transferencia bancaria»:
 * 1. Compra con «Transferencia bancaria» -> «Pendiente de pago», datos de destino (Beneficiario,
 *    Banco receptor, CLABE 18 dígitos, Monto, Concepto con folio, Referencia <= 7 dígitos, Pago simulado)
 *    y botones de copiado; inventario aún no descontado y excluido del total pagado en reportes.
 * 2. Validación de archivo inválido (TXT rechazado) y registro de comprobante válido (PDF/PNG) -> «En revisión».
 * 3. Acceso restringido a comprobantes: Cliente propietario y Empleado pueden abrirlo; otro Cliente recibe HTTP 403;
 *    acceso directo a /storage/comprobantes_transferencia/ bloqueado con HTTP 403.
 * 4. Prevención de duplicidad: impedir usar la misma clave de rastreo para dos ventas distintas.
 * 5. Revisión por Empleado en «Transferencias en revisión»:
 *    - Rechazo con motivo obligatorio -> estado «Rechazado» visible al Cliente con motivo
 *    - Corrección y reenvío por el Cliente -> vuelve a «En revisión»
 *    - Confirmación de pago -> estado «Confirmado», inventario descontado 1 sola vez, revisor y fecha guardados
 *    - Segundo clic en «Confirmar pago» -> bloqueado sin duplicar cobro ni descontar inventario dos veces.
 * 6. Reflejo en Historial del cliente, Ticket PDF (80 mm) y Reportes (Pantalla, PDF y Excel .xlsx)
 *    contando únicamente pagos confirmados en los totales de ventas pagadas.
 */

$raiz = dirname(__DIR__);
require_once $raiz . '/app/core/bootstrap.php';

$pdo = Database::conexion();
$baseUrl = 'http://127.0.0.1/LENGUAJES/p1';
$resultados = [];

function check(string $codigo, string $caso, bool $exito, string $detalle): void
{
    global $resultados;
    $resultados[] = ['codigo' => $codigo, 'exito' => $exito];
    echo sprintf("%s %s - %s => %s\n", $exito ? '[OK]' : '[FALLO]', $codigo, $caso, $detalle);
}

final class ClienteHttpTransferencia
{
    private string $baseUrl;
    private string $cookieFile;

    public function __construct(string $baseUrl, string $tag)
    {
        $this->baseUrl = rtrim($baseUrl, '/');
        $this->cookieFile = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'tr_test_' . $tag . '_' . uniqid() . '.txt';
    }

    public function __destruct()
    {
        if (is_file($this->cookieFile)) {
            @unlink($this->cookieFile);
        }
    }

    public function getUrl(string $urlAbsoluta, bool $follow = true): array
    {
        return $this->req('GET', $urlAbsoluta, null, false, $follow);
    }

    public function get(string $ruta, array $query = [], bool $follow = true): array
    {
        $url = $this->baseUrl . '/index.php?' . http_build_query(['r' => $ruta] + $query);
        return $this->req('GET', $url, null, false, $follow);
    }

    public function post(string $ruta, array $datos = [], bool $follow = true): array
    {
        $url = $this->baseUrl . '/index.php?' . http_build_query(['r' => $ruta]);
        return $this->req('POST', $url, $datos, false, $follow);
    }

    public function postMultipart(string $ruta, array $datos = [], bool $follow = true): array
    {
        $url = $this->baseUrl . '/index.php?' . http_build_query(['r' => $ruta]);
        return $this->req('POST', $url, $datos, true, $follow);
    }

    public function csrf(string $ruta, array $query = []): string
    {
        $r = $this->get($ruta, $query);
        if (preg_match('/name="csrf"\s+value="([a-f0-9]{64})"/i', $r['body'], $m)) {
            return $m[1];
        }
        throw new RuntimeException("No se encontró CSRF en $ruta (HTTP {$r['status']})");
    }

    public function datosCobroCompras(): array
    {
        $r = $this->get('compras');
        preg_match('/name="csrf"\s+value="([a-f0-9]{64})"/i', $r['body'], $mCsrf);
        preg_match('/name="token_confirmacion"\s+value="([a-f0-9]+)"/i', $r['body'], $mTok);
        preg_match('/name="total_esperado"[^>]*value="([0-9.]+)"/i', $r['body'], $mTot);
        return [
            'csrf'   => $mCsrf[1] ?? '',
            'token'  => $mTok[1] ?? '',
            'total'  => $mTot[1] ?? '',
            'body'   => $r['body'],
        ];
    }

    public function login(string $usuario, string $clave): void
    {
        $csrf = $this->csrf('login');
        $this->post('login.entrar', ['csrf' => $csrf, 'usuario' => $usuario, 'clave' => $clave]);
    }

    private function req(string $metodo, string $url, ?array $datos, bool $multipart, bool $follow): array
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
            curl_setopt($ch, CURLOPT_POSTFIELDS, $multipart ? ($datos ?? []) : http_build_query($datos ?? []));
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

// Crear archivos de prueba reales en temp (1 PDF válido, 1 PNG válido y 1 TXT inválido)
$tmpPdf = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'comp_prueba_' . uniqid() . '.pdf';
file_put_contents($tmpPdf, "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\n%%EOF\n");

$tmpPng = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'comp_prueba_' . uniqid() . '.png';
$pngBin = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+ip1sAAAAASUVORK5CYII=');
file_put_contents($tmpPng, $pngBin);

$tmpTxt = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'comp_invalido_' . uniqid() . '.txt';
file_put_contents($tmpTxt, 'archivo de texto no permitido');

try {
    // Iniciar sesión como Cliente 1, Cliente 2 y Empleado 1
    $httpCli1 = new ClienteHttpTransferencia($baseUrl, 'cli1');
    $httpCli1->login('cliente1', 'Cliente@123');

    $httpCli2 = new ClienteHttpTransferencia($baseUrl, 'cli2');
    $httpCli2->login('cliente2', 'Cliente@123');

    $httpEmp1 = new ClienteHttpTransferencia($baseUrl, 'emp1');
    $httpEmp1->login('empleado1', 'Empleado@123');

    $idProd100 = (int) $pdo->query("SELECT id FROM productos WHERE cod_barras = '75010011' LIMIT 1")->fetchColumn();
    $pdo->exec("UPDATE productos SET cantidad = 80 WHERE id = {$idProd100}");

    $stockInicial = (int) $pdo->query("SELECT cantidad FROM productos WHERE id = {$idProd100}")->fetchColumn();
    $mesActual = date('Y-m');

    // Medir total pagado del mes actual para cliente1 y empleado1 ANTES de las transferencias
    $idCli1 = (int) $pdo->query("SELECT id FROM usuarios WHERE usuario = 'cliente1'")->fetchColumn();
    $idEmp1 = (int) $pdo->query("SELECT id FROM usuarios WHERE usuario = 'empleado1'")->fetchColumn();

    $totPagadoAntesCli = (float) $pdo->query(
        "SELECT COALESCE(SUM(total), 0) FROM operaciones
          WHERE cliente_id = {$idCli1}
            AND estado_pago IN ('Pagado', 'Confirmado')
            AND DATE_FORMAT(creado_en, '%Y-%m') = '{$mesActual}'"
    )->fetchColumn();

    $totPagadoAntesEmp = (float) $pdo->query(
        "SELECT COALESCE(SUM(total), 0) FROM operaciones
          WHERE empleado_id = {$idEmp1}
            AND estado_pago IN ('Pagado', 'Confirmado')
            AND DATE_FORMAT(creado_en, '%Y-%m') = '{$mesActual}'"
    )->fetchColumn();

    // =========================================================================
    // 1. CLIENTE ELIGE «TRANSFERENCIA BANCARIA» Y CONFIRMA COMPRA -> «Pendiente de pago»
    // =========================================================================
    $csrf = $httpCli1->csrf('compras');
    $httpCli1->post('compras.vaciar', ['csrf' => $csrf]);
    $csrf = $httpCli1->csrf('compras');
    $httpCli1->post('compras.agregar', ['csrf' => $csrf, 'id' => $idProd100, 'cantidad' => '2']); // $200.00
    $cobro1 = $httpCli1->datosCobroCompras();

    $rCrearTransf1 = $httpCli1->post('compras.confirmar', [
        'csrf'               => $cobro1['csrf'],
        'token_confirmacion' => $cobro1['token'],
        'total_esperado'     => '200.00',
        'metodo_pago'        => 'Transferencia bancaria',
    ]);

    $op1 = $pdo->query("SELECT * FROM operaciones WHERE cliente_id = {$idCli1} ORDER BY id DESC LIMIT 1")->fetch();
    $op1Id = (int) $op1['id'];
    $tb1 = $pdo->query("SELECT * FROM transferencias_bancarias WHERE operacion_id = {$op1Id}")->fetch();
    $stockTrasCrear = (int) $pdo->query("SELECT cantidad FROM productos WHERE id = {$idProd100}")->fetchColumn();

    $okPaso1 = $op1['metodo_pago'] === 'Transferencia bancaria'
        && $op1['estado_pago'] === 'Pendiente de pago'
        && (int) $op1['inventario_descontado'] === 0
        && $stockTrasCrear === $stockInicial
        && $tb1 !== false
        && strlen((string) $tb1['clabe_receptora']) === 18
        && strlen((string) $tb1['referencia_numerica']) <= 7
        && ctype_digit((string) $tb1['referencia_numerica'])
        && str_contains((string) $tb1['concepto'], (string) $op1['folio'])
        && str_contains($rCrearTransf1['body'], 'Pago simulado')
        && str_contains($rCrearTransf1['body'], 'Copiar CLABE')
        && str_contains($rCrearTransf1['body'], 'Copiar concepto')
        && str_contains($rCrearTransf1['body'], 'Copiar referencia')
        && str_contains($rCrearTransf1['body'], 'Registrar transferencia');

    check(
        'TR.1',
        'Compra por Transferencia bancaria guardada como «Pendiente de pago» con tarjeta de destino y botones de copiado',
        $okPaso1,
        "Folio={$op1['folio']} | CLABE={$tb1['clabe_receptora']} (18d) | Concepto={$tb1['concepto']} | Ref={$tb1['referencia_numerica']} | Stock intacto={$stockTrasCrear}"
    );

    // Verificar que la compra pendiente NO suma todavía en el total de ventas pagadas del reporte
    $rRepAntes = $httpCli1->get('reportes', ['seccion' => 'ventas', 'tipo_periodo' => 'mes', 'mes' => $mesActual]);
    $totEsperadoSinPendFmt = '$' . number_format($totPagadoAntesCli, 2, '.', ',');
    $okExcluidaPendiente = str_contains($rRepAntes['body'], (string) $op1['folio'])
        && str_contains($rRepAntes['body'], 'Pendiente de pago')
        && str_contains($rRepAntes['body'], $totEsperadoSinPendFmt);
    check(
        'TR.2',
        'Transferencia «Pendiente de pago» aparece con etiqueta en reporte pero NO se suma al total de ventas pagadas',
        $okExcluidaPendiente,
        "Total pagado cliente1 sigue en {$totEsperadoSinPendFmt} sin sumar los \$200.00 pendientes"
    );

    // =========================================================================
    // 2. VALIDAR ARCHIVO INVÁLIDO Y SUBIR COMPROBANTE VÁLIDO -> «En revisión»
    // =========================================================================
    $csrfDet = $httpCli1->csrf('compras.ver', ['id' => $op1Id]);
    $claveRastreo1 = 'SPEI' . date('Ymd') . 'TEST' . random_int(1000, 9999);

    // Intento con archivo TXT inválido
    $rArchivoInvalido = $httpCli1->postMultipart('transferencias.registrar', [
        'csrf'          => $csrfDet,
        'operacion_id'  => (string) $op1Id,
        'banco_emisor'  => 'Banorte',
        'fecha_pago'    => date('Y-m-d'),
        'clave_rastreo' => $claveRastreo1,
        'comprobante'   => new CURLFile($tmpTxt, 'text/plain', 'comprobante.txt'),
    ]);
    $okRechazaTxt = $rArchivoInvalido['status'] === 422 && str_contains($rArchivoInvalido['body'], 'PDF, JPG o PNG');

    // Subida válida con PDF
    $rSubidaValida = $httpCli1->postMultipart('transferencias.registrar', [
        'csrf'          => $csrfDet,
        'operacion_id'  => (string) $op1Id,
        'banco_emisor'  => 'Banorte',
        'fecha_pago'    => date('Y-m-d'),
        'clave_rastreo' => $claveRastreo1,
        'comprobante'   => new CURLFile($tmpPdf, 'application/pdf', 'comprobante_spei.pdf'),
    ]);

    $op1Rev = $pdo->query("SELECT * FROM operaciones WHERE id = {$op1Id}")->fetch();
    $tb1Rev = $pdo->query("SELECT * FROM transferencias_bancarias WHERE operacion_id = {$op1Id}")->fetch();

    $okPaso2 = $okRechazaTxt
        && $op1Rev['estado_pago'] === 'En revisión'
        && $tb1Rev['estado'] === 'En revisión'
        && $tb1Rev['banco_emisor'] === 'Banorte'
        && $tb1Rev['clave_rastreo'] === $claveRastreo1
        && $tb1Rev['referencia_numerica'] !== $tb1Rev['clave_rastreo']
        && !empty($tb1Rev['comprobante_archivo']);

    check(
        'TR.3',
        'Validación de archivo (rechaza TXT, acepta PDF) y cambio de estado a «En revisión» separando referencia y clave de rastreo',
        $okPaso2,
        "TXT rechazado (422); PDF guardado ({$tb1Rev['comprobante_archivo']}); Ref={$tb1Rev['referencia_numerica']} != Rastreo={$tb1Rev['clave_rastreo']}"
    );

    // =========================================================================
    // 3. ACCESO RESTRINGIDO AL COMPROBANTE (PROPIETARIO OK, EMPLEADO OK, OTRO CLIENTE 403, DIRECTO 403)
    // =========================================================================
    $rCompCli1 = $httpCli1->get('transferencias.comprobante', ['id' => $op1Id]);
    $rCompEmp1 = $httpEmp1->get('transferencias.comprobante', ['id' => $op1Id]);
    $rCompCli2 = $httpCli2->get('transferencias.comprobante', ['id' => $op1Id]);
    $rCompDirecto = $httpCli2->getUrl($baseUrl . '/storage/comprobantes_transferencia/' . $tb1Rev['comprobante_archivo']);

    $okSeguridadComp = $rCompCli1['status'] === 200 && str_starts_with($rCompCli1['body'], '%PDF-1.4')
        && $rCompEmp1['status'] === 200 && str_starts_with($rCompEmp1['body'], '%PDF-1.4')
        && $rCompCli2['status'] === 403
        && $rCompDirecto['status'] === 403;
    check(
        'TR.4',
        'Comprobante restringido al cliente propietario y personal autorizado (otro cliente HTTP 403 y acceso directo bloqueado HTTP 403)',
        $okSeguridadComp,
        "Propietario=200 PDF | Empleado=200 PDF | Otro cliente={$rCompCli2['status']} | Ruta directa /storage={$rCompDirecto['status']}"
    );

    // =========================================================================
    // 4. IMPEDIR QUE EL MISMO PAGO (MISMA CLAVE DE RASTREO) SE REGISTRE PARA DOS VENTAS
    // =========================================================================
    $csrf = $httpCli1->csrf('compras');
    $httpCli1->post('compras.agregar', ['csrf' => $csrf, 'id' => $idProd100, 'cantidad' => '1']); // $100.00
    $cobro2 = $httpCli1->datosCobroCompras();
    $httpCli1->post('compras.confirmar', [
        'csrf'               => $cobro2['csrf'],
        'token_confirmacion' => $cobro2['token'],
        'total_esperado'     => '100.00',
        'metodo_pago'        => 'Transferencia bancaria',
    ]);
    $op2 = $pdo->query("SELECT * FROM operaciones WHERE cliente_id = {$idCli1} ORDER BY id DESC LIMIT 1")->fetch();
    $op2Id = (int) $op2['id'];

    $csrfDet2 = $httpCli1->csrf('compras.ver', ['id' => $op2Id]);
    $rDuplicadoRastreo = $httpCli1->postMultipart('transferencias.registrar', [
        'csrf'          => $csrfDet2,
        'operacion_id'  => (string) $op2Id,
        'banco_emisor'  => 'Banorte',
        'fecha_pago'    => date('Y-m-d'),
        'clave_rastreo' => $claveRastreo1, // Misma clave de rastreo de op1
        'comprobante'   => new CURLFile($tmpPng, 'image/png', 'comprobante_dup.png'),
    ]);
    $okBloqueaDuplicado = $rDuplicadoRastreo['status'] === 422
        && str_contains($rDuplicadoRastreo['body'], 'ya fue registrada en otra compra');
    check(
        'TR.5',
        'Impide registrar la misma clave de rastreo (mismo pago) para dos ventas distintas',
        $okBloqueaDuplicado,
        "Intento de reusar clave {$claveRastreo1} en {$op2['folio']} bloqueado con HTTP {$rDuplicadoRastreo['status']}"
    );

    // =========================================================================
    // 5. REVISIÓN POR EMPLEADO: RECHAZAR CON MOTIVO, REENVÍO POR CLIENTE Y CONFIRMACIÓN
    // =========================================================================
    $rPanelEmp = $httpEmp1->get('transferencias', ['estado' => 'En revisión']);
    $okVeEnRevision = $rPanelEmp['status'] === 200
        && str_contains($rPanelEmp['body'], (string) $op1['folio'])
        && str_contains($rPanelEmp['body'], $claveRastreo1);

    // Rechazar con motivo obligatorio
    $csrfRev = $httpEmp1->csrf('transferencias', ['estado' => 'En revisión']);
    $motivoRechazo = 'La imagen del comprobante estaba borrosa; por favor vuelve a subirlo legible.';
    $httpEmp1->post('transferencias.rechazar', [
        'csrf'           => $csrfRev,
        'operacion_id'   => (string) $op1Id,
        'motivo_rechazo' => $motivoRechazo,
    ]);

    $tb1Rech = $pdo->query("SELECT * FROM transferencias_bancarias WHERE operacion_id = {$op1Id}")->fetch();
    $vistaCliRech = $httpCli1->get('compras.ver', ['id' => $op1Id]);
    $histCliRech = $httpCli1->get('compras');

    $okRechazo = $okVeEnRevision
        && $tb1Rech['estado'] === 'Rechazado'
        && (int) $tb1Rech['revisado_por'] === $idEmp1
        && !empty($tb1Rech['revisado_en'])
        && str_contains($vistaCliRech['body'], $motivoRechazo)
        && str_contains($histCliRech['body'], 'Rechazado');

    check(
        'TR.6',
        'Empleado rechaza con motivo obligatorio; Cliente ve el motivo en detalle e historial y puede corregir',
        $okRechazo,
        "Estado=Rechazado | Revisado por empleado1 ({$tb1Rech['revisado_en']}) | Motivo visible para cliente1"
    );

    // Cliente corrige y reenvía comprobante (PNG) con nueva clave de rastreo
    $csrfReenvio = $httpCli1->csrf('compras.ver', ['id' => $op1Id]);
    $claveRastreoCorregida = 'SPEI' . date('Ymd') . 'CORR' . random_int(1000, 9999);
    $httpCli1->postMultipart('transferencias.registrar', [
        'csrf'          => $csrfReenvio,
        'operacion_id'  => (string) $op1Id,
        'banco_emisor'  => 'Santander México',
        'fecha_pago'    => date('Y-m-d'),
        'clave_rastreo' => $claveRastreoCorregida,
        'comprobante'   => new CURLFile($tmpPng, 'image/png', 'comprobante_legible.png'),
    ]);
    $tb1Reenv = $pdo->query("SELECT * FROM transferencias_bancarias WHERE operacion_id = {$op1Id}")->fetch();
    $okReenvio = $tb1Reenv['estado'] === 'En revisión'
        && $tb1Reenv['banco_emisor'] === 'Santander México'
        && $tb1Reenv['clave_rastreo'] === $claveRastreoCorregida;
    check(
        'TR.7',
        'Cliente corrige datos y reenvía comprobante PNG -> estado regresa a «En revisión»',
        $okReenvio,
        "Nuevo banco={$tb1Reenv['banco_emisor']} | Nueva clave={$tb1Reenv['clave_rastreo']} | Estado=En revisión"
    );

    // Empleado confirma pago (descuenta stock de 80 -> 78) y segundo clic NO duplica movimiento
    $csrfConf = $httpEmp1->csrf('transferencias', ['estado' => 'En revisión']);
    $httpEmp1->post('transferencias.confirmar', [
        'csrf'         => $csrfConf,
        'operacion_id' => (string) $op1Id,
    ]);
    $stockTrasConfirmar1 = (int) $pdo->query("SELECT cantidad FROM productos WHERE id = {$idProd100}")->fetchColumn();

    // Segundo intento de confirmar el mismo pago (simula doble clic o petición repetida)
    $rDobleConfirm = $httpEmp1->post('transferencias.confirmar', [
        'csrf'         => $csrfConf,
        'operacion_id' => (string) $op1Id,
    ]);
    $stockTrasConfirmar2 = (int) $pdo->query("SELECT cantidad FROM productos WHERE id = {$idProd100}")->fetchColumn();
    $op1Conf = $pdo->query("SELECT * FROM operaciones WHERE id = {$op1Id}")->fetch();
    $tb1Conf = $pdo->query("SELECT * FROM transferencias_bancarias WHERE operacion_id = {$op1Id}")->fetch();

    $okConfirmYIdempotencia = $op1Conf['estado_pago'] === 'Confirmado'
        && (int) $op1Conf['empleado_id'] === $idEmp1
        && (int) $op1Conf['inventario_descontado'] === 1
        && $tb1Conf['estado'] === 'Confirmado'
        && $tb1Conf['resolucion'] === 'Pago confirmado'
        && $stockTrasConfirmar1 === ($stockInicial - 2)
        && $stockTrasConfirmar2 === $stockTrasConfirmar1
        && str_contains($rDobleConfirm['body'], 'ya fue confirmado anteriormente');

    check(
        'TR.8',
        'Confirmar pago finaliza venta, descuenta inventario 1 sola vez y bloquea un segundo clic sin duplicar',
        $okConfirmYIdempotencia,
        "Estado=Confirmado | Stock {$stockInicial}->{$stockTrasConfirmar1} (tras 2do clic={$stockTrasConfirmar2}) | Resolución={$tb1Conf['resolucion']}"
    );

    // =========================================================================
    // 6. VERIFICAR TICKET PDF (80 mm) Y REPORTES (PANTALLA, PDF Y EXCEL .XLSX)
    // =========================================================================
    $rTicket = $httpCli1->get('tickets.descargar', ['id' => $op1Id]);
    $okTicket = str_starts_with($rTicket['body'], '%PDF-1.4')
        && str_contains($rTicket['body'], 'Transferencia bancaria')
        && str_contains($rTicket['body'], 'Confirmado')
        && str_contains($rTicket['body'], (string) $tb1Conf['referencia_numerica'])
        && str_contains($rTicket['body'], $claveRastreoCorregida);
    check(
        'TR.9',
        'Ticket PDF (80 mm) muestra «Transferencia bancaria», estado «Confirmado», referencia y clave de rastreo',
        $okTicket,
        "Ticket PDF válido de {$op1['folio']} contiene Transferencia bancaria, Confirmado, Ref y Rastreo"
    );

    // Reportes del mes actual para cliente1 y empleado1:
    // - op1 ($200.00 Confirmado) SÍ debe sumarse al total de ventas pagadas
    // - op2 ($100.00 Pendiente de pago) NO debe sumarse al total de ventas pagadas
    $totEsperadoCli = number_format($totPagadoAntesCli + 200.00, 2, '.', '');
    $totEsperadoCliFmt = '$' . number_format($totPagadoAntesCli + 200.00, 2, '.', ',');

    $qMes = ['seccion' => 'ventas', 'tipo_periodo' => 'mes', 'mes' => $mesActual];
    $rRepHtml = $httpCli1->get('reportes', $qMes);
    $rRepPdf = $httpCli1->get('reportes.pdf', $qMes);
    $rRepXlsx = $httpCli1->get('reportes.excel', $qMes);

    $tmpX = tempnam(sys_get_temp_dir(), 'tr_x_');
    file_put_contents($tmpX, $rRepXlsx['body']);
    $z = new ZipArchive();
    $okZ = $z->open($tmpX) === true;
    $sheetXml = $okZ ? (string) $z->getFromName('xl/worksheets/sheet1.xml') : '';
    if ($okZ) {
        $z->close();
    }
    @unlink($tmpX);

    $okReportesCli = str_contains($rRepHtml['body'], 'Transferencia bancaria')
        && str_contains($rRepHtml['body'], 'Confirmado')
        && str_contains($rRepHtml['body'], $totEsperadoCliFmt)
        && str_contains($rRepPdf['body'], 'Transferencia bancaria')
        && str_contains($rRepPdf['body'], $totEsperadoCliFmt)
        && str_contains($sheetXml, 'Transferencia bancaria')
        && str_contains($sheetXml, 'Confirmado')
        && str_contains($sheetXml, '<v>' . $totEsperadoCli . '</v>');

    // También comprobar reporte del empleado1 (incluye op1 $200.00 confirmada por empleado1)
    $totEsperadoEmpFmt = '$' . number_format($totPagadoAntesEmp + 200.00, 2, '.', ',');
    $rRepEmp = $httpEmp1->get('reportes', $qMes);
    $okReportesEmp = str_contains($rRepEmp['body'], (string) $op1['folio'])
        && str_contains($rRepEmp['body'], 'Transferencia bancaria')
        && str_contains($rRepEmp['body'], $totEsperadoEmpFmt);

    check(
        'TR.10',
        'Reportes en Pantalla, PDF y Excel muestran «Transferencia bancaria» y suman SOLO pagos confirmados (excluyendo pendientes)',
        $okReportesCli && $okReportesEmp,
        "Cliente1 total pagado={$totEsperadoCliFmt} (incluye \$200 confirmada, excluye \$100 pendiente) | Empleado1={$totEsperadoEmpFmt}"
    );
} finally {
    @unlink($tmpPdf);
    @unlink($tmpPng);
    @unlink($tmpTxt);
}

$fallos = array_filter($resultados, fn(array $r): bool => !$r['exito']);
echo "\nTotal pruebas ejecutadas: " . count($resultados) . " | Fallos: " . count($fallos) . "\n";
exit(empty($fallos) ? 0 : 1);
