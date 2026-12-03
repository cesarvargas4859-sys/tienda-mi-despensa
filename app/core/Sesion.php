<?php
declare(strict_types=1);

/** Manejo de la sesión, del token CSRF y de los mensajes flash. */
final class Sesion
{
    public static function iniciar(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        ini_set('session.use_strict_mode', '1');
        session_name('TIENDA_SESION');
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => '/',
            'httponly' => true,
            'samesite' => 'Lax',
            'secure'   => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        ]);
        session_start();
    }

    public static function usuarioId(): ?int
    {
        $id = $_SESSION['usuario_id'] ?? null;
        return is_int($id) ? $id : null;
    }

    public static function iniciarSesionUsuario(int $id): void
    {
        // Nuevo identificador para evitar fijación de sesión.
        session_regenerate_id(true);
        $_SESSION = [
            'usuario_id' => $id,
            'csrf'       => bin2hex(random_bytes(32)),
        ];
    }

    /** Invalida la sesión actual: borra los datos y el identificador anterior. */
    public static function cerrar(): void
    {
        $_SESSION = [];
        session_regenerate_id(true);
    }

    public static function tokenCsrf(): string
    {
        if (empty($_SESSION['csrf']) || !is_string($_SESSION['csrf'])) {
            $_SESSION['csrf'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf'];
    }

    public static function validarCsrf($token): bool
    {
        return is_string($token)
            && isset($_SESSION['csrf'])
            && is_string($_SESSION['csrf'])
            && hash_equals($_SESSION['csrf'], $token);
    }

    public static function flash(string $tipo, string $mensaje): void
    {
        $_SESSION['flash'][] = ['tipo' => $tipo, 'mensaje' => $mensaje];
    }

    public static function tomarFlash(): array
    {
        $mensajes = $_SESSION['flash'] ?? [];
        unset($_SESSION['flash']);
        return is_array($mensajes) ? $mensajes : [];
    }
}
