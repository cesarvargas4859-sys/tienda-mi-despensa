<?php
// Funciones auxiliares para las vistas.

function e($valor): string
{
    return htmlspecialchars((string) $valor, ENT_QUOTES, 'UTF-8');
}

function url(string $ruta, array $parametros = []): string
{
    return 'index.php?' . http_build_query(['r' => $ruta] + $parametros);
}

function campoCsrf(): string
{
    return '<input type="hidden" name="csrf" value="' . e(Sesion::tokenCsrf()) . '">';
}

function claseInvalida(array $errores, string $campo): string
{
    return isset($errores[$campo]) ? ' is-invalid' : '';
}

function mensajesError(array $errores, string $campo): string
{
    if (empty($errores[$campo])) {
        return '';
    }

    $html = '<div class="invalid-feedback d-block">';
    foreach ($errores[$campo] as $mensaje) {
        $html .= '<div>' . e($mensaje) . '</div>';
    }
    return $html . '</div>';
}
