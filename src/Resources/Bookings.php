<?php

declare(strict_types=1);

namespace Seat3DMap\Resources;

/** Seats sold through a confirmed hold. */
class Bookings extends Resource
{
    /**
     * GET /v1/bookings
     *
     * @param array{event_id?: string, order_ref?: string, limit?: int, starting_after?: string} $params
     *
     * @return array<string, mixed> {data: list<booking>, has_more: bool}
     */
    public function list(array $params = []): array
    {
        return $this->client->request('GET', '/v1/bookings', $params) ?? ['data' => [], 'has_more' => false];
    }

    /** @return array<string, mixed> GET /v1/bookings/{booking_id} */
    public function get(string $bookingId): array
    {
        return $this->client->request('GET', '/v1/bookings/'.self::id($bookingId)) ?? [];
    }

    /**
     * POST /v1/bookings/{booking_id}/cancel: after a refund; puts the seats back on sale.
     *
     * @return array<string, mixed> The cancelled booking.
     */
    public function cancel(string $bookingId, ?string $idempotencyKey = null): array
    {
        return $this->client->request('POST', '/v1/bookings/'.self::id($bookingId).'/cancel', [], null, $idempotencyKey) ?? [];
    }
}
