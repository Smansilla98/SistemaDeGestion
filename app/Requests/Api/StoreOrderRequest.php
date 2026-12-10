<?php

declare(strict_types=1);

namespace App\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * La columna orders.idempotency_key es CHAR(26) (ULID). Si la app manda una clave más larga
     * (p. ej. UUID) o sólo el header Idempotency-Key, se deriva una clave estable de 26 caracteres:
     * el mismo reintento siempre cae en el mismo pedido.
     */
    protected function prepareForValidation(): void
    {
        $clave = trim((string) ($this->input('idempotency_key') ?: $this->header('Idempotency-Key', '')));
        if ($clave === '' || strlen($clave) > 64) {
            return;
        }

        $this->merge(['idempotency_key' => strlen($clave) > 26 ? substr(hash('sha256', $clave), 0, 26) : $clave]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $restaurantId = (int) $this->user()?->restaurant_id;

        return [
            'table_id' => [
                'nullable',
                'integer',
                Rule::exists('tables', 'id')->where(fn ($q) => $q->where('restaurant_id', $restaurantId)),
            ],
            'subsector_item_id' => 'nullable|integer|exists:subsector_items,id',
            'observations' => 'nullable|string|max:5000',
            'customer_name' => 'nullable|string|max:255',
            'idempotency_key' => 'nullable|string|max:64',
            'ensure_table_occupied' => 'nullable|boolean',
            'send_to_kitchen' => 'nullable|boolean',
            'items' => 'nullable|array|min:1',
            'items.*.product_id' => 'required_with:items|integer|exists:products,id',
            'items.*.variant_id' => 'nullable|integer',
            'items.*.quantity' => 'required_with:items|integer|min:1',
            'items.*.observations' => 'nullable|string|max:500',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v) {
            $tableId = $this->input('table_id');
            $subsector = $this->input('subsector_item_id');
            $customer = trim((string) ($this->input('customer_name') ?? ''));

            if (empty($tableId) && empty($subsector) && $customer === '') {
                $v->errors()->add(
                    'customer_name',
                    'El nombre del cliente es obligatorio cuando el pedido no tiene mesa.'
                );
            }
        });
    }
}
