<?php

namespace App\Support;

/**
 * Enlaces "click to chat" de WhatsApp (wa.me). No usa la API de Meta: abre
 * WhatsApp (app o Web) en la PC de la caja con el mensaje escrito, y el
 * cajero solo pulsa "Enviar".
 */
class WhatsApp
{
    /**
     * Normaliza un teléfono al formato internacional sin "+".
     * Los números dominicanos de 10 dígitos (809/829/849) reciben el código 1.
     * Devuelve null si no parece un teléfono válido.
     */
    public static function phone(?string $raw): ?string
    {
        $digits = preg_replace('/\D/', '', (string) $raw);

        if (strlen($digits) === 10 && preg_match('/^(809|829|849)/', $digits)) {
            return '1' . $digits;
        }

        return strlen($digits) >= 11 && strlen($digits) <= 15 ? $digits : null;
    }

    /** Sin teléfono, WhatsApp deja elegir el contacto. */
    public static function link(?string $phone, string $text): string
    {
        return 'https://wa.me/' . (self::phone($phone) ?? '') . '?text=' . rawurlencode($text);
    }
}
