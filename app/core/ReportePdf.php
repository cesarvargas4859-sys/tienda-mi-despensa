<?php
declare(strict_types=1);

// =============================================================================
// ARCHIVO: app/core/ReportePdf.php
// PROPÓSITO: Generador nativo de reportes PDF multipágina en orientación
//            horizontal (Carta 792 x 612 pt) con TABLA REAL dibujada con
//            bordes vectoriales, encabezados sombreados repetidos en cada
//            página, celdas multilínea sin recortar nombres/folios/estados
//            e importes alineados a la derecha.
// =============================================================================

final class ReportePdf
{
    private const ANCHO_PT   = 792.0; // 11 pulgadas (Carta horizontal)
    private const ALTO_PT    = 612.0; // 8.5 pulgadas
    private const MARGEN_X   = 28.0;
    private const MARGEN_SUP = 28.0;
    private const MARGEN_INF = 30.0;

    private const FUENTE_CELDA = 7.5;
    private const ALTO_RENGLON = 9.5;
    private const PAD_X        = 4.0;
    private const PAD_Y        = 4.5;

    public static function generar(array $meta, array $operaciones, string $totalPeriodo): string
    {
        $esCliente = ($meta['rol'] ?? '') === Permisos::CLIENTE;
        $etiquetaContraparte = $esCliente ? 'Atendió / Cliente' : 'Cliente / Atendió';

        // Definición de columnas de la tabla real (suma = 736 pt = 792 - 2*28)
        $columnas = [
            ['titulo' => 'Folio y Pago',                      'ancho' => 110.0, 'align' => 'left'],
            ['titulo' => 'Fecha y Hora',                      'ancho' => 68.0,  'align' => 'left'],
            ['titulo' => $etiquetaContraparte,                'ancho' => 96.0,  'align' => 'left'],
            ['titulo' => 'Productos (Cant. x P. Unit. = Sub.)','ancho' => 182.0, 'align' => 'left'],
            ['titulo' => 'Devoluciones (Folio y Estado)',     'ancho' => 105.0, 'align' => 'left'],
            ['titulo' => 'Garantías (Folio y Estado)',        'ancho' => 105.0, 'align' => 'left'],
            ['titulo' => 'Total Venta',                       'ancho' => 70.0,  'align' => 'right'],
        ];

        $filasTabla = [];
        $conteoPagadas = 0;
        foreach ($operaciones as $op) {
            $metodo = (string) $op['metodo_pago'];
            if ($metodo === 'Tarjeta' && !empty($op['tarjeta_banco'])) {
                $metodo .= ' (' . $op['tarjeta_banco'] . ')';
            } elseif ($metodo === 'Transferencia bancaria' && !empty($op['referencia_numerica'])) {
                $metodo .= "\nRef: " . $op['referencia_numerica'];
                if (!empty($op['clave_rastreo'])) {
                    $metodo .= "\nRastreo: " . $op['clave_rastreo'];
                }
            }
            $estPago = (string) $op['estado_pago'];
            $esConfirmada = in_array($estPago, ['Pagado', 'Confirmado'], true);
            if ($esConfirmada) {
                $conteoPagadas++;
            }
            $celdaFolio = (string) $op['folio'] . "\n" . $metodo . "\nEstado: " . $estPago;

            $fechaPartes = explode(' ', trim((string) $op['creado_en']));
            $celdaFecha = implode("\n", $fechaPartes);

            $nomCli = !empty($op['cliente_nombre']) ? (string) $op['cliente_nombre'] : 'Público general';
            $nomEmp = !empty($op['empleado_nombre']) ? (string) $op['empleado_nombre'] : 'Compra en línea';
            $celdaUsuario = $esCliente
                ? ("Atendió: " . $nomEmp . "\nCliente: " . $nomCli)
                : ("Cliente: " . $nomCli . "\nAtendió: " . $nomEmp);

            $lineasProd = [];
            foreach (($op['detalles'] ?? []) as $det) {
                $lineasProd[] = sprintf(
                    '• %s: %d x $%s = $%s',
                    (string) $det['nombre_producto'],
                    (int) $det['cantidad'],
                    number_format((float) $det['precio_unitario'], 2, '.', ','),
                    number_format((float) $det['subtotal'], 2, '.', ',')
                );
            }
            $celdaProductos = !empty($lineasProd) ? implode("\n", $lineasProd) : 'Sin detalle de productos';

            $celdaDevolucion = str_replace(' | ', "\n", (string) ($op['devolucion_texto'] ?? 'Sin devolución'));
            $celdaGarantia = str_replace(' | ', "\n", (string) ($op['garantia_texto'] ?? 'Sin garantía registrada'));

            $celdaTotal = '$' . number_format((float) $op['total'], 2, '.', ',');
            if (!$esConfirmada) {
                $celdaTotal .= "\n(No pagado)";
            } elseif ((float) ($op['recargo_importe'] ?? 0) > 0) {
                $celdaTotal .= "\n(Rec: $" . number_format((float) $op['recargo_importe'], 2, '.', ',') . ')';
            }

            $filasTabla[] = [
                $celdaFolio,
                $celdaFecha,
                $celdaUsuario,
                $celdaProductos,
                $celdaDevolucion,
                $celdaGarantia,
                $celdaTotal,
            ];
        }

        $etiquetaTotal = sprintf(
            'TOTAL VENTAS PAGADAS / CONFIRMADAS (%d de %d operaciones)',
            $conteoPagadas,
            count($operaciones)
        );
        $valorTotal = '$' . number_format((float) $totalPeriodo, 2, '.', ',');

        return self::renderizarDocumentoTabla($meta, $columnas, $filasTabla, $etiquetaTotal, $valorTotal);
    }

