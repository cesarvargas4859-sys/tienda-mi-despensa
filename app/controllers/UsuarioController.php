<?php
declare(strict_types=1);

final class UsuarioController extends Controller
{
    private const SEXOS = ['Femenino', 'Masculino', 'Otro'];

    public function index(): void
    {
        $actual = $this->requerirPermiso('usuarios.ver');
        $busqueda = $this->busquedaRecibida();

        $this->render('usuarios/index', [
            'usuarios'      => (new UsuarioModel())->listar($busqueda),
            'busqueda'      => $busqueda,
            'puedeCrear'    => Permisos::puede($actual['rol'], 'usuarios.crear'),
            'puedeEditar'   => Permisos::puede($actual['rol'], 'usuarios.editar'),
            'puedeEliminar' => Permisos::puede($actual['rol'], 'usuarios.eliminar'),
        ], 'Usuarios');
    }

    public function nuevo(): void
    {
        $actual = $this->requerirPermiso('usuarios.crear');
        $roles = Permisos::rolesAsignables($actual['rol']);

        $this->mostrarFormulario('crear', ['rol' => end($roles) ?: ''], []);
    }

    public function guardar(): void
    {
        $this->requerirPermiso('usuarios.crear');
        $this->requerirPost();

        [$datos, $errores, $clave] = $this->validar($_POST, null);

        if (!$errores) {
            try {
                (new UsuarioModel())->crear($datos, password_hash($clave, PASSWORD_DEFAULT));
                Sesion::flash('success', "Usuario «{$datos['usuario']}» registrado correctamente.");
                $this->redirigir('usuarios');
            } catch (ReglaNegocioException $e) {
                $errores[$e->campo ?? 'general'][] = $e->getMessage();
            }
        }

        $this->mostrarFormulario('crear', $this->valoresFormulario($_POST), $errores, 422);
    }

    public function editar(): void
    {
        $this->requerirPermiso('usuarios.editar');
        $objetivo = $this->buscarObjetivo($_GET);

        $this->mostrarFormulario('editar', $objetivo, [], 200, $objetivo);
    }

    public function actualizar(): void
    {
        $this->requerirPermiso('usuarios.editar');
        $this->requerirPost();
        $objetivo = $this->buscarObjetivo($_POST);

        [$datos, $errores, $clave] = $this->validar($_POST, $objetivo);

        if (!$errores) {
            try {
                $hash = $clave !== '' ? password_hash($clave, PASSWORD_DEFAULT) : null;
                (new UsuarioModel())->actualizar((int) $objetivo['id'], $datos, $hash);
                Sesion::flash('success', "Usuario «{$datos['usuario']}» actualizado correctamente.");
                $this->redirigir('usuarios');
            } catch (ReglaNegocioException $e) {
                $errores[$e->campo ?? 'general'][] = $e->getMessage();
            }
        }

        $valores = $this->valoresFormulario($_POST) + ['id' => $objetivo['id']];
        $this->mostrarFormulario('editar', $valores, $errores, 422, $objetivo);
    }

    public function eliminar(): void
    {
        $actual = $this->requerirPermiso('usuarios.eliminar');
        $this->requerirPost();
        $objetivo = $this->buscarObjetivo($_POST);

        if ((int) $objetivo['id'] === (int) $actual['id']) {
            Sesion::flash('danger', 'No puedes eliminar tu propia cuenta.');
            $this->redirigir('usuarios');
        }

        try {
            $resultado = (new UsuarioModel())->eliminar((int) $objetivo['id']);
            Sesion::flash('success', $resultado === 'eliminado'
                ? "Usuario «{$objetivo['usuario']}» eliminado correctamente."
                : "El usuario «{$objetivo['usuario']}» tiene registros relacionados; se desactivó en lugar de eliminarse.");
        } catch (ReglaNegocioException $e) {
            Sesion::flash('danger', $e->getMessage());
        }
        $this->redirigir('usuarios');
    }

    // ----------------------------------------------------------------------

    /** Busca el usuario indicado por id; si no existe vuelve al listado con un aviso. */
    private function buscarObjetivo(array $fuente): array
    {
        $id = $this->idRecibido($fuente);
        $usuario = $id === null ? null : (new UsuarioModel())->buscarPorId($id);

        if ($usuario === null) {
            Sesion::flash('danger', 'El usuario solicitado no existe.');
            $this->redirigir('usuarios');
        }
        return $usuario;
    }

