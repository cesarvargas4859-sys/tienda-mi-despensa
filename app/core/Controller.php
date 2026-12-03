<?php
declare(strict_types=1);

/** Comportamiento común de los controladores: vistas, sesión, permisos y POST. */
abstract class Controller
{
    protected ?array $usuarioActual = null;

    protected function render(string $vista, array $datos = [], string $titulo = 'Tienda', int $estado = 200): void
    {
        http_response_code($estado);
        Vista::render($vista, $datos, $this->usuarioActual, $titulo);
    }

    protected function redirigir(string $ruta, array $parametros = []): never
    {
        header('Location: ' . url($ruta, $parametros));
        exit;
    }

    protected function detener(int $codigo, string $mensaje): never
    {
        Vista::error($codigo, $mensaje, $this->usuarioActual);
        exit;
    }

    /**
     * Carga al usuario de la sesión desde la base en cada petición, así un
     * cambio de rol o una desactivación tienen efecto inmediato.
     */
    protected function requerirSesion(): array
    {
        $id = Sesion::usuarioId();

        if ($id !== null) {
            $usuario = (new UsuarioModel())->buscarPorId($id);
            if ($usuario !== null && (int) $usuario['activo'] === 1) {
                return $this->usuarioActual = $usuario;
            }
            Sesion::cerrar();
            Sesion::flash('danger', 'Tu cuenta ya no está disponible. Inicia sesión nuevamente.');
        } else {
            Sesion::flash('warning', 'Debes iniciar sesión para continuar.');
        }

        $this->redirigir('login');
    }

    protected function requerirPermiso(string $permiso): array
    {
        $usuario = $this->requerirSesion();
        if (!Permisos::puede($usuario['rol'], $permiso)) {
            $this->detener(403, 'No tienes permiso para realizar esta acción.');
        }
        return $usuario;
    }

    protected function requerirPost(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
            $this->detener(405, 'Esta operación solo se puede enviar desde su formulario.');
        }
        if (!Sesion::validarCsrf($_POST['csrf'] ?? null)) {
            $this->detener(400, 'La solicitud expiró o no es válida. Recarga la página e intenta de nuevo.');
        }
    }

    protected function idRecibido(array $fuente, string $clave = 'id'): ?int
    {
        $id = filter_var($fuente[$clave] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        return $id === false ? null : $id;
    }

    protected function busquedaRecibida(): string
    {
        $q = Validador::limpiar($_GET['q'] ?? '');
        return $q === null ? '' : mb_substr($q, 0, 100);
    }
}
