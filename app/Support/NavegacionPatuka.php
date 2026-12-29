<?php

namespace App\Support;

use App\Models\User;
use App\Services\ModuleLicenseService;
use App\Services\PermissionService;
use App\Services\Tareas\TareasService;
use Illuminate\Support\Facades\Route;

/**
 * Qué es cada item del menú de Patuka, en palabras simples.
 * El menú y la página «¿Dónde está todo?» leen de acá: si agregás un item al menú, agregalo también.
 */
final class NavegacionPatuka
{
    /** Grupos del menú y de la página de ayuda, en el orden en que se muestran. */
    public const GRUPOS = [
        'Hoy' => 'Lo que hay que hacer ahora.',
        'Espacio cultural' => 'Talleres, actividades, shows y personas que dan o toman clases.',
        'Comunidad' => 'Contactos, formularios, mensajes y comunicaciones.',
        'Feria' => 'Emprendedores, mercadería y ventas de la feria.',
        'Barra' => 'Mesas, pedidos, caja y la carta del bar.',
        'Administración' => 'Dinero, reportes, cuentas y configuración.',
    ];

    /** route => [grupo, nombre visible, descripción] */
    public const ITEMS = [
        'dashboard' => ['Hoy', 'Inicio', 'Lo que hay que hacer hoy y los números de la semana.'],
        'tareas.index' => ['Hoy', 'Tareas', 'Lo que cada sector tiene que hacer hoy: marcar hecho o no hecho.'],
        'agenda.index' => ['Espacio cultural', 'Actividades recurrentes', 'Actividades que se repiten cada semana, con su horario y sede.'],
        'workshops.index' => ['Espacio cultural', 'Talleres', 'Talleres con inscripciones, clases, asistencia y cuánto le queda al espacio.'],
        'events.index' => ['Espacio cultural', 'Eventos y shows', 'Shows y fiestas: fecha, ventas de cada puesto y tareas del evento.'],
        'recurring-activities.index' => ['Espacio cultural', 'Actividades fijas', 'Actividades semanales sin inscripción (ensayos, clases abiertas).'],
        'contacts.index' => ['Comunidad', 'Contactos', 'Personas de la comunidad: alumnos, docentes y emprendedores.'],
        'forms.index' => ['Comunidad', 'Formularios', 'Formularios para inscripciones o encuestas que completa la gente.'],
        'campaigns.index' => ['Comunidad', 'Comunicaciones', 'Mensajes a muchos contactos a la vez, por mail o WhatsApp.'],
        'guide.index' => ['Comunidad', 'Guía de comunicación', 'Cómo organizar y escribir las comunicaciones de la escuela.'],
        'design.index' => ['Comunidad', 'Diseño', 'Piezas gráficas para redes, afiches y placas.'],
        'messages.index' => ['Comunidad', 'Mensajes', 'Mensajes internos entre el equipo.'],
        'market.entrepreneurs.index' => ['Feria', 'Emprendedores', 'Las personas que venden en la feria y sus datos de contacto.'],
        'market.products.index' => ['Feria', 'Productos y stock', 'Todo el stock en un lugar: del espacio, del bar y de emprendedores.'],
        'market.consignments.index' => ['Feria', 'Consignaciones', 'Mercadería que un emprendedor deja a consignación y lo que se vendió.'],
        'market.cycles.index' => ['Feria', 'Ciclos de pedidos', 'Pedidos agrupados por ciclo: qué pide cada emprendedor.'],
        'tables.index' => ['Barra', 'Mesas', 'Mesas del salón y en qué estado está cada una.'],
        'orders.index' => ['Barra', 'Pedidos', 'Pedidos abiertos de mesa y de barra.'],
        'cash-register.index' => ['Barra', 'Caja', 'Apertura y cierre de caja, y los cobros del día.'],
        'products.index' => ['Barra', 'Carta', 'Productos y recetas que se venden en la barra.'],
        'special-menus.index' => ['Barra', 'Menús especiales', 'Combinaciones de varios productos a precio fijo.'],
        'categories.index' => ['Barra', 'Categorías de la carta', 'Los grupos de la carta: bebidas, comidas, etc.'],
        'discount-types.index' => ['Barra', 'Descuentos', 'Tipos de descuento que se pueden aplicar al cobrar.'],
        'stock.mozo-insumos.create' => ['Barra', 'Insumos', 'Cargar la entrada de insumos que llegaron a la barra.'],
        'stock.index' => ['Barra', 'Stock', 'Stock del bar y sus movimientos (entradas, salidas, ajustes).'],
        'stock.reset.index' => ['Barra', 'Puesta a punto', 'Contar todo el stock real y ajustarlo de una vez.'],
        'sectors.index' => ['Barra', 'Salones y zonas', 'Los salones y zonas del local donde están las mesas.'],
        'finance.index' => ['Administración', 'Finanzas de actividades', 'Cuánto entra y cuánto sale de cada taller o evento.'],
        'fixed-expenses.index' => ['Administración', 'Gastos fijos', 'Gastos que se repiten todos los meses: luz, alquiler, sueldos.'],
        'reports.index' => ['Administración', 'Reportes', 'Informes de ventas, stock y cumplimiento.'],
        'documents.index' => ['Administración', 'Documentos', 'Archivos de la organización: contratos, actas, comprobantes.'],
        'users.index' => ['Administración', 'Usuarios y roles', 'Las cuentas que entran al sistema y qué puede hacer cada una.'],
        'organization.show' => ['Administración', 'Organización y miembros', 'Datos de la organización y quiénes son sus miembros.'],
        'branches.index' => ['Administración', 'Sedes', 'Las sedes o locales de la organización.'],
        'configuration.index' => ['Administración', 'Configuración y web', 'Datos de la web, cobros y avisos automáticos.'],
        'module-usage.index' => ['Administración', 'Monitor de módulos', 'Qué módulos se usan y cuáles no.'],
        'manual' => ['Administración', 'Manual de uso', 'Explicación de cada pantalla, paso a paso.'],
        'mapa.index' => ['Hoy', '¿Dónde está todo?', 'Mapa de todo el sistema y cómo llegar a cada cosa.'],
    ];

