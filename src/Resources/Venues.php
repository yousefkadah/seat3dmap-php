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
}
