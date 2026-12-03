<?php
declare(strict_types=1);

/**
 * Carrito de sesión aislado por usuario y módulo ('venta' o 'compra').
 * Centraliza la unificación de cantidades, el cálculo de importes con precisión
 * de dos decimales y la detección de cambios de precio o stock antes de confirmar.
 */
final class Carrito
{
    private string $clave;

    public function __construct(string $modulo, int $usuarioId)
    {
        $this->clave = $modulo . '_' . $usuarioId;
        if (!isset($_SESSION['carritos'][$this->clave]) || !is_array($_SESSION['carritos'][$this->clave])) {
            $_SESSION['carritos'][$this->clave] = [
                'items' => [],
                'token' => bin2hex(random_bytes(16)),
            ];
        }
    }

    /** Token único para evitar duplicar la operación por doble clic o reenvío. */
    public function tokenConfirmacion(): string
    {
        if (empty($_SESSION['carritos'][$this->clave]['token'])) {
            $_SESSION['carritos'][$this->clave]['token'] = bin2hex(random_bytes(16));
        }
        return $_SESSION['carritos'][$this->clave]['token'];
    }

    public function regenerarToken(): void
    {
        $_SESSION['carritos'][$this->clave]['token'] = bin2hex(random_bytes(16));
    }

    public function estaVacio(): bool
    {
        return empty($_SESSION['carritos'][$this->clave]['items']);
    }

    public function vaciar(): void
    {
        $_SESSION['carritos'][$this->clave] = [
            'items' => [],
            'token' => bin2hex(random_bytes(16)),
        ];
    }

    /**
     * Agrega un producto al carrito (sumando la cantidad si ya estaba presente).
     */
    public function agregar(array $producto, int $cantidadAgregar): void
    {
        if ($cantidadAgregar < 1) {
            throw new ReglaNegocioException('La cantidad debe ser un número entero mayor que cero.', 'cantidad');
        }
        if ((int) ($producto['activo'] ?? 0) !== 1) {
            throw new ReglaNegocioException('El producto seleccionado no está disponible.', 'producto_id');
        }

        $id = (int) $producto['id'];
        $existencias = (int) $producto['cantidad'];
        $actual = (int) ($_SESSION['carritos'][$this->clave]['items'][$id]['cantidad'] ?? 0);
        $nuevaCantidad = $actual + $cantidadAgregar;

        if ($nuevaCantidad > $existencias) {
            throw new ReglaNegocioException(
                "No hay suficiente stock para «{$producto['nombre']}» (disponibles: $existencias, solicitados: $nuevaCantidad).",
                'cantidad'
            );
        }

        $_SESSION['carritos'][$this->clave]['items'][$id] = [
            'cantidad'     => $nuevaCantidad,
            'precio_visto' => self::formatearMoneda((string) $producto['costo_venta']),
        ];
    }

    /**
     * Modifica la cantidad de un artículo que ya está en el carrito.
     */
    public function actualizarCantidad(array $producto, int $nuevaCantidad): void
    {
        if ($nuevaCantidad < 1) {
            throw new ReglaNegocioException('La cantidad debe ser un número entero mayor que cero.', 'cantidad');
        }
        if ((int) ($producto['activo'] ?? 0) !== 1) {
            throw new ReglaNegocioException('El producto seleccionado ya no está disponible.', 'producto_id');
        }

        $id = (int) $producto['id'];
        if (!isset($_SESSION['carritos'][$this->clave]['items'][$id])) {
            throw new ReglaNegocioException('El producto no se encuentra en la lista.', 'producto_id');
        }

        $existencias = (int) $producto['cantidad'];
        if ($nuevaCantidad > $existencias) {
            throw new ReglaNegocioException(
                "La cantidad solicitada ($nuevaCantidad) supera las existencias disponibles ($existencias) de «{$producto['nombre']}».",
                'cantidad'
            );
        }

        $_SESSION['carritos'][$this->clave]['items'][$id]['cantidad'] = $nuevaCantidad;
        $_SESSION['carritos'][$this->clave]['items'][$id]['precio_visto'] = self::formatearMoneda((string) $producto['costo_venta']);
    }

    public function quitar(int $productoId): void
    {
        unset($_SESSION['carritos'][$this->clave]['items'][$productoId]);
    }

