<?php
declare(strict_types=1);

/**
 * Ensambla el documento Microsoft Word (.docx) con las 17 capturas reales
 * (programa funcionando + código fuente) y la conclusión general del proyecto.
 */

$raiz = dirname(__DIR__);
$dirCapturas = $raiz . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . 'evidencias_capturas';
$rutaDocx = $raiz . DIRECTORY_SEPARATOR . 'Evidencias_Compra_Tarjeta_y_Efectivo.docx';

$secciones = [
    [
        'titulo' => '1. Módulo de Compras del Cliente y Carrito Personal',
        'desc'   => 'Catálogo de productos disponibles, carrito aislado por sesión de cliente con importe base de $100.00 y selección de método de pago (Tarjeta en línea o Efectivo en caja).',
        'img'    => '01_modulo_compras_carrito.png',
    ],
    [
        'titulo' => '2. Pago con Tarjeta — Prefijo 1000 (Banorte — Recargo 0.08 %)',
        'desc'   => 'Al ingresar los primeros cuatro dígitos (1000) con formato automático 0000-0000-0000-0000, el sistema identifica a Banorte, aplica el factor 0.0008 (0.08 %), calcula $0.08 de recargo sobre $100.00 y actualiza el total a $100.08.',
        'img'    => '02_tarjeta_prefijo_1000_banorte.png',
    ],
    [
        'titulo' => '3. Pago con Tarjeta — Prefijo 1111 (Banco Azteca — Recargo 0.10 %)',
        'desc'   => 'Al cambiar el prefijo a 1111 (grupo de 0.10 % junto con Santander 1112 y American Express 1122), el sistema actualiza en tiempo real la etiqueta a Banco Azteca, el recargo a $0.10 y el total a $100.10.',
        'img'    => '03_tarjeta_prefijo_1111_banco_azteca.png',
    ],
    [
        'titulo' => '4. Pago con Tarjeta — Prefijo 1123 (Etiqueta «Otro» — Recargo 0.15 %)',
        'desc'   => 'Con el código 1123 se muestra la etiqueta «Otro», aplica el factor 0.0015 (0.15 %), calcula $0.15 de recargo sobre $100.00 y actualiza el total a pagar a $100.15.',
        'img'    => '04_tarjeta_prefijo_1123_otro.png',
    ],
    [
        'titulo' => '5. Validación y Bloqueo de «Prefijo no reconocido»',
        'desc'   => 'Cuando se captura un prefijo que no pertenece a la tabla académica (ej. 9999), el sistema muestra «Prefijo no reconocido», deshabilita la confirmación en pantalla y rechaza la operación en el servidor (HTTP 422) sin afectar el inventario.',
        'img'    => '05_tarjeta_prefijo_no_reconocido.png',
    ],
    [
        'titulo' => '6. Resumen de Compra Confirmada con Tarjeta',
        'desc'   => 'Comprobante en pantalla tras confirmar la compra con tarjeta: muestra folio único, importe de los productos ($100.00), porcentaje e importe de recargo (0.08 % = $0.08), total cobrado ($100.08), banco (Banorte), últimos 4 dígitos (**** 2001) y botones de descarga del ticket PDF.',
        'img'    => '06_resumen_compra_tarjeta_confirmada.png',
    ],
    [
        'titulo' => '7. Cambio de Método de Pago a «Efectivo en caja» (Recargo $0.00)',
        'desc'   => 'Al cambiar de Tarjeta a Efectivo, el recargo pasa automáticamente a $0.00 (0.00 %) y el total a pagar vuelve al importe exacto de los productos ($100.00).',
        'img'    => '07_compra_cliente_opcion_efectivo.png',
    ],
    [
        'titulo' => '8. Compra en Efectivo Registrada como Pendiente de Cobro en Caja',
        'desc'   => 'Resumen de la compra del cliente con método Efectivo: aparta las existencias con recargo $0.00 y estado «Pendiente de cobro en caja» hasta que el empleado reciba el dinero en mostrador.',
        'img'    => '08_resumen_compra_efectivo_pendiente.png',
    ],
    [
        'titulo' => '9. Módulo de Ventas (Empleado) — Cobro en Efectivo y Cálculo de Cambio',
        'desc'   => 'El empleado consulta el folio en caja, captura el dinero recibido ($150.00 para cubrir $100.00) y el sistema valida y calcula en vivo el cambio a entregar ($50.00).',
        'img'    => '09_ventas_cobro_efectivo_calculo_cambio.png',
    ],
    [
        'titulo' => '10. Confirmación del Cobro en Efectivo con Cambio Registrado',
        'desc'   => 'Operación marcada como Pagada tras el cobro presencial en efectivo, registrando al empleado que atendió, el monto recibido ($150.00), el cambio ($50.00) y recargo $0.00 sin descontar dos veces el inventario.',
        'img'    => '10_ventas_efectivo_pagado_con_cambio.png',
    ],
    [
        'titulo' => '11. Tickets Térmicos PDF de 80 mm (Tarjeta con Recargo vs Efectivo con Cambio)',
        'desc'   => 'Comparativa de los tickets PDF generados por el sistema: a la izquierda el ticket con tarjeta (Importe productos, Porcentaje recargo, Importe recargo, Total a pagar, Banco y **** últimos 4 dígitos); a la derecha el ticket en efectivo (Recargo 0.00 %, Efectivo recibido y Cambio).',
        'img'    => '11_tickets_pdf_tarjeta_y_efectivo.png',
    ],
    [
        'titulo' => '12. Código Fuente — Tabla de Prefijos, Identificación de Banco y Cálculo de Recargo (app/core/PagoServicio.php)',
        'desc'   => 'Regla centralizada en PHP con el catálogo de los 7 prefijos académicos, la función identificarPrefijo() y el método calcularDesglose() compartido por Ventas y Compras.',
        'img'    => '12_codigo_pagoservicio_prefijos_y_recargo.png',
    ],
    [
        'titulo' => '13. Código Fuente — Validación de Tarjeta Simulada y Efectivo en Servidor (app/core/PagoServicio.php)',
        'desc'   => 'Métodos validarTarjetaSimulada() y validarEfectivo() que revalidan en el servidor el formato 0000-0000-0000-0000, el prefijo, el recargo, los últimos 4 dígitos y el cambio en efectivo.',
        'img'    => '13_codigo_pagoservicio_validacion_tarjeta_efectivo.png',
    ],
    [
        'titulo' => '14. Código Fuente — Formato Automático 0000-0000-0000-0000 y Cálculo en Tiempo Real (public/js/app.js)',
        'desc'   => 'Código JavaScript que agrupa de 4 en 4 los dígitos con guiones, identifica el banco al cuarto dígito, limpia si quedan menos de 4 dígitos, bloquea prefijos no reconocidos y recalcula al alternar entre Tarjeta y Efectivo.',
        'img'    => '14_codigo_js_prefijos_y_desglose.png',
    ],
    [
        'titulo' => '15. Código Fuente — Controlador de Compras del Cliente (app/controllers/CompraController.php)',
        'desc'   => 'Método confirmar() del controlador de compras que coordina la validación del carrito, el método de pago (Tarjeta o Efectivo) y el registro de la operación.',
        'img'    => '15_codigo_compracontroller_confirmar.png',
    ],
    [
        'titulo' => '16. Código Fuente — Transacción SQL en el Modelo (app/models/OperacionModel.php)',
        'desc'   => 'Método registrarOperacion() que bloquea los productos (FOR UPDATE), revalida precios de la base de datos, guarda subtotal_productos, recargo_porcentaje, recargo_importe, total, tarjeta_banco y descuenta existencias.',
        'img'    => '16_codigo_operacionmodel_sql.png',
    ],
    [
        'titulo' => '17. Código Fuente — Generador del Ticket PDF de 80 mm (app/core/TicketPdf.php)',
        'desc'   => 'Método construirLineas() que imprime en el PDF de 80 mm el desglose completo de productos, porcentaje e importe de recargo, total cobrado, banco/etiqueta, últimos 4 dígitos o efectivo y cambio.',
        'img'    => '17_codigo_ticketpdf_desglose.png',
    ],
];

