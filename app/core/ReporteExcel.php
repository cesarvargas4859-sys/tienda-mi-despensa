<?php
declare(strict_types=1);

// =============================================================================
// ARCHIVO: app/core/ReporteExcel.php
// PROPÓSITO: Generador nativo de libros Microsoft Excel (.xlsx OpenXML) con:
//            - Anchos de columna ajustados al contenido
//            - Ajuste de texto (wrapText="1") habilitado en celdas de datos
//            - Importes guardados como valores numéricos con formato $#,##0.00
//            - Total por venta contabilizado una sola vez y total del periodo
// =============================================================================

final class ReporteExcel
{
    public static function generar(array $meta, array $operaciones, string $totalPeriodo): string
    {
        $filas = self::construirFilas($meta, $operaciones, $totalPeriodo);
        return self::empaquetarFilas($filas);
    }

    public static function generarSeccion(string $seccion, array $meta, array $registros, string $totalPeriodo): string
    {
        $filas = self::construirFilasSeccion($seccion, $meta, $registros, $totalPeriodo);
        return self::empaquetarFilas($filas);
    }

    private static function empaquetarFilas(array $filas): string
    {
        $sheetXml = self::construirSheetXml($filas);

        $tmpFile = tempnam(sys_get_temp_dir(), 'xlsx_rep_');
        if ($tmpFile === false) {
            throw new RuntimeException('No se pudo crear el archivo temporal para Excel.');
        }

        $zip = new ZipArchive();
        if ($zip->open($tmpFile, ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('No se pudo inicializar el paquete OpenXML (.xlsx).');
        }

        $zip->addFromString('[Content_Types].xml', self::contentTypesXml());
        $zip->addFromString('_rels/.rels', self::rootRelsXml());
        $zip->addFromString('xl/workbook.xml', self::workbookXml());
        $zip->addFromString('xl/_rels/workbook.xml.rels', self::workbookRelsXml());
        $zip->addFromString('xl/styles.xml', self::stylesXml());
        $zip->addFromString('xl/worksheets/sheet1.xml', $sheetXml);
        $zip->close();

        $binario = (string) file_get_contents($tmpFile);
        @unlink($tmpFile);
        return $binario;
    }

    public static function enviarAlNavegador(string $xlsxBinario, string $nombreArchivo): never
    {
        $limpio = preg_replace('/[^A-Za-z0-9_.-]/', '_', $nombreArchivo) ?: 'reporte.xlsx';

        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="' . $limpio . '"');
        header('Content-Length: ' . strlen($xlsxBinario));
        header('Cache-Control: private, no-store, max-age=0');
        echo $xlsxBinario;
        exit;
    }

    private static function construirFilas(array $meta, array $operaciones, string $totalPeriodo): array
    {
        $filas = [];

        // Encabezado institucional del reporte
        $filas[] = [self::celdaTexto((string) $meta['nombre_tienda'], 1)];
        $filas[] = [self::celdaTexto((string) $meta['titulo_reporte'], 1)];
        $filas[] = [self::celdaTexto('Usuario:', 1), self::celdaTexto(sprintf('%s (%s) - Rol: %s', $meta['usuario_nombre'], $meta['usuario_cuenta'], $meta['rol']), 4)];
        $filas[] = [self::celdaTexto('Periodo consultado:', 1), self::celdaTexto((string) $meta['periodo_etiqueta'], 4)];
        $filas[] = [self::celdaTexto('Fecha de generación:', 1), self::celdaTexto((string) $meta['fecha_generacion'], 4)];
        $filas[] = [];

        // Cabecera de tabla
        $filas[] = [
            self::celdaTexto('Folio', 2),
            self::celdaTexto('Fecha y Hora', 2),
            self::celdaTexto('Empleado', 2),
            self::celdaTexto('Cliente', 2),
            self::celdaTexto('Producto', 2),
            self::celdaTexto('Cantidad', 2),
            self::celdaTexto('Precio Unitario', 2),
            self::celdaTexto('Subtotal Producto', 2),
            self::celdaTexto('Método de Pago', 2),
            self::celdaTexto('Estado del Pago', 2),
            self::celdaTexto('Devoluciones (Folio y Estado)', 2),
            self::celdaTexto('Garantías (Folio y Estado)', 2),
            self::celdaTexto('Total Operación', 2),
        ];

        if (empty($operaciones)) {
            $filas[] = [
                self::celdaTexto('No hay operaciones registradas en el periodo seleccionado', 4),
            ];
            $filas[] = [
                self::celdaTexto('TOTAL VENTAS PAGADAS / CONFIRMADAS (0 operaciones)', 1),
                self::celdaTexto(''), self::celdaTexto(''), self::celdaTexto(''),
                self::celdaTexto(''), self::celdaTexto(''), self::celdaTexto(''),
                self::celdaTexto(''), self::celdaTexto(''), self::celdaTexto(''),
                self::celdaTexto(''), self::celdaTexto(''),
                self::celdaNumero(0.00, 3),
            ];
            return $filas;
        }

        $conteoPagadas = 0;
        foreach ($operaciones as $op) {
            $folio = (string) $op['folio'];
            $fecha = (string) $op['creado_en'];
            $empleado = !empty($op['empleado_nombre']) ? (string) $op['empleado_nombre'] : 'Compra en línea';
            $cliente = !empty($op['cliente_nombre']) ? (string) $op['cliente_nombre'] : 'Público general';
            $metodo = (string) $op['metodo_pago'];
            if ($metodo === 'Tarjeta' && !empty($op['tarjeta_banco'])) {
                $metodo .= ' (' . $op['tarjeta_banco'] . ')';
            } elseif ($metodo === 'Transferencia bancaria' && !empty($op['referencia_numerica'])) {
                $metodo .= ' (Ref. ' . $op['referencia_numerica'] . (!empty($op['clave_rastreo']) ? ' | Rastreo: ' . $op['clave_rastreo'] : '') . ')';
            }
            $estadoPago = (string) ($op['estado_pago'] ?? 'Pagado');
            if (in_array($estadoPago, ['Pagado', 'Confirmado'], true)) {
                $conteoPagadas++;
            }
            $devolucion = str_replace(' | ', "\n", (string) ($op['devolucion_texto'] ?? 'Sin devolución'));
            $garantia = str_replace(' | ', "\n", (string) ($op['garantia_texto'] ?? 'Sin garantía registrada'));
            $totalOp = (float) $op['total'];

            $detalles = $op['detalles'] ?? [];
            if (empty($detalles)) {
                $filas[] = [
                    self::celdaTexto($folio, 4),
                    self::celdaTexto($fecha, 4),
                    self::celdaTexto($empleado, 4),
                    self::celdaTexto($cliente, 4),
                    self::celdaTexto('Sin detalle', 4),
                    self::celdaEntero(0),
                    self::celdaNumero(0.00, 3),
                    self::celdaNumero(0.00, 3),
                    self::celdaTexto($metodo, 4),
                    self::celdaTexto($estadoPago, 4),
                    self::celdaTexto($devolucion, 4),
                    self::celdaTexto($garantia, 4),
                    self::celdaNumero($totalOp, 3),
                ];
            } else {
                foreach ($detalles as $idx => $det) {
                    // El total de la venta se guarda como valor numérico una sola vez (en el primer renglón de la venta)
                    $filas[] = [
                        self::celdaTexto($idx === 0 ? $folio : '', 4),
                        self::celdaTexto($idx === 0 ? $fecha : '', 4),
                        self::celdaTexto($idx === 0 ? $empleado : '', 4),
                        self::celdaTexto($idx === 0 ? $cliente : '', 4),
                        self::celdaTexto((string) $det['nombre_producto'], 4),
                        self::celdaEntero((int) $det['cantidad']),
                        self::celdaNumero((float) $det['precio_unitario'], 3),
                        self::celdaNumero((float) $det['subtotal'], 3),
                        self::celdaTexto($idx === 0 ? $metodo : '', 4),
                        self::celdaTexto($idx === 0 ? $estadoPago : '', 4),
                        self::celdaTexto($idx === 0 ? $devolucion : '', 4),
                        self::celdaTexto($idx === 0 ? $garantia : '', 4),
                        $idx === 0 ? self::celdaNumero($totalOp, 3) : self::celdaTexto('', 4),
                    ];
                }
            }
        }

        // Fila final con el Total de ventas pagadas / confirmadas del periodo
        $filas[] = [];
        $filas[] = [
            self::celdaTexto('TOTAL VENTAS PAGADAS / CONFIRMADAS (' . $conteoPagadas . ' de ' . count($operaciones) . ' operaciones)', 1),
            self::celdaTexto(''), self::celdaTexto(''), self::celdaTexto(''),
            self::celdaTexto(''), self::celdaTexto(''), self::celdaTexto(''),
            self::celdaTexto(''), self::celdaTexto(''), self::celdaTexto(''),
            self::celdaTexto(''), self::celdaTexto(''),
            self::celdaNumero((float) $totalPeriodo, 3),
        ];

        return $filas;
    }

    private static function construirFilasSeccion(string $seccion, array $meta, array $registros, string $totalPeriodo): array
    {
        $filas = [];
        $filas[] = [self::celdaTexto((string) $meta['nombre_tienda'], 1)];
        $filas[] = [self::celdaTexto((string) $meta['titulo_reporte'], 1)];
        $filas[] = [self::celdaTexto('Usuario:', 1), self::celdaTexto(sprintf('%s (%s) - Rol: %s', $meta['usuario_nombre'], $meta['usuario_cuenta'], $meta['rol']), 4)];
        $filas[] = [self::celdaTexto('Periodo consultado:', 1), self::celdaTexto((string) $meta['periodo_etiqueta'], 4)];
        $filas[] = [self::celdaTexto('Fecha de generación:', 1), self::celdaTexto((string) $meta['fecha_generacion'], 4)];
        $filas[] = [];

        if ($seccion === 'devoluciones') {
            $filas[] = [
                self::celdaTexto('Folio Devolución', 2),
                self::celdaTexto('Ticket Venta', 2),
                self::celdaTexto('Fecha Venta Original', 2),
                self::celdaTexto('Fecha Devolución', 2),
                self::celdaTexto('Producto', 2),
                self::celdaTexto('Cantidad Devuelta', 2),
                self::celdaTexto('Estado', 2),
                self::celdaTexto('Motivo', 2),
                self::celdaTexto('Reincorporado Stock', 2),
                self::celdaTexto('Importe Devuelto', 2),
            ];
            foreach ($registros as $r) {
                $filas[] = [
                    self::celdaTexto((string) $r['folio_devolucion'], 4),
                    self::celdaTexto((string) $r['folio_venta'], 4),
                    self::celdaTexto((string) $r['fecha_venta'], 4),
                    self::celdaTexto((string) $r['fecha'], 4),
                    self::celdaTexto((string) $r['nombre_producto'], 4),
                    self::celdaEntero((int) $r['cantidad']),
                    self::celdaTexto((string) ($r['estado'] ?? 'Pendiente'), 4),
                    self::celdaTexto((string) $r['motivo'], 4),
                    self::celdaTexto((int) $r['reincorporado_stock'] === 1 ? 'Sí' : 'No', 4),
                    self::celdaNumero((float) $r['importe_devuelto'], 3),
                ];
            }
            $filas[] = [];
            $filas[] = [
                self::celdaTexto('TOTAL DEVUELTO EN EL PERIODO (' . count($registros) . ' devoluciones)', 1),
                self::celdaTexto(''), self::celdaTexto(''), self::celdaTexto(''), self::celdaTexto(''),
                self::celdaTexto(''), self::celdaTexto(''), self::celdaTexto(''), self::celdaTexto(''),
                self::celdaNumero((float) $totalPeriodo, 3),
            ];
        } elseif ($seccion === 'garantias') {
            $filas[] = [
                self::celdaTexto('Folio Garantía', 2),
                self::celdaTexto('Ticket Venta', 2),
                self::celdaTexto('Fecha Compra', 2),
                self::celdaTexto('Fecha Vencimiento', 2),
                self::celdaTexto('Fecha Trámite', 2),
                self::celdaTexto('Producto', 2),
                self::celdaTexto('Cantidad', 2),
                self::celdaTexto('Estado', 2),
                self::celdaTexto('Resolución', 2),
                self::celdaTexto('Importe Reembolsado', 2),
            ];
            foreach ($registros as $r) {
                $filas[] = [
                    self::celdaTexto((string) $r['folio_garantia'], 4),
                    self::celdaTexto((string) $r['folio_venta'], 4),
                    self::celdaTexto((string) $r['fecha_venta'], 4),
                    self::celdaTexto((string) $r['fecha_vencimiento'], 4),
                    self::celdaTexto((string) ($r['fecha_aplicacion'] ?? $r['fecha_registro']), 4),
                    self::celdaTexto((string) $r['nombre_producto'], 4),
                    self::celdaEntero((int) $r['cantidad']),
                    self::celdaTexto((string) $r['estado'], 4),
                    self::celdaTexto((string) ($r['resolucion'] ?? 'Pendiente'), 4),
                    self::celdaNumero((float) $r['importe_reembolsado'], 3),
                ];
            }
            $filas[] = [];
            $filas[] = [
                self::celdaTexto('TOTAL REEMBOLSADO POR GARANTÍAS (' . count($registros) . ' registros)', 1),
                self::celdaTexto(''), self::celdaTexto(''), self::celdaTexto(''), self::celdaTexto(''),
                self::celdaTexto(''), self::celdaTexto(''), self::celdaTexto(''), self::celdaTexto(''),
                self::celdaNumero((float) $totalPeriodo, 3),
            ];
        } elseif ($seccion === 'productos') {
            $filas[] = [
                self::celdaTexto('Código', 2),
                self::celdaTexto('Producto', 2),
                self::celdaTexto('Stock Actual', 2),
                self::celdaTexto('Costo Compra', 2),
                self::celdaTexto('Precio Venta', 2),
                self::celdaTexto('Garantía (Días)', 2),
                self::celdaTexto('Unidades Vendidas', 2),
                self::celdaTexto('Unidades Devueltas', 2),
                self::celdaTexto('Estado', 2),
            ];
            foreach ($registros as $r) {
                $filas[] = [
                    self::celdaTexto((string) $r['cod_barras'], 4),
                    self::celdaTexto((string) $r['nombre'], 4),
                    self::celdaEntero((int) $r['cantidad']),
                    self::celdaNumero((float) $r['costo_compra'], 3),
                    self::celdaNumero((float) $r['costo_venta'], 3),
                    self::celdaEntero((int) ($r['garantia_dias'] ?? 30)),
                    self::celdaEntero((int) ($r['unidades_vendidas'] ?? 0)),
                    self::celdaEntero((int) ($r['unidades_devueltas'] ?? 0)),
                    self::celdaTexto((int) $r['activo'] === 1 ? 'Activo' : 'Inactivo', 4),
                ];
            }
            $filas[] = [];
            $filas[] = [
                self::celdaTexto('VALOR TOTAL DEL INVENTARIO ACTIVO', 1),
                self::celdaTexto(''), self::celdaTexto(''), self::celdaTexto(''),
                self::celdaNumero((float) $totalPeriodo, 3),
            ];
        } else {
            $filas[] = [
                self::celdaTexto('Usuario', 2),
                self::celdaTexto('Nombre', 2),
                self::celdaTexto('Rol', 2),
                self::celdaTexto('Correo', 2),
                self::celdaTexto('Teléfono', 2),
                self::celdaTexto('Operaciones', 2),
                self::celdaTexto('Estado', 2),
            ];
            foreach ($registros as $r) {
                $filas[] = [
                    self::celdaTexto((string) $r['usuario'], 4),
                    self::celdaTexto((string) $r['nombre'], 4),
                    self::celdaTexto((string) $r['rol'], 4),
                    self::celdaTexto((string) $r['correo'], 4),
                    self::celdaTexto((string) ($r['telefono'] ?? '—'), 4),
                    self::celdaEntero((int) ($r['total_operaciones'] ?? 0)),
                    self::celdaTexto((int) $r['activo'] === 1 ? 'Activo' : 'Inactivo', 4),
                ];
            }
        }

        return $filas;
    }

    private static function celdaTexto(string $valor, int $estilo = 4): array
    {
        return ['tipo' => 'str', 'valor' => $valor, 'estilo' => $estilo];
    }

    private static function celdaNumero(float $valor, int $estilo = 3): array
    {
        return ['tipo' => 'num', 'valor' => number_format($valor, 2, '.', ''), 'estilo' => $estilo];
    }

    private static function celdaEntero(int $valor, int $estilo = 0): array
    {
        return ['tipo' => 'num', 'valor' => (string) $valor, 'estilo' => $estilo];
    }

    private static function nombreColumna(int $indiceCero): string
    {
        $nombre = '';
        $n = $indiceCero + 1;
        while ($n > 0) {
            $mod = ($n - 1) % 26;
            $nombre = chr(65 + $mod) . $nombre;
            $n = intdiv($n - $mod, 26);
        }
        return $nombre;
    }

    private static function xmlEsc(string $s): string
    {
        return htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    private static function construirSheetXml(array $filas): string
    {
        // Anchos de columna amplios para que folios, nombres largos, estados e importes se lean completos
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<cols>'
            . '<col min="1" max="1" width="24" customWidth="1"/>'
            . '<col min="2" max="2" width="22" customWidth="1"/>'
            . '<col min="3" max="4" width="26" customWidth="1"/>'
            . '<col min="5" max="5" width="44" customWidth="1"/>'
            . '<col min="6" max="8" width="18" customWidth="1"/>'
            . '<col min="9" max="9" width="32" customWidth="1"/>'
            . '<col min="10" max="10" width="20" customWidth="1"/>'
            . '<col min="11" max="12" width="38" customWidth="1"/>'
            . '<col min="13" max="13" width="20" customWidth="1"/>'
            . '</cols>'
            . '<sheetData>';

        foreach ($filas as $idxFila => $celdas) {
            $numFila = $idxFila + 1;
            $xml .= '<row r="' . $numFila . '">';
            foreach ($celdas as $idxCol => $celda) {
                $ref = self::nombreColumna($idxCol) . $numFila;
                $sAttr = isset($celda['estilo']) ? ' s="' . (int) $celda['estilo'] . '"' : '';
                if ($celda['tipo'] === 'num') {
                    $xml .= '<c r="' . $ref . '"' . $sAttr . '><v>' . $celda['valor'] . '</v></c>';
                } else {
                    $txt = self::xmlEsc((string) $celda['valor']);
                    $xml .= '<c r="' . $ref . '" t="inlineStr"' . $sAttr . '><is><t xml:space="preserve">' . $txt . '</t></is></c>';
                }
            }
            $xml .= '</row>';
        }

        $xml .= '</sheetData></worksheet>';
        return $xml;
    }

    private static function contentTypesXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            . '</Types>';
    }

    private static function rootRelsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '</Relationships>';
    }

