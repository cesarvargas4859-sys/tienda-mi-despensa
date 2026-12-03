<?php
declare(strict_types=1);

// =============================================================================
// ARCHIVO: app/core/PagoServicio.php
// PROPÓSITO: Regla única de identificación de TARJETA por prefijo, cálculo de
//            recargo y validación de pagos (Tarjeta simulada y Efectivo).
// =============================================================================

final class PagoServicio
{
    public const LEYENDA_SIMULADO = 'Pago simulado: no realiza cargos reales';

    // Tarjeta de prueba con prefijo válido que simula un rechazo del emisor si se requiere.
    public const TARJETA_PRUEBA_RECHAZADA = '1000000000000002';

    // =========================================================================
    // 1. TABLA ACADÉMICA DE PREFIJOS, BANCOS Y RECARGOS
    // =========================================================================
    public const CATALOGO_PREFIJOS = [
        '1000' => ['banco' => 'Banorte',          'porcentaje' => '0.08', 'factor' => 0.0008],
        '1100' => ['banco' => 'BBVA',             'porcentaje' => '0.08', 'factor' => 0.0008],
        '1110' => ['banco' => 'Banamex',          'porcentaje' => '0.08', 'factor' => 0.0008],
        '1111' => ['banco' => 'Banco Azteca',     'porcentaje' => '0.10', 'factor' => 0.0010],
        '1112' => ['banco' => 'Santander',        'porcentaje' => '0.10', 'factor' => 0.0010],
        '1122' => ['banco' => 'American Express', 'porcentaje' => '0.10', 'factor' => 0.0010],
        '1123' => ['banco' => 'Otro',             'porcentaje' => '0.15', 'factor' => 0.0015],
    ];

    // =========================================================================
    // 2. IDENTIFICAR BANCO O ETIQUETA Y RECARGO SEGÚN LOS PRIMEROS 4 DÍGITOS
    // =========================================================================
    public static function identificarPrefijo(string $numeroTarjeta): array
    {
        $soloDigitos = preg_replace('/\D+/', '', $numeroTarjeta) ?? '';

        // Si quedan menos de cuatro dígitos, limpia el resultado
        if (strlen($soloDigitos) < 4) {
            return [
                'prefijo'    => $soloDigitos,
                'banco'      => '',
                'marca'      => '',
                'porcentaje' => '0.00',
                'factor'     => 0.0,
                'longitudes' => [16],
                'reconocida' => false,
                'estado'     => 'incompleto',
            ];
        }

        $prefijo = substr($soloDigitos, 0, 4);

        if (isset(self::CATALOGO_PREFIJOS[$prefijo])) {
            $datos = self::CATALOGO_PREFIJOS[$prefijo];
            return [
                'prefijo'    => $prefijo,
                'banco'      => $datos['banco'],
                'marca'      => $datos['banco'],
                'porcentaje' => $datos['porcentaje'],
                'factor'     => $datos['factor'],
                'longitudes' => [16],
                'reconocida' => true,
                'estado'     => 'reconocido',
            ];
        }

        return [
            'prefijo'    => $prefijo,
            'banco'      => 'Prefijo no reconocido',
            'marca'      => 'Prefijo no reconocido',
            'porcentaje' => '0.00',
            'factor'     => 0.0,
            'longitudes' => [],
            'reconocida' => false,
            'estado'     => 'no_reconocido',
        ];
    }

    public static function detectarMarca(string $digitos): array
    {
        return self::identificarPrefijo($digitos);
    }

