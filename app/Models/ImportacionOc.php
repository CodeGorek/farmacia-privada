<?php

namespace App\Models;

use App\Models\Concerns\HasHashedRouteKey;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ImportacionOc extends Model
{
    use HasFactory, HasHashedRouteKey;

    protected $table = 'importaciones_oc';

    protected $fillable = [
        'folio_importacion',
        'proveedor',
        'archivo_nombre',
        'items_json',
        'total_items',
        'total_unidades',
        'total_neto',
        'estado_revision',
        'creado_por_id',
        'operador_id',
        'operador_revisado_at',
        'supervisor_id',
        'supervisor_aprobado_at',
        'observaciones',
    ];

    protected $casts = [
        'items_json' => 'array',
        'total_items' => 'integer',
        'total_unidades' => 'integer',
        'total_neto' => 'decimal:2',
        'operador_revisado_at' => 'datetime',
        'supervisor_aprobado_at' => 'datetime',
    ];

    public function creador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creado_por_id');
    }

    public function operador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'operador_id');
    }

    public function supervisor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'supervisor_id');
    }
}
