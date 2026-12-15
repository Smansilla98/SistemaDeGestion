<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Printer extends Model
{
    use HasFactory;

    /** Validación de alta y edición (web y API). */
    public const RULES = [
        'name' => 'required|string|max:255',
        'type' => 'required|in:kitchen,bar,cashier,invoice',
        'driver' => 'required|in:network,usb,file',
        'connection_type' => 'required|in:network,usb,file',
        'ip_address' => 'nullable|ip',
        'port' => 'nullable|integer|min:1|max:65535',
        'path' => 'nullable|string',
        'paper_width' => 'required|in:58,80',
        'auto_print' => 'boolean',
        'is_active' => 'boolean',
    ];

    protected $fillable = [
        'restaurant_id',
        'name',
        'type', // 'kitchen', 'bar', 'cashier', 'invoice'
        'driver', // 'network', 'usb', 'file'
        'connection_type', // 'network', 'usb', 'file'
        'ip_address',
        'port',
        'path', // Para impresoras de archivo
        'is_active',
        'paper_width', // Ancho del papel en mm (58, 80)
        'auto_print', // Imprimir automáticamente
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'auto_print' => 'boolean',
        'port' => 'integer',
        'paper_width' => 'integer',
    ];

    /**
     * Relación con restaurante
     */
    public function restaurant()
    {
        return $this->belongsTo(Restaurant::class);
    }
}
