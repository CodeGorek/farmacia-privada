<?php

namespace App\Models;

use App\Models\Concerns\HasHashedRouteKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SolicitudBodega extends Model
{
    use HasHashedRouteKey;

    protected $table = 'solicitudes_bodega';

    protected $fillable = [
        'folio',
        'vendedor_id',
        'bodeguero_id',
        'medicamento_id',
        'lote_id',
        'cantidad_solicitada',
        'cantidad_despachada',
        'estado',
        'observacion_vendedor',
        'observacion_bodeguero',
        'firma_digital_bodeguero',
        'hash_integridad',
        'despachada_at',
        'recibida_vitrina_at',
    ];

    protected $casts = [
        'cantidad_solicitada' => 'integer',
        'cantidad_despachada' => 'integer',
        'despachada_at' => 'datetime',
        'recibida_vitrina_at' => 'datetime',
    ];

    public function vendedor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'vendedor_id');
    }

    public function bodeguero(): BelongsTo
    {
        return $this->belongsTo(User::class, 'bodeguero_id');
    }

    public function medicamento(): BelongsTo
    {
        return $this->belongsTo(Medicamento::class);
    }

    public function lote(): BelongsTo
    {
        return $this->belongsTo(Lote::class);
    }

    public static function generarFolio(): string
    {
        $ultimo = (int) (self::max('id') ?? 0) + 1;
        return 'BOD-' . str_pad((string) $ultimo, 4, '0', STR_PAD_LEFT);
    }
}
