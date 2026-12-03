<?php
declare(strict_types=1);

/**
 * Tabla central de permisos. Todos los controladores consultan esta clase;
 * las vistas la usan solo para decidir qué botones mostrar.
 */
final class Permisos
{
    public const ADMIN    = 'Administrador';
    public const EMPLEADO = 'Empleado';
    public const CLIENTE  = 'Cliente';

    private const MAPA = [
        // Primera etapa: usuarios y productos
        'usuarios.ver'       => [self::ADMIN, self::EMPLEADO],
        'usuarios.crear'     => [self::ADMIN, self::EMPLEADO],
        'usuarios.editar'    => [self::ADMIN],
        'usuarios.eliminar'  => [self::ADMIN],
        'productos.ver'      => [self::ADMIN, self::EMPLEADO, self::CLIENTE],
        'productos.crear'    => [self::ADMIN, self::EMPLEADO],
        'productos.editar'   => [self::ADMIN],
        'productos.eliminar' => [self::ADMIN],

        // Segunda etapa y tercera etapa: ventas, compras, tickets, devoluciones, garantías, transferencias y reportes
        'ventas.operar'             => [self::ADMIN, self::EMPLEADO],
        'ventas.verTodas'           => [self::ADMIN],
        'compras.operar'            => [self::CLIENTE],
        'tickets.descargar'         => [self::ADMIN, self::EMPLEADO, self::CLIENTE],
        'devoluciones.operar'       => [self::ADMIN, self::EMPLEADO, self::CLIENTE],
        'devoluciones.gestionar'    => [self::ADMIN, self::EMPLEADO],
        'garantias.operar'          => [self::ADMIN, self::EMPLEADO],
        'transferencias.registrar'  => [self::CLIENTE],
        'transferencias.revisar'    => [self::ADMIN, self::EMPLEADO],
        'transferencias.comprobante'=> [self::ADMIN, self::EMPLEADO, self::CLIENTE],
        'reportes.ver'              => [self::ADMIN, self::EMPLEADO, self::CLIENTE],
        'reportes.generales'        => [self::ADMIN],
    ];

    // Roles que cada rol puede asignar al crear o modificar usuarios.
    private const ROLES_ASIGNABLES = [
        self::ADMIN    => [self::EMPLEADO, self::CLIENTE],
        self::EMPLEADO => [self::CLIENTE],
    ];

    public static function puede(?string $rol, string $permiso): bool
    {
        return $rol !== null && in_array($rol, self::MAPA[$permiso] ?? [], true);
    }

    /** @return string[] */
    public static function rolesAsignables(string $rol): array
    {
        return self::ROLES_ASIGNABLES[$rol] ?? [];
    }

    /** Roles con acceso a datos internos (costos, productos inactivos). */
    public static function esPersonal(string $rol): bool
    {
        return $rol === self::ADMIN || $rol === self::EMPLEADO;
    }
}