    /** Permiso que hace falta para abrir cada pantalla (sin entrada: alcanza con el módulo y el rol de la ruta). */
    private const PERMISOS = [
        'dashboard' => 'dashboard.view', 'agenda.index' => 'agenda.view', 'workshops.index' => 'workshops.view',
        'workshops.rentabilidad' => 'finance.view', 'events.index' => 'events.view', 'recurring-activities.index' => 'recurring-activities.view',
        'contacts.index' => 'contacts.view', 'forms.index' => 'contacts.view', 'campaigns.index' => 'contacts.campaign',
        'design.index' => 'design.view', 'market.entrepreneurs.index' => 'market.view', 'market.products.index' => 'market.view',
        'market.consignments.index' => 'market.view', 'market.cycles.index' => 'market.view',
        'tables.index' => 'tables.view', 'orders.index' => 'orders.view', 'cash-register.index' => 'cash-register.view',
        'products.index' => 'products.view', 'special-menus.index' => 'products.view', 'categories.index' => 'categories.view',
        'discount-types.index' => 'discount-types.view', 'stock.mozo-insumos.create' => 'stock_mozo.create',
        'stock.index' => 'stock.view', 'stock.reset.index' => 'stock.view', 'sectors.index' => 'sectors.view',
        'finance.index' => 'finance.view', 'fixed-expenses.index' => 'fixed-expenses.view', 'reports.index' => 'reports.view',
        'documents.index' => 'documents.view', 'users.index' => 'users.view', 'configuration.index' => 'configuration.view',
    ];

