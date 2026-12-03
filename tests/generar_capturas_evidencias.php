<?php
declare(strict_types=1);

/**
 * Script generador de capturas reales del sistema en funcionamiento y del código fuente,
 * y ensamblador del documento Word (.docx):
 *   c:\xampp\htdocs\LENGUAJES\p1\Evidencias_Compra_Tarjeta_y_Efectivo.docx
 */

$raiz = dirname(__DIR__);
$dirCapturas = $raiz . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . 'evidencias_capturas';
$dirHtmlTemp = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'evidencias_html_' . uniqid();

if (!is_dir($dirCapturas)) {
    mkdir($dirCapturas, 0777, true);
}
if (!is_dir($dirHtmlTemp)) {
    mkdir($dirHtmlTemp, 0777, true);
}

require_once $raiz . '/app/core/bootstrap.php';

$chromeExe = 'C:\\Program Files\\Google\\Chrome\\Application\\chrome.exe';
if (!is_file($chromeExe)) {
    $chromeExe = 'C:\\Program Files (x86)\\Microsoft\\Edge\\Application\\msedge.exe';
}

function capturarHtmlConChrome(string $chromeExe, string $rutaHtml, string $rutaPng, int $ancho = 1280, int $alto = 920): void
{
    $urlFile = 'file:///' . str_replace('\\', '/', $rutaHtml);
    $cmd = sprintf(
        '"%s" --headless=new --disable-gpu --hide-scrollbars --window-size=%d,%d --screenshot="%s" "%s" 2>&1',
        $chromeExe,
        $ancho,
        $alto,
        $rutaPng,
        $urlFile
    );
    exec($cmd, $out, $code);
    if (!is_file($rutaPng) || filesize($rutaPng) < 1000) {
        throw new RuntimeException("No se pudo generar la captura PNG: $rutaPng (" . implode(' ', $out) . ")");
    }
    echo "[CAPTURA OK] " . basename($rutaPng) . " (" . round(filesize($rutaPng) / 1024, 1) . " KB)\n";
}

// =============================================================================
// 1. REALIZAR OPERACIONES REALES EN EL SISTEMA PARA OBTENER EL HTML REAL
// =============================================================================
$baseUrl = 'http://127.0.0.1/LENGUAJES/p1';

final class ClienteCapturas
{
    private string $baseUrl;
    private string $cookieFile;

    public function __construct(string $baseUrl, string $nombre)
    {
        $this->baseUrl = rtrim($baseUrl, '/');
        $this->cookieFile = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'cap_cookie_' . $nombre . '_' . uniqid() . '.txt';
    }

    public function __destruct()
    {
        if (is_file($this->cookieFile)) {
            @unlink($this->cookieFile);
        }
    }

    public function get(string $ruta, array $query = []): string
    {
        $url = $this->baseUrl . '/index.php?' . http_build_query(['r' => $ruta] + $query);
        return $this->req('GET', $url);
    }

    public function post(string $ruta, array $datos = []): string
    {
        $url = $this->baseUrl . '/index.php?' . http_build_query(['r' => $ruta]);
        return $this->req('POST', $url, $datos);
    }

    public function csrf(string $ruta, array $query = []): string
    {
        $html = $this->get($ruta, $query);
        if (preg_match('/name="csrf"\s+value="([a-f0-9]{64})"/i', $html, $m)) {
            return $m[1];
        }
        throw new RuntimeException("No se encontró CSRF en $ruta");
    }

    public function datosCobro(string $ruta): array
    {
        $html = $this->get($ruta);
        preg_match('/name="csrf"\s+value="([a-f0-9]{64})"/i', $html, $m1);
        preg_match('/name="token_confirmacion"\s+value="([a-f0-9]+)"/i', $html, $m2);
        return [
            'csrf'  => $m1[1] ?? '',
            'token' => $m2[1] ?? '',
            'html'  => $html,
        ];
    }

    private function req(string $metodo, string $url, ?array $datos = null): string
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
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
        $body = (string) curl_exec($ch);
        curl_close($ch);
        return $body;
    }
}

$pdo = Database::conexion();
$idProd100 = (int) $pdo->query("SELECT id FROM productos WHERE cod_barras = '75010011' LIMIT 1")->fetchColumn();
$idAceite = (int) $pdo->query("SELECT id FROM productos WHERE cod_barras = '75010004' LIMIT 1")->fetchColumn();

// Asegurar stock suficiente para las capturas
$pdo->exec("UPDATE productos SET cantidad = 50 WHERE id IN ($idProd100, $idAceite)");

