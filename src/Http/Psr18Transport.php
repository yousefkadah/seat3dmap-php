<?php

declare(strict_types=1);

namespace Seat3DMap\Http;

use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;

/**
 * Sends requests through any PSR-18 client (Guzzle 7, Symfony's Psr18Client, Buzz, a test
 * double...), building them with PSR-17 factories.
 *
 * @internal
 */
final class Psr18Transport implements Transport
{
    public function __construct(
        private readonly ClientInterface $client,
        private readonly RequestFactoryInterface $requestFactory,
        private readonly StreamFactoryInterface $streamFactory,
    ) {}

    public function send(string $method, string $url, array $headers, ?string $body): HttpResponse
    {
        $request = $this->requestFactory->createRequest($method, $url);
        foreach ($headers as $name => $value) {
            $request = $request->withHeader($name, $value);
        }
        if ($body !== null) {
            $request = $request->withBody($this->streamFactory->createStream($body));
        }

        try {
            $response = $this->client->sendRequest($request);
        } catch (ClientExceptionInterface $e) {
            $message = $e->getMessage();
            $timedOut = str_contains($message, 'cURL error 28') || stripos($message, 'timed out') !== false
                || stripos($message, 'timeout') !== false;
            throw new TransportException($message, $timedOut, $e);
        }

        $responseHeaders = [];
        foreach ($response->getHeaders() as $name => $values) {
            $responseHeaders[(string) $name] = implode(', ', $values);
        }

        return new HttpResponse($response->getStatusCode(), $responseHeaders, (string) $response->getBody());
    }
}
