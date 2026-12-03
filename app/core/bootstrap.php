<?php
declare(strict_types=1);

if (!defined('APP_DIR')) {
    define('APP_DIR', dirname(__DIR__));
}
if (!defined('RAIZ_DIR')) {
    define('RAIZ_DIR', dirname(APP_DIR));
}

// Los errores se registran en el log, nunca se muestran al usuario.
ini_set('display_errors', '0');
ini_set('log_errors', '1');

$__cfg = require RAIZ_DIR . '/config/config.php';
date_default_timezone_set((string) ($__cfg['tienda']['zona_horaria'] ?? 'America/Mexico_City'));
unset($__cfg);

require_once APP_DIR . '/core/helpers.php';

spl_autoload_register(function (string $clase): void {
    foreach (['core', 'models', 'controllers'] as $carpeta) {
        $archivo = APP_DIR . "/$carpeta/$clase.php";
        if (is_file($archivo)) {
            require $archivo;
            return;
        }
    }
});