    /**
     * Inspecciona el carrito contra la base de datos:
     * - Obtiene precios y existencias reales actuales.
     * - Calcula subtotales y total en centavos enteros para exactitud monetaria.
     * - Detecta si algún precio cambió o si el stock actual ya no alcanza.
     *
     * @param bool $actualizarPreciosVistos Si es true, actualiza el precio_visto al nuevo precio de la BD.
     * @return array{items: array, total: string, total_centavos: int, avisos_precio: string[], errores_stock: string[]}
     */
    public function inspeccionar(ProductoModel $productoModel, bool $actualizarPreciosVistos = false): array
    {
        $guardados = $_SESSION['carritos'][$this->clave]['items'] ?? [];
        $items = [];
        $totalCentavos = 0;
        $avisosPrecio = [];
        $erroresStock = [];

        foreach ($guardados as $id => $info) {
            $id = (int) $id;
            $cantidad = (int) $info['cantidad'];
            $precioVisto = (string) $info['precio_visto'];

            $producto = $productoModel->buscarPorId($id);
            if ($producto === null || (int) $producto['activo'] !== 1) {
                $nombre = $producto['nombre'] ?? "ID #$id";
                $erroresStock[] = "El producto «{$nombre}» ya no está disponible. Quítalo de la lista para continuar.";
                continue;
            }

            $existencias = (int) $producto['cantidad'];
            $precioActual = self::formatearMoneda((string) $producto['costo_venta']);

            if ($precioActual !== $precioVisto) {
                $avisosPrecio[] = "El precio de «{$producto['nombre']}» cambió de \${$precioVisto} a \${$precioActual}. Revisa el nuevo total antes de confirmar.";
                if ($actualizarPreciosVistos) {
                    $_SESSION['carritos'][$this->clave]['items'][$id]['precio_visto'] = $precioActual;
                }
            }

            if ($cantidad > $existencias) {
                $erroresStock[] = "Stock insuficiente para «{$producto['nombre']}»: solicitaste $cantidad y quedan $existencias disponibles.";
            }

            $precioCentavos = self::aCentavos($precioActual);
            $subtotalCentavos = $precioCentavos * $cantidad;
            $totalCentavos += $subtotalCentavos;

            $items[] = [
                'producto_id'     => $id,
                'cod_barras'      => $producto['cod_barras'],
                'nombre'          => $producto['nombre'],
                'existencias'     => $existencias,
                'cantidad'        => $cantidad,
                'precio_unitario' => $precioActual,
                'subtotal'        => self::deCentavos($subtotalCentavos),
            ];
        }

        return [
            'items'          => $items,
            'total'          => self::deCentavos($totalCentavos),
            'total_centavos' => $totalCentavos,
            'avisos_precio'  => $avisosPrecio,
            'errores_stock'  => $erroresStock,
        ];
    }

    /** Valida que un texto sea una cantidad entera positiva (>= 1). */
    public static function validarCantidad($valorRaw): int
    {
        $texto = Validador::limpiar($valorRaw);
        if ($texto === null || $texto === '') {
            throw new ReglaNegocioException('Indica una cantidad.', 'cantidad');
        }
        if (preg_match('/^-\d+([.,]\d+)?$/', $texto) || $texto === '0') {
            throw new ReglaNegocioException('La cantidad debe ser mayor que cero.', 'cantidad');
        }
        if (preg_match('/^\d+[.,]\d+$/', $texto)) {
            throw new ReglaNegocioException('La cantidad debe ser un número entero, sin decimales.', 'cantidad');
        }
        if (!preg_match('/^\d+$/', $texto)) {
            throw new ReglaNegocioException('La cantidad debe ser un número entero.', 'cantidad');
        }
        $n = (int) $texto;
        if ($n < 1 || $n > 100000) {
            throw new ReglaNegocioException('La cantidad debe estar entre 1 y 100,000.', 'cantidad');
        }
        return $n;
    }

    public static function aCentavos(string $importe): int
    {
        return (int) round(((float) $importe) * 100);
    }

    public static function deCentavos(int $centavos): string
    {
        return number_format($centavos / 100, 2, '.', '');
    }

    public static function formatearMoneda(string $importe): string
    {
        return self::deCentavos(self::aCentavos($importe));
    }
}