function xmlEsc(string $s): string
{
    return htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
}

function pTitulo(string $texto, int $szHalfPt = 28, string $color = '1E3A8A'): string
{
    $t = xmlEsc($texto);
    return "<w:p><w:pPr><w:spacing w:before=\"240\" w:after=\"120\"/></w:pPr><w:r><w:rPr><w:b/><w:color w:val=\"$color\"/><w:sz w:val=\"$szHalfPt\"/><w:szCs w:val=\"$szHalfPt\"/></w:rPr><w:t>$t</w:t></w:r></w:p>";
}

function pTexto(string $texto, bool $negrita = false): string
{
    $t = xmlEsc($texto);
    $b = $negrita ? '<w:b/>' : '';
    return "<w:p><w:pPr><w:spacing w:before=\"60\" w:after=\"140\"/></w:pPr><w:r><w:rPr>$b<w:sz w:val=\"22\"/><w:szCs w:val=\"22\"/></w:rPr><w:t xml:space=\"preserve\">$t</w:t></w:r></w:p>";
}

function pImagen(string $rId, int $idNum, int $cxEmu, int $cyEmu, string $nombre): string
{
    $nom = xmlEsc($nombre);
    return '<w:p><w:pPr><w:jc w:val="center"/><w:spacing w:before="120" w:after="240"/></w:pPr><w:r><w:drawing>'
        . '<wp:inline distT="0" distB="0" distL="0" distR="0">'
        . "<wp:extent cx=\"$cxEmu\" cy=\"$cyEmu\"/>"
        . "<wp:docPr id=\"$idNum\" name=\"$nom\"/>"
        . '<a:graphic xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main">'
        . '<a:graphicData uri="http://schemas.openxmlformats.org/drawingml/2006/picture">'
        . '<pic:pic xmlns:pic="http://schemas.openxmlformats.org/drawingml/2006/picture">'
        . '<pic:nvPicPr><pic:cNvPr id="' . $idNum . '" name="' . $nom . '"/><pic:cNvPicPr/></pic:nvPicPr>'
        . '<pic:blipFill><a:blip r:embed="' . $rId . '"/><a:stretch><a:fillRect/></a:stretch></pic:blipFill>'
        . '<pic:spPr><a:xfrm><a:off x="0" y="0"/><a:ext cx="' . $cxEmu . '" cy="' . $cyEmu . '"/></a:xfrm>'
        . '<a:prstGeom prst="rect"><a:avLst/></a:prstGeom></pic:spPr>'
        . '</pic:pic></a:graphicData></a:graphic></wp:inline></w:drawing></w:r></w:p>';
}

