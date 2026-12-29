<?php

declare(strict_types=1);

namespace App\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;

class UpdateOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            // Estado, descuento y total no se editan acá: cambian por /transition, /discount, /items y /payments.
            'observations' => 'nullable|string|max:5000',
            'customer_name' => 'nullable|string|max:255',
            // Control de concurrencia: si viene, la escritura falla (409) cuando otro lo cambió antes.
            'lock_version' => 'nullable|integer|min:0',
        ];
    }
}