    /** Roles que se pueden elegir al crear o editar a $objetivo. */
    private function rolesPermitidos(?array $objetivo): array
    {
        $rolActual = $this->usuarioActual['rol'];

        if ($objetivo !== null && (int) $objetivo['id'] === (int) $this->usuarioActual['id']) {
            return [$rolActual]; // nadie puede cambiar su propio rol
        }

        $roles = Permisos::rolesAsignables($rolActual);
        if ($objetivo !== null && $objetivo['rol'] === Permisos::ADMIN && $rolActual === Permisos::ADMIN) {
            array_unshift($roles, Permisos::ADMIN); // un administrador existente conserva su rol
        }
        return $roles;
    }

    /**
     * Valida los datos recibidos. Devuelve [datos limpios, errores, contraseña].
     * $objetivo es null al crear.
     */
    private function validar(array $entrada, ?array $objetivo): array
    {
        $modelo = new UsuarioModel();
        $v = new Validador();
        $esNuevo = $objetivo === null;
        $excepto = $esNuevo ? null : (int) $objetivo['id'];
        $esPropio = !$esNuevo && $excepto === (int) $this->usuarioActual['id'];

        $datos = [
            'usuario'  => $v->texto('usuario', $entrada['usuario'] ?? null, 'Usuario', 50, true, 3),
            'nombre'   => $v->texto('nombre', $entrada['nombre'] ?? null, 'Nombre', 80, true, 2),
            'correo'   => $v->correo('correo', $entrada['correo'] ?? null),
            'telefono' => $v->telefono('telefono', $entrada['telefono'] ?? null),
            'sexo'     => $v->opcion('sexo', $entrada['sexo'] ?? null, 'Sexo', self::SEXOS, false),
        ];

        if ($datos['usuario'] !== null && !$v->tieneError('usuario')) {
            if (!preg_match('/^[A-Za-z0-9._-]+$/', $datos['usuario'])) {
                $v->error('usuario', 'El usuario solo admite letras sin acentos, números, punto, guion y guion bajo (sin espacios).');
            } elseif ($modelo->existeUsuario($datos['usuario'], $excepto)) {
                $v->error('usuario', 'Ese nombre de usuario ya está registrado.');
            }
        }
        if ($datos['correo'] !== null && !$v->tieneError('correo') && $modelo->existeCorreo($datos['correo'], $excepto)) {
            $v->error('correo', 'Ese correo ya está registrado.');
        }

        // Rol: debe existir y estar permitido para quien realiza la operación.
        $nombreRol = $v->texto('rol', $entrada['rol'] ?? null, 'Rol', 30);
        if ($nombreRol !== null) {
            $rol = (new RolModel())->buscarPorNombre($nombreRol);
            if ($rol === null) {
                $v->error('rol', 'El rol seleccionado no existe.');
            } elseif (!in_array($rol['nombre'], $this->rolesPermitidos($objetivo), true)) {
                $v->error('rol', $esPropio
                    ? 'No puedes cambiar tu propio rol.'
                    : "No tienes permiso para asignar el rol {$rol['nombre']}.");
            } else {
                $datos['rol_id'] = (int) $rol['id'];
            }
        }

        // Estado: solo se modifica al editar a otra persona.
        $datos['activo'] = ($esNuevo || $esPropio) ? 1 : (int) (($entrada['activo'] ?? '') === '1');

        // Contraseña: obligatoria al crear; al editar, vacía = se conserva.
        $clave = is_string($entrada['clave'] ?? null) ? $entrada['clave'] : '';
        if ($esNuevo || $clave !== '') {
            $v->clave('clave', $clave);
            if ($clave !== ($entrada['clave_confirmacion'] ?? null)) {
                $v->error('clave_confirmacion', 'La confirmación no coincide con la contraseña.');
            }
        }

        return [$datos, $v->errores(), $clave];
    }

    /** Valores para volver a llenar el formulario (nunca incluye contraseñas). */
    private function valoresFormulario(array $entrada): array
    {
        $valores = [];
        foreach (['usuario', 'nombre', 'correo', 'telefono', 'sexo', 'rol'] as $campo) {
            $valores[$campo] = is_string($entrada[$campo] ?? null) ? $entrada[$campo] : '';
        }
        $valores['activo'] = ($entrada['activo'] ?? '') === '1' ? 1 : 0;
        return $valores;
    }

    private function mostrarFormulario(string $modo, array $valores, array $errores, int $estado = 200, ?array $objetivo = null): void
    {
        $esPropio = $objetivo !== null && (int) $objetivo['id'] === (int) $this->usuarioActual['id'];

        $this->render('usuarios/formulario', [
            'modo'               => $modo,
            'valores'            => $valores,
            'errores'            => $errores,
            'roles'              => $this->rolesPermitidos($objetivo),
            'puedeCambiarEstado' => $modo === 'editar' && !$esPropio,
            'esPropio'           => $esPropio,
        ], $modo === 'crear' ? 'Agregar usuario' : 'Modificar usuario', $estado);
    }
}