$bodyXml = '';
$bodyXml .= pTitulo('EVIDENCIAS DE FUNCIONAMIENTO Y CÓDIGO FUENTE — SISTEMA DE TIENDA (MVC)', 34, '0F172A');
$bodyXml .= pTexto('Módulos de Compras y Ventas: Pago con Tarjeta Simulada (Identificación de Banco por Prefijo y Cálculo de Recargo), Pago en Efectivo y Generación de Tickets PDF de 80 mm.', true);

$relsXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
    . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">';

$archivosMedia = [];
$maxAnchoEmu = 5943600; // ~6.5 pulgadas en página carta

foreach ($secciones as $i => $sec) {
    $num = $i + 1;
    $rId = 'rIdImg' . $num;
    $rutaImg = $dirCapturas . DIRECTORY_SEPARATOR . $sec['img'];
    [$wPx, $hPx] = getimagesize($rutaImg);
    $cx = $maxAnchoEmu;
    $cy = (int) round($cx * ($hPx / max(1, $wPx)));

    $bodyXml .= pTitulo($sec['titulo'], 26, '1D4ED8');
    $bodyXml .= pTexto($sec['desc']);
    $bodyXml .= pImagen($rId, $num, $cx, $cy, $sec['img']);

    $relsXml .= '<Relationship Id="' . $rId . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/image" Target="media/' . $sec['img'] . '"/>';
    $archivosMedia[$sec['img']] = $rutaImg;
}

