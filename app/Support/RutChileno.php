<?php

namespace App\Support;

class RutChileno
{
    /**
     * Valida formato y dígito verificador Módulo 11 de un RUT chileno.
     */
    public static function esValido(?string $rut): bool
    {
        if (!$rut) {
            return false;
        }

        $limpio = strtoupper(preg_replace('/[^0-9kK]/', '', $rut));
        if (strlen($limpio) < 7 || strlen($limpio) > 10) {
            return false;
        }

        $cuerpo = substr($limpio, 0, -1);
        $dvIngresado = substr($limpio, -1);

        if (!ctype_digit($cuerpo) || (int) $cuerpo < 100000) {
            return false;
        }

        $suma = 0;
        $multiplo = 2;
        for ($i = strlen($cuerpo) - 1; $i >= 0; $i--) {
            $suma += ((int) $cuerpo[$i]) * $multiplo;
            $multiplo = $multiplo === 7 ? 2 : $multiplo + 1;
        }

        $resto = 11 - ($suma % 11);
        $dvEsperado = match ($resto) {
            11 => '0',
            10 => 'K',
            default => (string) $resto,
        };

        return $dvIngresado === $dvEsperado;
    }
}
