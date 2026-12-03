<?php
declare(strict_types=1);

final class ProductoController extends Controller
{
    private const CAMPOS = ['cod_barras', 'nombre', 'cantidad', 'proveedores', 'especificaciones',
                            'fecha_caducidad', 'costo_compra', 'costo_venta'];

    public function index(): void
    {
        $actual = $this->requerirPermiso('productos.ver');
        $busqueda = $this->busquedaRecibida();
        $esPersonal = Permisos::esPersonal($actual['rol']);

        $this->render('productos/index', [
            // El cliente solo ve productos disponibles (activos).
            'productos'     => (new ProductoModel())->listar($busqueda, !$esPersonal),
            'busqueda'      => $busqueda,
            'esPersonal'    => $esPersonal,
            'puedeCrear'    => Permisos::puede($actual['rol'], 'productos.crear'),
            'puedeEditar'   => Permisos::puede($actual['rol'], 'productos.editar'),
            'puedeEliminar' => Permisos::puede($actual['rol'], 'productos.eliminar'),
        ], 'Productos');
    }

    public function nuevo(): void
    {
        $this->requerirPermiso('productos.crear');
        $this->mostrarFormulario('crear', [], []);
    }

    public function guardar(): void
    {
        $this->requerirPermiso('productos.crear');
        $this->requerirPost();

        [$datos, $errores] = $this->validar($_POST, null);

        if (!$errores) {
            try {
                (new ProductoModel())->crear($datos);
                Sesion::flash('success', "Producto «{$datos['nombre']}» guardado correctamente.");
                $this->redirigir('productos');
            } catch (ReglaNegocioException $e) {
                $errores[$e->campo ?? 'general'][] = $e->getMessage();
            }
        }

        $this->mostrarFormulario('crear', $this->valoresFormulario($_POST), $errores, 422);
    }

    public function editar(): void
    {
        $this->requerirPermiso('productos.editar');
        $producto = $this->buscarObjetivo($_GET);
        $this->mostrarFormulario('editar', $producto, []);
    }

    public function actualizar(): void
    {
        $this->requerirPermiso('productos.editar');
        $this->requerirPost();
        $producto = $this->buscarObjetivo($_POST);

        [$datos, $errores] = $this->validar($_POST, (int) $producto['id']);

        if (!$errores) {
            try {
                (new ProductoModel())->actualizar((int) $producto['id'], $datos);
                Sesion::flash('success', "Producto «{$datos['nombre']}» actualizado correctamente.");
                $this->redirigir('productos');
            } catch (ReglaNegocioException $e) {
                $errores[$e->campo ?? 'general'][] = $e->getMessage();
            }
        }

        $valores = $this->valoresFormulario($_POST) + ['id' => $producto['id']];
        $this->mostrarFormulario('editar', $valores, $errores, 422);
    }

    public function eliminar(): void
    {
        $this->requerirPermiso('productos.eliminar');
        $this->requerirPost();
        $producto = $this->buscarObjetivo($_POST);

        try {
            $resultado = (new ProductoModel())->eliminar((int) $producto['id']);
            Sesion::flash('success', $resultado === 'eliminado'
                ? "Producto «{$producto['nombre']}» eliminado correctamente."
                : "El producto «{$producto['nombre']}» tiene registros relacionados; se desactivó en lugar de eliminarse.");
        } catch (ReglaNegocioException $e) {
            Sesion::flash('danger', $e->getMessage());
        }
        $this->redirigir('productos');
    }

    // ----------------------------------------------------------------------

    private function buscarObjetivo(array $fuente): array
    {
        $id = $this->idRecibido($fuente);
        $producto = $id === null ? null : (new ProductoModel())->buscarPorId($id);

        if ($producto === null) {
            Sesion::flash('danger', 'El producto solicitado no existe.');
            $this->redirigir('productos');
        }
        return $producto;
    }

    /** Devuelve [datos limpios, errores]. $id es null al crear. */
    private function validar(array $entrada, ?int $id): array
    {
        $v = new Validador();

        $datos = [
            'cod_barras'       => $v->texto('cod_barras', $entrada['cod_barras'] ?? null, 'Código de barras', 50),
            'nombre'           => $v->texto('nombre', $entrada['nombre'] ?? null, 'Nombre', 150),
            'cantidad'         => $v->entero('cantidad', $entrada['cantidad'] ?? null, 'Existencias'),
            'proveedores'      => $v->texto('proveedores', $entrada['proveedores'] ?? null, 'Proveedor', 150, false),
            'especificaciones' => $v->texto('especificaciones', $entrada['especificaciones'] ?? null, 'Especificaciones', 1000, false),
            'fecha_caducidad'  => $v->fecha('fecha_caducidad', $entrada['fecha_caducidad'] ?? null, 'Fecha de caducidad'),
            'costo_compra'     => $v->decimal('costo_compra', $entrada['costo_compra'] ?? null, 'Costo de compra'),
            'costo_venta'      => $v->decimal('costo_venta', $entrada['costo_venta'] ?? null, 'Precio de venta'),
            // Al crear siempre queda activo; al editar lo decide el administrador.
            'activo'           => $id === null ? 1 : (int) (($entrada['activo'] ?? '') === '1'),
        ];

        if ($datos['cod_barras'] !== null && !$v->tieneError('cod_barras')) {
            if (!preg_match('/^[A-Za-z0-9-]+$/', $datos['cod_barras'])) {
                $v->error('cod_barras', 'El código de barras solo admite letras, números y guiones (sin espacios).');
            } elseif ((new ProductoModel())->existeCodigo($datos['cod_barras'], $id)) {
                $v->error('cod_barras', 'Ya existe un producto con ese código de barras.');
            }
        }

        return [$datos, $v->errores()];
    }

    private function valoresFormulario(array $entrada): array
    {
        $valores = [];
        foreach (self::CAMPOS as $campo) {
            $valores[$campo] = is_string($entrada[$campo] ?? null) ? $entrada[$campo] : '';
        }
        $valores['activo'] = ($entrada['activo'] ?? '') === '1' ? 1 : 0;
        return $valores;
    }

    private function mostrarFormulario(string $modo, array $valores, array $errores, int $estado = 200): void
    {
        $this->render('productos/formulario', [
            'modo'    => $modo,
            'valores' => $valores,
            'errores' => $errores,
        ], $modo === 'crear' ? 'Agregar producto' : 'Modificar producto', $estado);
    }
}