    public static function generarSeccion(string $seccion, array $meta, array $registros, string $totalPeriodo): string
    {
        if ($seccion === 'devoluciones') {
            $columnas = [
                ['titulo' => 'Folio Devolución',     'ancho' => 95.0,  'align' => 'left'],
                ['titulo' => 'Ticket Venta',         'ancho' => 95.0,  'align' => 'left'],
                ['titulo' => 'Fecha Venta Original', 'ancho' => 78.0,  'align' => 'left'],
                ['titulo' => 'Fecha Trámite Dev.',   'ancho' => 78.0,  'align' => 'left'],
                ['titulo' => 'Producto y Motivo',    'ancho' => 210.0, 'align' => 'left'],
                ['titulo' => 'Cant.',                'ancho' => 42.0,  'align' => 'right'],
                ['titulo' => 'Estado',               'ancho' => 68.0,  'align' => 'left'],
                ['titulo' => 'Importe',              'ancho' => 70.0,  'align' => 'right'],
            ];
            $filas = [];
            foreach ($registros as $r) {
                $filas[] = [
                    (string) $r['folio_devolucion'],
                    (string) $r['folio_venta'],
                    (string) $r['fecha_venta'],
                    (string) $r['fecha'],
                    (string) $r['nombre_producto'] . "\nMotivo: " . (string) $r['motivo'],
                    (string) (int) $r['cantidad'],
                    (string) ($r['estado'] ?? 'Pendiente'),
                    '$' . number_format((float) $r['importe_devuelto'], 2, '.', ','),
                ];
            }
            $etiquetaTotal = sprintf('TOTAL DEVUELTO EN EL PERIODO (%d devoluciones)', count($registros));
            $valorTotal = '$' . number_format((float) $totalPeriodo, 2, '.', ',');
        } elseif ($seccion === 'garantias') {
            $columnas = [
                ['titulo' => 'Folio Garantía',       'ancho' => 95.0,  'align' => 'left'],
                ['titulo' => 'Ticket Venta',         'ancho' => 95.0,  'align' => 'left'],
                ['titulo' => 'Compra / Vencimiento', 'ancho' => 90.0,  'align' => 'left'],
                ['titulo' => 'Fecha Trámite',        'ancho' => 78.0,  'align' => 'left'],
                ['titulo' => 'Producto',             'ancho' => 145.0, 'align' => 'left'],
                ['titulo' => 'Estado',               'ancho' => 63.0,  'align' => 'left'],
                ['titulo' => 'Resolución',           'ancho' => 100.0, 'align' => 'left'],
                ['titulo' => 'Reembolso',            'ancho' => 70.0,  'align' => 'right'],
            ];
            $filas = [];
            foreach ($registros as $r) {
                $filas[] = [
                    (string) $r['folio_garantia'],
                    (string) $r['folio_venta'],
                    substr((string) $r['fecha_venta'], 0, 10) . "\nVence: " . (string) $r['fecha_vencimiento'],
                    (string) ($r['fecha_aplicacion'] ?? $r['fecha_registro']),
                    (string) $r['nombre_producto'] . ' (x' . (int) $r['cantidad'] . ')',
                    (string) $r['estado'],
                    (string) ($r['resolucion'] ?? 'Pendiente'),
                    '$' . number_format((float) $r['importe_reembolsado'], 2, '.', ','),
                ];
            }
            $etiquetaTotal = sprintf('TOTAL REEMBOLSADO POR GARANTÍAS (%d registros)', count($registros));
            $valorTotal = '$' . number_format((float) $totalPeriodo, 2, '.', ',');
        } elseif ($seccion === 'productos') {
            $columnas = [
                ['titulo' => 'Código',          'ancho' => 86.0,  'align' => 'left'],
                ['titulo' => 'Producto',        'ancho' => 240.0, 'align' => 'left'],
                ['titulo' => 'Stock',           'ancho' => 60.0,  'align' => 'right'],
                ['titulo' => 'Costo Compra',    'ancho' => 85.0,  'align' => 'right'],
                ['titulo' => 'Precio Venta',    'ancho' => 85.0,  'align' => 'right'],
                ['titulo' => 'Garantía',        'ancho' => 60.0,  'align' => 'right'],
                ['titulo' => 'Vendidas',        'ancho' => 60.0,  'align' => 'right'],
                ['titulo' => 'Devueltas',       'ancho' => 60.0,  'align' => 'right'],
            ];
            $filas = [];
            foreach ($registros as $r) {
                $filas[] = [
                    (string) $r['cod_barras'],
                    (string) $r['nombre'],
                    (string) (int) $r['cantidad'],
                    '$' . number_format((float) $r['costo_compra'], 2, '.', ','),
                    '$' . number_format((float) $r['costo_venta'], 2, '.', ','),
                    ((int) ($r['garantia_dias'] ?? 30)) . ' d',
                    (string) (int) ($r['unidades_vendidas'] ?? 0),
                    (string) (int) ($r['unidades_devueltas'] ?? 0),
                ];
            }
            $etiquetaTotal = sprintf('VALOR TOTAL DEL INVENTARIO ACTIVO (%d productos)', count($registros));
            $valorTotal = '$' . number_format((float) $totalPeriodo, 2, '.', ',');
        } else {
            $columnas = [
                ['titulo' => 'Usuario',      'ancho' => 100.0, 'align' => 'left'],
                ['titulo' => 'Nombre',       'ancho' => 180.0, 'align' => 'left'],
                ['titulo' => 'Rol',          'ancho' => 100.0, 'align' => 'left'],
                ['titulo' => 'Correo',       'ancho' => 190.0, 'align' => 'left'],
                ['titulo' => 'Teléfono',     'ancho' => 86.0,  'align' => 'left'],
                ['titulo' => 'Operaciones',  'ancho' => 80.0,  'align' => 'right'],
            ];
            $filas = [];
            foreach ($registros as $r) {
                $filas[] = [
                    (string) $r['usuario'],
                    (string) $r['nombre'],
                    (string) $r['rol'],
                    (string) $r['correo'],
                    (string) ($r['telefono'] ?? '—'),
                    (string) (int) ($r['total_operaciones'] ?? 0),
                ];
            }
            $etiquetaTotal = 'TOTAL DE USUARIOS REGISTRADOS';
            $valorTotal = (string) count($registros);
        }

        return self::renderizarDocumentoTabla($meta, $columnas, $filas, $etiquetaTotal, $valorTotal);
    }

