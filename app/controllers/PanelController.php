<?php
declare(strict_types=1);

final class PanelController extends Controller
{
    public function inicio(): void
    {
        $usuario = $this->requerirSesion();

        $this->render('panel/inicio', [
            'verUsuarios'    => Permisos::puede($usuario['rol'], 'usuarios.ver'),
            'crearUsuarios'  => Permisos::puede($usuario['rol'], 'usuarios.crear'),
            'crearProductos' => Permisos::puede($usuario['rol'], 'productos.crear'),
            'operarVentas'          => Permisos::puede($usuario['rol'], 'ventas.operar'),
            'revisarTransferencias' => Permisos::puede($usuario['rol'], 'transferencias.revisar'),
            'operarCompras'         => Permisos::puede($usuario['rol'], 'compras.operar'),
            'operarDevoluciones'    => Permisos::puede($usuario['rol'], 'devoluciones.operar'),
            'operarGarantias'       => Permisos::puede($usuario['rol'], 'garantias.operar'),
            'verReportes'           => Permisos::puede($usuario['rol'], 'reportes.ver'),
        ], 'Inicio');
    }
}
