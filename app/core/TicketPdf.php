<?php
declare(strict_types=1);

// =============================================================================
// ARCHIVO: app/core/TicketPdf.php
// PROPÓSITO: Generación del TICKET en PDF de 80 mm para Ventas y Compras.
// =============================================================================

final class TicketPdf
{
    // Dimensiones del ticket térmico: 80 mm de ancho = 226.77 puntos PDF
    public const ANCHO_MM = 80.0;
    public const ANCHO_PT = 226.77;
    private const MARGEN_X = 10.0;
    private const MARGEN_SUPERIOR = 14.0;
    private const MARGEN_INFERIOR = 14.0;
    private const COLUMNAS = 39;

    // =========================================================================
    // 1. ARMAR EL CONTENIDO DEL TICKET (Encabezado, Productos, Total y Pago)
    // =========================================================================
    private static function construirLineas(array $op, string $nombreTienda): array
    {
        $lineas = [];
        $separador = str_repeat('-', self::COLUMNAS);
        $separadorDoble = str_repeat('=', self::COLUMNAS);

        // A) Nombre de la tienda y tipo de comprobante
        foreach (self::envolverTexto(mb_strtoupper($nombreTienda), 32) as $renglon) {
            $lineas[] = self::linea($renglon, 10.0, true, 'centro', 12.0);
        }
        $lineas[] = self::linea('COMPROBANTE DE ' . mb_strtoupper($op['tipo']), 8.0, true, 'centro', 11.0);
        $lineas[] = self::linea($separadorDoble, 8.0, false, 'izquierda', 10.0);

        // B) Folio, fecha, empleado y cliente
        $lineas[] = self::linea('Folio: ' . $op['folio'], 8.0, true, 'izquierda', 10.5);
        $lineas[] = self::linea('Fecha: ' . $op['creado_en'], 8.0, false, 'izquierda', 10.5);

        if (!empty($op['empleado_nombre'])) {
            foreach (self::envolverTexto('Atendió: ' . $op['empleado_nombre'], self::COLUMNAS) as $r) {
                $lineas[] = self::linea($r, 8.0, false, 'izquierda', 10.5);
            }
        }

        $nombreCliente = !empty($op['cliente_nombre']) ? $op['cliente_nombre'] : 'Público general';
        foreach (self::envolverTexto('Cliente: ' . $nombreCliente, self::COLUMNAS) as $r) {
            $lineas[] = self::linea($r, 8.0, false, 'izquierda', 10.5);
        }

        // C) Lista de productos (cantidad, precio unitario y subtotal)
        $lineas[] = self::linea($separador, 8.0, false, 'izquierda', 10.0);
        $lineas[] = self::linea(self::dosColumnas('CANT  PRECIO UNIT.', 'SUBTOTAL'), 8.0, true, 'izquierda', 10.0);
        $lineas[] = self::linea($separador, 8.0, false, 'izquierda', 9.5);

        foreach ($op['detalles'] as $det) {
            $nombreProd = (string) $det['nombre_producto'];
            foreach (self::envolverTexto($nombreProd, self::COLUMNAS) as $renglonNombre) {
                $lineas[] = self::linea($renglonNombre, 8.0, true, 'izquierda', 10.0);
            }

            $cant = (int) $det['cantidad'];
            $pUnit = '$' . number_format((float) $det['precio_unitario'], 2, '.', ',');
            $sub = '$' . number_format((float) $det['subtotal'], 2, '.', ',');
            $izq = sprintf('  %d x %s', $cant, $pUnit);

            $lineas[] = self::linea(self::dosColumnas($izq, $sub), 8.0, false, 'izquierda', 10.5);
        }

        $lineas[] = self::linea($separadorDoble, 8.0, false, 'izquierda', 10.5);

        // D) Desglose de importes, recargo y total de la operación
        $importeProd = isset($op['subtotal_productos']) && (float) $op['subtotal_productos'] > 0
            ? (float) $op['subtotal_productos']
            : ((float) $op['total'] - (float) ($op['recargo_importe'] ?? 0));
        $porcRecargo = number_format((float) ($op['recargo_porcentaje'] ?? 0), 2, '.', '');
        $impRecargo = '$' . number_format((float) ($op['recargo_importe'] ?? 0), 2, '.', ',');
        $importeProdFormateado = '$' . number_format($importeProd, 2, '.', ',');
        $totalFormateado = '$' . number_format((float) $op['total'], 2, '.', ',');

        $lineas[] = self::linea(self::dosColumnas('Importe productos:', $importeProdFormateado), 8.0, false, 'izquierda', 10.5);
        $lineas[] = self::linea(self::dosColumnas('Porcentaje recargo:', $porcRecargo . ' %'), 8.0, false, 'izquierda', 10.5);
        $lineas[] = self::linea(self::dosColumnas('Importe recargo:', $impRecargo), 8.0, false, 'izquierda', 10.5);
        $lineas[] = self::linea(self::dosColumnas('TOTAL A PAGAR:', $totalFormateado, 35), 9.0, true, 'izquierda', 12.0);
        $lineas[] = self::linea($separador, 8.0, false, 'izquierda', 10.0);

        // E) Datos del pago (Efectivo o Tarjeta)
        $lineas[] = self::linea(self::dosColumnas('Método de pago:', (string) $op['metodo_pago']), 8.0, false, 'izquierda', 10.5);
        $lineas[] = self::linea(self::dosColumnas('Estado del pago:', (string) $op['estado_pago']), 8.0, true, 'izquierda', 10.5);

        if ($op['metodo_pago'] === 'Efectivo') {
            if ($op['estado_pago'] === 'Pagado' && $op['monto_recibido'] !== null) {
                $recibido = '$' . number_format((float) $op['monto_recibido'], 2, '.', ',');
                $cambio = '$' . number_format((float) $op['cambio'], 2, '.', ',');
                $lineas[] = self::linea(self::dosColumnas('Efectivo recibido:', $recibido), 8.0, false, 'izquierda', 10.5);
                $lineas[] = self::linea(self::dosColumnas('Cambio:', $cambio), 8.0, true, 'izquierda', 10.5);
            } else {
                $lineas[] = self::linea('Presenta este folio en caja para', 7.5, false, 'centro', 10.0);
                $lineas[] = self::linea('realizar tu pago en efectivo.', 7.5, false, 'centro', 10.0);
            }
        } elseif ($op['metodo_pago'] === 'Tarjeta') {
            $banco = (string) ($op['tarjeta_banco'] ?? ($op['tarjeta_marca'] ?? 'Tarjeta'));
            $ult4 = (string) ($op['tarjeta_ultimos4'] ?? '----');
            $lineas[] = self::linea(self::dosColumnas('Banco / Etiqueta:', $banco), 8.0, true, 'izquierda', 10.5);
            $lineas[] = self::linea(self::dosColumnas('Tarjeta:', $banco . ' **** ' . $ult4), 8.0, false, 'izquierda', 10.5);
            if (!empty($op['referencia_pago'])) {
                $lineas[] = self::linea(self::dosColumnas('Referencia:', (string) $op['referencia_pago']), 8.0, false, 'izquierda', 10.5);
            }
        } elseif ($op['metodo_pago'] === 'Transferencia bancaria') {
            $tb = $op['transferencia'] ?? [];
            $refNum = (string) ($tb['referencia_numerica'] ?? ($op['referencia_pago'] ?? '—'));
            $lineas[] = self::linea(self::dosColumnas('Modalidad:', 'Pago simulado'), 8.0, false, 'izquierda', 10.5);
            if (!empty($tb['banco_receptor'])) {
                foreach (self::envolverTexto('Banco dest.: ' . $tb['banco_receptor'], self::COLUMNAS) as $r) {
                    $lineas[] = self::linea($r, 8.0, false, 'izquierda', 10.0);
                }
            }
            if (!empty($tb['clabe_receptora'])) {
                $lineas[] = self::linea(self::dosColumnas('CLABE:', (string) $tb['clabe_receptora']), 8.0, false, 'izquierda', 10.5);
            }
            $lineas[] = self::linea(self::dosColumnas('Ref. numérica:', $refNum), 8.0, true, 'izquierda', 10.5);
            if (!empty($tb['banco_emisor'])) {
                $lineas[] = self::linea(self::dosColumnas('Banco emisor:', (string) $tb['banco_emisor']), 8.0, false, 'izquierda', 10.5);
            }
            if (!empty($tb['clave_rastreo'])) {
                foreach (self::envolverTexto('Clave rastreo: ' . $tb['clave_rastreo'], self::COLUMNAS) as $r) {
                    $lineas[] = self::linea($r, 8.0, false, 'izquierda', 10.0);
                }
            }
            if (!empty($tb['fecha_pago'])) {
                $lineas[] = self::linea(self::dosColumnas('Fecha pago:', (string) $tb['fecha_pago']), 8.0, false, 'izquierda', 10.5);
            }
        }

        // F) Mensaje final de agradecimiento
        $lineas[] = self::linea($separador, 8.0, false, 'izquierda', 10.0);
        $lineas[] = self::linea('¡Gracias por su preferencia!', 8.5, true, 'centro', 12.0);

        return $lineas;
    }

