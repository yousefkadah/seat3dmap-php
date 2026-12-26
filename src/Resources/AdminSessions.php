<?php

declare(strict_types=1);

namespace Seat3DMap\Resources;

/** Sessions for the admin widget: your Seat3DMap dashboard inside your own admin. */
class AdminSessions extends Resource
{
    /**
     * POST /v1/admin-sessions. Call it only for someone your site has signed in as one of its
     * administrators, and hand the answer to the browser's Seat3DMap.renderAdmin() as it is. The
     * token is a secret: never log it or put it in a URL. Never retried.
     *
     * permissions: reports, events, bookings and site, all four when left out; and halls and
     * publish_halls, which have to be named (the hall editor, and publishing in it).
     * expires_in: 300 to 43200 seconds, default 3600. Without language or theme, the person chooses.
     *
     * @param array{permissions?: list<string>, expires_in?: int, language?: string, theme?: string} $params
     *
     * @return array<string, mixed> {token, url, expires_at, site: {id, name}, mode, permissions, language, theme}
     */
    public function create(array $params = []): array
    {
        return $this->client->request('POST', '/v1/admin-sessions', [], $params) ?? [];
    }
}
