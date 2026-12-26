<?php

declare(strict_types=1);

namespace Seat3DMap\Resources;

/** Your events, and their live seat inventory. */
class Events extends Resource
{
    /**
     * GET /v1/events
     *
     * @param array{external_id?: string, venue_id?: string, starts_after?: string|\DateTimeInterface, limit?: int, starting_after?: string} $params
     *
     * @return array<string, mixed> {data: list<event>, has_more: bool}
     */
    public function list(array $params = []): array
    {
        return $this->client->request('GET', '/v1/events', $params) ?? ['data' => [], 'has_more' => false];
    }

    /**
     * POST /v1/events. Prices are integers in the minor unit of `currency` (24900 is 249.00 ILS,
     * or 24.900 KWD).
     *
     * @param array<string, mixed> $params venue_id, layout_id, name, starts_at, price_tiers, and
     *                                     optionally external_id, currency (ILS, AED, SAR, QAR, BHD,
     *                                     KWD, OMR, USD or EUR), stage_style (concert, theatre),
     *                                     stage_setup (band, orchestra, dj, standup, lecture, empty),
     *                                     tier_rules, accessible_release_at (when the accessible places
     *                                     open to everyone; by default seven days before the start),
     *                                     blocked_seat_ids, reserved_seats (saved seats; a group with
     *                                     a code is on sale to the buyers who have it, from
     *                                     sale_starts_at until release_at), metadata...
     *
     * @return array<string, mixed>
     */
    public function create(array $params, ?string $idempotencyKey = null): array
    {
        return $this->client->request('POST', '/v1/events', [], $params, $idempotencyKey) ?? [];
    }

    /** @return array<string, mixed> GET /v1/events/{event_id} */
    public function get(string $eventId): array
    {
        return $this->client->request('GET', '/v1/events/'.self::id($eventId)) ?? [];
    }

    /**
     * PATCH /v1/events/{event_id}: only the fields sent change. blocked_seat_ids and
     * reserved_seats replace the whole list, and a null stage_setup or accessible_release_at is
     * automatic again.
     *
     * @param array<string, mixed> $params
     *
     * @return array<string, mixed>
     */
    public function update(string $eventId, array $params): array
    {
        return $this->client->request('PATCH', '/v1/events/'.self::id($eventId), [], $params) ?? [];
    }

    /**
     * PUT /v1/events/{event_id}/prices: live prices, by price tier id, in the minor unit of the
     * event's currency. Tiers left out keep theirs. Buyers with the picker open see the new prices
     * within seconds; seats already held keep the price they had.
     *
     * @param array<string, int> $prices ['gold' => 22000, 'silver' => 14000]
     *
     * @return array<string, mixed> The event.
     */
    public function updatePrices(string $eventId, array $prices): array
    {
        return $this->client->request('PUT', '/v1/events/'.self::id($eventId).'/prices', [], ['prices' => $prices]) ?? [];
    }

    /**
     * GET /v1/events/{event_id}/stats: sales per day, occupancy by section and price tier, and how
     * holds ended. Days are in the venue's time zone, or in $tz (Asia/Jerusalem).
     *
     * @return array<string, mixed>
     */
    public function stats(string $eventId, ?string $tz = null): array
    {
        return $this->client->request('GET', '/v1/events/'.self::id($eventId).'/stats', $tz === null ? [] : ['tz' => $tz]) ?? [];
    }

    /** DELETE /v1/events/{event_id} (only events without bookings). */
    public function delete(string $eventId): void
    {
        $this->client->request('DELETE', '/v1/events/'.self::id($eventId));
    }

    /** Alias of delete(), named like the Node SDK. */
    public function del(string $eventId): void
    {
        $this->delete($eventId);
    }

    /**
     * PUT /v1/events/{event_id}/image: the event's poster, shown on the stage's screen. A JPEG, PNG
     * or WebP of at most 8 MB, at least 320 x 180. Replaces the picture the event had.
     *
     * @param string|\SplFileInfo $image The file's contents (file_get_contents()), or the file itself,
     *                                   such as Symfony's UploadedFile.
     *
     * @return array<string, mixed> The event, with its image_url.
     */
    public function putImage(string $eventId, string|\SplFileInfo $image): array
    {
        if ($image instanceof \SplFileInfo) {
            $path = $image->getPathname();
            $image = is_file($path) ? file_get_contents($path) : false;
            if ($image === false) {
                throw new \InvalidArgumentException("Seat3DMap: cannot read the image {$path}");
            }
        }

        return $this->client->request('PUT', '/v1/events/'.self::id($eventId).'/image', files: ['image' => $image]) ?? [];
    }

    /**
     * DELETE /v1/events/{event_id}/image: the stage's screen shows the event's name again.
     *
     * @return array<string, mixed> The event, without image_url.
     */
    public function deleteImage(string $eventId): array
    {
        return $this->client->request('DELETE', '/v1/events/'.self::id($eventId).'/image') ?? [];
    }

    /**
     * GET /v1/events/{event_id}/seats: {event_id, seats: {seat_id: status}}. Seats not listed are
     * available.
     *
     * @return array<string, mixed>
     */
    public function getSeats(string $eventId): array
    {
        return $this->client->request('GET', '/v1/events/'.self::id($eventId).'/seats') ?? [];
    }

    /**
     * PATCH /v1/events/{event_id}/seats: mark seats sold (box office), blocked or available. All
     * seats change together or none do. group, a saved seat group's id, sells its seats for it, or
     * gives them back to it.
     *
     * @param array{seat_ids: list<string>, status: string, reason?: string, group?: string} $params
     *
     * @return array<string, mixed>
     */
    public function updateSeats(string $eventId, array $params, ?string $idempotencyKey = null): array
    {
        return $this->client->request('PATCH', '/v1/events/'.self::id($eventId).'/seats', [], $params, $idempotencyKey) ?? [];
    }
}