    // =========================================================================
    // 3. CALCULAR DESGLOSE DE RECARGO Y TOTAL A PAGAR (REGLA ÚNICA MVC)
    // =========================================================================
    public static function calcularDesglose(string $importeProductos, string $metodoPago, string $numeroTarjeta = ''): array
    {
        $importeCentavos = Carrito::aCentavos($importeProductos);
        $importeBase = Carrito::deCentavos($importeCentavos);

        // En efectivo el recargo siempre es cero
        if ($metodoPago !== 'Tarjeta') {
            return [
                'prefijo'            => null,
                'banco'              => null,
                'importe_productos'  => $importeBase,
                'porcentaje_recargo' => '0.00',
                'factor'             => 0.0,
                'importe_recargo'    => '0.00',
                'total_pagar'        => $importeBase,
                'reconocida'         => true,
                'estado'             => 'efectivo',
            ];
        }

        $info = self::identificarPrefijo($numeroTarjeta);
        if (!$info['reconocida']) {
            return [
                'prefijo'            => $info['prefijo'],
                'banco'              => $info['banco'],
                'importe_productos'  => $importeBase,
                'porcentaje_recargo' => '0.00',
                'factor'             => 0.0,
                'importe_recargo'    => '0.00',
                'total_pagar'        => $importeBase,
                'reconocida'         => false,
                'estado'             => $info['estado'],
            ];
        }

        // Calcula el recargo sobre el importe de los productos y redondéalo a dos decimales
        $importeFloat = $importeCentavos / 100.0;
        $recargoRedondeado = round($importeFloat * $info['factor'], 2);
        $recargoFormateado = number_format($recargoRedondeado, 2, '.', '');
        $recargoCentavos = Carrito::aCentavos($recargoFormateado);
        $totalCentavos = $importeCentavos + $recargoCentavos;

        return [
            'prefijo'            => $info['prefijo'],
            'banco'              => $info['banco'],
            'importe_productos'  => $importeBase,
            'porcentaje_recargo' => $info['porcentaje'],
            'factor'             => $info['factor'],
            'importe_recargo'    => $recargoFormateado,
            'total_pagar'        => Carrito::deCentavos($totalCentavos),
            'reconocida'         => true,
            'estado'             => 'reconocido',
        ];
    }

    public static function formatearNumeroTarjeta(string $numeroRaw): string
    {
        $soloDigitos = substr(preg_replace('/\D+/', '', $numeroRaw) ?? '', 0, 16);
        if ($soloDigitos === '') {
            return '';
        }
        return implode('-', str_split($soloDigitos, 4));
    }

    // =========================================================================
    // 4. VALIDAR PAGO CON TARJETA SIMULADA Y REVALIDAR CÁLCULO DE RECARGO
    // =========================================================================
    public static function validarTarjetaSimulada(array $entrada, string $importeProductos): array
    {
        $numeroRaw = is_string($entrada['numero_tarjeta'] ?? null) ? trim($entrada['numero_tarjeta']) : '';
        if ($numeroRaw === '') {
            throw new ReglaNegocioException('Ingresa el número de tarjeta en formato 0000-0000-0000-0000.', 'numero_tarjeta');
        }

        if (!preg_match('/^[0-9\s-]+$/', $numeroRaw)) {
            throw new ReglaNegocioException('El número de tarjeta solo debe contener dígitos en formato 0000-0000-0000-0000.', 'numero_tarjeta');
        }

        $limpio = preg_replace('/[\s-]+/', '', $numeroRaw) ?? '';
        $longitud = strlen($limpio);

        if ($longitud < 4) {
            throw new ReglaNegocioException('El número de tarjeta está incompleto. Ingresa los 16 dígitos (0000-0000-0000-0000).', 'numero_tarjeta');
        }

        $infoPrefijo = self::identificarPrefijo($limpio);
        if (!$infoPrefijo['reconocida']) {
            throw new ReglaNegocioException('Prefijo no reconocido. No es posible confirmar el pago simulado.', 'numero_tarjeta');
        }

        if ($longitud !== 16) {
            throw new ReglaNegocioException(
                "El número de tarjeta está incompleto: debe tener 16 dígitos en formato 0000-0000-0000-0000 (se recibieron $longitud).",
                'numero_tarjeta'
            );
        }

        if ($limpio === self::TARJETA_PRUEBA_RECHAZADA) {
            throw new ReglaNegocioException('Pago simulado rechazado por el emisor. No se realizó ningún cargo ni se registró la operación.', 'numero_tarjeta');
        }

        // Validar campos adicionales si fueron capturados en el formulario
        $titular = Validador::limpiar($entrada['titular_tarjeta'] ?? '');
        if ($titular !== null && $titular !== '' && mb_strlen($titular) < 3) {
            throw new ReglaNegocioException('El nombre del titular debe tener al menos 3 caracteres.', 'titular_tarjeta');
        }

        $vencimiento = Validador::limpiar($entrada['vencimiento_tarjeta'] ?? '') ?? '';
        if ($vencimiento !== '') {
            if (!preg_match('/^(0[1-9]|1[0-2])\/(\d{2})$/', $vencimiento, $m)) {
                throw new ReglaNegocioException('Indica el vencimiento en formato MM/AA (ejemplo: 12/30).', 'vencimiento_tarjeta');
            }
            $mes = (int) $m[1];
            $anio = 2000 + (int) $m[2];
            $anioActual = (int) date('Y');
            $mesActual = (int) date('n');
            if ($anio < $anioActual || ($anio === $anioActual && $mes < $mesActual)) {
                throw new ReglaNegocioException('La tarjeta indicada está vencida.', 'vencimiento_tarjeta');
            }
        }

        $cvv = Validador::limpiar($entrada['cvv_tarjeta'] ?? '') ?? '';
        if ($cvv !== '' && (!ctype_digit($cvv) || strlen($cvv) < 3 || strlen($cvv) > 4)) {
            throw new ReglaNegocioException('El código de seguridad (CVV) debe tener 3 o 4 dígitos numéricos.', 'cvv_tarjeta');
        }

        // Calcular desglose autoritativo con precios de BD y catálogo de prefijos
        $desglose = self::calcularDesglose($importeProductos, 'Tarjeta', $limpio);

        if (isset($entrada['monto_tarjeta']) && $entrada['monto_tarjeta'] !== '') {
            $montoEnviado = Validador::limpiar($entrada['monto_tarjeta']);
            $centavosEnviados = ($montoEnviado !== null && preg_match('/^\d+(\.\d{1,2})?$/', $montoEnviado))
                ? Carrito::aCentavos($montoEnviado)
                : -1;
            $centavosTotal = Carrito::aCentavos($desglose['total_pagar']);
            $centavosBase = Carrito::aCentavos($desglose['importe_productos']);

            if ($centavosEnviados !== $centavosTotal && $centavosEnviados !== $centavosBase) {
                throw new ReglaNegocioException(
                    "El importe del pago con tarjeta no coincide con el total calculado por el sistema (\${$desglose['total_pagar']}).",
                    'numero_tarjeta'
                );
            }
        }

        // Solo se conservan los últimos 4 dígitos para el ticket junto con el desglose
        return [
            'prefijo'            => $desglose['prefijo'],
            'banco'              => $desglose['banco'],
            'marca'              => $desglose['banco'],
            'ultimos4'           => substr($limpio, -4),
            'referencia'         => 'AUT-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(4))),
            'importe_productos'  => $desglose['importe_productos'],
            'porcentaje_recargo' => $desglose['porcentaje_recargo'],
            'importe_recargo'    => $desglose['importe_recargo'],
            'total_cobrado'      => $desglose['total_pagar'],
            'monto'              => $desglose['total_pagar'],
        ];
    }

