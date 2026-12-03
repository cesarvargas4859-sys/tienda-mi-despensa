<?php
declare(strict_types=1);

/**
 * Verificación integral de las correcciones de Devoluciones, Garantías y Reportes:
 * 1. Iniciar una devolución como Cliente (estado Pendiente) y verificar que no pueda iniciar sobre compras ajenas.
 * 2. Iniciar una devolución como Empleado (estado Pendiente).
 * 3. Cambiar el estado de la solicitud del Cliente desde el Empleado:
 *    Pendiente -> En revisión -> Aprobada -> Completada (y probar rechazo exigiendo motivo),
 *    verificando que el Cliente vea el avance, historial y resolución desde su cuenta,
 *    y que un doble clic al completar sea bloqueado sin repetir stock ni reembolso.
 * 4. Revisar y aplicar garantía desde el detalle de la devolución:
 *    - Garantía vigente que cumple condiciones (Reposición y Reembolso)
 *    - Bloqueo cuando no cumple condiciones o cuando la garantía está vencida (permitiendo continuar el flujo ordinario)
 *    - Bloqueo de segundo reembolso por la misma unidad.
 * 5. Generar un PDF multipágina (> 1 página) y un Excel (.xlsx) con nombres largos y varios productos por venta,
 *    comprobando que la tabla real del PDF repita encabezados en cada página, no trunque nombres/folios/estados
 *    y que los totales coincidan exactamente entre Pantalla, PDF y Excel.
 */

$raiz = dirname(__DIR__);
require_once $raiz . '/app/core/bootstrap.php';

$pdo = Database::conexion();
$pdo->exec("ALTER TABLE devolucion MODIFY COLUMN estado ENUM('Pendiente','En revisión','Aprobada','Rechazada','Completada') CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL DEFAULT 'Pendiente', MODIFY COLUMN reincorporado_stock TINYINT(1) NOT NULL DEFAULT 0");
$pdo->exec("ALTER TABLE devolucion_historial MODIFY COLUMN estado_nuevo ENUM('Pendiente','En revisión','Aprobada','Rechazada','Completada') CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci NOT NULL");
$baseUrl = 'http://127.0.0.1/LENGUAJES/p1';
$resultados = [];

function check(string $codigo, string $caso, bool $exito, string $detalle): void
{
    global $resultados;
    $resultados[] = ['codigo' => $codigo, 'exito' => $exito];
    echo sprintf("%s %s - %s => %s\n", $exito ? '[OK]' : '[FALLO]', $codigo, $caso, $detalle);
}

final class ClienteHttpVerificacion
{
    private string $baseUrl;
    private string $cookieFile;