// Iniciar sesión como cliente1 y empleado1
$httpCli = new ClienteCapturas($baseUrl, 'cliente');
$csrfCli = $httpCli->csrf('login');
$httpCli->post('login.entrar', ['csrf' => $csrfCli, 'usuario' => 'cliente1', 'clave' => 'Cliente@123']);

$httpEmp = new ClienteCapturas($baseUrl, 'empleado');
$csrfEmp = $httpEmp->csrf('login');
$httpEmp->post('login.entrar', ['csrf' => $csrfEmp, 'usuario' => 'empleado1', 'clave' => 'Empleado@123']);

// Preparar carrito del cliente con $100.00 exactos
$csrf = $httpCli->csrf('compras');
$httpCli->post('compras.vaciar', ['csrf' => $csrf]);
$csrf = $httpCli->csrf('compras');
$httpCli->post('compras.agregar', ['csrf' => $csrf, 'id' => $idProd100, 'cantidad' => '1']);
$estadoCarritoCli = $httpCli->datosCobro('compras');
$htmlComprasBase = $estadoCarritoCli['html'];

// Función auxiliar para inyectar base href y un script que simula la escritura o enfoca el panel de cobro
function prepararHtmlParaCaptura(string $html, string $scriptExtra = ''): string
{
    $baseTag = '<base href="http://127.0.0.1/LENGUAJES/p1/">';
    $html = preg_replace('/<head>/i', "<head>\n    " . $baseTag, $html, 1);
    if ($scriptExtra !== '') {
        $html = str_replace('</body>', "<script>\nwindow.addEventListener('DOMContentLoaded', function() {\n" . $scriptExtra . "\n});\n</script>\n</body>", $html);
    }
    return $html;
}

// -----------------------------------------------------------------------------
// CAPTURA 1: Pantalla general de Compras del Cliente con Carrito ($100.00) y formulario de Tarjeta
// -----------------------------------------------------------------------------
$f1 = $dirHtmlTemp . '/cap01_compras_general.html';
file_put_contents($f1, prepararHtmlParaCaptura($htmlComprasBase));
capturarHtmlConChrome($chromeExe, $f1, $dirCapturas . '/01_modulo_compras_carrito.png', 1366, 920);

// -----------------------------------------------------------------------------
// CAPTURA 2: Pago con tarjeta — Prefijo 1000 (Banorte - 0.08 %, recargo $0.08, total $100.08)
// -----------------------------------------------------------------------------
$script1000 = <<<'JS'
var inp = document.getElementById('numero_tarjeta');
var tit = document.getElementById('titular_tarjeta');
var ven = document.getElementById('vencimiento_tarjeta');
var cvv = document.getElementById('cvv_tarjeta');
if (inp) {
    inp.value = '1000123456782001';
    inp.dispatchEvent(new Event('input'));
}
if (tit) tit.value = 'CLIENTE DE PRUEBA';
if (ven) { ven.value = '1230'; ven.dispatchEvent(new Event('input')); }
if (cvv) cvv.value = '123';
var box = document.getElementById('formularioCobro');
if (box) box.scrollIntoView({ behavior: 'instant', block: 'center' });
JS;
$f2 = $dirHtmlTemp . '/cap02_tarjeta_1000_banorte.html';
file_put_contents($f2, prepararHtmlParaCaptura($htmlComprasBase, $script1000));
capturarHtmlConChrome($chromeExe, $f2, $dirCapturas . '/02_tarjeta_prefijo_1000_banorte.png', 1366, 920);

// -----------------------------------------------------------------------------
// CAPTURA 3: Pago con tarjeta — Prefijo 1111 (Banco Azteca - 0.10 %, recargo $0.10, total $100.10)
// -----------------------------------------------------------------------------
$script1111 = str_replace('1000123456782001', '1111567890122004', $script1000);
$f3 = $dirHtmlTemp . '/cap03_tarjeta_1111_azteca.html';
file_put_contents($f3, prepararHtmlParaCaptura($htmlComprasBase, $script1111));
capturarHtmlConChrome($chromeExe, $f3, $dirCapturas . '/03_tarjeta_prefijo_1111_banco_azteca.png', 1366, 920);