    public static function enviarAlNavegador(string $pdfBinario, string $nombreArchivo, bool $descargar = true): never
    {
        $limpio = preg_replace('/[^A-Za-z0-9_.-]/', '_', $nombreArchivo) ?: 'reporte.pdf';
        $disposicion = $descargar ? 'attachment' : 'inline';

        header('Content-Type: application/pdf');
        header('Content-Disposition: ' . $disposicion . '; filename="' . $limpio . '"');
        header('Content-Length: ' . strlen($pdfBinario));
        header('Cache-Control: private, no-store, max-age=0');
        echo $pdfBinario;
        exit;
    }

    // =========================================================================
    // MOTOR DE TABLA VECTORIAL MULTIPÁGINA CON CELDAS MULTILÍNEA Y BORDES
    // =========================================================================
    private static function renderizarDocumentoTabla(
        array $meta,
        array $columnas,
        array $filas,
        string $etiquetaTotal,
        string $valorTotal
    ): string {
        $anchoTabla = self::ANCHO_PT - (2 * self::MARGEN_X);

        // Precalcular las líneas envueltas de cada celda para todas las filas
        $filasEnvueltas = [];
        foreach ($filas as $celdasFila) {
            $celdasWrap = [];
            $maxLineas = 1;
            foreach ($columnas as $idxCol => $col) {
                $textoCelda = (string) ($celdasFila[$idxCol] ?? '');
                $anchoUtilCol = $col['ancho'] - (2 * self::PAD_X);
                $maxChars = max(6, (int) floor($anchoUtilCol / (self::FUENTE_CELDA * 0.6)));
                $lineasCelda = self::envolverMultilinea($textoCelda, $maxChars);
                $celdasWrap[$idxCol] = $lineasCelda;
                if (count($lineasCelda) > $maxLineas) {
                    $maxLineas = count($lineasCelda);
                }
            }
            $altoFila = ($maxLineas * self::ALTO_RENGLON) + (2 * self::PAD_Y);
            $filasEnvueltas[] = [
                'celdas' => $celdasWrap,
                'alto'   => $altoFila,
            ];
        }

        // Paginar las filas repitiendo el encabezado de tabla en cada página
        $paginasCmds = [];
        $cmdsActual = [];
        $y = self::dibujarEncabezadoDocumento($cmdsActual, $meta, true);
        $y = self::dibujarCabeceraTabla($cmdsActual, $columnas, $y);

        if (empty($filasEnvueltas)) {
            $altoVacio = 26.0;
            $yTop = $y;
            $yBot = $yTop - $altoVacio;
            $cmdsActual[] = sprintf('0.98 0.98 0.99 rg %.2f %.2f %.2f %.2f re f', self::MARGEN_X, $yBot, $anchoTabla, $altoVacio);
            $cmdsActual[] = sprintf('0.75 0.79 0.85 RG 0.60 w %.2f %.2f %.2f %.2f re S', self::MARGEN_X, $yBot, $anchoTabla, $altoVacio);
            $cmdsActual[] = self::cmdTexto('/F2', 9.0, self::MARGEN_X + 12.0, $yTop - 16.0, 'No hay operaciones registradas en el periodo seleccionado', '0.30 0.35 0.42');
            $y = $yBot;
        } else {
            foreach ($filasEnvueltas as $idxFila => $filaInfo) {
                $altoFila = $filaInfo['alto'];
                if (($y - $altoFila) < (self::MARGEN_INF + 28.0)) {
                    $paginasCmds[] = $cmdsActual;
                    $cmdsActual = [];
                    $y = self::dibujarEncabezadoDocumento($cmdsActual, $meta, false);
                    $y = self::dibujarCabeceraTabla($cmdsActual, $columnas, $y);
                }

                $yTop = $y;
                $yBot = $yTop - $altoFila;

                // Fondo cebra suave para legibilidad
                if ($idxFila % 2 === 1) {
                    $cmdsActual[] = sprintf('0.965 0.975 0.99 rg %.2f %.2f %.2f %.2f re f', self::MARGEN_X, $yBot, $anchoTabla, $altoFila);
                }

                $xCol = self::MARGEN_X;
                foreach ($columnas as $idxCol => $col) {
                    $anchoCol = $col['ancho'];
                    // Borde rectangular de la celda
                    $cmdsActual[] = sprintf('0.76 0.80 0.86 RG 0.50 w %.2f %.2f %.2f %.2f re S', $xCol, $yBot, $anchoCol, $altoFila);

                    $lineasCelda = $filaInfo['celdas'][$idxCol];
                    $esColTotal = ($col['align'] === 'right');
                    $fuenteCelda = ($esColTotal || $idxCol === 0) ? '/F2' : '/F1';

                    $yTexto = $yTop - self::PAD_Y - (self::FUENTE_CELDA * 0.85);
                    foreach ($lineasCelda as $renglon) {
                        if ($renglon !== '') {
                            $xTexto = $xCol + self::PAD_X;
                            if ($col['align'] === 'right') {
                                $anchoTxt = strlen(self::codificarWinAnsi($renglon)) * (self::FUENTE_CELDA * 0.6);
                                $xTexto = $xCol + max(self::PAD_X, $anchoCol - self::PAD_X - $anchoTxt);
                            }
                            $cmdsActual[] = self::cmdTexto($fuenteCelda, self::FUENTE_CELDA, $xTexto, $yTexto, $renglon, '0.10 0.14 0.20');
                        }
                        $yTexto -= self::ALTO_RENGLON;
                    }

                    $xCol += $anchoCol;
                }

                $y = $yBot;
            }
        }

        // Fila final de TOTAL DEL PERIODO
        $altoTotal = 22.0;
        if (($y - $altoTotal) < self::MARGEN_INF) {
            $paginasCmds[] = $cmdsActual;
            $cmdsActual = [];
            $y = self::dibujarEncabezadoDocumento($cmdsActual, $meta, false);
        }

        $yTopTot = $y;
        $yBotTot = $yTopTot - $altoTotal;
        $ultimaCol = $columnas[count($columnas) - 1];
        $anchoUltima = $ultimaCol['ancho'];
        $anchoIzq = $anchoTabla - $anchoUltima;

        // Fondo azul claro y bordes de la fila de total
        $cmdsActual[] = sprintf('0.91 0.94 0.99 rg %.2f %.2f %.2f %.2f re f', self::MARGEN_X, $yBotTot, $anchoTabla, $altoTotal);
        $cmdsActual[] = sprintf('0.11 0.30 0.85 RG 0.80 w %.2f %.2f %.2f %.2f re S', self::MARGEN_X, $yBotTot, $anchoIzq, $altoTotal);
        $cmdsActual[] = sprintf('0.11 0.30 0.85 RG 0.80 w %.2f %.2f %.2f %.2f re S', self::MARGEN_X + $anchoIzq, $yBotTot, $anchoUltima, $altoTotal);

        $anchoEtq = strlen(self::codificarWinAnsi($etiquetaTotal)) * (8.5 * 0.6);
        $xEtq = self::MARGEN_X + max(8.0, $anchoIzq - 8.0 - $anchoEtq);
        $cmdsActual[] = self::cmdTexto('/F2', 8.5, $xEtq, $yBotTot + 7.0, $etiquetaTotal, '0.08 0.20 0.55');

        $anchoVal = strlen(self::codificarWinAnsi($valorTotal)) * (8.5 * 0.6);
        $xVal = self::MARGEN_X + $anchoIzq + max(self::PAD_X, $anchoUltima - self::PAD_X - $anchoVal);
        $cmdsActual[] = self::cmdTexto('/F2', 8.5, $xVal, $yBotTot + 7.0, $valorTotal, '0.08 0.20 0.55');

        $paginasCmds[] = $cmdsActual;

        return self::ensamblarPdf($paginasCmds);
    }