    // =========================================================================
    // 5. VALIDAR PAGO EN EFECTIVO Y CALCULAR EL CAMBIO (RECARGO CERO)
    // =========================================================================
    public static function validarEfectivo(string $total, $recibidoRaw): array
    {
        $texto = Validador::limpiar($recibidoRaw);
        if ($texto === null || $texto === '') {
            throw new ReglaNegocioException('Ingresa el dinero recibido en efectivo.', 'monto_recibido');
        }
        if (preg_match('/^-\d+([.,]\d+)?$/', $texto)) {
            throw new ReglaNegocioException('El dinero recibido no puede ser negativo.', 'monto_recibido');
        }
        if (!preg_match('/^\d+(\.\d+)?$/', $texto)) {
            throw new ReglaNegocioException('El dinero recibido debe ser un importe numérico válido (usa punto para decimales).', 'monto_recibido');
        }
        if (preg_match('/\.\d{3,}$/', $texto)) {
            throw new ReglaNegocioException('El dinero recibido admite como máximo dos decimales.', 'monto_recibido');
        }

        $totalCentavos = Carrito::aCentavos($total);
        $recibidoCentavos = Carrito::aCentavos($texto);

        if ($recibidoCentavos < $totalCentavos) {
            $faltante = Carrito::deCentavos($totalCentavos - $recibidoCentavos);
            throw new ReglaNegocioException(
                "El dinero recibido (\${$texto}) es menor que el total (\${$total}). Faltan \${$faltante}.",
                'monto_recibido'
            );
        }

        $cambioCentavos = $recibidoCentavos - $totalCentavos;

        return [
            'importe_productos'  => Carrito::deCentavos($totalCentavos),
            'porcentaje_recargo' => '0.00',
            'importe_recargo'    => '0.00',
            'total_cobrado'      => Carrito::deCentavos($totalCentavos),
            'monto_recibido'     => Carrito::deCentavos($recibidoCentavos),
            'cambio'             => Carrito::deCentavos($cambioCentavos),
        ];
    }
}