    // =========================================================================
    // 2. GENERAR EL ARCHIVO PDF (80 mm de ancho y alto ajustado al contenido)
    // =========================================================================
    public static function generar(array $operacion, string $nombreTienda): string
    {
        if (!empty($_GET['simular_fallo_pdf'])) {
            throw new RuntimeException('Fallo simulado en la generación del PDF.');
        }

        $lineas = self::construirLineas($operacion, $nombreTienda);

        $altoContenido = 0.0;
        foreach ($lineas as $linea) {
            $altoContenido += $linea['interlineado'];
        }
        $altoPagina = max(180.0, round(self::MARGEN_SUPERIOR + $altoContenido + self::MARGEN_INFERIOR, 2));

        $comandos = [];
        $y = $altoPagina - self::MARGEN_SUPERIOR;

        foreach ($lineas as $linea) {
            $y -= $linea['interlineado'];
            if ($linea['texto'] === '') {
                continue;
            }

            $fuente = $linea['negrita'] ? '/F2' : '/F1';
            $tamano = $linea['tamano'];
            $texto = $linea['texto'];

            $anchoTexto = strlen(self::codificarWinAnsi($texto)) * ($tamano * 0.6);
            $anchoUtil = self::ANCHO_PT - (2 * self::MARGEN_X);

            if ($linea['alineacion'] === 'centro') {
                $x = self::MARGEN_X + max(0.0, ($anchoUtil - $anchoTexto) / 2);
            } elseif ($linea['alineacion'] === 'derecha') {
                $x = self::MARGEN_X + max(0.0, $anchoUtil - $anchoTexto);
            } else {
                $x = self::MARGEN_X;
            }

            $comandos[] = sprintf(
                'BT %s %.2f Tf %.2f %.2f Td (%s) Tj ET',
                $fuente,
                $tamano,
                $x,
                $y,
                self::escaparPdf(self::codificarWinAnsi($texto))
            );
        }

        $flujo = implode("\n", $comandos);
        return self::ensamblarDocumentoPdf($flujo, self::ANCHO_PT, $altoPagina);
    }

