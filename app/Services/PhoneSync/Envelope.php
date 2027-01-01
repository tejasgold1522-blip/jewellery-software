<?php

namespace App\Services\PhoneSync;

use RuntimeException;

/** AES-256-GCM messages between phone and PC, so nothing readable travels over the shop Wi-Fi. */
class Envelope
{
    public static function seal(array $data, string $key, string $context): array
    {
        $iv = random_bytes(12);
        $ct = openssl_encrypt(json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR),
            'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag, $context, 16);

        return ['iv' => base64_encode($iv), 'ct' => base64_encode($ct . $tag)];
    }

    /** Throws unless the message was made with the same key for the same purpose. */
    public static function open(string $iv, string $ct, string $key, string $context): array
    {
        $iv = base64_decode($iv, true);
        $raw = base64_decode($ct, true);
        if ($iv === false || $raw === false || strlen($iv) !== 12 || strlen($raw) < 17) {
            throw new RuntimeException('Unreadable message.');
        }
        $plain = openssl_decrypt(substr($raw, 0, -16), 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, substr($raw, -16), $context);
        $data = $plain === false ? null : json_decode($plain, true);
        if (!is_array($data)) {
            throw new RuntimeException('Unreadable message.');
        }

        return $data;
    }

    public static function pairingKey(string $code, string $phoneUuid): string
    {
        return hash_pbkdf2('sha256', self::cleanCode($code), 'jewelerp-pair:' . $phoneUuid, 100000, 32, true);
    }

    public static function cleanCode(string $code): string
    {
        return preg_replace('/[^A-Z0-9]/', '', strtoupper($code));
    }
}