    private static function workbookXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" '
            . 'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheets><sheet name="Mis Reportes" sheetId="1" r:id="rId1"/></sheets>'
            . '</workbook>';
    }

    private static function workbookRelsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            . '</Relationships>';
    }

    private static function stylesXml(): string
    {
        // Estilo 0: entero alineado a la derecha
        // Estilo 1: negrita para títulos y totales
        // Estilo 2: cabecera azul con letra blanca y ajuste de texto
        // Estilo 3: moneda $#,##0.00 alineada a la derecha
        // Estilo 4: celda de texto con wrapText="1" (ajuste de texto multilínea)
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<numFmts count="1"><numFmt numFmtId="164" formatCode="$#,##0.00"/></numFmts>'
            . '<fonts count="3">'
            . '<font><sz val="11"/><name val="Calibri"/></font>'
            . '<font><b/><sz val="11"/><name val="Calibri"/></font>'
            . '<font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>'
            . '</fonts>'
            . '<fills count="3">'
            . '<fill><patternFill patternType="none"/></fill>'
            . '<fill><patternFill patternType="gray125"/></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FF1D4ED8"/></patternFill></fill>'
            . '</fills>'
            . '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="5">'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0" applyAlignment="1"><alignment horizontal="right" vertical="top"/></xf>'
            . '<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1" applyAlignment="1"><alignment vertical="top" wrapText="1"/></xf>'
            . '<xf numFmtId="0" fontId="2" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1" applyAlignment="1"><alignment vertical="center" wrapText="1"/></xf>'
            . '<xf numFmtId="164" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1" applyAlignment="1"><alignment horizontal="right" vertical="top"/></xf>'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0" applyAlignment="1"><alignment vertical="top" wrapText="1"/></xf>'
            . '</cellXfs>'
            . '</styleSheet>';
    }
}
