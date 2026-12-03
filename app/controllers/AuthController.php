<?php
declare(strict_types=1);

final class AuthController extends Controller
{
    // Hash ficticio para que el tiempo de respuesta no revele si el usuario existe.
    private const HASH_FICTICIO = '$2y$10$Y1Rk2m7l3Tq0N0d7n3T6PuYvFh2Q3L3ZpTq0bY2bq8Ue6r2b0ZlHa';

    public function formulario(): void
    {
        if (Sesion::usuarioId() !== null) {
            $this->redirigir('inicio');
        }
        $this->render('auth/login', ['usuario' => ''], 'Inicio de sesión');
    }

    public function entrar(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            $this->redirigir('login');
        }

        $usuario = Validador::limpiar($_POST['usuario'] ?? '') ?? '';

        if (!Sesion::validarCsrf($_POST['csrf'] ?? null)) {
            $this->render('auth/login', [
                'usuario' => $usuario,
                'error'   => 'La página expiró. Vuelve a intentarlo.',
            ], 'Inicio de sesión', 400);
            return;
        }

        $clave   = is_string($_POST['clave'] ?? null) ? $_POST['clave'] : '';

        $errores = [];
        if ($usuario === '') {
            $errores['usuario'][] = 'Escribe tu nombre de usuario.';
        }
        if ($clave === '') {
            $errores['clave'][] = 'Escribe tu contraseña.';
        }
        if ($errores) {
            $this->render('auth/login', ['usuario' => $usuario, 'errores' => $errores], 'Inicio de sesión', 422);
            return;
        }

        $modelo = new UsuarioModel();
        $cuenta = mb_strlen($usuario) <= 50 ? $modelo->buscarParaLogin($usuario) : null;
        $claveCorrecta = password_verify($clave, $cuenta['clave_hash'] ?? self::HASH_FICTICIO);

        if ($cuenta === null || !$claveCorrecta) {
            $this->render('auth/login', [
                'usuario' => $usuario,
                'error'   => 'Usuario o contraseña incorrectos.',
            ], 'Inicio de sesión', 401);
            return;
        }

        if ((int) $cuenta['activo'] !== 1) {
            $this->render('auth/login', [
                'usuario' => $usuario,
                'error'   => 'Tu cuenta está desactivada. Comunícate con el administrador.',
            ], 'Inicio de sesión', 403);
            return;
        }

        if (password_needs_rehash($cuenta['clave_hash'], PASSWORD_DEFAULT)) {
            $modelo->actualizarHash((int) $cuenta['id'], password_hash($clave, PASSWORD_DEFAULT));
        }

        Sesion::iniciarSesionUsuario((int) $cuenta['id']);
        $this->redirigir('inicio');
    }

    public function salir(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && Sesion::validarCsrf($_POST['csrf'] ?? null)) {
            Sesion::cerrar();
            Sesion::flash('success', 'Sesión cerrada correctamente.');
            $this->redirigir('login');
        }
        $this->redirigir('inicio');
    }
}
