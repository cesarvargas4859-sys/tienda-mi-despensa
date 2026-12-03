<?php
declare(strict_types=1);

/** Conexión PDO única para toda la petición. */
final class Database
{
    private static ?PDO $pdo = null;

    public static function conexion(): PDO
    {
        if (self::$pdo === null) {
            $c = (require RAIZ_DIR . '/config/config.php')['db'];

            self::$pdo = new PDO(
                "mysql:host={$c['host']};port={$c['puerto']};dbname={$c['nombre']};charset=utf8mb4",
                $c['usuario'],
                $c['clave'],
                [
                    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES   => false,
                ]
            );
        }

        return self::$pdo;
    }
}
