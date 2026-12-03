<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Table extends Model
{
    use Concerns\BelongsToRestaurant;
    use HasFactory;

    // Estados de la mesa
    const STATUS_LIBRE = 'LIBRE';

    const STATUS_OCUPADA = 'OCUPADA';

    const STATUS_RESERVADA = 'RESERVADA';

    const STATUS_CERRADA = 'CERRADA';

    /** Roles que toman pedidos desde una mesa (pantalla de mesas y plano). */
    public const ORDER_TAKER_ROLES = ['SUPERADMIN', 'ADMIN', 'GERENTE', 'ENCARGADO', 'MOZO'];

    protected $fillable = [
        'restaurant_id',
        'sector_id',
        'number',
        'capacity',
        'position_x',
        'position_y',
        'status',
        'current_order_id',
        'current_session_id',
    ];

    protected $casts = [
        'capacity' => 'integer',
        'position_x' => 'integer',
        'position_y' => 'integer',
    ];

    /**
     * Relación: Una mesa pertenece a un restaurante
     *
     * @return BelongsTo<Restaurant, $this>
     */
    public function restaurant(): BelongsTo
    {
        return $this->belongsTo(Restaurant::class);
    }

    /**
     * Relación: Una mesa pertenece a un sector
     *
     * @return BelongsTo<Sector, $this>
     */
    public function sector(): BelongsTo
    {
        return $this->belongsTo(Sector::class);
    }

    /**
     * Relación: Una mesa tiene un pedido actual
     *
     * @return BelongsTo<Order, $this>
     */
    public function currentOrder(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'current_order_id');
    }

    /**
     * Relación: la sesión actual (si existe)
     *
     * @return BelongsTo<TableSession, $this>
     */
    public function currentSession(): BelongsTo
    {
        return $this->belongsTo(TableSession::class, 'current_session_id');
    }

    /**
     * Relación: Una mesa tiene muchos pedidos
     *
     * @return HasMany<Order, $this>
     */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    /**
     * Relación: Una mesa tiene muchas sesiones
     *
     * @return HasMany<TableSession, $this>
     */
    public function sessions(): HasMany
    {
        return $this->hasMany(TableSession::class);
    }

    /**
     * Obtener todos los estados disponibles
     */
    public static function getStatuses(): array
    {
        return [
            self::STATUS_LIBRE,
            self::STATUS_OCUPADA,
            self::STATUS_RESERVADA,
            self::STATUS_CERRADA,
        ];
    }

    /**
     * Nombre para mostrar: "Mesa 12" si es un número, o el nombre tal cual ("Barra 1").
     */
    public function displayName(): string
    {
        $number = trim((string) $this->number);

        return preg_match('/^\d/', $number) ? 'Mesa '.$number : $number;
    }

    /**
     * Parte numérica inicial del número de mesa (para orden 0-9, 10-19, etc.).
     * Ej: "1" -> 1, "1-b" -> 1, "10" -> 10, "11 bis" -> 11.
     */
    public function getNumericSortKey(): int
    {
        $number = trim($this->number ?? '');
        if ($number === '') {
            return 0;
        }
        if (preg_match('/^(\d+)/', $number, $m)) {
            return (int) $m[1];
        }

        return 0;
    }

    const SORT_NUMBER = 'number';

    const SORT_STATUS = 'status';

    const SORT_CAPACITY = 'capacity';

    const SORT_NAME = 'name';

    const SORT_OLDEST = 'oldest';

    const SORT_STAGE = 'stage';

    const SORT_BAR = 'bar';

    const SORT_ROW = 'row';

    /** Alto de una franja del plano para agrupar mesas por fila (px). */
    const ROW_BAND = 100;

    /**
     * Criterios de orden que puede elegir el usuario (web y app usan los mismos).
     *
     * @return array<string, string>
     */
    public static function sortOptions(): array
    {
        return [
            self::SORT_NUMBER => 'Número de mesa',
            self::SORT_NAME => 'Nombre (A-Z)',
            self::SORT_STATUS => 'Ocupadas primero',
            self::SORT_OLDEST => 'Más tiempo ocupada',
            self::SORT_CAPACITY => 'Capacidad (mayor primero)',
            self::SORT_STAGE => 'Más cerca del escenario',
            self::SORT_BAR => 'Más cerca de la barra',
            self::SORT_ROW => 'Recorrido del plano (arriba → abajo)',
        ];
    }

    public static function normalizeSort(?string $sort): string
    {
        return array_key_exists((string) $sort, self::sortOptions()) ? (string) $sort : self::SORT_NUMBER;
    }

    /**
     * Referencias espaciales del plano por sector: posición del escenario y de cada barra.
     * Las mesas usan su sector para ubicarse respecto de ellas.
     *
     * @param  iterable<Sector>  $sectores  sectores del restaurante, incluidos los subsectores (barras)
     * @return array<int, array{escenario: array{0: int, 1: int}|null, barras: list<array{0: int, 1: int}>}>
     */
    public static function referenciasPorSector(iterable $sectores): array
    {
        $referencias = [];
        $todos = collect($sectores);

        foreach ($todos as $sector) {
            if ($sector->type === Sector::TYPE_SUBSECTOR) {
                continue;
            }

            $stage = $sector->layout_config['fixtures']['stage'] ?? null;

            $barras = $todos
                ->where('parent_id', $sector->id)
                ->where('type', Sector::TYPE_SUBSECTOR)
                ->where('is_active', true)
                ->map(fn (Sector $barra) => isset($barra->layout_config['x'], $barra->layout_config['y'])
                    ? [(int) $barra->layout_config['x'], (int) $barra->layout_config['y']]
                    : null)
                ->filter()
                ->values()
                ->all();

            $referencias[$sector->id] = [
                'escenario' => $stage ? [(int) $stage['x'], (int) $stage['y']] : null,
                'barras' => $barras,
            ];
        }

        return $referencias;
    }

    /**
     * Ordena mesas según el criterio elegido. El desempate siempre es el número
     * en orden natural (1, 2, 10 — no 1, 10, 2), igual en web y en la app.
     *
     * $referencias viene de referenciasPorSector(). Sin posición (mesa o sector sin plano),
     * la mesa va al final por número, así que los criterios de plano nunca rompen la lista.
     *
     * @param  array<int, array{escenario: array{0: int, 1: int}|null, barras: list<array{0: int, 1: int}>}>  $referencias
     */
    public static function sortCollection($tables, ?string $sort = null, array $referencias = [])
    {
        $sort = self::normalizeSort($sort);
        $statusRank = [self::STATUS_OCUPADA => 0, self::STATUS_RESERVADA => 1, self::STATUS_LIBRE => 2, self::STATUS_CERRADA => 3];

        return $tables->sortBy(function (Table $table) use ($sort, $statusRank, $referencias) {
            $natural = [$table->getNumericSortKey(), $table->number];
            $ref = $referencias[$table->sector_id] ?? ['escenario' => null, 'barras' => []];
            $tienePosicion = $table->position_x !== null && $table->position_y !== null;

            return match ($sort) {
                self::SORT_STATUS => [$statusRank[$table->status] ?? 9, ...$natural],
                self::SORT_CAPACITY => [-1 * (int) $table->capacity, ...$natural],
                // Nombre en texto ("Barra" antes que "Mesa"), y dentro de cada texto, número natural.
                self::SORT_NAME => [
                    mb_strtolower(trim((string) preg_replace('/\d.*$/', '', $table->displayName()))),
                    ...$natural,
                ],
                // Las ocupadas arrancan primero, la más antigua arriba; las libres van al final por número.
                self::SORT_OLDEST => [
                    $table->currentSession?->started_at ? 0 : 1,
                    $table->currentSession?->started_at?->getTimestamp() ?? 0,
                    ...$natural,
                ],
                // Más cerca del escenario: la distancia al centro del escenario.
                self::SORT_STAGE => $tienePosicion && $ref['escenario']
                    ? [0, (int) round(hypot($table->position_x - $ref['escenario'][0], $table->position_y - $ref['escenario'][1])), ...$natural]
                    : [1, 0, ...$natural],
                // Más cerca de la barra: la distancia a la barra más próxima de su sector.
                self::SORT_BAR => $tienePosicion && $ref['barras'] !== []
                    ? [0, (int) round(min(array_map(fn (array $b) => hypot($table->position_x - $b[0], $table->position_y - $b[1]), $ref['barras']))), ...$natural]
                    : [1, 0, ...$natural],
                // Recorrido: franjas de arriba hacia abajo y, dentro de cada franja, de izquierda a derecha.
                self::SORT_ROW => $tienePosicion
                    ? [0, intdiv((int) $table->position_y, self::ROW_BAND), (int) $table->position_x, ...$natural]
                    : [1, 0, 0, ...$natural],
                default => $natural,
            };
        })->values();
    }

    /**
     * Ordenar una colección de mesas por grupos numéricos (0-9, 10-19, …) y luego por número completo.
     */
    public static function sortByNumericGroup($tables)
    {
        return self::sortCollection($tables, self::SORT_NUMBER);
    }
}