// -----------------------------------------------------------------------------
// CAPTURA 4: Pago con tarjeta — Prefijo 1123 (Otro - 0.15 %, recargo $0.15, total $100.15)
// -----------------------------------------------------------------------------
$script1123 = str_replace('1000123456782001', '1123567890122007', $script1000);
$f4 = $dirHtmlTemp . '/cap04_tarjeta_1123_otro.html';
file_put_contents($f4, prepararHtmlParaCaptura($htmlComprasBase, $script1123));
capturarHtmlConChrome($chromeExe, $f4, $dirCapturas . '/04_tarjeta_prefijo_1123_otro.png', 1366, 920);

// -----------------------------------------------------------------------------
// CAPTURA 5: Pago con tarjeta — Prefijo desconocido (9999-1111-2222-3333 -> «Prefijo no reconocido»)
// -----------------------------------------------------------------------------
$htmlRechazoPrefijo = $httpCli->post('compras.confirmar', [
    'csrf'                => $estadoCarritoCli['csrf'],
    'token_confirmacion'  => $estadoCarritoCli['token'],
    'total_esperado'      => '100.00',
    'metodo_pago'         => 'Tarjeta',
    'numero_tarjeta'      => '9999-1111-2222-3333',
    'titular_tarjeta'     => 'CLIENTE DE PRUEBA',
    'vencimiento_tarjeta' => '12/30',
    'cvv_tarjeta'         => '123',
]);
$f5 = $dirHtmlTemp . '/cap05_prefijo_no_reconocido.html';
file_put_contents($f5, prepararHtmlParaCaptura($htmlRechazoPrefijo, "var box = document.getElementById('formularioCobro'); if (box) box.scrollIntoView({behavior:'instant', block:'center'});"));
capturarHtmlConChrome($chromeExe, $f5, $dirCapturas . '/05_tarjeta_prefijo_no_reconocido.png', 1366, 920);

// -----------------------------------------------------------------------------
// CAPTURA 6: Confirmación real de Compra con Tarjeta (Banorte 1000-1234-5678-2001) y Resumen
// -----------------------------------------------------------------------------
$htmlCompraConfirmadaTarjeta = $httpCli->post('compras.confirmar', [
    'csrf'                => $estadoCarritoCli['csrf'],
    'token_confirmacion'  => $estadoCarritoCli['token'],
    'total_esperado'      => '100.08',
    'metodo_pago'         => 'Tarjeta',
    'numero_tarjeta'      => '1000-1234-5678-2001',
    'titular_tarjeta'     => 'CLIENTE DE PRUEBA',
    'vencimiento_tarjeta' => '12/30',
    'cvv_tarjeta'         => '123',
]);
$opTarjeta = $pdo->query("SELECT * FROM operaciones WHERE metodo_pago = 'Tarjeta' ORDER BY id DESC LIMIT 1")->fetch();
$f6 = $dirHtmlTemp . '/cap06_compra_tarjeta_confirmada.html';
file_put_contents($f6, prepararHtmlParaCaptura($htmlCompraConfirmadaTarjeta));
capturarHtmlConChrome($chromeExe, $f6, $dirCapturas . '/06_resumen_compra_tarjeta_confirmada.png', 1366, 860);

// -----------------------------------------------------------------------------
// CAPTURA 7: Compra del Cliente cambiando a «Efectivo en caja» (Recargo $0.00) y Resumen Pendiente
// -----------------------------------------------------------------------------
$csrf = $httpCli->csrf('compras');
$httpCli->post('compras.agregar', ['csrf' => $csrf, 'id' => $idProd100, 'cantidad' => '1']);
$estadoEfectivoCli = $httpCli->datosCobro('compras');
$scriptCambioEfectivo = <<<'JS'
var radioEf = document.getElementById('metodoEfectivo');
if (radioEf) {
    radioEf.checked = true;
    radioEf.dispatchEvent(new Event('change'));
}
var box = document.getElementById('formularioCobro');
if (box) box.scrollIntoView({ behavior: 'instant', block: 'center' });
JS;
$f7a = $dirHtmlTemp . '/cap07a_compra_seleccion_efectivo.html';
file_put_contents($f7a, prepararHtmlParaCaptura($estadoEfectivoCli['html'], $scriptCambioEfectivo));
capturarHtmlConChrome($chromeExe, $f7a, $dirCapturas . '/07_compra_cliente_opcion_efectivo.png', 1366, 900);

