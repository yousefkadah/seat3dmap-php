<?php

declare(strict_types=1);

namespace Seat3DMap\Resources;

/** Seats reserved for one buyer while they pay. */
class Holds extends Resource
{
    /**
     * GET /v1/holds: the active ones, or those with another status (booked, released, expired, all).
     *
     * @param array{event_id?: string, status?: string, limit?: int, starting_after?: string} $params
     *
     * @return array<string, mixed> {data: list<hold>, has_more: bool}
     */
    public function list(array $params = []): array
    {
        return $this->client->request('GET', '/v1/holds', $params) ?? ['data' => [], 'has_more' => false];
    }

    /**
     * GET /v1/holds/{hold_id}: read seats and prices from here before charging, never from the
     * browser. Check status === 'active', event_id / event_external_id, and charge `total`
     * (an integer in the minor unit of `currency`).
     *
     * @return array<string, mixed> {id, event_id, event_external_id?, status, seats, total, currency, expires_at, created_at}
     */
    public function get(string $holdId): array
    {
        return $this->client->request('GET', '/v1/holds/'.self::id($holdId)) ?? [];
    }

    /** DELETE /v1/holds/{hold_id}: release the seats now. */
    public function release(string $holdId): void
    {
        $this->client->request('DELETE', '/v1/holds/'.self::id($holdId));
    }

    /**
     * POST /v1/holds/{hold_id}/extend: more time while payment is in progress (1 to 15 minutes,
     * default 5).
     *
     * @param array{minutes?: int} $params
     *
     * @return array<string, mixed> The hold with its new expires_at.
     */
    public function extend(string $holdId, array $params = [], ?string $idempotencyKey = null): array
    {
        return $this->client->request('POST', '/v1/holds/'.self::id($holdId).'/extend', [], $params, $idempotencyKey) ?? [];
    }

    /**
     * POST /v1/holds/{hold_id}/book: after the payment succeeds. Pass your order id as the
     * idempotency key: the request is then retried safely, and repeating it returns the first
     * booking. seat_ids are the seats the buyer paid for: the hold's other seats go back on sale;
     * left out, every seat in the hold is booked. On HoldExpiredException or
     * SeatUnavailableException, refund the buyer.
     *
     * @param array{order_ref?: string, seat_ids?: list<string>, metadata?: array<string, string>} $params
     *
     * @return array<string, mixed> The booking: {id, event_id, hold_id, order_ref, status, seats, total, currency, ...}
     */
    public function book(string $holdId, array $params = [], ?string $idempotencyKey = null): array
    {
        return $this->client->request('POST', '/v1/holds/'.self::id($holdId).'/book', [], $params, $idempotencyKey) ?? [];
    }
}