// Agregar Conclusión General al final del documento Word
$bodyXml .= pTitulo('CONCLUSIÓN GENERAL DEL PROYECTO Y APRENDIZAJES OBTENIDOS', 30, '0F172A');
$conclusiones = [
    '1. Aplicación práctica de la Arquitectura Modelo-Vista-Controlador (MVC): El desarrollo y evolución de este sistema de tienda permitió comprender cómo separar responsabilidades de forma limpia. Los Modelos concentran la comunicación con la base de datos y las transacciones SQL; las Vistas se encargan exclusivamente de la interfaz de usuario sin mezclar consultas SQL; y los Controladores coordinan el flujo, validan las entradas y verifican los permisos.',
    '2. Centralización de reglas de negocio y mantenibilidad: Al implementar en un solo servicio (PagoServicio.php y app.js) la identificación de tarjetas por prefijo (Banorte, BBVA, Banamex, Banco Azteca, Santander, American Express y Otro), el cálculo de recargos y la validación de efectivo, se evitó duplicar código entre el módulo de Ventas del empleado y el módulo de Compras del cliente.',
    '3. Seguridad, integridad financiera y validación en dos capas (Cliente y Servidor): Se aprendió que las validaciones en JavaScript brindan una experiencia ágil e interactiva (formato automático 0000-0000-0000-0000, fecha MM/AA y cálculo instantáneo de recargos y cambio), pero la seguridad real reside en el servidor. Recalcular precios, recargos y existencias desde la base de datos dentro de transacciones atómicas (FOR UPDATE) evita manipulaciones desde el navegador, cobros incorrectos o inventarios negativos.',
    '4. Privacidad en el manejo de medios de pago y trazabilidad en tickets PDF: Se aplicó el principio de minimización de datos sensibles al no almacenar números completos de tarjeta ni códigos CVV en la base de datos, conservando únicamente el banco o etiqueta, los últimos cuatro dígitos, el desglose del recargo y la referencia de operación, reflejando exactamente la misma información en la pantalla, en la base de datos y en el ticket térmico PDF de 80 mm.',
];
foreach ($conclusiones as $parrafo) {
    $bodyXml .= pTexto($parrafo);
}

$relsXml .= '</Relationships>';

$documentXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
    . '<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main" '
    . 'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships" '
    . 'xmlns:wp="http://schemas.openxmlformats.org/drawingml/2006/wordprocessingDrawing" '
    . 'xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" '
    . 'xmlns:pic="http://schemas.openxmlformats.org/drawingml/2006/picture">'
    . '<w:body>' . $bodyXml
    . '<w:sectPr><w:pgSz w:w="12240" w:h="15840"/><w:pgMar w:top="1080" w:right="1080" w:bottom="1080" w:left="1080"/></w:sectPr>'
    . '</w:body></w:document>';

$contentTypesXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
    . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
    . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
    . '<Default Extension="xml" ContentType="application/xml"/>'
    . '<Default Extension="png" ContentType="image/png"/>'
    . '<Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/>'
    . '</Types>';

$rootRelsXml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
    . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
    . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/>'
    . '</Relationships>';

if (is_file($rutaDocx)) {
    @unlink($rutaDocx);
}

$zip = new ZipArchive();
if ($zip->open($rutaDocx, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
    throw new RuntimeException("No se pudo crear el archivo Word: $rutaDocx");
}
$zip->addFromString('[Content_Types].xml', $contentTypesXml);
$zip->addFromString('_rels/.rels', $rootRelsXml);
$zip->addFromString('word/document.xml', $documentXml);
$zip->addFromString('word/_rels/document.xml.rels', $relsXml);

foreach ($archivosMedia as $nombreImg => $rutaCompletaImg) {
    $zip->addFile($rutaCompletaImg, 'word/media/' . $nombreImg);
}
$zip->close();

echo "Documento Word generado con éxito: $rutaDocx (" . round(filesize($rutaDocx) / 1024, 1) . " KB)\n";
