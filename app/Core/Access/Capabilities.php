<?php

declare(strict_types=1);

namespace App\Core\Access;

use App\Models\User;
use App\Policies\TablePolicy;
use App\Services\PermissionService;

/**
 * Capacidades del usuario para la API y la app móvil. Es el espejo de lo que la web le permite
 * a cada rol: las mismas listas de roles de las rutas (routes/web.php) y de las policies, y el
 * sistema de permisos configurable (config/permissions.php) para comunidad, talleres y eventos.
 *
 * Si cambia un permiso en la web, cambia acá: el test CapabilitiesTest compara ambos.
 */
final class Capabilities
{
    public const PRODUCTOS_VER = ['SUPERADMIN', 'ADMIN', 'GERENTE', 'ENCARGADO', 'SUPERVISOR', 'MOZO', 'CAJERO', 'COCINA'];

    public const PEDIDOS_VER = ['SUPERADMIN', 'ADMIN', 'GERENTE', 'ENCARGADO', 'MOZO', 'COCINA', 'CAJERO', 'SUPERVISOR'];

    public const PEDIDOS_CREAR = ['SUPERADMIN', 'ADMIN', 'GERENTE', 'ENCARGADO', 'MOZO'];

    /**
     * Operar pedidos desde la app (orders.write): quienes crean pedidos, más CAJERO (venta rápida,
     * cierre y cobro) y COCINA (avanzar los pedidos que tiene en cocina). Mismo criterio que Patuka:
     * la app puede lo mismo que el puesto. Cada acción vuelve a pasar por OrderPolicy, así que un
     * cajero no abre pedidos de mesa ni la cocina toca pedidos fuera de su etapa.
     */
    public const PEDIDOS_OPERAR = [...self::PEDIDOS_CREAR, 'CAJERO', 'COCINA'];

    public const COCINA = ['SUPERADMIN', 'ADMIN', 'COCINA'];

    /** Caja: las rutas de cash-register admiten estos roles (la policy no se aplica en el controlador). */
    public const CAJA = ['SUPERADMIN', 'ADMIN', 'GERENTE', 'ENCARGADO', 'CAJERO', 'MOZO'];

    public const STOCK_VER = ['SUPERADMIN', 'ADMIN', 'GERENTE', 'ENCARGADO', 'CAJERO', 'MOZO'];

    public const STOCK_EDITAR = ['SUPERADMIN', 'ADMIN', 'GERENTE', 'ENCARGADO'];