    private static function dibujarEncabezadoDocumento(array &$cmds, array $meta, bool $esPrimeraPagina): float
    {
        $y = self::ALTO_PT - self::MARGEN_SUP;
        $anchoTabla = self::ANCHO_PT - (2 * self::MARGEN_X);

        $tienda = mb_strtoupper((string) ($meta['nombre_tienda'] ?? 'Tienda Mi Despensa'));
        $titulo = mb_strtoupper((string) ($meta['titulo_reporte'] ?? 'Reporte de ventas'));

        if ($esPrimeraPagina) {
            // Bloque superior con barra institucional
            $cmds[] = sprintf('0.08 0.20 0.52 rg %.2f %.2f %.2f 44.00 re f', self::MARGEN_X, $y - 44.0, $anchoTabla);
            $cmds[] = self::cmdTexto('/F2', 13.0, self::MARGEN_X + 10.0, $y - 18.0, $tienda, '1.00 1.00 1.00');
            $cmds[] = self::cmdTexto('/F2', 10.0, self::MARGEN_X + 10.0, $y - 35.0, $titulo, '0.85 0.92 1.00');
            $y -= 48.0;

            // Caja de metadatos (Usuario, Periodo consultado y Fecha de generación)
            $cmds[] = sprintf('0.95 0.96 0.98 rg %.2f %.2f %.2f 28.00 re f', self::MARGEN_X, $y - 28.0, $anchoTabla);
            $cmds[] = sprintf('0.78 0.82 0.88 RG 0.50 w %.2f %.2f %.2f 28.00 re S', self::MARGEN_X, $y - 28.0, $anchoTabla);

            $lineaMeta1 = sprintf(
                'Usuario: %s (%s)  |  Rol: %s',
                $meta['usuario_nombre'] ?? '',
                $meta['usuario_cuenta'] ?? '',
                $meta['rol'] ?? ''
            );
            $lineaMeta2 = sprintf(
                'Periodo consultado: %s  |  Fecha de generación: %s',
                $meta['periodo_etiqueta'] ?? '',
                $meta['fecha_generacion'] ?? ''
            );
            $cmds[] = self::cmdTexto('/F2', 8.0, self::MARGEN_X + 8.0, $y - 11.0, $lineaMeta1, '0.12 0.16 0.24');
            $cmds[] = self::cmdTexto('/F1', 8.0, self::MARGEN_X + 8.0, $y - 22.5, $lineaMeta2, '0.20 0.25 0.34');
            $y -= 34.0;
        } else {
            // Encabezado compacto en páginas subsecuentes
            $lineaCont = sprintf(
                '%s  —  %s  |  Usuario: %s  |  Periodo: %s',
                $tienda,
                $titulo,
                $meta['usuario_nombre'] ?? '',
                $meta['periodo_etiqueta'] ?? ''
            );
            $cmds[] = self::cmdTexto('/F2', 8.0, self::MARGEN_X, $y - 10.0, $lineaCont, '0.15 0.22 0.40');
            $y -= 16.0;
        }

        return $y;
    }