$htmlCompraEfectivoPendiente = $httpCli->post('compras.confirmar', [
    'csrf'               => $estadoEfectivoCli['csrf'],
    'token_confirmacion' => $estadoEfectivoCli['token'],
    'total_esperado'     => '100.00',
    'metodo_pago'        => 'Efectivo',
]);
$opEfectivoPend = $pdo->query("SELECT * FROM operaciones WHERE metodo_pago = 'Efectivo' AND estado_pago = 'Pendiente' ORDER BY id DESC LIMIT 1")->fetch();
$f7b = $dirHtmlTemp . '/cap07b_compra_efectivo_pendiente.html';
file_put_contents($f7b, prepararHtmlParaCaptura($htmlCompraEfectivoPendiente));
capturarHtmlConChrome($chromeExe, $f7b, $dirCapturas . '/08_resumen_compra_efectivo_pendiente.png', 1366, 860);

// -----------------------------------------------------------------------------
// CAPTURA 8: Módulo de Ventas (Empleado) — Cobro en efectivo con cálculo de cambio ($150.00 -> Cambio $50.00)
// -----------------------------------------------------------------------------
$htmlVistaCobroCaja = $httpEmp->get('ventas.ver', ['id' => (int) $opEfectivoPend['id']]);
$scriptCobroCaja = <<<'JS'
var inpEf = document.getElementById('monto_recibido');
if (inpEf) {
    inpEf.value = '150.00';
    inpEf.dispatchEvent(new Event('input'));
}
JS;
$f8a = $dirHtmlTemp . '/cap08a_empleado_cobro_caja.html';
file_put_contents($f8a, prepararHtmlParaCaptura($htmlVistaCobroCaja, $scriptCobroCaja));
capturarHtmlConChrome($chromeExe, $f8a, $dirCapturas . '/09_ventas_cobro_efectivo_calculo_cambio.png', 1366, 860);

// Confirmar el cobro en efectivo desde el empleado
$csrfCobro = $httpEmp->csrf('ventas.ver', ['id' => (int) $opEfectivoPend['id']]);
$htmlCobroConfirmado = $httpEmp->post('ventas.cobrarPendiente', [
    'csrf'           => $csrfCobro,
    'id'             => (int) $opEfectivoPend['id'],
    'monto_recibido' => '150.00',
]);
$f8b = $dirHtmlTemp . '/cap08b_empleado_cobro_pagado.html';
file_put_contents($f8b, prepararHtmlParaCaptura($htmlCobroConfirmado));
capturarHtmlConChrome($chromeExe, $f8b, $dirCapturas . '/10_ventas_efectivo_pagado_con_cambio.png', 1366, 860);

// -----------------------------------------------------------------------------
// CAPTURA 9: Visualización de los Tickets PDF de 80 mm (Tarjeta con recargo vs Efectivo con cambio)
// -----------------------------------------------------------------------------
$opTarjetaCompleta = (new OperacionModel())->buscarConDetalles((int) $opTarjeta['id']);
$opEfectivoCompleta = (new OperacionModel())->buscarConDetalles((int) $opEfectivoPend['id']);

// Guardar también los PDFs reales en public/tickets_ejemplo/
if (!is_dir($raiz . '/public/tickets_ejemplo')) {
    mkdir($raiz . '/public/tickets_ejemplo', 0777, true);
}
file_put_contents($raiz . '/public/tickets_ejemplo/ticket_tarjeta_recargo.pdf', TicketPdf::generar($opTarjetaCompleta, 'Tienda Mi Despensa'));
file_put_contents($raiz . '/public/tickets_ejemplo/ticket_efectivo_cambio.pdf', TicketPdf::generar($opEfectivoCompleta, 'Tienda Mi Despensa'));

// Renderizar vista comparativa de ambos tickets térmicos de 80 mm tal como se imprimen en PDF
$refMetodo = new ReflectionMethod(TicketPdf::class, 'construirLineas');
$refMetodo->setAccessible(true);
$lineasTarjeta = $refMetodo->invoke(null, $opTarjetaCompleta, 'Tienda Mi Despensa');
$lineasEfectivo = $refMetodo->invoke(null, $opEfectivoCompleta, 'Tienda Mi Despensa');

function renderizarTicketHtml(array $lineas, string $tituloBadge): string
{
    $out = '<div class="ticket-paper"><div class="ticket-badge">' . htmlspecialchars($tituloBadge) . '</div>';
    foreach ($lineas as $l) {
        $align = $l['alineacion'] === 'centro' ? 'center' : ($l['alineacion'] === 'derecha' ? 'right' : 'left');
        $weight = $l['negrita'] ? '700' : '400';
        $size = round($l['tamano'] * 1.45, 1);
        $texto = htmlspecialchars($l['texto']);
        $out .= "<div style=\"text-align:$align;font-weight:$weight;font-size:{$size}px;line-height:1.35;white-space:pre;font-family:'Courier New',monospace;\">$texto</div>";
    }
    $out .= '</div>';
    return $out;
}

