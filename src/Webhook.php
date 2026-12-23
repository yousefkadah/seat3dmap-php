<?php

declare(strict_types=1);

namespace Seat3DMap;

use Seat3DMap\Exceptions\InvalidSignatureException;

/**
 * Verifies webhook deliveries. Every delivery carries
 * `Seat3DMap-Signature: t=<unix seconds>,v1=<hex HMAC-SHA256(secret, "<t>.<raw body>")>`.
 *
 *     $event = Webhook::constructEvent(
 *         file_get_contents('php://input'),
 *         $_SERVER['HTTP_SEAT3DMAP_SIGNATURE'] ?? null,
 *         getenv('SEAT3DMAP_WEBHOOK_SECRET'),
 *     );
 */
final class Webhook
{
    /** The header that carries the signature. */
    public const SIGNATURE_HEADER = 'Seat3DMap-Signature';

    /** Deliveries whose timestamp is further than this from now are rejected. */
    public const DEFAULT_TOLERANCE = 300;

    /**
     * Verifies a delivery and returns it decoded: ['id' => 'whd_...', 'type' => 'booking.created',
     * 'created_at' => ..., 'data' => [...]]. Use 'id' to ignore repeated deliveries.
     *
     * @param string $payload The raw request body, exactly as received (not re-encoded JSON).
     * @param string|list<string>|null $header The Seat3DMap-Signature header; an array (PSR-7
     *                                         getHeader()) is joined.
     * @param int $tolerance Seconds; 0 disables the timestamp check.
     * @param int|null $now Unix seconds, for tests.
     *
     * @return array<string, mixed>
     *
     * @throws InvalidSignatureException
     */
    public static function constructEvent(
        string $payload,
        string|array|null $header,
        #[\SensitiveParameter] string $secret,
        int $tolerance = self::DEFAULT_TOLERANCE,
        ?int $now = null,
    ): array {
        self::verify($payload, $header, $secret, $tolerance, $now);

        try {
            $event = json_decode($payload, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            $event = null;
        }
        if (! \is_array($event)) {
            throw new InvalidSignatureException('payload_invalid', 'The webhook body is not a JSON object.');
        }

        /** @var array<string, mixed> $event */
        return $event;
    }

    /**
     * Throws when the secret is empty, the header is missing or malformed, no v1 signature
     * matches the raw body, or the timestamp is more than $tolerance seconds from now.
     * Signatures are compared in constant time, and every v1 is checked (two are sent while a
     * secret is rotated).
     *
     * @param string|list<string>|null $header
     *
     * @throws InvalidSignatureException
     */
    public static function verify(
        string $payload,
        string|array|null $header,
        #[\SensitiveParameter] string $secret,
        int $tolerance = self::DEFAULT_TOLERANCE,
        ?int $now = null,
    ): void {
        if ($secret === '') {
            throw new InvalidSignatureException('webhook_secret_missing', 'The webhook secret is empty.');
        }
        if (\is_array($header)) {
            $header = implode(',', array_map('strval', $header));
        }
        if ($header === null || trim($header) === '') {
            throw new InvalidSignatureException('signature_missing', 'The '.self::SIGNATURE_HEADER.' header is missing.');
        }

        $timestamp = null;
        $signatures = [];
        foreach (explode(',', $header) as $part) {
            $pair = explode('=', trim($part), 2);
            if (\count($pair) !== 2) {
                continue;
            }
            [$key, $value] = [trim($pair[0]), trim($pair[1])];
            if ($key === 't' && $timestamp === null && preg_match('/^\d{1,12}$/', $value) === 1) {
                $timestamp = (int) $value;
            } elseif ($key === 'v1' && preg_match('/^[0-9a-fA-F]{64}$/', $value) === 1) {
                $signatures[] = strtolower($value);
            }
        }
        if ($timestamp === null || $signatures === []) {
            throw new InvalidSignatureException(
                'signature_malformed',
                'The '.self::SIGNATURE_HEADER.' header must look like t=<unix seconds>,v1=<hex>.',
            );
        }

        $expected = self::computeSignature($payload, $secret, $timestamp);
        $matched = false;
        foreach ($signatures as $signature) {
            $matched = hash_equals($expected, $signature) || $matched; // no short-circuit
        }
        if (! $matched) {
            throw new InvalidSignatureException('signature_invalid', 'The signature does not match the body.');
        }

        if ($tolerance > 0 && abs(($now ?? time()) - $timestamp) > $tolerance) {
            throw new InvalidSignatureException(
                'signature_expired',
                "The signature timestamp is more than {$tolerance} seconds from now.",
            );
        }
    }

    /** Hex HMAC-SHA256 of "<timestamp>.<raw body>" with the webhook secret. */
    public static function computeSignature(string $payload, #[\SensitiveParameter] string $secret, int $timestamp): string
    {
        return hash_hmac('sha256', $timestamp.'.'.$payload, $secret);
    }

    /** Builds a valid Seat3DMap-Signature header, for your own tests. */
    public static function generateTestHeader(string $payload, #[\SensitiveParameter] string $secret, ?int $timestamp = null): string
    {
        $timestamp ??= time();

        return 't='.$timestamp.',v1='.self::computeSignature($payload, $secret, $timestamp);
    }
}
