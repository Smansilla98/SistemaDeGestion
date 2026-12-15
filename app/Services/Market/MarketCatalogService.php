<?php

declare(strict_types=1);

namespace App\Services\Market;

use App\Models\Contact;
use App\Models\Entrepreneur;
use App\Models\EntrepreneurGroup;
use App\Models\MarketProduct;
use App\Services\Finance\ActivityFinanceService;
use Illuminate\Validation\Rule;

/**
 * Altas y cambios de emprendedores y productos del mercado. Lo usan la web y la API:
 * mismas reglas de validación, misma normalización (marca, precio en centavos) y mismo alcance por organización.
 */
final class MarketCatalogService
{
    /** @return array<string, list<mixed>> */
    public static function entrepreneurRules(int $org): array
    {
        return [
            'business_name' => ['required', 'string', 'max:255'], 'description' => ['nullable', 'string', 'max:5000'],
            'contact_id' => ['nullable', 'integer', Rule::exists('contacts', 'id')->where('restaurant_id', $org)],
            'payment_alias' => ['nullable', 'string', 'max:60'], 'is_active' => ['nullable', 'boolean'],
            'brand_tagline' => ['nullable', 'string', 'max:255'], 'brand_colors' => ['nullable', 'string', 'max:255'],
            'brand_font_primary' => ['nullable', 'string', 'max:80'], 'brand_font_secondary' => ['nullable', 'string', 'max:80'],
            'brand_values' => ['nullable', 'string', 'max:2000'], 'brand_usage' => ['nullable', 'string', 'max:3000'],
            'group_ids' => ['nullable', 'array'], 'group_ids.*' => ['integer'],
        ];
    }

    /**
     * Datos validados del formulario → columnas del emprendedor (la marca va en un JSON, los colores normalizados a #RRGGBB).
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function entrepreneurFields(array $data, bool $isActive): array
    {
        $colors = collect(preg_split('/[\s,;]+/', (string) ($data['brand_colors'] ?? '')) ?: [])
            ->map(fn ($c) => '#'.ltrim(trim((string) $c), '#'))->filter(fn ($c) => preg_match('/^#[0-9a-fA-F]{6}$/', $c))->values()->all();

        return [
            'business_name' => $data['business_name'], 'description' => $data['description'] ?? null,
            'contact_id' => $data['contact_id'] ?? null, 'payment_alias' => $data['payment_alias'] ?? null,
            'is_active' => $isActive,
            'brand' => ['tagline' => $data['brand_tagline'] ?? null, 'colors' => $colors, 'font_primary' => $data['brand_font_primary'] ?? null,
                'font_secondary' => $data['brand_font_secondary'] ?? null, 'values' => $data['brand_values'] ?? null, 'usage' => $data['brand_usage'] ?? null],
        ];
    }

    /**
     * Alta: sin contacto elegido se crea uno de tipo EMPRENDEDOR; la cuenta vinculada sale del contacto.
     *
     * @param  array<string, mixed>  $fields  salida de entrepreneurFields()
     * @param  array<int, mixed>  $groupIds
     */
    public function createEntrepreneur(int $org, array $fields, array $groupIds): Entrepreneur
    {
        if (empty($fields['contact_id'])) {
            $fields['contact_id'] = Contact::query()->create(['restaurant_id' => $org, 'kind' => 'EMPRENDEDOR', 'name' => $fields['business_name']])->id;
        }
        $fields['user_id'] = Contact::query()->whereKey($fields['contact_id'])->value('user_id');
        $entrepreneur = Entrepreneur::query()->create($fields + ['restaurant_id' => $org]);
        $entrepreneur->groups()->sync($this->groupIds($org, $groupIds));

        return $entrepreneur;
    }

    /**
     * @param  array<string, mixed>  $fields  salida de entrepreneurFields()
     * @param  array<int, mixed>  $groupIds
     */
    public function updateEntrepreneur(Entrepreneur $entrepreneur, array $fields, array $groupIds): Entrepreneur
    {
        if (! empty($fields['contact_id'])) {
            $fields['user_id'] = Contact::query()->whereKey($fields['contact_id'])->value('user_id');
        }
        $entrepreneur->update($fields);
        $entrepreneur->groups()->sync($this->groupIds((int) $entrepreneur->restaurant_id, $groupIds));

        return $entrepreneur;
    }

    /**
     * Sólo grupos de la organización (los ajenos se ignoran).
     *
     * @param  array<int, mixed>  $ids
     * @return list<int>
     */
    public function groupIds(int $org, array $ids): array
    {
        return EntrepreneurGroup::query()->where('restaurant_id', $org)->whereIn('id', $ids)->pluck('id')->map(fn ($id) => (int) $id)->values()->all();
    }

    /** @return array<string, list<mixed>> */
    public static function productRules(int $org, bool $forUpdate = false): array
    {
        $rules = [
            'name' => ['required', 'string', 'max:255'], 'category' => ['nullable', 'string', 'max:60'], 'unit' => ['required', 'string', 'max:20'],
            'price' => ['required', 'string', 'max:20'], 'min_stock' => ['nullable', 'numeric', 'min:0'],
        ];

        return $forUpdate
            ? $rules + ['is_active' => ['nullable', 'boolean']]
            : $rules + ['entrepreneur_id' => ['nullable', 'integer', Rule::exists('entrepreneurs', 'id')->where('restaurant_id', $org)]];
    }

    /** @param  array<string, mixed>  $data */
    public function createProduct(int $org, array $data): MarketProduct
    {
        return MarketProduct::query()->create([
            'restaurant_id' => $org, 'entrepreneur_id' => $data['entrepreneur_id'] ?? null, 'name' => $data['name'],
            'category' => $data['category'] ?? null, 'unit' => $data['unit'], 'price_cents' => ActivityFinanceService::toCents($data['price']),
            'min_stock' => $data['min_stock'] ?? null, 'is_active' => true,
        ]);
    }

    /** @param  array<string, mixed>  $data */
    public function updateProduct(MarketProduct $product, array $data, bool $isActive): MarketProduct
    {
        $product->update(['name' => $data['name'], 'category' => $data['category'] ?? null, 'unit' => $data['unit'],
            'price_cents' => ActivityFinanceService::toCents($data['price']), 'min_stock' => $data['min_stock'] ?? null, 'is_active' => $isActive]);

        return $product;
    }

    /** @return array<string, list<mixed>> */
    public static function movementRules(): array
    {
        return [
            'type' => ['required', Rule::in(['INGRESO', 'VENTA', 'AJUSTE_MAS', 'AJUSTE_MENOS'])],
            'quantity' => ['required', 'numeric', 'gt:0', 'max:1000000'], 'note' => ['nullable', 'string', 'max:255'],
        ];
    }
}
