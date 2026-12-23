<?php

declare(strict_types=1);

namespace Seat3DMap\Resources;

/** URLs that receive webhook deliveries. */
class WebhookEndpoints extends Resource
{
    /** @return array<string, mixed> GET /v1/webhook-endpoints: {data: list<endpoint>, has_more: false} */
    public function list(): array
    {
        return $this->client->request('GET', '/v1/webhook-endpoints') ?? ['data' => [], 'has_more' => false];
    }

    /**
     * POST /v1/webhook-endpoints. The response's "secret" (whsec_...) is returned only here:
     * store it. The API takes no idempotency key here, so this is never retried. events may be
     * ['*'] for every type.
     *
     * @param array{url: string, events: list<string>} $params
     *
     * @return array<string, mixed>
     */
    public function create(array $params): array
    {
        return $this->client->request('POST', '/v1/webhook-endpoints', [], $params) ?? [];
    }

    /**
     * PATCH /v1/webhook-endpoints/{endpoint_id}: only the fields sent change; the secret stays.
     * enabled => false pauses the endpoint.
     *
     * @param array{url?: string, events?: list<string>, enabled?: bool} $params
     *
     * @return array<string, mixed>
     */
    public function update(string $endpointId, array $params): array
    {
        return $this->client->request('PATCH', '/v1/webhook-endpoints/'.self::id($endpointId), [], $params) ?? [];
    }

    /**
     * POST /v1/webhook-endpoints/{endpoint_id}/test: a signed ping, or a sample of an event type.
     *
     * @return array<string, mixed> The delivery.
     */
    public function test(string $endpointId, ?string $type = null): array
    {
        return $this->client->request('POST', '/v1/webhook-endpoints/'.self::id($endpointId).'/test', [], $type === null ? [] : ['type' => $type]) ?? [];
    }

    /**
     * GET /v1/webhook-endpoints/{endpoint_id}/deliveries: the latest, newest first, with what was
     * sent and what came back.
     *
     * @param array{limit?: int} $params
     *
     * @return array<string, mixed> {data: list<delivery>, has_more: bool}
     */
    public function deliveries(string $endpointId, array $params = []): array
    {
        return $this->client->request('GET', '/v1/webhook-endpoints/'.self::id($endpointId).'/deliveries', $params) ?? ['data' => [], 'has_more' => false];
    }

    /** DELETE /v1/webhook-endpoints/{endpoint_id} */
    public function delete(string $endpointId): void
    {
        $this->client->request('DELETE', '/v1/webhook-endpoints/'.self::id($endpointId));
    }

    /** Alias of delete(), named like the Node SDK. */
    public function del(string $endpointId): void
    {
        $this->delete($endpointId);
    }
}