    private static function dibujarCabeceraTabla(array &$cmds, array $columnas, float $yTop): float
    {
        $altoCab = 20.0;
        $yBot = $yTop - $altoCab;
        $anchoTabla = self::ANCHO_PT - (2 * self::MARGEN_X);

        // Fondo azul institucional para la cabecera de la tabla
        $cmds[] = sprintf('0.11 0.30 0.78 rg %.2f %.2f %.2f %.2f re f', self::MARGEN_X, $yBot, $anchoTabla, $altoCab);

        $xCol = self::MARGEN_X;
        foreach ($columnas as $col) {
            $anchoCol = $col['ancho'];
            $cmds[] = sprintf('0.08 0.22 0.60 RG 0.60 w %.2f %.2f %.2f %.2f re S', $xCol, $yBot, $anchoCol, $altoCab);

            $titulo = (string) $col['titulo'];
            $xTxt = $xCol + self::PAD_X;
            if ($col['align'] === 'right') {
                $anchoTxt = strlen(self::codificarWinAnsi($titulo)) * (7.5 * 0.6);
                $xTxt = $xCol + max(self::PAD_X, $anchoCol - self::PAD_X - $anchoTxt);
            }
            $cmds[] = self::cmdTexto('/F2', 7.5, $xTxt, $yBot + 6.5, $titulo, '1.00 1.00 1.00');
            $xCol += $anchoCol;
        }

        return $yBot;
    }

