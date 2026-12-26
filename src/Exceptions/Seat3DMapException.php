<?php

declare(strict_types=1);

namespace Seat3DMap\Exceptions;

use RuntimeException;
use Throwable;

/**
 * Every error the SDK throws: API errors, network errors, timeouts and bad webhook signatures.
 *
 * $status is the HTTP status (0 when no response arrived), $errorCode the API's error code
 * (seat_unavailable, hold_expired, not_found, ...) or an SDK code (network_error, timeout,
 * invalid_response), $seatIds the seats that were taken for seat_unavailable, and $fields the
 * first problem with each invalid field for validation_failed.
 *
 * Catch a subclass (HoldExpiredException, SeatUnavailableException, ...) or this class and
 * compare $errorCode.
 */
class Seat3DMapException extends RuntimeException
{
    /** Codes for error responses that carry no JSON error body. */
    private const FALLBACK_CODES = [
        401 => 'unauthorized',
        403 => 'forbidden',
        404 => 'not_found',
        409 => 'conflict',
        410 => 'hold_expired',
        422 => 'validation_failed',
        429 => 'rate_limited',
    ];

    /** The class for each API error code. Unknown codes fall back to the status. */
    private const CLASS_BY_CODE = [
        'unauthorized' => AuthenticationException::class,
        'forbidden' => PermissionDeniedException::class,
        'origin_not_allowed' => PermissionDeniedException::class,
        'account_restricted' => PermissionDeniedException::class,
        'plan_limit_reached' => PermissionDeniedException::class,
        'not_found' => NotFoundException::class,
        'validation_failed' => ValidationException::class,
        'max_seats_exceeded' => ValidationException::class,
        'seat_unavailable' => SeatUnavailableException::class,
        'hold_expired' => HoldExpiredException::class,
        'idempotency_conflict' => ConflictException::class,
        'event_not_on_sale' => ConflictException::class,
        'seat_numbers_unconfirmed' => ConflictException::class,
        'hall_changed' => ConflictException::class,
        'rate_limited' => RateLimitException::class,
        'internal_error' => ServerException::class,
    ];

    /**
     * @param list<string> $seatIds
     * @param array<string, string> $fields
     */
    public function __construct(
        string $message,
        public readonly int $status = 0,
        public readonly string $errorCode = 'api_error',
        public readonly array $seatIds = [],
        public readonly array $fields = [],
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $status, $previous);
    }

    /**
     * Builds the exception for a non-2xx response: the subclass that matches the API's error
     * code, or the status when the body has none.
     */
    public static function fromResponse(int $status, string $body): self
    {
        $decoded = null;
        if ($body !== '') {
            try {
                $decoded = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
            } catch (\JsonException) {
                $decoded = null;
            }
        }
        $error = is_array($decoded) && is_array($decoded['error'] ?? null) ? $decoded['error'] : [];

        $code = is_string($error['code'] ?? null) && $error['code'] !== ''
            ? $error['code']
            : (self::FALLBACK_CODES[$status] ?? ($status >= 500 ? 'internal_error' : 'api_error'));
        $message = is_string($error['message'] ?? null) && $error['message'] !== ''
            ? $error['message']
            : "Seat3DMap: HTTP {$status}";

        $seatIds = [];
        if (is_array($error['seat_ids'] ?? null)) {
            foreach ($error['seat_ids'] as $seatId) {
                if (is_scalar($seatId)) {
                    $seatIds[] = (string) $seatId;
                }
            }
        }
        $fields = [];
        if (is_array($error['fields'] ?? null)) {
            foreach ($error['fields'] as $field => $problem) {
                if (is_scalar($problem)) {
                    $fields[(string) $field] = (string) $problem;
                }
            }
        }

        $class = self::CLASS_BY_CODE[$code] ?? self::classForStatus($status);

        return new $class($message, $status, $code, $seatIds, $fields);
    }

    /** @return class-string<self> */
    private static function classForStatus(int $status): string
    {
        return match (true) {
            $status === 401 => AuthenticationException::class,
            $status === 403 => PermissionDeniedException::class,
            $status === 404 => NotFoundException::class,
            $status === 409 => ConflictException::class,
            $status === 410 => HoldExpiredException::class,
            $status === 400, $status === 422 => ValidationException::class,
            $status === 429 => RateLimitException::class,
            $status >= 500 => ServerException::class,
            default => self::class,
        };
    }
}
