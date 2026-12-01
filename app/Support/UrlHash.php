<?php

namespace App\Support;

class UrlHash
{
    private static function secret(): string
    {
        $key = (string) config('app.key', 'pharmacore-erp-hmac-fallback-key');
        return hash('sha256', 'pharmacore-url-hash:' . $key, true);
    }

    /**
     * Codifica un ID entero en un token opaco firmado con HMAC-SHA256 (anti-IDOR / anti-enumeración).
     */
    public static function encode(int $id, string $scope = 'default'): string
    {
        $payload = $scope . ':' . $id;
        $sig = substr(hash_hmac('sha256', $payload, static::secret(), true), 0, 10);
        $raw = $sig . pack('N', $id);
        return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
    }

    /**
     * Decodifica y verifica la firma HMAC de un token opaco.
     * Rechaza números planos (ej. "1", "2") o tokens alterados devolviendo null.
     */
    public static function decode(string $token, string $scope = 'default'): ?int
    {
        // Rechazar explícitamente cualquier ID numérico plano para impedir enumeración
        if ($token === '' || ctype_digit($token)) {
            return null;
        }

        $b64 = strtr($token, '-_', '+/');
        $pad = strlen($b64) % 4;
        if ($pad > 0) {
            $b64 .= str_repeat('=', 4 - $pad);
        }

        $raw = base64_decode($b64, true);
        if ($raw === false || strlen($raw) !== 14) {
            return null;
        }

        $sig = substr($raw, 0, 10);
        $unpacked = unpack('Nid', substr($raw, 10, 4));
        if (!$unpacked || !isset($unpacked['id'])) {
            return null;
        }

        $id = (int) $unpacked['id'];
        $expectedSig = substr(hash_hmac('sha256', $scope . ':' . $id, static::secret(), true), 0, 10);

        if (!hash_equals($expectedSig, $sig)) {
            return null;
        }

        return $id;
    }
}