    private static function envolverMultilinea(string $texto, int $anchoMax): array
    {
        $parrafos = preg_split('/\r\n|\r|\n/', trim($texto)) ?: [''];
        $lineasFinales = [];

        foreach ($parrafos as $parrafo) {
            $envueltas = self::envolverParrafo($parrafo, $anchoMax);
            foreach ($envueltas as $e) {
                $lineasFinales[] = $e;
            }
        }

        return !empty($lineasFinales) ? $lineasFinales : [''];
    }

    private static function envolverParrafo(string $texto, int $anchoMax): array
    {
        $limpio = trim(preg_replace('/\s+/u', ' ', $texto) ?? '');
        if ($limpio === '') {
            return [''];
        }

        $palabras = explode(' ', $limpio);
        $renglones = [];
        $actual = '';

        foreach ($palabras as $palabra) {
            while (mb_strlen($palabra) > $anchoMax) {
                if ($actual !== '') {
                    $renglones[] = $actual;
                    $actual = '';
                }
                $renglones[] = mb_substr($palabra, 0, $anchoMax);
                $palabra = mb_substr($palabra, $anchoMax);
            }

            if ($actual === '') {
                $actual = $palabra;
            } elseif (mb_strlen($actual) + 1 + mb_strlen($palabra) <= $anchoMax) {
                $actual .= ' ' . $palabra;
            } else {
                $renglones[] = $actual;
                $actual = $palabra;
            }
        }

        if ($actual !== '') {
            $renglones[] = $actual;
        }

        return $renglones;
    }