    // =========================================================================
    // 3. DESCARGAR O ABRIR EL TICKET PDF EN EL NAVEGADOR
    // =========================================================================
    public static function enviarAlNavegador(string $pdfBinario, string $folio, bool $descargar = false): never
    {
        $nombreArchivo = 'ticket_' . preg_replace('/[^A-Za-z0-9_-]/', '_', $folio) . '.pdf';
        $disposicion = $descargar ? 'attachment' : 'inline';

        header('Content-Type: application/pdf');
        header('Content-Disposition: ' . $disposicion . '; filename="' . $nombreArchivo . '"');
        header('Content-Length: ' . strlen($pdfBinario));
        header('Cache-Control: private, no-store, max-age=0');
        echo $pdfBinario;
        exit;
    }

    // =========================================================================
    // 4. FUNCIONES AUXILIARES DE FORMATO Y ENSAMBLADO PDF
    // =========================================================================
    private static function linea(string $texto, float $tamano, bool $negrita, string $alineacion, float $interlineado): array
    {
        return [
            'texto'        => $texto,
            'tamano'       => $tamano,
            'negrita'      => $negrita,
            'alineacion'   => $alineacion,
            'interlineado' => $interlineado,
        ];
    }

    private static function dosColumnas(string $izquierda, string $derecha, int $ancho = self::COLUMNAS): string
    {
        $longIzq = mb_strlen($izquierda);
        $longDer = mb_strlen($derecha);
        $espacios = max(1, $ancho - $longIzq - $longDer);
        return $izquierda . str_repeat(' ', $espacios) . $derecha;
    }

