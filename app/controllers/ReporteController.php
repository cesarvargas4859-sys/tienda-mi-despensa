<?php
declare(strict_types=1);

// =============================================================================
// ARCHIVO: app/controllers/ReporteController.php
// PROPÓSITO: Controlador de «Mis reportes» y Reportes generales según permisos:
//            - Secciones: ventas, devoluciones, garantias, productos, usuarios
//            - Filtros por día, semana (lunes a domingo) y mes
//            - Exportación a PDF y Excel (.xlsx) con filtro estricto en servidor
// =============================================================================

final class ReporteController extends Controller
{
    public function index(): void
    {
        $actual = $this->requerirPermiso('reportes.ver');
        $contexto = $this->obtenerDatosReporte($actual);

        $porPagina = 15;
        $listaCompleta = $contexto['seccion'] === 'ventas'
            ? $contexto['operaciones']
            : $contexto['registros'];
        $totalItems = count($listaCompleta);
        $totalPaginas = max(1, (int) ceil($totalItems / $porPagina));
        $paginaActual = isset($_GET['p']) && is_string($_GET['p']) && ctype_digit($_GET['p'])
            ? max(1, min($totalPaginas, (int) $_GET['p']))
            : 1;
        $offset = ($paginaActual - 1) * $porPagina;
        $itemsPagina = array_slice($listaCompleta, $offset, $porPagina);

        $this->render('reportes/index', [
            'seccion'            => $contexto['seccion'],
            'seccionesPermitidas'=> $contexto['secciones_permitidas'],
            'meta'               => $contexto['meta'],
            'periodo'            => $contexto['periodo'],
            'operaciones'        => $contexto['seccion'] === 'ventas' ? $itemsPagina : [],
            'registros'          => $contexto['seccion'] !== 'ventas' ? $itemsPagina : [],
            'todasOperaciones'   => $contexto['operaciones'],
            'totalPeriodo'       => $contexto['total_periodo'],
            'conteoOperaciones'  => $contexto['conteo_operaciones'],
            'conteoPagadas'      => $contexto['conteo_pagadas'] ?? $contexto['conteo_operaciones'],
            'paginaActual'       => $paginaActual,
            'totalPaginas'       => $totalPaginas,
        ], 'Mis reportes');
    }

    public function pdf(): void
    {
        $actual = $this->requerirPermiso('reportes.ver');
        $contexto = $this->obtenerDatosReporte($actual);

        $nombreArchivo = sprintf(
            'reporte_%s_%s_%s.pdf',
            $contexto['seccion'],
            $actual['usuario'],
            date('Ymd_His')
        );
        $forzarDescarga = !isset($_GET['inline']) || $_GET['inline'] !== '1';

        if ($contexto['seccion'] === 'ventas') {
            $pdfBinario = ReportePdf::generar(
                $contexto['meta'],
                $contexto['operaciones'],
                $contexto['total_periodo']
            );
        } else {
            $pdfBinario = ReportePdf::generarSeccion(
                $contexto['seccion'],
                $contexto['meta'],
                $contexto['registros'],
                $contexto['total_periodo']
            );
        }

        ReportePdf::enviarAlNavegador($pdfBinario, $nombreArchivo, $forzarDescarga);
    }

    public function excel(): void
    {
        $actual = $this->requerirPermiso('reportes.ver');
        $contexto = $this->obtenerDatosReporte($actual);

        $nombreArchivo = sprintf(
            'reporte_%s_%s_%s.xlsx',
            $contexto['seccion'],
            $actual['usuario'],
            date('Ymd_His')
        );

        if ($contexto['seccion'] === 'ventas') {
            $xlsxBinario = ReporteExcel::generar(
                $contexto['meta'],
                $contexto['operaciones'],
                $contexto['total_periodo']
            );
        } else {
            $xlsxBinario = ReporteExcel::generarSeccion(
                $contexto['seccion'],
                $contexto['meta'],
                $contexto['registros'],
                $contexto['total_periodo']
            );
        }

        ReporteExcel::enviarAlNavegador($xlsxBinario, $nombreArchivo);
    }

