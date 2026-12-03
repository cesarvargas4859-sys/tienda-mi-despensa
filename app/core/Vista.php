<?php
declare(strict_types=1);

/** Dibuja una vista dentro del diseño común (encabezado + pie). */
final class Vista
{
    public static function render(string $vista, array $datos = [], ?array $usuarioActual = null, string $titulo = 'Tienda'): void
    {
        $datos['usuarioActual'] = $usuarioActual;
        $datos['tituloPagina']  = $titulo;
        $datos['flash']         = session_status() === PHP_SESSION_ACTIVE ? Sesion::tomarFlash() : [];
        $datos['errores']       = $datos['errores'] ?? [];

        self::incluir($vista, $datos);
    }

    private static function incluir(string $__vista, array $__datos): void
    {
        extract($__datos, EXTR_SKIP);
        require APP_DIR . '/views/layout/encabezado.php';
        require APP_DIR . '/views/' . $__vista . '.php';
        require APP_DIR . '/views/layout/pie.php';
    }

    public static function error(int $codigo, string $mensaje, ?array $usuarioActual = null): void
    {
        http_response_code($codigo);
        self::render('errores/error', ['codigo' => $codigo, 'mensaje' => $mensaje], $usuarioActual, 'Aviso');
    }
}
