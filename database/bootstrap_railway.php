<?php
declare(strict_types=1);

/**
 * Inicializador automático e idempotente para despliegue en Railway.
 * - Espera a que MySQL esté disponible (hasta 30 s).
 * - Si aún no existen las tablas, aplica `database/estructura_final.sql`.
 * - Asegura roles, administrador (`Admin` / `Admin@123`), cuentas de prueba y productos muestra.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Solo ejecutable por CLI.');
}

require_once dirname(__DIR__) . '/app/core/bootstrap.php';

$pdo = null;
$ultimoError = '';
for ($intento = 1; $intento <= 15; $intento++) {
    try {
        $pdo = Database::conexion();
        break;
    } catch (Throwable $e) {
        $ultimoError = $e->getMessage();
        fwrite(STDERR, "[Railway DB] Esperando conexión a MySQL (intento {$intento}/15)...\n");
        sleep(2);
    }
}

if ($pdo === null) {
    fwrite(STDERR, "[Railway DB] No se pudo conectar a MySQL: {$ultimoError}\n");
    exit(0); // Permitir que Apache arranque para diagnóstico si faltan variables MYSQL_*
}

// Comprobar si la tabla `operaciones` y `transferencias_bancarias` ya existen
$stCheck = $pdo->query("SHOW TABLES LIKE 'transferencias_bancarias'");
$yaInicializada = $stCheck->fetchColumn() !== false;

if (!$yaInicializada) {
    $sqlPath = RAIZ_DIR . '/database/estructura_final.sql';
    if (is_file($sqlPath)) {
        $sql = (string) file_get_contents($sqlPath);
        // Separar sentencias por punto y coma al final de línea
        $sentencias = preg_split('/;\s*(\r?\n|$)/', $sql) ?: [];
        foreach ($sentencias as $stmt) {
            $limpia = trim($stmt);
            if ($limpia === '' || str_starts_with($limpia, '--')) {
                continue;
            }
            $pdo->exec($limpia);
        }
        echo "[Railway DB] Estructura inicial aplicada desde database/estructura_final.sql.\n";
    }
}

// Ejecutar inicializador idempotente de roles, admin, cuentas y productos de muestra
require RAIZ_DIR . '/database/inicializar.php';
echo "[Railway DB] Base de datos lista.\n";