    private static function cmdTexto(string $fuente, float $tamano, float $x, float $y, string $texto, string $rgb): string
    {
        $win = self::escaparPdf(self::codificarWinAnsi($texto));
        return sprintf('%s rg BT %s %.2f Tf %.2f %.2f Td (%s) Tj ET', $rgb, $fuente, $tamano, $x, $y, $win);
    }

    private static function codificarWinAnsi(string $utf8): string
    {
        $conv = @iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $utf8);
        return $conv !== false ? $conv : $utf8;
    }

    private static function escaparPdf(string $texto): string
    {
        return strtr($texto, [
            '\\' => '\\\\',
            '('  => '\\(',
            ')'  => '\\)',
            "\r" => '',
            "\n" => ' ',
        ]);
    }

    private static function ensamblarPdf(array $paginasCmds): string
    {
        $objetos = [];
        $objetos[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $objetos[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Courier /Encoding /WinAnsiEncoding >>';
        $objetos[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Courier-Bold /Encoding /WinAnsiEncoding >>';

        $kids = [];
        $nextId = 5;
        $totalPaginas = count($paginasCmds);

        foreach ($paginasCmds as $idxPag => $cmds) {
            $pageId = $nextId++;
            $contentId = $nextId++;
            $kids[] = "$pageId 0 R";

            $pieTxt = sprintf('Tienda Mi Despensa — Página %d de %d', $idxPag + 1, $totalPaginas);
            $cmds[] = self::cmdTexto('/F1', 7.5, self::ANCHO_PT - 185.0, 14.0, $pieTxt, '0.40 0.45 0.52');

            $stream = implode("\n", $cmds);
            $objetos[$pageId] = sprintf(
                '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %.2f %.2f] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents %d 0 R >>',
                self::ANCHO_PT,
                self::ALTO_PT,
                $contentId
            );
            $objetos[$contentId] = sprintf("<< /Length %d >>\nstream\n%s\nendstream", strlen($stream), $stream);
        }

        $objetos[2] = sprintf('<< /Type /Pages /Kids [%s] /Count %d >>', implode(' ', $kids), count($kids));
        ksort($objetos);

        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $posiciones = [];
        foreach ($objetos as $id => $cuerpo) {
            $posiciones[$id] = strlen($pdf);
            $pdf .= "$id 0 obj\n$cuerpo\nendobj\n";
        }

        $xrefPos = strlen($pdf);
        $maxId = max(array_keys($objetos)) + 1;
        $pdf .= "xref\n0 $maxId\n";
        $pdf .= "0000000000 65535 f \n";
        for ($i = 1; $i < $maxId; $i++) {
            $pdf .= sprintf("%010d 00000 n \n", $posiciones[$i] ?? 0);
        }

        $pdf .= "trailer\n<< /Size $maxId /Root 1 0 R >>\nstartxref\n$xrefPos\n%%EOF\n";
        return $pdf;
    }
}