    private function obtenerDatosReporte(array $actual): array
    {
        $usuarioId = (int) $actual['id'];
        $rol = (string) $actual['rol'];

        $seccionesPermitidas = [
            'ventas'       => $rol === Permisos::CLIENTE ? 'Mis compras' : ($rol === Permisos::ADMIN ? 'Ventas' : 'Mis ventas'),
            'devoluciones' => $rol === Permisos::ADMIN ? 'Devoluciones' : 'Mis devoluciones',
            'garantias'    => $rol === Permisos::ADMIN ? 'Garantías' : 'Mis garantías',
        ];
        if (Permisos::esPersonal($rol)) {
            $seccionesPermitidas['productos'] = 'Productos';
        }
        if (Permisos::puede($rol, 'usuarios.ver')) {
            $seccionesPermitidas['usuarios'] = 'Usuarios';
        }

        $seccion = isset($_GET['seccion']) && is_string($_GET['seccion'])
            ? trim($_GET['seccion'])
            : 'ventas';

        if (!in_array($seccion, ['ventas', 'devoluciones', 'garantias', 'productos', 'usuarios'], true)) {
            $seccion = 'ventas';
        }

        // Control estricto de permisos por sección en el servidor
        if (!isset($seccionesPermitidas[$seccion])) {
            $this->detener(403, 'No tienes permiso para consultar o exportar este tipo de reporte.');
        }

        $tipoPeriodo = isset($_GET['tipo_periodo']) && is_string($_GET['tipo_periodo'])
            ? trim($_GET['tipo_periodo'])
            : 'mes';
        $fecha = isset($_GET['fecha']) && is_string($_GET['fecha']) ? trim($_GET['fecha']) : '';
        $semana = isset($_GET['semana']) && is_string($_GET['semana']) ? trim($_GET['semana']) : '';
        $mes = isset($_GET['mes']) && is_string($_GET['mes']) ? trim($_GET['mes']) : '';

        $periodo = OperacionModel::resolverPeriodoReporte($tipoPeriodo, $fecha, $semana, $mes);
        $model = new OperacionModel();

        $operaciones = [];
        $registros = [];
        $totalPeriodo = '0.00';
        $conteo = 0;
        $conteoPagadas = 0;

        if ($seccion === 'ventas') {
            $res = $model->consultarMisReportes($usuarioId, $rol, $periodo['inicio'], $periodo['fin']);
            $operaciones = $res['operaciones'];
            $totalPeriodo = $res['total_periodo'];
            $conteo = $res['conteo_operaciones'];
            $conteoPagadas = $res['conteo_pagadas'] ?? $conteo;
            $tituloReporte = $rol === Permisos::CLIENTE
                ? 'Reporte de mis compras'
                : ($rol === Permisos::ADMIN ? 'Reporte general de ventas' : 'Reporte de mis ventas');
        } elseif ($seccion === 'devoluciones') {
            $res = $model->consultarReporteDevoluciones($usuarioId, $rol, $periodo['inicio'], $periodo['fin']);
            $registros = $res['registros'];
            $totalPeriodo = $res['total_periodo'];
            $conteo = $res['conteo'];
            $tituloReporte = $rol === Permisos::ADMIN ? 'Reporte de devoluciones' : 'Reporte de mis devoluciones';
        } elseif ($seccion === 'garantias') {
            $res = $model->consultarReporteGarantias($usuarioId, $rol, $periodo['inicio'], $periodo['fin']);
            $registros = $res['registros'];
            $totalPeriodo = $res['total_periodo'];
            $conteo = $res['conteo'];
            $tituloReporte = $rol === Permisos::ADMIN ? 'Reporte de garantías' : 'Reporte de mis garantías';
        } elseif ($seccion === 'productos') {
            $res = $model->consultarReporteProductos();
            $registros = $res['registros'];
            $totalPeriodo = $res['total_periodo'];
            $conteo = $res['conteo'];
            $tituloReporte = 'Reporte de productos e inventario';
        } else {
            $res = $model->consultarReporteUsuarios();
            $registros = $res['registros'];
            $totalPeriodo = $res['total_periodo'];
            $conteo = $res['conteo'];
            $tituloReporte = 'Reporte de usuarios';
        }

        $config = require RAIZ_DIR . '/config/config.php';
        $nombreTienda = (string) ($config['tienda']['nombre'] ?? 'Tienda Mi Despensa');

        $meta = [
            'nombre_tienda'    => $nombreTienda,
            'titulo_reporte'   => $tituloReporte,
            'seccion'          => $seccion,
            'usuario_id'       => $usuarioId,
            'usuario_cuenta'   => (string) $actual['usuario'],
            'usuario_nombre'   => (string) $actual['nombre'],
            'rol'              => $rol,
            'periodo_etiqueta' => in_array($seccion, ['productos', 'usuarios'], true)
                ? 'Catálogo general vigente'
                : $periodo['etiqueta'],
            'fecha_generacion' => date('Y-m-d H:i:s'),
        ];

        return [
            'seccion'              => $seccion,
            'secciones_permitidas' => $seccionesPermitidas,
            'meta'                 => $meta,
            'periodo'              => $periodo,
            'operaciones'          => $operaciones,
            'registros'            => $registros,
            'total_periodo'        => $totalPeriodo,
            'conteo_operaciones'   => $conteo,
            'conteo_pagadas'       => $conteoPagadas,
        ];
    }
}