    /**
     * Clave API => regla. Regla: ['roles' => [...]] o ['perm' => 'modulo.accion'] (PermissionService)
     * o ['todos' => true] para cualquier usuario autenticado.
     *
     * @var array<string, array<string, mixed>>
     */
    private const REGLAS = [
        'auth.me' => ['todos' => true],
        'dashboard.read' => ['todos' => true],

        'products.read' => ['roles' => self::PRODUCTOS_VER],
        'products.write' => ['roles' => ['SUPERADMIN', 'ADMIN', 'GERENTE']],

        'orders.read' => ['roles' => self::PEDIDOS_VER],
        'orders.write' => ['roles' => self::PEDIDOS_OPERAR],

        'tables.read' => ['roles' => TablePolicy::VIEW_ROLES],
        'tables.write' => ['roles' => TablePolicy::UPDATE_ROLES],
        // Cobro de mesa: la web lo autoriza con Gate::authorize('update', $table).
        'tables.pay' => ['roles' => TablePolicy::UPDATE_ROLES],

        'kitchen.read' => ['roles' => self::COCINA],
        'kitchen.write' => ['roles' => self::COCINA],

        'cash.read' => ['roles' => self::CAJA],
        'cash.write' => ['roles' => self::CAJA],

        // La web muestra los medios activos en la sesión de caja a quien opera caja.
        'payment-methods.read' => ['roles' => self::CAJA],
        'payment-methods.write' => ['roles' => ['SUPERADMIN', 'ADMIN', 'GERENTE']],

        'stock.read' => ['roles' => self::STOCK_VER],
        'stock.write' => ['roles' => self::STOCK_EDITAR],
        'stock.reset' => ['roles' => self::STOCK_EDITAR],
        'stock_mozo.create' => ['roles' => ['SUPERADMIN', 'ADMIN', 'GERENTE', 'MOZO']],

        'catalog.read' => ['roles' => ['SUPERADMIN', 'ADMIN']],
        'catalog.write' => ['roles' => ['SUPERADMIN', 'ADMIN']],

        'users.read' => ['roles' => ['SUPERADMIN', 'ADMIN', 'GERENTE']],
        'users.write' => ['roles' => ['SUPERADMIN', 'ADMIN', 'GERENTE']],

        // La matriz de permisos y el alta de cajas son de administración, como sus rutas web (role:ADMIN).
        'permissions.write' => ['roles' => ['SUPERADMIN', 'ADMIN']],
        'cash.registers' => ['roles' => ['SUPERADMIN', 'ADMIN']],

        'reports.read' => ['roles' => ['SUPERADMIN', 'ADMIN', 'GERENTE', 'CAJERO']],
        // Registrar el propio dispositivo (push) es personal: lo hace cualquier usuario.
        'devices.write' => ['todos' => true],

        // Comunidad: configurable desde Admin > Permisos, igual que en la web.
        'contacts.read' => ['perm' => 'contacts.view'],
        'contacts.write' => ['perm' => 'contacts.create'],
        'contacts.update' => ['perm' => 'contacts.update'],
        'contacts.delete' => ['perm' => 'contacts.delete'],
        'clients.read' => ['perm' => 'contacts.view'],
        'clients.write' => ['perm' => 'contacts.create'],
        'events.read' => ['perm' => 'events.view'],
        'events.write' => ['perm' => 'events.create'],
        'expenses.read' => ['perm' => 'fixed-expenses.view'],
        'expenses.write' => ['perm' => 'fixed-expenses.create'],
        'agenda.read' => ['perm' => 'agenda.view'],
        'radio.view' => ['perm' => 'radio.view'],
        // Panel propio del operador de radio (su agenda, equipo, disponibilidad y avisos).
        'radio.panel' => ['perm' => 'radio.panel'],
        'workshops.read' => ['perm' => 'workshops.view'],
        'workshops.attendance' => ['perm' => 'workshops.attendance'],
        'workshops.write' => ['perm' => 'workshops.create'],

        // Paridad web → app de los módulos de organización (mismo permiso que cada acción web).
        'workshops.update' => ['perm' => 'workshops.update'],
        'workshops.delete' => ['perm' => 'workshops.delete'],
        'agenda.write' => ['perm' => 'agenda.create'],
        'documents.read' => ['perm' => 'documents.view'],
        'documents.write' => ['perm' => 'documents.create'],
        'documents.update' => ['perm' => 'documents.update'],
        // Bandeja propia: la web la muestra a cualquier usuario; enviar exige messages.send.
        'messages.read' => ['todos' => true],
        'messages.send' => ['perm' => 'messages.send'],
        'finance.read' => ['perm' => 'finance.view'],
        'finance.write' => ['perm' => 'finance.create'],
        'finance.settle' => ['perm' => 'finance.settle'],
        'contacts.campaign' => ['perm' => 'contacts.campaign'],
        // Rutas web con middleware role:ADMIN (organización, sucursales, impresoras).
        'organization.manage' => ['roles' => ['SUPERADMIN', 'ADMIN']],
        'printers.manage' => ['roles' => ['SUPERADMIN', 'ADMIN']],
        'tutorials.read' => ['todos' => true],

        // Mercado (emprendedores, productos, consignaciones y ciclos): mismos permisos que la web.
        // El rol EMPRENDEDOR tiene alcance personal (lo resuelve el controlador, como en la web).
        'market.read' => ['perm' => 'market.view'],
        'market.create' => ['perm' => 'market.create'],
        'market.update' => ['perm' => 'market.update'],
        'market.settle' => ['perm' => 'market.settle'],

        // Administración de Conur TV (grilla, planilla, operadores, banco de horas y pagos).
        'radio.create' => ['perm' => 'radio.create'],
        'radio.update' => ['perm' => 'radio.update'],
        'radio.delete' => ['perm' => 'radio.delete'],
        'radio.horas' => ['perm' => 'radio.horas'],
        'radio.pagos' => ['perm' => 'radio.pagos'],
        'radio.cuentas' => ['perm' => 'radio.cuentas'],
    ];

    /** Claves que el usuario puede usar, para /auth/me. */
    public static function keysFor(?User $user): array
    {
        if ($user === null) {
            return [];
        }

        return array_values(array_filter(
            array_keys(self::REGLAS),
            fn (string $key) => self::allows($user, $key),
        ));
    }

    /** Verdadero si el usuario cumple la regla de la clave. Clave desconocida: no permitido. */
    public static function allows(?User $user, string $key): bool
    {
        if ($user === null || ! isset(self::REGLAS[$key])) {
            return false;
        }

        $regla = self::REGLAS[$key];

        if (! empty($regla['todos'])) {
            return true;
        }

        if (isset($regla['roles'])) {
            return $user->role === 'SUPERADMIN' || in_array($user->role, $regla['roles'], true);
        }

        if (isset($regla['perm'])) {
            return app(PermissionService::class)->allowed($user, $regla['perm']);
        }

        return false;
    }

    /** Claves conocidas (para tests y documentación). */
    public static function claves(): array
    {
        return array_keys(self::REGLAS);
    }
}
