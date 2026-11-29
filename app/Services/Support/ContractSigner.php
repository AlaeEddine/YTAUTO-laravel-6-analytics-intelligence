<?php

namespace App\Services\Support;

use InvalidArgumentException;

/**
 * Signature HMAC additive du contrat L6 : sha256=<hex> calcule sur
 * `timestamp . "." . corps_json_brut`. Le corps n'est jamais modifie.
 */
class ContractSigner
{
    public const TIMESTAMP_HEADER = 'X-L6-Timestamp';
    public const SIGNATURE_HEADER = 'X-L6-Signature';

    /** @return array{timestamp: string, signature: string} */
    public function sign(string $body, string $secret, ?string $timestamp = null): array
    {
        if ($secret === '') {
            throw new InvalidArgumentException('[L6] Signature impossible : secret non configure.');
        }

        $timestamp ??= now()->toIso8601String();

        return [
            'timestamp' => $timestamp,
            'signature' => 'sha256='.hash_hmac('sha256', $timestamp.'.'.$body, $secret),
        ];
    }

    /** @param array<string, string|null> $headers */
    public function verify(array $headers, string $body, string $secret, int $ttlSeconds): void
    {
        $timestamp = trim((string) ($headers[self::TIMESTAMP_HEADER] ?? ''));
        $signature = trim((string) ($headers[self::SIGNATURE_HEADER] ?? ''));

        if ($timestamp === '' || $signature === '') {
            throw new InvalidArgumentException('[L6] Signature L2 absente.');
        }

        $time = strtotime($timestamp);
        if ($time === false || abs(time() - $time) > $ttlSeconds) {
            throw new InvalidArgumentException('[L6] Horodatage de signature hors fenetre autorisee.');
        }

        $expected = 'sha256='.hash_hmac('sha256', $timestamp.'.'.$body, $secret);
        if (! hash_equals($expected, $signature)) {
            throw new InvalidArgumentException('[L6] Signature HMAC invalide.');
        }
    }
}