    private static function envolverTexto(string $texto, int $anchoMaximo): array
    {
        $texto = trim(preg_replace('/\s+/u', ' ', $texto));
        if ($texto === '') {
            return [''];
        }

        $palabras = explode(' ', $texto);
        $renglones = [];
        $actual = '';

        foreach ($palabras as $palabra) {
            while (mb_strlen($palabra) > $anchoMaximo) {
                if ($actual !== '') {
                    $renglones[] = $actual;
                    $actual = '';
                }
                $renglones[] = mb_substr($palabra, 0, $anchoMaximo);
                $palabra = mb_substr($palabra, $anchoMaximo);
            }

            if ($actual === '') {
                $actual = $palabra;
            } elseif (mb_strlen($actual) + 1 + mb_strlen($palabra) <= $anchoMaximo) {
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

    private static function codificarWinAnsi(string $utf8): string
    {
        $convertido = @iconv('UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $utf8);
        return $convertido !== false ? $convertido : $utf8;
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

    private static function ensamblarDocumentoPdf(string $flujoContenido, float $anchoPt, float $altoPt): string
    {
        $objetos = [
            1 => '<< /Type /Catalog /Pages 2 0 R >>',
            2 => '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            3 => sprintf(
                '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %.2f %.2f] /Resources << /Font << /F1 4 0 R /F2 5 0 R >> >> /Contents 6 0 R >>',
                $anchoPt,
                $altoPt
            ),
            4 => '<< /Type /Font /Subtype /Type1 /BaseFont /Courier /Encoding /WinAnsiEncoding >>',
            5 => '<< /Type /Font /Subtype /Type1 /BaseFont /Courier-Bold /Encoding /WinAnsiEncoding >>',
            6 => sprintf("<< /Length %d >>\nstream\n%s\nendstream", strlen($flujoContenido), $flujoContenido),
        ];

        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $posiciones = [];

        foreach ($objetos as $num => $cuerpo) {
            $posiciones[$num] = strlen($pdf);
            $pdf .= "$num 0 obj\n$cuerpo\nendobj\n";
        }

        $inicioXref = strlen($pdf);
        $totalObjetos = count($objetos) + 1;

        $pdf .= "xref\n0 $totalObjetos\n";
        $pdf .= "0000000000 65535 f \n";
        foreach ($posiciones as $posicion) {
            $pdf .= sprintf("%010d 00000 n \n", $posicion);
        }

        $pdf .= "trailer\n<< /Size $totalObjetos /Root 1 0 R >>\n";
        $pdf .= "startxref\n$inicioXref\n%%EOF";

        return $pdf;
    }
}