$htmlTickets = '<!DOCTYPE html><html lang="es"><head><meta charset="UTF-8"><style>
body { margin: 0; padding: 28px; background: #e9ecef; font-family: system-ui, -apple-system, sans-serif; }
h2 { text-align: center; color: #1e293b; margin: 0 0 20px 0; font-size: 22px; }
.wrap { display: flex; justify-content: center; gap: 40px; align-items: flex-start; }
.ticket-paper { background: #fff; width: 350px; padding: 22px 20px; border-radius: 6px; box-shadow: 0 10px 25px rgba(0,0,0,0.12); border-top: 5px dashed #cbd5e1; border-bottom: 5px dashed #cbd5e1; }
.ticket-badge { background: #0d6efd; color: #fff; font-size: 12px; font-weight: 700; text-transform: uppercase; padding: 5px 10px; border-radius: 4px; margin-bottom: 14px; text-align: center; letter-spacing: 0.5px; }
</style></head><body>
<h2>Tickets Térmicos PDF Generados (Formato 80 mm / 226.77 pt)</h2>
<div class="wrap">'
. renderizarTicketHtml($lineasTarjeta, 'Ticket PDF — Compra con Tarjeta (Banorte 0.08%)')
. renderizarTicketHtml($lineasEfectivo, 'Ticket PDF — Pago en Efectivo (Recargo $0.00)')
. '</div></body></html>';

$f9 = $dirHtmlTemp . '/cap09_tickets_pdf.html';
file_put_contents($f9, $htmlTickets);
capturarHtmlConChrome($chromeExe, $f9, $dirCapturas . '/11_tickets_pdf_tarjeta_y_efectivo.png', 1280, 760);

// =============================================================================
// 2. GENERAR CAPTURAS DEL CÓDIGO FUENTE (ESTILO VS CODE DARK+)
// =============================================================================
function generarCapturaCodigo(
    string $chromeExe,
    string $dirHtmlTemp,
    string $rutaArchivoRelativa,
    int $lineaInicio,
    int $lineaFin,
    string $tituloVentana,
    string $rutaPngSalida,
    int $alto = 860
): void {
    $rutaCompleta = dirname(__DIR__) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rutaArchivoRelativa);
    $todas = file($rutaCompleta, FILE_IGNORE_NEW_LINES);
    $seleccion = array_slice($todas, $lineaInicio - 1, $lineaFin - $lineaInicio + 1, true);

    $filasHtml = '';
    foreach ($seleccion as $idx => $contenido) {
        $num = $idx + 1;
        $esc = htmlspecialchars($contenido);
        // Resaltado limpio de comentarios, palabras clave y cadenas
        if (preg_match('/^\s*(\/\/|#|\*|--)/', $contenido)) {
            $esc = '<span class="com">' . $esc . '</span>';
        } else {
            $esc = preg_replace('/(&apos;[^&]*&apos;|&quot;[^&]*&quot;|\'[^\']*\'|"[^"]*")/', '<span class="str">$1</span>', $esc);
            $esc = preg_replace('/\b(public|private|protected|static|final|class|function|return|if|elseif|else|foreach|as|try|catch|throw|new|const|var|let|true|false|null|use|SELECT|FROM|WHERE|INSERT|INTO|VALUES|UPDATE|SET)\b/', '<span class="kw">$1</span>', $esc);
            $esc = preg_replace('/(\$[a-zA-Z_][a-zA-Z0-9_]*)/', '<span class="var">$1</span>', $esc);
        }
        $filasHtml .= "<tr><td class=\"ln\">$num</td><td class=\"code\">$esc</td></tr>\n";
    }

    $html = '<!DOCTYPE html><html lang="es"><head><meta charset="UTF-8"><style>
    body { margin: 0; padding: 18px; background: #0f172a; font-family: "Consolas", "Courier New", monospace; }
    .window { background: #1e1e1e; border-radius: 10px; overflow: hidden; box-shadow: 0 15px 35px rgba(0,0,0,0.45); border: 1px solid #334155; }
    .titlebar { background: #252526; padding: 10px 16px; display: flex; align-items: center; justify-content: space-between; border-bottom: 1px solid #333; }
    .dots { display: flex; gap: 7px; }
    .dot { width: 12px; height: 12px; border-radius: 50%; display: inline-block; }
    .d-r { background: #ff5f56; } .d-y { background: #ffbd2e; } .d-g { background: #27c93f; }
    .filename { color: #e2e8f0; font-size: 13px; font-weight: 600; font-family: system-ui, sans-serif; }
    .badge-path { color: #38bdf8; font-size: 12px; font-family: "Consolas", monospace; }
    table { width: 100%; border-collapse: collapse; margin: 10px 0; }
    td { padding: 1px 12px; font-size: 13px; line-height: 1.42; vertical-align: top; }
    td.ln { width: 42px; text-align: right; color: #6e7681; user-select: none; border-right: 1px solid #2d2d2d; padding-right: 10px; }
    td.code { color: #d4d4d4; white-space: pre; padding-left: 14px; }
    .com { color: #6a9955; font-style: italic; }
    .kw { color: #569cd6; font-weight: 600; }
    .str { color: #ce9178; }
    .var { color: #9cdcfe; }
    </style></head><body>
    <div class="window">
        <div class="titlebar">
            <div class="dots"><span class="dot d-r"></span><span class="dot d-y"></span><span class="dot d-g"></span></div>
            <div class="filename">' . htmlspecialchars($tituloVentana) . '</div>
            <div class="badge-path">' . htmlspecialchars($rutaArchivoRelativa) . ' (Líneas ' . $lineaInicio . '-' . $lineaFin . ')</div>
        </div>
        <table>' . $filasHtml . '</table>
    </div></body></html>';

    $tmp = $dirHtmlTemp . '/code_' . basename($rutaPngSalida) . '.html';
    file_put_contents($tmp, $html);
    capturarHtmlConChrome($chromeExe, $tmp, $rutaPngSalida, 1280, $alto);
}

// Código 1: PagoServicio.php (Tabla de 7 prefijos, identificación y cálculo de recargo)
generarCapturaCodigo(
    $chromeExe,
    $dirHtmlTemp,
    'app/core/PagoServicio.php',
    17,
    141,
    '1. Tabla Académica de Prefijos, Identificación de Banco y Cálculo de Recargo',
    $dirCapturas . '/12_codigo_pagoservicio_prefijos_y_recargo.png',
    1020
);

// Código 2: PagoServicio.php (Validación de Tarjeta Simulada y Efectivo)
generarCapturaCodigo(
    $chromeExe,
    $dirHtmlTemp,
    'app/core/PagoServicio.php',
    151,
    279,
    '2. Validación en Servidor de Tarjeta Simulada (0000-0000-0000-0000) y Efectivo',
    $dirCapturas . '/13_codigo_pagoservicio_validacion_tarjeta_efectivo.png',
    1050
);

// Código 3: public/js/app.js (Formato 0000-0000-0000-0000 y actualización en tiempo real)
generarCapturaCodigo(
    $chromeExe,
    $dirHtmlTemp,
    'public/js/app.js',
    12,
    115,
    '3. JavaScript — Detección Instantánea de Prefijo y Cálculo Dinámico de Recargo',
    $dirCapturas . '/14_codigo_js_prefijos_y_desglose.png',
    920
);

// Código 4: CompraController.php (Confirmación de Compra con Tarjeta y Efectivo)
generarCapturaCodigo(
    $chromeExe,
    $dirHtmlTemp,
    'app/controllers/CompraController.php',
    11,
    118,
    '4. Controlador de Compras del Cliente — Confirmación con Tarjeta y Efectivo',
    $dirCapturas . '/15_codigo_compracontroller_confirmar.png',
    960
);

// Código 5: OperacionModel.php (Transacción SQL que guarda banco, recargo, total y descuenta stock)
generarCapturaCodigo(
    $chromeExe,
    $dirHtmlTemp,
    'app/models/OperacionModel.php',
    100,
    190,
    '5. Modelo SQL — Guardado de Subtotal, Porcentaje/Importe de Recargo, Banco y Stock',
    $dirCapturas . '/16_codigo_operacionmodel_sql.png',
    860
);

// Código 6: TicketPdf.php (Desglose de recargo, banco y efectivo en el Ticket PDF de 80 mm)
generarCapturaCodigo(
    $chromeExe,
    $dirHtmlTemp,
    'app/core/TicketPdf.php',
    69,
    125,
    '6. Generador de Ticket PDF (80 mm) — Desglose de Importe, Recargo, Banco y Efectivo',
    $dirCapturas . '/17_codigo_ticketpdf_desglose.png',
    620
);

echo "\nTodas las capturas fueron generadas correctamente.\n";