    /** La cuenta puede abrir la pantalla: módulo contratado, permiso y rol exigido por la ruta. */
    public static function puedeAbrir(User $user, string $ruta): bool
    {
        if (isset(self::PERMISOS[$ruta]) && ! app(PermissionService::class)->allowed($user, self::PERMISOS[$ruta])) {
            return false;
        }
        $licencias = app(ModuleLicenseService::class);
        $modulo = $licencias->moduleForWebRoute($ruta);
        if ($modulo !== null && ! $licencias->enabledForUser($user, $modulo)) {
            return false;
        }
        if (str_starts_with($ruta, 'tareas.')) {
            $tareas = app(TareasService::class);

            return $ruta === 'tareas.configurar' ? $tareas->puedeAdministrar($user) : $tareas->visibleEnMenu($user);
        }
        if ($user->isSuperAdmin()) {
            return true;
        }
        foreach (Route::getRoutes()->getByName($ruta)?->gatherMiddleware() ?? [] as $middleware) {
            if (is_string($middleware) && str_starts_with($middleware, 'role:')
                && ! in_array($user->role, explode(',', substr($middleware, 5)), true)) {
                return false;
            }
        }

        return true;
    }

    /** Tareas comunes y dónde se hacen. */
    public const TAREAS = [
        ['pregunta' => 'Cargar un producto de la feria', 'ruta' => 'market.products.index', 'donde' => 'Productos y stock → Nuevo producto'],
        ['pregunta' => 'Sumar stock de un producto del bar', 'ruta' => 'market.products.index', 'donde' => 'Productos y stock → fila del producto → Registrar'],
        ['pregunta' => 'Pasar lista de una clase', 'ruta' => 'workshops.index', 'donde' => 'Talleres → el taller → Clases'],
        ['pregunta' => 'Ver cuánto le queda al espacio por taller', 'ruta' => 'workshops.rentabilidad', 'donde' => 'Talleres → Rentabilidad'],
        ['pregunta' => 'Registrar lo que se consumió en un taller', 'ruta' => 'workshops.index', 'donde' => 'Talleres → el taller → Consumo del espacio'],
        ['pregunta' => 'Marcar una tarea como hecha', 'ruta' => 'tareas.index', 'donde' => 'Tareas → Hecha, o No hecha con motivo'],
        ['pregunta' => 'Cargar una tarea de un evento', 'ruta' => 'tareas.index', 'donde' => 'Tareas → Nueva tarea (si creaste el evento o sos admin)'],
        ['pregunta' => 'Crear un sector o asignar responsables', 'ruta' => 'tareas.configurar', 'donde' => 'Tareas → Sectores y tareas fijas (solo admin)'],
        ['pregunta' => 'Cobrar una venta de la barra', 'ruta' => 'cash-register.index', 'donde' => 'Caja, o Pedidos si es de mesa'],
        ['pregunta' => 'Dar de alta a una persona', 'ruta' => 'contacts.index', 'donde' => 'Contactos → Nuevo'],
    ];

    public static function descripcion(string $ruta): string
    {
        return self::ITEMS[$ruta][2] ?? '';
    }

    public static function nombre(string $ruta, string $respaldo = ''): string
    {
        return self::ITEMS[$ruta][1] ?? $respaldo;
    }

    /**
     * Con usuario, sólo las pantallas que puede abrir (y sin los grupos que quedan vacíos).
     *
     * @return array<string, list<array{ruta: string, nombre: string, descripcion: string}>>
     */
    public static function porGrupo(?User $user = null): array
    {
        $out = [];
        foreach (array_keys(self::GRUPOS) as $grupo) {
            $out[$grupo] = [];
        }
        foreach (self::ITEMS as $ruta => [$grupo, $nombre, $desc]) {
            if ($user !== null && ! self::puedeAbrir($user, $ruta)) {
                continue;
            }
            $out[$grupo][] = ['ruta' => $ruta, 'nombre' => $nombre, 'descripcion' => $desc];
        }

        return $user === null ? $out : array_filter($out);
    }
}