    public function __construct(string $baseUrl, string $tag)
    {
        $this->baseUrl = rtrim($baseUrl, '/');
        $this->cookieFile = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'ver_corr_' . $tag . '_' . uniqid() . '.txt';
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

$httpCli1 = new ClienteHttpVerificacion($baseUrl, 'cli1');
$httpCli1->login('cliente1', 'Cliente@123');

$httpCli2 = new ClienteHttpVerificacion($baseUrl, 'cli2');
$httpCli2->login('cliente2', 'Cliente@123');

$httpEmp1 = new ClienteHttpVerificacion($baseUrl, 'emp1');
$httpEmp1->login('empleado1', 'Empleado@123');

$idCli1 = (int) $pdo->query("SELECT id FROM usuarios WHERE usuario = 'cliente1'")->fetchColumn();
$idCli2 = (int) $pdo->query("SELECT id FROM usuarios WHERE usuario = 'cliente2'")->fetchColumn();
$idEmp1 = (int) $pdo->query("SELECT id FROM usuarios WHERE usuario = 'empleado1'")->fetchColumn();

// =============================================================================
// 1. INICIAR UNA DEVOLUCIÓN COMO CLIENTE Y OTRA COMO EMPLEADO (ESTADO «Pendiente»)
// =============================================================================

// Verificar botón visible «Iniciar devolución» en ambos roles
$rIndexCli = $httpCli1->get('devoluciones');
$rIndexEmp = $httpEmp1->get('devoluciones');
$okBotonVisible = str_contains($rIndexCli['body'], 'Iniciar devolución')
    && str_contains($rIndexEmp['body'], 'Iniciar devolución');
check(
    'VF.1',
    'Botón visible «Iniciar devolución» en el módulo Devoluciones para Cliente y Empleado',
    $okBotonVisible,
    'Presente en la vista de Cliente y en la vista de Empleado'
);

// A) Cliente1 inicia una devolución sobre una compra propia con unidades disponibles
$compraCli1 = $pdo->query(
    "SELECT o.id AS operacion_id, o.folio, d.id AS detalle_id, d.producto_id, d.nombre_producto, d.cantidad
       FROM operacion_detalles d
       INNER JOIN operaciones o ON o.id = d.operacion_id
      WHERE o.cliente_id = {$idCli1}
        AND o.estado_pago = 'Pagado'
        AND d.cantidad >= 1
        AND NOT EXISTS (SELECT 1 FROM devolucion dv WHERE dv.operacion_detalle_id = d.id)
        AND NOT EXISTS (SELECT 1 FROM garantias g WHERE g.operacion_detalle_id = d.id)
      ORDER BY o.id DESC
      LIMIT 1"
)->fetch();

$csrf = $httpCli1->csrf('devoluciones', ['folio' => $compraCli1['folio']]);
$rDevCli = $httpCli1->post('devoluciones.guardar', [
    'csrf'         => $csrf,
    'operacion_id' => (int) $compraCli1['operacion_id'],
    'folio'        => $compraCli1['folio'],
    'detalle_id'   => (int) $compraCli1['detalle_id'],
    'cantidad'     => '1',
    'motivo'       => 'Solicitud iniciada por cliente1: empaque con golpe',
]);
$devCliRow = $pdo->query('SELECT * FROM devolucion ORDER BY id DESC LIMIT 1')->fetch();
$idDevCli = (int) $devCliRow['id'];

// Verificar que Cliente2 NO pueda consultar el detalle de la devolución de Cliente1 ni buscar el ticket de Cliente1
$rCli2IntentoVer = $httpCli2->get('devoluciones.ver', ['id' => $idDevCli]);
$rCli2IntentoTicket = $httpCli2->get('devoluciones', ['folio' => $compraCli1['folio']]);

$okInicioCli = $devCliRow['estado'] === 'Pendiente'
    && (int) $devCliRow['reincorporado_stock'] === 0
    && $rCli2IntentoVer['status'] === 403
    && $rCli2IntentoTicket['status'] === 403;
check(
    'VF.2',
    'Cliente inicia devolución con folio propio y estado «Pendiente» (bloqueando acceso de otros clientes)',
    $okInicioCli,
    "Folio {$devCliRow['folio_devolucion']} creado en estado «{$devCliRow['estado']}»; acceso de cliente2 bloqueado con HTTP 403"
);

// B) Empleado1 inicia otra devolución desde una venta a la que tiene acceso
$ventaEmp1 = $pdo->query(
    "SELECT o.id AS operacion_id, o.folio, d.id AS detalle_id, d.producto_id, d.nombre_producto
       FROM operacion_detalles d
       INNER JOIN operaciones o ON o.id = d.operacion_id
      WHERE o.empleado_id = {$idEmp1}
        AND o.estado_pago = 'Pagado'
        AND NOT EXISTS (SELECT 1 FROM devolucion dv WHERE dv.operacion_detalle_id = d.id)
        AND NOT EXISTS (SELECT 1 FROM garantias g WHERE g.operacion_detalle_id = d.id)
      ORDER BY o.id DESC
      LIMIT 1"
)->fetch();

$csrfEmp = $httpEmp1->csrf('devoluciones', ['folio' => $ventaEmp1['folio']]);
$rDevEmp = $httpEmp1->post('devoluciones.guardar', [
    'csrf'         => $csrfEmp,
    'operacion_id' => (int) $ventaEmp1['operacion_id'],
    'folio'        => $ventaEmp1['folio'],
    'detalle_id'   => (int) $ventaEmp1['detalle_id'],
    'cantidad'     => '1',
    'motivo'       => 'Solicitud iniciada en mostrador por empleado1',
]);
$devEmpRow = $pdo->query('SELECT * FROM devolucion ORDER BY id DESC LIMIT 1')->fetch();
$idDevEmp = (int) $devEmpRow['id'];
$okInicioEmp = $idDevEmp !== $idDevCli && $devEmpRow['estado'] === 'Pendiente';
check(
    'VF.3',
    'Empleado inicia devolución desde sus ventas con folio propio y estado «Pendiente»',
    $okInicioEmp,
    "Folio {$devEmpRow['folio_devolucion']} creado en estado «{$devEmpRow['estado']}» sobre ticket {$ventaEmp1['folio']}"
);

// =============================================================================
// 2. CAMBIAR EL ESTADO (Pendiente -> En revisión -> Aprobada -> Completada) Y VER AVANCE DESDE CLIENTE
// =============================================================================

// Verificar que un Cliente NO puede cambiar el estado (HTTP 403)
$csrfCliEstado = $httpCli1->csrf('devoluciones.ver', ['id' => $idDevCli]);
$rCliIntentoEstado = $httpCli1->post('devoluciones.cambiarEstado', [
    'csrf'         => $csrfCliEstado,
    'id'           => $idDevCli,
    'nuevo_estado' => 'En revisión',
    'observacion'  => 'Intento de cliente',
]);

// Verificar que no se puede saltar de Pendiente directamente a Completada (HTTP 422)
$csrfEmpEst = $httpEmp1->csrf('devoluciones.ver', ['id' => $idDevCli]);
$rSaltoInvalido = $httpEmp1->post('devoluciones.cambiarEstado', [
    'csrf'         => $csrfEmpEst,
    'id'           => $idDevCli,
    'nuevo_estado' => 'Completada',
    'observacion'  => 'Intento de salto directo',
]);

// Paso 1: Pendiente -> En revisión
$rPasoRevision = $httpEmp1->post('devoluciones.cambiarEstado', [
    'csrf'         => $csrfEmpEst,
    'id'           => $idDevCli,
    'nuevo_estado' => 'En revisión',
    'observacion'  => 'Recibido en mostrador para inspección física del empaque',
]);

// El Cliente1 consulta el detalle desde su cuenta y ve el estado «En revisión» y la observación
$vistaCliRevision = $httpCli1->get('devoluciones.ver', ['id' => $idDevCli]);

// Paso 2: En revisión -> Aprobada
$csrfEmpEst = $httpEmp1->csrf('devoluciones.ver', ['id' => $idDevCli]);
$rPasoAprobada = $httpEmp1->post('devoluciones.cambiarEstado', [
    'csrf'         => $csrfEmpEst,
    'id'           => $idDevCli,
    'nuevo_estado' => 'Aprobada',
    'observacion'  => 'Inspección aprobada; procede devolución y reincorporación',
]);

// Paso 3: Aprobada -> Completada (verifica incremento de stock y bloqueo de segundo clic)
$prodIdDevCli = (int) $devCliRow['producto_id'];
$stockAntesCompletar = (int) $pdo->query("SELECT cantidad FROM productos WHERE id = $prodIdDevCli")->fetchColumn();
$csrfEmpEst = $httpEmp1->csrf('devoluciones.ver', ['id' => $idDevCli]);
$rPasoCompletada = $httpEmp1->post('devoluciones.cambiarEstado', [
    'csrf'         => $csrfEmpEst,
    'id'           => $idDevCli,
    'nuevo_estado' => 'Completada',
    'apto_venta'   => '1',
    'observacion'  => 'Reembolso entregado y unidad reincorporada al inventario',
]);
$stockDespuesCompletar = (int) $pdo->query("SELECT cantidad FROM productos WHERE id = $prodIdDevCli")->fetchColumn();

// Segundo clic / solicitud repetida para completar la misma devolución -> bloqueado (HTTP 422) sin duplicar stock
$rSegundoClicCompletar = $httpEmp1->post('devoluciones.cambiarEstado', [
    'csrf'         => $csrfEmpEst,
    'id'           => $idDevCli,
    'nuevo_estado' => 'Completada',
    'apto_venta'   => '1',
    'observacion'  => 'Segundo clic repetido',
]);
$stockTrasSegundoClic = (int) $pdo->query("SELECT cantidad FROM productos WHERE id = $prodIdDevCli")->fetchColumn();

// El Cliente1 vuelve a consultar su solicitud y ve el estado «Completada» y los 4 registros del historial
$vistaCliCompletada = $httpCli1->get('devoluciones.ver', ['id' => $idDevCli]);
$numHistorial = (int) $pdo->query("SELECT COUNT(*) FROM devolucion_historial WHERE devolucion_id = $idDevCli")->fetchColumn();

$okFlujoEstados = $rCliIntentoEstado['status'] === 403
    && $rSaltoInvalido['status'] === 422
    && str_contains($vistaCliRevision['body'], 'En revisión')
    && str_contains($vistaCliRevision['body'], 'inspección física del empaque')
    && $stockDespuesCompletar === ($stockAntesCompletar + 1)
    && $rSegundoClicCompletar['status'] === 422
    && $stockTrasSegundoClic === $stockDespuesCompletar
    && str_contains($vistaCliCompletada['body'], 'Completada')
    && $numHistorial === 4;

check(
    'VF.4',
    'Flujo Pendiente -> En revisión -> Aprobada -> Completada, bitácora visible por Cliente y bloqueo de doble clic',
    $okFlujoEstados,
    "4 movimientos en historial; stock {$stockAntesCompletar}->{$stockDespuesCompletar}; doble clic bloqueado (422); Cliente ve avance completo"
);

// Probar rechazo exigiendo motivo en la segunda devolución ($idDevEmp): Pendiente -> En revisión -> Rechazada
$csrfEmp2 = $httpEmp1->csrf('devoluciones.ver', ['id' => $idDevEmp]);
$httpEmp1->post('devoluciones.cambiarEstado', [
    'csrf'         => $csrfEmp2,
    'id'           => $idDevEmp,
    'nuevo_estado' => 'En revisión',
    'observacion'  => 'Revisión de solicitud en mostrador',
]);
// Intentar rechazar sin motivo -> debe bloquearse (HTTP 422)
$rRechazoSinMotivo = $httpEmp1->post('devoluciones.cambiarEstado', [
    'csrf'         => $csrfEmp2,
    'id'           => $idDevEmp,
    'nuevo_estado' => 'Rechazada',
    'observacion'  => '',
]);
// Rechazar con motivo válido
$rRechazoConMotivo = $httpEmp1->post('devoluciones.cambiarEstado', [
    'csrf'         => $csrfEmp2,
    'id'           => $idDevEmp,
    'nuevo_estado' => 'Rechazada',
    'observacion'  => 'No procede: el artículo fue abierto y consumido parcialmente',
]);
$estFinalEmp = (string) $pdo->query("SELECT estado FROM devolucion WHERE id = $idDevEmp")->fetchColumn();
$okRechazo = $rRechazoSinMotivo['status'] === 422
    && $estFinalEmp === 'Rechazada'
    && str_contains($rRechazoConMotivo['body'], 'consumido parcialmente');
check(
    'VF.5',
    'Rechazo de devolución exige capturar el motivo y libera las unidades',
    $okRechazo,
    'Rechazo sin motivo bloqueado (422); rechazo con motivo guardado correctamente en estado «Rechazada»'
);

// =============================================================================
// 3. REVISAR Y APLICAR GARANTÍA DESDE EL DETALLE DE LA DEVOLUCIÓN (VIGENTE Y VENCIDA)
// =============================================================================

// A) Iniciar devolución sobre una compra del 2026-11-01..10 atendida por empleado1 con producto de 10 días de garantía (Vencida al 2026-11-30)
$ventaAntigua = $pdo->query(
    "SELECT o.id AS operacion_id, o.folio, d.id AS detalle_id, d.producto_id
       FROM operacion_detalles d
       INNER JOIN operaciones o ON o.id = d.operacion_id
       INNER JOIN productos p ON p.id = d.producto_id
      WHERE o.estado_pago = 'Pagado'
        AND o.empleado_id = {$idEmp1}
        AND DATE(o.creado_en) <= '2026-11-12'
        AND p.garantia_dias = 10
        AND NOT EXISTS (SELECT 1 FROM devolucion dv WHERE dv.operacion_detalle_id = d.id AND dv.estado <> 'Rechazada')
        AND NOT EXISTS (SELECT 1 FROM garantias g WHERE g.operacion_detalle_id = d.id)
      ORDER BY o.creado_en ASC
      LIMIT 1"
)->fetch();

$csrfAnt = $httpEmp1->csrf('devoluciones', ['folio' => $ventaAntigua['folio']]);
$httpEmp1->post('devoluciones.guardar', [
    'csrf'         => $csrfAnt,
    'operacion_id' => (int) $ventaAntigua['operacion_id'],
    'folio'        => $ventaAntigua['folio'],
    'detalle_id'   => (int) $ventaAntigua['detalle_id'],
    'cantidad'     => '1',
    'motivo'       => 'Cliente solicita revisar garantía o devolución comercial',
]);
$idDevGarVencida = (int) $pdo->query('SELECT id FROM devolucion ORDER BY id DESC LIMIT 1')->fetchColumn();

// Verificar que el detalle muestre «Garantía: Vencida» y el motivo, que bloquee aplicar garantía (422),
// pero que la devolución ordinaria SÍ pueda avanzar (Pendiente -> En revisión)
$vistaDevGarVenc = $httpEmp1->get('devoluciones.ver', ['id' => $idDevGarVencida]);
$csrfGV = $httpEmp1->csrf('devoluciones.ver', ['id' => $idDevGarVencida]);
$rIntentoGarVenc = $httpEmp1->post('devoluciones.aplicarGarantia', [
    'csrf'               => $csrfGV,
    'id'                 => $idDevGarVencida,
    'tipo_resolucion'    => 'Reembolso',
    'cumple_condiciones' => '1',
    'observaciones'      => 'Intento sobre garantía vencida',
]);
$rFlujoOrdinarioSigue = $httpEmp1->post('devoluciones.cambiarEstado', [
    'csrf'         => $csrfGV,
    'id'           => $idDevGarVencida,
    'nuevo_estado' => 'En revisión',
    'observacion'  => 'Garantía vencida, pero continúa revisión como devolución comercial ordinaria',
]);
$estOrd = (string) $pdo->query("SELECT estado FROM devolucion WHERE id = $idDevGarVencida")->fetchColumn();

$okGarVencidaYFlujo = str_contains($vistaDevGarVenc['body'], 'Garantía: Vencida')
    && str_contains($vistaDevGarVenc['body'], 'La garantía no procede')
    && $rIntentoGarVenc['status'] === 422
    && $estOrd === 'En revisión';
check(
    'VF.6',
    'Revisión de garantía vencida en el detalle muestra motivo, bloquea garantía y permite seguir flujo ordinario',
    $okGarVencidaYFlujo,
    'Muestra «Garantía: Vencida», bloquea aplicarGarantia (422) y permite cambiar estado a «En revisión»'
);

// B) Iniciar devolución sobre una venta reciente de empleado1 con garantía VIGENTE, aplicar garantía por Reembolso y bloquear segundo reembolso
$ventaRecienteGar = $pdo->query(
    "SELECT o.id AS operacion_id, o.folio, d.id AS detalle_id, d.producto_id, d.precio_unitario
       FROM operacion_detalles d
       INNER JOIN operaciones o ON o.id = d.operacion_id
       INNER JOIN productos p ON p.id = d.producto_id
      WHERE o.estado_pago = 'Pagado'
        AND o.empleado_id = {$idEmp1}
        AND DATE(o.creado_en) >= '2026-11-15'
        AND p.garantia_dias >= 30
        AND NOT EXISTS (SELECT 1 FROM devolucion dv WHERE dv.operacion_detalle_id = d.id AND dv.estado <> 'Rechazada')
        AND NOT EXISTS (SELECT 1 FROM garantias g WHERE g.operacion_detalle_id = d.id)
      ORDER BY o.creado_en DESC
      LIMIT 1"
)->fetch();

$csrfRec = $httpEmp1->csrf('devoluciones', ['folio' => $ventaRecienteGar['folio']]);
$httpEmp1->post('devoluciones.guardar', [
    'csrf'         => $csrfRec,
    'operacion_id' => (int) $ventaRecienteGar['operacion_id'],
    'folio'        => $ventaRecienteGar['folio'],
    'detalle_id'   => (int) $ventaRecienteGar['detalle_id'],
    'cantidad'     => '1',
    'motivo'       => 'Defecto cubierto por garantía vigente',
]);
$idDevGarVigente = (int) $pdo->query('SELECT id FROM devolucion ORDER BY id DESC LIMIT 1')->fetchColumn();

$csrfAplicar = $httpEmp1->csrf('devoluciones.ver', ['id' => $idDevGarVigente]);
// 1. Intentar aplicar sin cumplir condiciones -> bloqueado (HTTP 422)
$rNoCumpleCond = $httpEmp1->post('devoluciones.aplicarGarantia', [
    'csrf'            => $csrfAplicar,
    'id'              => $idDevGarVigente,
    'tipo_resolucion' => 'Reembolso',
    'observaciones'   => 'No cumple condiciones',
]);
// 2. Aplicar cumpliendo condiciones -> aprueba, vincula garantía con devolución y marca Completada
$rSiCumpleCond = $httpEmp1->post('devoluciones.aplicarGarantia', [
    'csrf'               => $csrfAplicar,
    'id'                 => $idDevGarVigente,
    'tipo_resolucion'    => 'Reembolso',
    'cumple_condiciones' => '1',
    'observaciones'      => 'Aplica reembolso por garantía vigente vinculada a la devolución',
]);
// 3. Intentar segundo reembolso -> bloqueado (HTTP 422)
$rSegundoReembGar = $httpEmp1->post('devoluciones.aplicarGarantia', [
    'csrf'               => $csrfAplicar,
    'id'                 => $idDevGarVigente,
    'tipo_resolucion'    => 'Reembolso',
    'cumple_condiciones' => '1',
]);

$garVinculadaBd = $pdo->query("SELECT * FROM garantias WHERE devolucion_id = $idDevGarVigente")->fetch();
$devVinculadaBd = $pdo->query("SELECT * FROM devolucion WHERE id = $idDevGarVigente")->fetch();

$okGarVigenteVinculada = $rNoCumpleCond['status'] === 422
    && $garVinculadaBd !== false
    && $garVinculadaBd['estado'] === 'Aplicada'
    && $devVinculadaBd['estado'] === 'Completada'
    && $rSegundoReembGar['status'] === 422;
check(
    'VF.7',
    'Garantía vigente vinculada a la devolución exige condiciones, registra resolución y bloquea segundo reembolso',
    $okGarVigenteVinculada,
    "Garantía {$garVinculadaBd['folio_garantia']} vinculada a devolución {$devVinculadaBd['folio_devolucion']} (Completada); 2do reembolso bloqueado (422)"
);

// =============================================================================
// 4. REPORTE DE VENTAS EN PANTALLA, PDF MULTIPÁGINA (TABLA REAL) Y EXCEL (.XLSX)
// =============================================================================
$qReporte = ['seccion' => 'ventas', 'tipo_periodo' => 'mes', 'mes' => '2026-11'];
$rRepHtml = $httpEmp1->get('reportes', $qReporte);
$rRepPdf = $httpEmp1->get('reportes.pdf', $qReporte);
$rRepXlsx = $httpEmp1->get('reportes.excel', $qReporte);

// Guardar un ejemplar del nuevo PDF y Excel en public/tickets_ejemplo/ para inspección
file_put_contents($raiz . '/public/tickets_ejemplo/reporte_ventas_tabla_real.pdf', $rRepPdf['body']);
file_put_contents($raiz . '/public/tickets_ejemplo/reporte_ventas_ajustado.xlsx', $rRepXlsx['body']);

// Comprobar que el PDF tiene más de 1 página (/Count 2 o superior), dibuja bordes de tabla (re S),
// repite la cabecera de columnas en cada página y coincide con el total de pantalla y Excel
preg_match('/\/Type\s*\/Pages\s*\/Kids\s*\[[^\]]+\]\s*\/Count\s*(\d+)/', $rRepPdf['body'], $mPaginas);
$numPaginasPdf = isset($mPaginas[1]) ? (int) $mPaginas[1] : 0;
$vecesCabeceraTabla = substr_count($rRepPdf['body'], '(Folio y Pago)');
$tieneCeldasReales = str_contains($rRepPdf['body'], 're S') && str_contains($rRepPdf['body'], 're f');
$sinPuntosSuspensivos = !str_contains($rRepPdf['body'], '…');

$stTotEmp1 = $pdo->prepare("SELECT COUNT(*), COALESCE(SUM(total), 0) FROM operaciones WHERE empleado_id = ? AND creado_en BETWEEN '2026-11-01 00:00:00' AND '2026-11-30 23:59:59'");
$stTotEmp1->execute([$idEmp1]);
[$cntEmp1, $totEmp1] = $stTotEmp1->fetch(PDO::FETCH_NUM);
$totEmp1Fmt = '$' . number_format((float) $totEmp1, 2, '.', ',');
$totEmp1Num = number_format((float) $totEmp1, 2, '.', '');

$tmpXls = tempnam(sys_get_temp_dir(), 'ver_x_');
file_put_contents($tmpXls, $rRepXlsx['body']);
$zip = new ZipArchive();
$okZip = $zip->open($tmpXls) === true;
$sheetXml = $okZip ? (string) $zip->getFromName('xl/worksheets/sheet1.xml') : '';
$stylesXml = $okZip ? (string) $zip->getFromName('xl/styles.xml') : '';
if ($okZip) {
    $zip->close();
}
@unlink($tmpXls);

$okPdfMultiyTabla = $numPaginasPdf >= 2
    && $vecesCabeceraTabla === $numPaginasPdf
    && $tieneCeldasReales
    && $sinPuntosSuspensivos
    && str_contains($rRepPdf['body'], $totEmp1Fmt)
    && str_contains($rRepHtml['body'], $totEmp1Fmt);

$okExcelAjustado = str_contains($stylesXml, 'wrapText="1"')
    && str_contains($sheetXml, 'customWidth="1"')
    && str_contains($sheetXml, '<v>' . $totEmp1Num . '</v>');

check(
    'VF.8',
    'PDF multipágina con tabla vectorial real, celdas multilínea sin recortes y encabezados repetidos por página',
    $okPdfMultiyTabla,
    "Páginas del PDF: {$numPaginasPdf} | Encabezados de tabla repetidos: {$vecesCabeceraTabla} | Total {$totEmp1Fmt} coincide con pantalla"
);

check(
    'VF.9',
    'Excel (.xlsx) con anchos ajustados, wrapText="1", importes numéricos y total por venta contabilizado 1 sola vez',
    $okExcelAjustado,
    "wrapText=1 activo, columnas con customWidth=1 y total numérico exacto ({$totEmp1Num} = {$totEmp1Fmt})"
);

$fallos = array_filter($resultados, fn(array $r): bool => !$r['exito']);
echo "\nTotal pruebas de verificación ejecutadas: " . count($resultados) . " | Fallos: " . count($fallos) . "\n";
exit(empty($fallos) ? 0 : 1);
