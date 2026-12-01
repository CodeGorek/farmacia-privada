<?php

namespace App\Models\Concerns;

use App\Models\AuditoriaSistema;
use App\Support\UrlHash;

trait HasHashedRouteKey
{
    public function getRouteKey(): string
    {
        return UrlHash::encode((int) $this->getKey(), static::class);
    }

    public function resolveRouteBinding($value, $field = null)
    {
        if ($field !== null && $field !== $this->getKeyName()) {
            return parent::resolveRouteBinding($value, $field);
        }

        $id = UrlHash::decode((string) $value, static::class);
        if ($id === null) {
            AuditoriaSistema::registrar(
                'URL_ALTERADA_404',
                'Seguridad Anti-IDOR',
                "Intento de acceso con identificador manipulado o numérico plano en URL: " . (request() ? request()->fullUrl() : (string) $value)
            );
            abort(404);
        }

        return $this->where($this->getKeyName(), $id)->firstOrFail();
    }
}
