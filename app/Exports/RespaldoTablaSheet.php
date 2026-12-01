<?php

namespace App\Exports;

use App\Services\Respaldo\PuestaACeroRestaurante;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Schema;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithTitle;

class RespaldoTablaSheet implements FromQuery, WithHeadings, WithTitle
{
    public function __construct(protected string $tabla, protected int $restaurantId) {}

    public function title(): string
    {
        return mb_substr($this->tabla, 0, 31);
    }

    public function headings(): array
    {
        return Schema::getColumnListing($this->tabla);
    }

    public function query(): Builder
    {
        $columnas = Schema::getColumnListing($this->tabla);

        // Ordenado por la primera columna (suele ser el id) para poder leer en tandas.
        return PuestaACeroRestaurante::filas($this->tabla, $this->restaurantId)->orderBy($columnas[0]);
    }
}
