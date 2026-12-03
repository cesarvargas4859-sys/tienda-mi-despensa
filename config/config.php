<?php
// Configuración de la aplicación y de la conexión.
// Soporta automáticamente:
//   1. Variables de entorno locales / personalizadas (APP_DB_*)
//   2. Variables nativas del servicio MySQL de Railway (MYSQL_URL, DATABASE_URL o MYSQLHOST/PORT/DATABASE/USER/PASSWORD)
//   3. Valores por defecto para XAMPP local (127.0.0.1:3307 / automatas)

$dbHost = getenv('APP_DB_HOST') ?: (getenv('MYSQLHOST') ?: '127.0.0.1');
$dbPort = (int) (getenv('APP_DB_PORT') ?: (getenv('MYSQLPORT') ?: 3307));
$dbName = getenv('APP_DB_NAME') ?: (getenv('MYSQLDATABASE') ?: 'automatas');
$dbUser = getenv('APP_DB_USER') ?: (getenv('MYSQLUSER') ?: 'root');
$dbPass = getenv('APP_DB_PASS') !== false
    ? (string) getenv('APP_DB_PASS')
    : (getenv('MYSQLPASSWORD') !== false ? (string) getenv('MYSQLPASSWORD') : '');

$urlConexion = getenv('MYSQL_URL') ?: (getenv('DATABASE_URL') ?: '');
if ($urlConexion !== '' && getenv('APP_DB_HOST') === false) {
    $partes = parse_url($urlConexion);
    if (is_array($partes)) {
        if (!empty($partes['host'])) {
            $dbHost = (string) $partes['host'];
        }
        if (!empty($partes['port'])) {
            $dbPort = (int) $partes['port'];
        }
        if (!empty($partes['path'])) {
            $dbName = ltrim((string) $partes['path'], '/');
        }
        if (isset($partes['user'])) {
            $dbUser = urldecode((string) $partes['user']);
        }
        if (isset($partes['pass'])) {
            $dbPass = urldecode((string) $partes['pass']);
        }
    }
}

return [
    'tienda' => [
        'nombre'       => getenv('APP_TIENDA_NOMBRE') ?: 'Tienda Mi Despensa',
        'zona_horaria' => getenv('APP_ZONA_HORARIA') ?: 'America/Mexico_City',
    ],
    'transferencia' => [
        'beneficiario'   => getenv('APP_TRANSF_BENEFICIARIO') ?: 'Tienda Mi Despensa S.A. de C.V.',
        'banco_receptor' => getenv('APP_TRANSF_BANCO') ?: 'BBVA México (Cuenta de práctica)',
        'clabe'          => getenv('APP_TRANSF_CLABE') ?: '012180015432198765',
        'simulado'       => true,
        'etiqueta'       => 'Pago simulado',
    ],
    'db' => [
        'host'    => $dbHost,
        'puerto'  => $dbPort,
        'nombre'  => $dbName,
        'usuario' => $dbUser,
        'clave'   => $dbPass,
    ],
];
