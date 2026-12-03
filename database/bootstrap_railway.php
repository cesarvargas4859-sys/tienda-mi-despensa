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

// Comprobar si las tablas principales ya existen
$stRoles = $pdo->query("SHOW TABLES LIKE 'roles'");
$stTransf = $pdo->query("SHOW TABLES LIKE 'transferencias_bancarias'");
$yaInicializada = ($stRoles->fetchColumn() !== false) && ($stTransf->fetchColumn() !== false);

if (!$yaInicializada) {
    $sqlPath = RAIZ_DIR . '/database/estructura_final.sql';
    if (is_file($sqlPath)) {
        $sql = (string) file_get_contents($sqlPath);
        // Quitar comentarios de línea (-- ...) antes de separar por punto y coma
        $sqlSinComentarios = preg_replace('/^\s*--.*$/m', '', $sql) ?? $sql;
        $sentencias = preg_split('/;\s*(\r?\n|$)/', $sqlSinComentarios) ?: [];
        $ejecutadas = 0;
        foreach ($sentencias as $stmt) {
            $limpia = trim($stmt);
            if ($limpia === '') {
                continue;
            }
            $pdo->exec($limpia);
            $ejecutadas++;
        }
        echo "[Railway DB] Estructura inicial aplicada desde database/estructura_final.sql ({$ejecutadas} sentencias).\n";
    }
}

// Ejecutar inicializador idempotente de roles, admin, cuentas y productos de muestra
require RAIZ_DIR . '/database/inicializar.php';
echo "[Railway DB] Base de datos lista.\n";
