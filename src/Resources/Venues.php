<?php

declare(strict_types=1);

namespace Seat3DMap\Resources;

/** The shared catalog of 3D venue models (read-only). */
class Venues extends Resource
{
    /**
     * GET /v1/venues: your organization's country, plus the demo models.
     *
     * @param array{country?: string, city?: string, q?: string, limit?: int, starting_after?: string} $params
     *
     * @return array<string, mixed> {data: list<venue>, has_more: bool}
     */
    public function list(array $params = []): array
    {
        return $this->client->request('GET', '/v1/venues', $params) ?? ['data' => [], 'has_more' => false];
    }

    /**
     * GET /v1/venues/{venue_id}: the venue and its layouts. Localized text (name, city) is a map
     * keyed by language code; en is always present.
     *
     * @return array<string, mixed>
     */
    public function get(string $venueId): array
    {
        return $this->client->request('GET', '/v1/venues/'.self::id($venueId)) ?? [];
    }

    /**
     * GET /v1/venues/{venue_id}/layouts/{layout_id}: the layout and its sections.
     *
     * @return array<string, mixed>
     */
    public function getLayout(string $venueId, string $layoutId): array
    {
        return $this->client->request('GET', '/v1/venues/'.self::id($venueId).'/layouts/'.self::id($layoutId)) ?? [];
    }

    /**
     * GET /v1/venues/{venue_id}/layouts/{layout_id}/seats: every seat, as your organization has the
     * hall, with its printed names (row_label, seat_label) and your own code (external_id).
     *
     * @return array<string, mixed> {capacity: int, numbers: string, sections: list, seats: list}
     */
    public function listSeats(string $venueId, string $layoutId): array
    {
        return $this->client->request('GET', '/v1/venues/'.self::id($venueId).'/layouts/'.self::id($layoutId).'/seats') ?? [];
    }

    /**
     * PUT /v1/venues/{venue_id}/layouts/{layout_id}/seat-codes: your own code for each seat, which
     * comes back as external_id in holds, bookings and webhooks. Send the whole list: a seat that
     * isn't in it has no code afterwards. Each line has external_id and either seat_id, or section,
     * row and seat as they're printed. The answer lists everything that doesn't match; $dryRun only
     * compares, which is all a test key can do.
     *
     * @param list<array<string, mixed>> $seats
     *
     * @return array<string, mixed> {saved: bool, counts: array, missing: list, unknown: list, ...}
     */
    public function putSeatCodes(string $venueId, string $layoutId, array $seats, bool $dryRun = false): array
    {
        $path = '/v1/venues/'.self::id($venueId).'/layouts/'.self::id($layoutId).'/seat-codes';

        return $this->client->request('PUT', $path, [], ['dry_run' => $dryRun, 'seats' => array_values($seats)]) ?? [];
    }
}
